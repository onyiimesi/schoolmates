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
use App\Models\Student;
use App\Models\StudentScore;
use Illuminate\Support\Collection;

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
            ->get();

        $summary = $this->summarizeStudentScores($studentResults);
        $totalScore = $summary['total_score'];
        $totalSubjects = $summary['total_subjects'];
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
        // Class statistics combine each learner's scores for the term. For the
        // live session only active learners count; historical results keep
        // every learner who has a result, including disabled/graduated ones.
        $currentSession = currentAcademicSession((object) [
            'sch_id' => $result->sch_id,
            'campus' => $result->campus,
        ]);
        $isCurrentSession = $currentSession === null
            || sameAcademicSession($currentSession, $result->session);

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
                $isCurrentSession,
                fn ($query) => $query->whereIn(
                    'student_id',
                    Student::query()
                        ->where('sch_id', $result->sch_id)
                        ->where('campus', $result->campus)
                        ->where('status', StudentStatus::ACTIVE)
                        ->select('id'),
                ),
            )
            ->get();

        $studentSummaries = $classResults
            ->groupBy(fn ($r) => (string) $r->student_id)
            ->map(function ($results, $studentId) {
                $summary = $this->summarizeStudentScores($results);
                $totalSubjects = $summary['total_subjects'];

                return [
                    'student_id' => (string) $studentId,
                    'total_score' => $summary['total_score'],
                    'average' => $totalSubjects > 0
                        ? $summary['total_score'] / $totalSubjects
                        : 0,
                ];
            });

        $studentAverages = $studentSummaries
            ->sortByDesc('average')
            ->values();

        $position =
            $studentAverages
                ->pluck('student_id')
                ->search((string) $result->student_id) + 1;

        $totalStudentAverages = $studentAverages->sum('average');

        $classTotalScore = $studentSummaries->sum('total_score');
        $classCount = $studentSummaries->count();

        if (
            in_array(
                strtolower($result->term),
                [PeriodicName::FIRSTTERM, PeriodicName::SECONDTERM, PeriodicName::THIRDTERM]
            )
        ) {
            $subjectCount = $this->summarizeStudentScores(
                collect([$result]),
            )['total_subjects'];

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
        $scores = StudentScore::query()
            ->with('result')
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
            ->orderBy('id')
            ->get();

        $uniqueScores = [];
        $subjectNames = [];

        foreach ($scores as $score) {
            $scoreResult = $score->result;

            if (! $scoreResult) {
                continue;
            }

            $subjectKey = $this->subjectKey($score->subject);
            $key = $this->assessmentKey($scoreResult)
                .'|'.$subjectKey
                .'|'.(string) $scoreResult->student_id;

            $uniqueScores[$key] = [
                'subject_key' => $subjectKey,
                'score' => (float) $score->score,
            ];
            $subjectNames[$subjectKey] ??= $score->subject;
        }

        $averages = collect($uniqueScores)
            ->groupBy(fn ($entry) => $entry['subject_key'])
            ->map(fn ($entries) => round((float) $entries->avg('score'), 2));

        $subjectAverages = [];

        foreach ($subjectNames as $subjectKey => $subjectName) {
            $subjectAverages[$subjectName] = (float) $averages->get($subjectKey, 0);
        }

        return $subjectAverages;
    }

    public function getSubjectPositions(Result $result): array
    {
        $studentScores = $result->studentScores;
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

            // Group by student, sum their scores across all periods, sort descending.
            // Duplicate result rows for the same assessment are counted once.
            $studentTotals = $allScores
                ->groupBy(fn ($entry) => $entry->result?->student_id)
                ->map(function ($entries, $studentId) {
                    $scores = [];

                    foreach ($entries->sortBy(fn (StudentScore $entry) => (int) $entry->id) as $entry) {
                        $entryResult = $entry->result;

                        if (! $entryResult || (float) $entry->score <= 0) {
                            continue;
                        }

                        $key = $this->assessmentKey($entryResult)
                            .'|'.$this->subjectKey($entry->subject);

                        $scores[$key] = $entry->score;
                    }

                    return [
                        'student_id' => $studentId,
                        'total' => (float) array_sum($scores),
                    ];
                })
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

    /**
     * Sum a learner's scores for the term while counting each subject once per
     * assessment. Duplicate result rows (or duplicate score rows) for the same
     * assessment must not be added twice, otherwise totals can exceed the
     * obtainable score.
     *
     * @param  Collection<int, Result>  $results
     * @return array{total_score: int|float, total_subjects: int}
     */
    private function summarizeStudentScores($results): array
    {
        $scores = [];
        $subjects = [];

        foreach ($results->sortBy(fn (Result $result) => (int) $result->id) as $result) {
            $assessment = $this->assessmentKey($result);

            foreach ($result->studentScores->sortBy(fn (StudentScore $score) => (int) $score->id) as $score) {
                if ((float) $score->score <= 0) {
                    continue;
                }

                $subjectKey = $this->subjectKey($score->subject);

                if ($subjectKey === '') {
                    continue;
                }

                $scores[$assessment.'|'.$subjectKey] = $score->score;
                $subjects[$subjectKey] = true;
            }
        }

        return [
            'total_score' => array_sum($scores),
            'total_subjects' => count($subjects),
        ];
    }

    private function assessmentKey(Result $result): string
    {
        return strtolower(trim((string) $result->period))
            .'|'.strtolower(trim((string) $result->result_type));
    }

    private function subjectKey(?string $subject): string
    {
        return strtoupper(trim((string) $subject));
    }
}
