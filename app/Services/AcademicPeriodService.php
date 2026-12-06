<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\AcademicSessions;
use App\Models\Schools;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicPeriodService
{
    use HttpResponses;

    public function __construct(protected AccountingContextService $accountingContext) {}

    public function changePeriod($request): JsonResponse
    {
        try {
            $user = Auth::user();
            $campus = $this->accountingContext->resolveCampus($request, required: true);

            // Check if the academic period already exists for this campus.
            $academicPeriod = AcademicPeriod::where('sch_id', $user->sch_id)
                ->where('campus', $campus)
                ->where('period', $request->period)
                ->where('term', $request->term)
                ->where('session', $request->session)
                ->first();

            if ($academicPeriod) {
                return $this->error(null, 'Academic period already exists', 400);
            }

            $school = Schools::where('sch_id', $user->sch_id)->firstOrFail();

            return DB::transaction(function () use ($request, $school, $campus) {
                AcademicPeriod::create([
                    'sch_id' => $school->sch_id,
                    'campus' => $campus,
                    'period' => $request->period,
                    'term' => $request->term,
                    'session' => $request->session,
                ]);

                AcademicSessions::firstOrCreate([
                    'sch_id' => $school->sch_id,
                    'campus' => $campus,
                    'academic_session' => $request->session,
                ]);

                return $this->success(null, 'Academic Period Added Successfully', 201);
            });
        } catch (ValidationException|AuthorizationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return $this->error(null, $th->getMessage(), 400);
        }
    }

    public function getPeriod(Request $request): JsonResponse
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true);

        $data = AcademicPeriod::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->orderByDesc('session')
            ->orderBy('term')
            ->orderBy('period')
            ->get();

        return $this->success($data, 'Academic Periods');
    }

    public function getSessions(Request $request): JsonResponse
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true);

        $data = AcademicSessions::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->orderByDesc('academic_session')
            ->get();

        return $this->success($data, 'Academic Sessions');
    }

    public function setCurrentAcademicPeriod(Request $request): JsonResponse
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true);

        $academicPeriod = AcademicPeriod::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->where('period', $request->period)
            ->where('term', $request->term)
            ->where('session', $request->session)
            ->first();

        if (! $academicPeriod) {
            return $this->error(null, 'Academic period doesn\'t exist!', 404);
        }

        AcademicPeriod::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->update(['is_current_period' => 0]);

        $academicPeriod->update(['is_current_period' => 1]);

        return $this->success(null, 'Current Academic Period Set Successfully');
    }

    public function getCurrentAcademicPeriod(Request $request): JsonResponse
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true);

        $academicPeriod = AcademicPeriod::select('id', 'sch_id', 'campus', 'period', 'term', 'session', 'is_current_period')
            ->where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->where('is_current_period', true)
            ->first();

        if (! $academicPeriod) {
            return $this->error(null, 'Current period has not been set.', 404);
        }

        return $this->success($academicPeriod, 'Current period');
    }
}
