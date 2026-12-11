<?php

namespace App\Http\Controllers;

use App\Http\Resources\StudentResource;
use App\Models\AcademicSessions;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentBySessionTermClassController extends Controller
{
    use HttpResponses;

    public function studentsessionclassterm(Request $request)
    {

        $user = Auth::user();
        $campus = resolve(AccountingContextService::class)->resolveCampus($request, required: true);
        $requestedSession = $request->route('session') ?? $request->input('session');
        $requestedClass = $request->route('class') ?? $request->input('class');

        $session = AcademicSessions::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->where('academic_session', $requestedSession)
            ->first();

        if (! $session) {
            return $this->error(null, 'Academic session does not match', 400);
        }

        $scopedUser = clone $user;
        $scopedUser->campus = $campus;

        // A class roster is session-based. Past sessions are built from the
        // result rows recorded for that class and session so promoted students
        // keep their historical class instead of the live present_class list.
        $search = studentsForClassSession(
            $scopedUser,
            $requestedClass,
            $requestedSession,
        );

        $data = StudentResource::collection($search);

        return $this->success($data, 'Student list');
    }

    // Student By Class (Principal)
    public function studentbyclass(Request $request)
    {
        $user = Auth::user();
        $campus = resolve(AccountingContextService::class)->resolveCampus($request, required: true);
        $requestedClass = $request->route('present_class') ?? $request->input('present_class');

        $scopedUser = clone $user;
        $scopedUser->campus = $campus;

        // Match the broadsheet: only students who have results for this class
        // in the current session. This keeps newly promoted students without
        // results out of the class list.
        $currentSession = currentAcademicSession($scopedUser);

        $searchStud = $currentSession
            ? studentsWithResultsForClassSession(
                $scopedUser,
                $requestedClass,
                $currentSession,
            )
            : studentsForClassSession($scopedUser, $requestedClass);

        $data = StudentResource::collection($searchStud);

        return $this->success($data, 'Student list');
    }
}
