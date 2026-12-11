<?php

namespace App\Services;

use App\Enum\PeriodicName;
use App\Http\Resources\MidTermResultResource;
use App\Http\Resources\ResultResource;
use App\Models\Result;
use App\Traits\HttpResponses;
use App\Traits\ResultTrait;

class GeneralResultService
{
    use HttpResponses, ResultTrait;

    public function firstHalf($user, array $params)
    {
        if ($params['period'] !== PeriodicName::FIRSTHALF) {
            return $this->error(null, 'Invalid Period', 400);
        }

        $scoreSetting = $this->getScoreSetting($user);

        if (! $scoreSetting || ! $scoreSetting->scoreOption) {
            return $this->error(null, 'Score setting not found', 400);
        }

        $assessmentType = (int) $scoreSetting->scoreOption->assessment_type;
        $assessmentTypes = $this->getAssessmentTypes($assessmentType);

        $assessmentResults = [];

        foreach ($assessmentTypes as $resultType) {
            $assessmentResults[$resultType] = $this->getAssessmentModelsForRequest(
                $user,
                $params,
                $resultType,
            );
        }

        // The frontend sends the student's current class, so a historical
        // result can belong to a different class. Use the class recorded on
        // the result rows for the cohort and subject list instead.
        $resultClass = $this->resolveResultClass(
            $params['class'],
            $assessmentResults,
        );

        $data = [
            'students' => $this->getStudentsByClass(
                $user,
                $resultClass,
                $params['session'] ?? null,
                $params['term'] ?? null,
            ),
            'subjects' => $this->getSubjects(
                $user,
                array_merge($params, ['class' => $resultClass]),
            ),
        ];

        foreach ($assessmentResults as $resultType => $results) {
            $data[$resultType] = MidTermResultResource::collection($results);
        }

        if ($notice = $this->resultClassNotice($user, $params, $assessmentTypes)) {
            $data['result_class_notice'] = $notice;
        }

        return $this->success($data, 'Mid term result');
    }

    public function secondHalf($user, array $params)
    {
        if ($params['period'] !== PeriodicName::SECONDHALF) {
            return $this->error(null, 'Invalid Period', 400);
        }

        $scoreSetting = $this->getScoreSetting($user);

        if (! $scoreSetting || ! $scoreSetting->scoreOption) {
            return $this->error(null, 'Score setting not found', 400);
        }

        $assessmentType = (int) $scoreSetting->scoreOption->assessment_type;

        $endTermQuery = Result::with([
            'student',
            'studentScores',
            'affectiveDispositions',
            'psychomotorskill',
            'resultExtraCurriculars',
            'abacus',
            'psychomotorPerformances',
            'pupilReports',
        ])
            ->where([
                'sch_id' => $user->sch_id,
                'campus' => $user->campus,
                'student_id' => $params['student_id'],
                'period' => $params['period'],
                'term' => $params['term'],
                'session' => $params['session'],
                'result_type' => $params['result_type'],
            ])
            ->unless(empty($params['status']), function ($query) use ($params) {
                $query->where('status', $params['status']);
            });

        // Prefer the requested class, but fall back to the class the result
        // was actually recorded under so promoted students still see it.
        $endTermResults = (clone $endTermQuery)
            ->whereClass('class_name', $params['class'])
            ->get();

        if ($endTermResults->isEmpty()) {
            $endTermResults = $endTermQuery->get();
        }

        $assessmentTypes = $this->getAssessmentTypes($assessmentType);

        $assessmentResults = [];

        foreach ($assessmentTypes as $resultType) {
            $assessmentResults[$resultType] = $this->getAssessmentModelsForRequest(
                $user,
                $params,
                $resultType,
            );
        }

        // The frontend sends the student's current class, so a historical
        // result can belong to a different class. Use the class recorded on
        // the result rows for the cohort and subject list instead.
        $resultClass = $this->resolveResultClass(
            $params['class'],
            array_merge(['endterm' => $endTermResults], $assessmentResults),
        );

        $data = [
            'students' => $this->getStudentsByClass(
                $user,
                $resultClass,
                $params['session'] ?? null,
                $params['term'] ?? null,
            ),
            'subjects' => $this->getSubjects(
                $user,
                array_merge($params, ['class' => $resultClass]),
            ),
            'grading' => $this->getGrading($user),
            'extra_curricular' => $this->getExtraCurricular($user),
            'results' => ResultResource::collection($endTermResults),
        ];

        foreach ($assessmentResults as $resultType => $results) {
            $data[$resultType] = MidTermResultResource::collection($results);
        }

        if ($notice = $this->resultClassNotice(
            $user,
            $params,
            [$params['result_type']],
            true,
        )) {
            $data['result_class_notice'] = $notice;
        }

        return $this->success($data, 'Retrieved successfully');
    }

    /**
     * Return the result models for the requested class when they exist,
     * otherwise fall back to the class the result was actually recorded under.
     */
    private function getAssessmentModelsForRequest($user, array $params, string $resultType)
    {
        $matching = $this->getAssessmentResultModels($user, $params, $resultType, true);

        if ($matching->isNotEmpty()) {
            return $matching;
        }

        return $this->getAssessmentResultModels($user, $params, $resultType, false);
    }

    /**
     * Resolve the class that the returned result rows were recorded under.
     * The first non-empty group wins, so the primary result type (end-term or
     * the first assessment) decides the class shown to the user.
     */
    private function resolveResultClass(string $requestedClass, array $resultGroups): string
    {
        foreach ($resultGroups as $results) {
            $result = $results->first();

            if ($result && ! empty($result->class_name)) {
                return normalizeClassName($result->class_name);
            }
        }

        return normalizeClassName($requestedClass);
    }

    /**
     * Explain when the returned result was recorded under a different class.
     */
    private function resultClassNotice(
        $user,
        array $params,
        array $resultTypes,
        bool $applyStatus = false,
    ): ?array {
        $query = Result::where([
            'sch_id' => $user->sch_id,
            'campus' => $user->campus,
            'student_id' => $params['student_id'],
            'period' => $params['period'],
            'term' => $params['term'],
            'session' => $params['session'],
        ])->whereIn('result_type', $resultTypes);

        if ($applyStatus && ! empty($params['status'])) {
            $query->where('status', $params['status']);
        }

        $result = $query->get()->first(fn (Result $result) => classNameLookupKey($result->class_name) !== classNameLookupKey($params['class']));

        if (! $result) {
            return null;
        }

        $requestedClass = normalizeClassName($params['class']);
        $actualClass = normalizeClassName($result->class_name);

        return [
            'requested_class' => $requestedClass,
            'actual_class' => $actualClass,
            'result_type' => $result->result_type,
            'message' => "The requested class is {$requestedClass}, but the result for {$params['session']} {$params['term']} ({$params['period']}) is recorded under {$actualClass}.",
        ];
    }
}
