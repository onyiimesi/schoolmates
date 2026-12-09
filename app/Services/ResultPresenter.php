<?php

namespace App\Services;

use App\Enum\PeriodicName;
use App\Enum\StaffStatus;
use App\Enum\StudentStatus;
use App\Models\ClassModel;
use App\Models\GradingSystem;
use App\Models\Result;
use App\Models\Schools;
use App\Models\Staff;
use App\Models\StudentScore;

class ResultPresenter
{
    public function getGpa(Result $result): array
    {
        $studentResults = Result::with([
            'studentScores' => function ($query) {
                $query->where('score', '>', 0);
            },
        ])
            ->where([
                'sch_id' => $result->sch_id,
                'campus' => $result->campus,
                'student_id' => $result->student_id,
                'term' => $result->term,
                'session' => $result->session,
            ])
            ->whereClass('class_name', $result->class_name)
            ->when(
                $result->period !== null,
                fn ($query) => $query->where('period', $result->period),
            )
            ->when(
                $result->result_type !== null,
                fn ($query) => $query->where('result_type', $result->result_type),
            )
            ->get();

        $subjectScores =
            $result->studentScores?->filter(fn ($s) => $s->score > 0) ??
            collect();
        $scores = $studentResults->flatMap->studentScores;
        $totalScore = $scores->sum('score');
        $totalSubjects = $subjectScores->unique('subject')->count();
        $expectedScore = $totalSubjects * 100;
        $gpa =
            $expectedScore > 0
            ? round(($totalScore / $expectedScore) * 5, 2)
            : 0;

        return [
            'total_score' => $totalScore,
            'total_subjects' => $totalSubjects,
            'student_average' => $totalSubjects > 0 ? round($totalScore / $totalSubjects, 2) : 0,
            'gpa' => $gpa,
        ];
    }

    public function getClassStats(Result $result): array
    {
        // Class statistics must come from the same result set as the result
        // being presented (e.g. Second Half end-term, not the First Half
        // mid-term) and only from learners still on the class roster. Mixing
        // periods or inactive learners skews the learner count and class total.
        $classResults = Result::with([
            'studentScores' => function ($query) {
                $query->where('score', '>', 0);
            },
        ])
            ->where('sch_id', $result->sch_id)
            ->where('campus', $result->campus)
            ->whereClass('class_name', $result->class_name)
            ->where('term', $result->term)
            ->where('session', $result->session)
            ->when(
                $result->period !== null,
                fn ($query) => $query->where('period', $result->period),
            )
            ->when(
                $result->result_type !== null,
                fn ($query) => $query->where('result_type', $result->result_type),
            )
            ->whereHas(
                'student',
                fn ($query) => $query->where('status', StudentStatus::ACTIVE),
            )
            ->get();

        $studentAverages = $classResults
            ->groupBy(fn ($r) => (string) $r->student_id)
            ->map(function ($results, $studentId) {
                $allScores = $results->flatMap(
                    fn ($r) => $r->studentScores?->pluck('score') ?? collect(),
                );
                $totalSubjects = $allScores->count();

                return [
                    'student_id' => (string) $studentId,
                    'average' => $totalSubjects > 0
                        ? $allScores->sum() / $totalSubjects
                        : 0,
                ];
            })
            ->sortByDesc('average')
            ->values();

        $position =
            $studentAverages
                ->pluck('student_id')
                ->search((string) $result->student_id) + 1;

        $totalStudentAverages = $studentAverages->sum('average');

        $scores = $classResults->flatMap->studentScores;
        $classTotalScore = $scores->sum('score');
        $classCount = $studentAverages->count();

        if (
            in_array(
                strtolower($result->term),
                [PeriodicName::FIRSTTERM, PeriodicName::SECONDTERM, PeriodicName::THIRDTERM]
            )
        ) {
            $subjectCount = $result->studentScores
                ->where('score', '>', 0)
                ->pluck('subject')
                ->unique()
                ->count();

            $classAverage =
                $classCount > 0 && $subjectCount > 0
                ? round($classTotalScore / ($classCount * $subjectCount), 2)
                : 0;
        } else {
            $classAverage =
                $classCount > 0
                ? round($totalStudentAverages / $classCount, 2)
                : 0;
        }

        $classGrade = GradingSystem::where('sch_id', $result->sch_id)
            ->where('campus', $result->campus)
            ->where('score_to', '>=', $classAverage)
            ->first();

        $grade = $classAverage > 90 ? 'EXCELLENT' : $classGrade->remark ?? '';

        return [
            'class_total_score' => $classTotalScore,
            'class_count' => $classCount,
            'class_average' => $classAverage,
            'class_grade' => $grade,
            'position' => $position,
        ];
    }

    public function getMetadata(Result $result, string $className): array
    {
        $class = ClassModel::where('sch_id', $result->sch_id)
            ->where('campus', $result->campus)
            ->whereClass('class_name', $className)
            ->first();

        $staff = Staff::where('sch_id', $result->sch_id)
            ->where('campus', $result->campus)
            ->where('status', StaffStatus::ACTIVE)
            ->whereClass('class_assigned', $className)
            ->get();

        $hodQuery = Staff::where('sch_id', $result->sch_id)
            ->where('campus', $result->campus)
            ->where('designation_id', 3)
            ->where('status', StaffStatus::ACTIVE)
            ->when(
                $class && $class->class_type !== null,
                fn ($q) => $q->where('class_type', $class->class_type),
            );

        $dos = Schools::where('sch_id', $result->sch_id)->value('dos');

        return [
            'staff' => $staff,
            'hods' => $hodQuery->get(),
            'dos' => $dos,
        ];
    }

    public function getSubjectAverages(Result $result): array
    {
        return StudentScore::query()
            ->whereHas(
                'result',
                fn ($q) => $q->where([
                    'sch_id' => $result->sch_id,
                    'campus' => $result->campus,
                    'term' => $result->term,
                    'session' => $result->session,
                ])->whereClass('class_name', $result->class_name),
            )
            ->whereNotNull('score')
            ->selectRaw('subject, ROUND(AVG(score), 2) as avg_score')
            ->groupBy('subject')
            ->pluck('avg_score', 'subject')
            ->map(fn ($v) => (float) $v)
            ->toArray();
    }

    public function getSubjectPositions(Result $result): array
    {
        $studentScores = $result->studentScores ?? collect();
        $positions = [];

        foreach ($studentScores as $score) {
            $subject = $score->subject;

            // Fetch scores for this subject across ALL periods (no period filter)
            $allScores = StudentScore::with('result')
                ->where('subject', $subject)
                ->whereHas('result', function ($query) use ($result) {
                    $query->where([
                        'sch_id' => $result->sch_id,
                        'campus' => $result->campus,
                        'term' => $result->term,
                        'session' => $result->session,
                    ])->whereClass('class_name', $result->class_name);
                })
                ->get();

            // Group by student, sum their scores across all periods, sort descending
            $studentTotals = $allScores
                ->groupBy(fn ($entry) => $entry->result?->student_id)
                ->map(
                    fn ($entries, $studentId) => [
                        'student_id' => $studentId,
                        'total' => (float) $entries->sum('score'),
                    ],
                )
                ->sortByDesc('total')
                ->values();

            // Tie-aware ranking
            $rank = 1;
            $positionMap = [];
            $prevTotal = null;
            $tieCount = 0;

            foreach ($studentTotals as $entry) {
                $studentId = $entry['student_id'];
                $total = $entry['total'];

                if ($total !== $prevTotal) {
                    $rank += $tieCount;
                    $tieCount = 1;
                    $positionMap[$studentId] = $rank;
                } else {
                    $tieCount++;
                    $positionMap[$studentId] = $rank;
                }

                $prevTotal = $total;
            }

            $positions[$subject] = $positionMap[$result->student_id] ?? null;
        }

        return $positions;
    }
}
