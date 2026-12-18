<?php

namespace App\Traits;

use App\Http\Resources\GradingSystemResource;
use App\Http\Resources\MidTermResultResource;
use App\Http\Resources\StudentResource;
use App\Http\Resources\SubjectClassResource;
use App\Models\ClassModel;
use App\Models\ExtraCurricular;
use App\Models\GradingSystem;
use App\Models\Result;
use App\Models\SchoolScoreSetting;
use App\Models\StudentScore;
use App\Models\Subject;
use App\Models\SubjectClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

trait ResultTrait
{
    public function getStudentsByClass($user, $class, $session = null, $term = null)
    {
        $currentSession = currentAcademicSession($user);
        $isCurrentSession = $session === null
            || $currentSession === null
            || sameAcademicSession($currentSession, $session);

        // The current session uses the live class roster so newly added
        // learners appear before any scores exist. Historical sessions resolve
        // from their saved result rows, optionally narrowed to a term.
        $students = $term !== null && $session !== null && ! $isCurrentSession
            ? studentsWithResultsForClassSession($user, $class, $session, $term)
            : studentsForClassSession($user, $class, $session);

        return StudentResource::collection($students);
    }

    public function getSubjects($user, $request)
    {
        $classes = ClassModel::with([
            'subjects' => function ($query) use ($request) {
                $query->where('session', $request['session']);
            },
        ])
            ->where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->whereClass('class_name', $request['class'])
            ->get();

        $subjectsByKey = [];

        foreach ($classes->flatMap->subjects as $subjectClass) {
            $key = strtoupper(trim((string) $subjectClass->subject));

            if ($key !== '' && ! isset($subjectsByKey[$key])) {
                $subjectsByKey[$key] = $subjectClass;
            }
        }

        // Historical result subjects can drift from the current class subject
        // list when a class is recreated or a subject assignment is removed.
        // Include every subject that has recorded scores for this class,
        // session and term so previous results keep rendering all subjects.
        $recordedSubjects = $this->getRecordedResultSubjects($user, $request);

        if ($recordedSubjects->isNotEmpty()) {
            $subjectIds = Subject::where('sch_id', $user->sch_id)
                ->where('campus', $user->campus)
                ->get()
                ->keyBy(fn (Subject $subject) => strtoupper(trim((string) $subject->subject)));

            foreach ($recordedSubjects as $subjectName) {
                $key = strtoupper(trim($subjectName));

                if ($key === '' || isset($subjectsByKey[$key])) {
                    continue;
                }

                $subjectClass = new SubjectClass([
                    'sch_id' => $user->sch_id,
                    'campus' => $user->campus,
                    'session' => $request['session'] ?? null,
                    'class_name' => $request['class'],
                    'subject' => $subjectName,
                ]);
                $subjectClass->id = $subjectIds->get($key)?->id;

                $subjectsByKey[$key] = $subjectClass;
            }
        }

        $class = $classes->first() ?? new ClassModel([
            'sch_id' => $user->sch_id,
            'campus' => $user->campus,
            'class_name' => normalizeClassName($request['class']),
        ]);
        $class->setRelation('subjects', collect(array_values($subjectsByKey)));

        return SubjectClassResource::collection(collect([$class]));
    }

    protected function getRecordedResultSubjects($user, array $request)
    {
        return StudentScore::query()
            ->whereHas('result', function ($query) use ($user, $request) {
                $query->where('sch_id', $user->sch_id)
                    ->where('campus', $user->campus)
                    ->whereClass('class_name', $request['class'])
                    ->where('session', $request['session']);

                if (! empty($request['term'])) {
                    $query->where('term', $request['term']);
                }
            })
            ->distinct()
            ->pluck('subject')
            ->map(fn ($subject) => trim((string) $subject))
            ->filter()
            ->unique(fn ($subject) => strtoupper($subject))
            ->values();
    }

    public function getGrading($user)
    {
        return GradingSystemResource::collection(
            GradingSystem::where('sch_id', $user->sch_id)
                ->where('campus', $user->campus)
                ->get()
        );
    }

    public function getExtraCurricular($user)
    {
        return ExtraCurricular::select('id', 'name')
            ->where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->get();
    }

    public function getScoreSetting($user)
    {
        return SchoolScoreSetting::with('scoreOption')
            ->byCampus($user)
            ->first();
    }

    protected function getAssessmentResultModels($user, $params, string $resultType, bool $applyClass = true): Collection
    {
        $query = Result::with(['student', 'studentScores'])
            ->where([
                'sch_id' => $user->sch_id,
                'campus' => $user->campus,
                'student_id' => $params['student_id'],
                'term' => $params['term'],
                'session' => $params['session'],
                'result_type' => $resultType,
            ]);

        if ($applyClass) {
            $query->whereClass('class_name', $params['class']);
        }

        return $query->get();
    }

    protected function getAssessmentResults($user, $params, string $resultType, bool $applyClass = true)
    {
        return MidTermResultResource::collection(
            $this->getAssessmentResultModels($user, $params, $resultType, $applyClass)
        );
    }

    protected function getResultsForStudent($request)
    {
        return Result::with('studentScores')
            ->where('student_id', $request->student_id)
            ->whereClass('class_name', $request->class_name)
            ->where('session', $request->session)
            ->get();
    }

    protected function getAllResultsForClass($request)
    {
        return Result::with('studentScores')
            ->whereClass('class_name', $request->class_name)
            ->where('session', $request->session)
            ->get();
    }

    protected function calculateTotalScore($results, $studentSubjectCount = false): array
    {
        $total = 0;
        $count = 0;

        foreach ($results as $result) {
            foreach ($result->studentScores as $score) {
                $total += $score->score;
                if ($studentSubjectCount && $result->period === 'Second Half' && $score->score > 0) {
                    $count++;
                }
            }
        }

        return ['total' => $total, 'count' => $count];
    }

    protected function calculateAverage($total, $count)
    {
        return $count > 0 ? $total / $count : 0;
    }

    protected function getAssessmentTypes(int $assessmentType): array
    {
        return match ($assessmentType) {
            1 => ['midterm'],
            2 => ['first_assesment', 'second_assesment'],
            3 => ['first_assesment', 'second_assesment', 'third_assesment'],
            4 => ['first_assesment', 'second_assesment', 'third_assesment', 'fourth_assesment'],
            default => [],
        };
    }

    /**
     * Get the students results used in studentaverage function (EndTermResultController).
     */
    protected function getResult(User $user, $validated): Collection
    {
        return Result::where([
            'sch_id' => $user->sch_id,
            'campus' => $user->campus,
            'student_id' => $validated['student_id'],
            'term' => $validated['term'],
            'session' => $validated['session'],
        ])
            ->whereClass('class_name', $validated['class_name'])
            ->with('studentScores')
            ->get();
    }

    /**
     * Get the class results used in studentaverage function (EndTermResultController).
     */
    protected function getClassResult(User $user, $validated): Collection
    {
        return Result::with('student')->where([
            'sch_id' => $user->sch_id,
            'campus' => $user->campus,
            'term' => $validated['term'],
            'session' => $validated['session'],
        ])
            ->whereClass('class_name', $validated['class_name'])
            ->whereHas('student', function ($query) {
                $query->where('status', 'active');
            })
            ->with('studentScores')
            ->get();
    }

    /**
     * Get the class average used in studentaverage function (EndTermResultController).
     */
    protected function getClassAverage(Collection $classResults, int $studentCount): float
    {
        $totalClassScores = 0;
        $allSubjects = [];

        foreach ($classResults as $result) {
            $subjectScores = [];

            foreach ($result->studentScores as $score) {
                if (! array_key_exists($score->subject, $subjectScores)) {
                    $subjectScores[$score->subject] = $score->score;
                }
            }

            foreach ($subjectScores as $subject => $subjectScore) {
                $totalClassScores += $subjectScore;
                $allSubjects[] = $subject;
            }
        }

        $totalSubjects = count(array_unique($allSubjects)) * $studentCount;

        return ($totalSubjects > 0) ? $totalClassScores / $totalSubjects : 0;
    }

    /**
     * Get the student average used in studentaverage function (EndTermResultController).
     */
    protected function getStudentAverage(Collection $results): float
    {
        $totalStudentScores = 0;
        $uniqueStudentSubjects = [];

        foreach ($results as $result) {
            foreach ($result->studentScores as $score) {
                if ($score->score != 0) {
                    $totalStudentScores += $score->score;
                    $uniqueStudentSubjects[] = $score->subject;
                }
            }
        }

        $totalStudentSubjects = count(array_unique($uniqueStudentSubjects));

        return $totalStudentSubjects > 0 ? $totalStudentScores / $totalStudentSubjects : 0;
    }
}
