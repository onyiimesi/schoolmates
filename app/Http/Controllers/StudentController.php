<?php

namespace App\Http\Controllers;

use App\Actions\GenerateAdmissionNumber;
use App\Enum\StudentStatus;
use App\Http\Requests\StudentRequest;
use App\Http\Resources\StudentResource;
use App\Mail\StudentWelcomeMail;
use App\Models\Campus;
use App\Models\ClassModel;
use App\Models\PreSchool;
use App\Models\Pricing;
use App\Models\Result;
use App\Models\SchoolPayment;
use App\Models\Schools;
use App\Models\Student;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    use HttpResponses;

    private const string COUNT_MESSAGE = 'Maximum count reached. Upgrade account to continue';

    /**
     * Display a listing of the resource.
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        $user = userAuth();
        $search = $request->query('search');
        $class = $request->query('class');
        $session = $request->query('session');
        $term = $request->query('term');
        $status = $request->query('status');
        $accounting = resolve(AccountingContextService::class);
        $campus = $accounting->isAccountingUser($user)
            ? $accounting->resolveListCampus($request, $user)
            : ((int) $user->designation_id === AccountingContextService::SUPER_ADMIN_DESIGNATION_ID ? null : $user->campus);

        $scopedUser = clone $user;
        $scopedUser->campus = $campus ?? $user->campus;

        $currentSession = currentAcademicSession($scopedUser);
        $isCurrentSession = $session === null
            || $currentSession === null
            || sameAcademicSession($currentSession, $session);

        // The current session is still the live roster (this also covers
        // preschool classes whose results live in a different table). Only a
        // past session is resolved from its saved result rows.
        $historicalStudentIds = ($class && $session && ! $isCurrentSession)
            ? ($term !== null
                ? studentsWithResultsForClassSession($scopedUser, $class, $session, $term)
                : studentsForClassSession($scopedUser, $class, $session))->pluck('id')->all()
            : null;

        $students = Student::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus))
            ->when($historicalStudentIds !== null, fn ($query) => $query->whereIn('id', $historicalStudentIds))
            ->when(
                $class && (! $session || $isCurrentSession),
                fn ($query) => $query->where(function ($classQuery) use ($class) {
                    $classQuery->whereClass('present_class', $class)
                        ->orWhere(function ($fallbackQuery) use ($class) {
                            $fallbackQuery
                                ->where(fn ($emptyClassQuery) => $emptyClassQuery
                                    ->whereNull('present_class')
                                    ->orWhereRaw("TRIM(COALESCE(present_class, '')) = ''"))
                                ->whereClass('class', $class);
                        });
                }),
            )
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when(
                $search,
                fn ($query) => $query->whereAny(
                    ['firstname', 'surname', 'email_address', 'username', 'admission_number', 'present_class'],
                    'like',
                    "%{$search}%"
                )
            )
            ->latest()
            ->paginate($request->query('per_page', 25));

        $studentCollection = StudentResource::collection($students);

        return $this->withPagination($studentCollection, 'Students List');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function store(StudentRequest $request, GenerateAdmissionNumber $generateAdmissionNumber)
    {
        $user = Auth::user();

        $school = Schools::where('sch_id', $user->sch_id)
            ->first();

        if (! $school) {
            return $this->error(null, 'School not found', 404);
        }

        if (! $school->auto_generate) {
            $request->validate([
                'admission_number' => ['required', 'string', 'max:255', Rule::unique('students', 'admission_number')],
            ]);
        }

        $studentsCount = Student::where('sch_id', $user->sch_id)
            ->where('status', StudentStatus::ACTIVE)
            ->count();

        $schoolPayment = SchoolPayment::where('sch_id', $user->sch_id)->first();
        $pricingId = $schoolPayment->pricing_id ?? Schools::where('sch_id', $user->sch_id)->value('pricing_id');
        $plan = Pricing::find($pricingId);

        if ($checkPlan = $this->handleCount($studentsCount, $plan)) {
            return $checkPlan;
        }

        $campus = Campus::where('sch_id', $user->sch_id)
            ->where('name', $request->campus)
            ->firstOrFail();

        if (! $this->classExistsInCampus($school->sch_id, $campus, $request->present_class)) {
            return $this->error(null, 'The selected present class does not exist in this campus.', 422);
        }

        if ($request->image) {
            $cleanSchId = preg_replace('/[^a-zA-Z0-9]/', '', $user->sch_id);
            $imagePath = uploadImage($request->image, 'student', $cleanSchId);
        }

        $admissionNumber = $school->auto_generate
            ? $generateAdmissionNumber->handle($school->admission_number_initial)
            : $request->admission_number;

        $student = Student::create([
            'sch_id' => $school->sch_id,
            'campus' => $request->campus,
            'campus_type' => $campus->campus_type,
            'designation_id' => '7',
            'surname' => $request->surname,
            'firstname' => $request->firstname,
            'middlename' => $request->middlename,
            'admission_number' => $admissionNumber,
            'username' => $admissionNumber,
            'password' => bcrypt($request->password),
            'pass_word' => $request->password,
            'genotype' => $request->genotype,
            'blood_group' => $request->blood_group,
            'gender' => $request->gender,
            'dob' => $request->dob,
            'nationality' => $request->nationality,
            'state' => $request->state,
            'session_admitted' => $request->session_admitted,
            'class' => $request->class,
            'present_class' => $request->present_class,
            'sub_class' => $request->sub_class,
            'image' => $imagePath['url'] ?? null,
            'home_address' => $request->home_address,
            'phone_number' => $request->phone_number,
            'email_address' => $request->email_address,
            'file_id' => $imagePath['file_id'] ?? null,
            'status' => StudentStatus::ACTIVE,
            'is_preschool' => $campus->is_preschool,
            'created_by' => "{$user->surname} {$user->firstname} {$user->middlename}",
        ]);

        defer_email($request->email_address, new StudentWelcomeMail($student));

        return $this->success($student, 'Student Created Successfully');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function show(Student $student)
    {
        $this->assertStudentVisible($student);
        $studentDetail = new StudentResource($student);

        return $this->success($studentDetail, 'Student Details');
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function update(Request $request, Student $student)
    {
        $this->assertStudentVisible($student);

        $user = Auth::user();
        $accounting = resolve(AccountingContextService::class);
        $assignedCampus = $accounting->assignedCampus($user);

        if ($assignedCampus !== null && $request->filled('campus') && $request->campus !== $assignedCampus) {
            return $this->error(null, 'You can only update students in your assigned campus.', 403);
        }

        if ($assignedCampus !== null) {
            $request->merge(['campus' => $assignedCampus]);
        }

        $school = Schools::where('sch_id', $user->sch_id)->first();
        $campus = Campus::where('sch_id', $user->sch_id)
            ->where('name', $request->campus)
            ->first();

        if (! $school) {
            $error = ['message' => 'School not found', 'code' => 404];
        } elseif (
            $school->auto_generate &&
            $request->filled('admission_number') &&
            $request->admission_number !== $student->admission_number
        ) {
            $error = [
                'message' => 'Admission number cannot be modified because auto-generation is enabled for this school.',
                'code' => 403,
            ];
        } elseif (! $campus) {
            $error = ['message' => 'Campus not found', 'code' => 404];
        } elseif (! $this->classExistsInCampus($user->sch_id, $campus, $request->present_class)) {
            $error = ['message' => 'The selected present class does not exist in this campus.', 'code' => 422];
        }

        if (isset($error)) {
            return $this->error(null, $error['message'], $error['code']);
        }

        $cleanSchId = preg_replace('/[^a-zA-Z0-9]/', '', $user->sch_id);

        if ($request->image) {
            $imagePath = uploadImage($request->image, 'student', $cleanSchId, $user->file_id);
        }

        $student->update([
            'campus' => $request->campus,
            'campus_type' => $campus->campus_type,
            'surname' => $request->surname,
            'firstname' => $request->firstname,
            'middlename' => $request->middlename,
            'admission_number' => $school->auto_generate
                ? $student->admission_number
                : $request->admission_number,
            'username' => $school->auto_generate
                ? $student->admission_number
                : $request->admission_number,
            'genotype' => $request->genotype,
            'blood_group' => $request->blood_group,
            'gender' => $request->gender,
            'dob' => $request->dob,
            'nationality' => $request->nationality,
            'state' => $request->state,
            'session_admitted' => $request->session_admitted,
            'class' => $request->class,
            'present_class' => $request->present_class,
            'image' => $imagePath['url'] ?? $student->image,
            'home_address' => $request->home_address,
            'phone_number' => $request->phone_number,
            'email_address' => $request->email_address,
            'is_preschool' => $campus->is_preschool,
            'file_id' => $imagePath['file_id'] ?? $student->file_id,
        ]);

        $student->refresh();

        $studentFullname = trim("{$student->surname} {$student->firstname} {$student->middlename}");

        Result::where('student_id', $student->id)
            ->update(['student_fullname' => $studentFullname]);

        return $this->success(new StudentResource($student), 'Student Updated Successfully');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function destroy(Student $student)
    {
        $this->assertStudentVisible($student);
        $student->delete();

        return $this->success(null, 'Student Deleted Successfully');
    }

    private function assertStudentVisible(Student $student): void
    {
        $user = Auth::user();
        abort_unless((string) $student->sch_id === (string) $user->sch_id, 404, 'Student not found.');

        $accounting = resolve(AccountingContextService::class);
        $assignedCampus = $accounting->isAccountingUser($user)
            ? $accounting->assignedCampus($user)
            : ((int) $user->designation_id === AccountingContextService::SUPER_ADMIN_DESIGNATION_ID ? null : $user->campus);

        if ($assignedCampus !== null && $student->campus !== $assignedCampus) {
            abort(403, 'You can only access students in your assigned campus.');
        }
    }

    private function classExistsInCampus(string $schId, Campus $campus, ?string $className): bool
    {
        $className = trim((string) $className);

        if ($className === '') {
            return false;
        }

        $query = $campus->is_preschool
            ? PreSchool::where('sch_id', $schId)
                ->where('campus', $campus->name)
                ->whereClass('name', $className)
            : ClassModel::where('sch_id', $schId)
                ->where('campus', $campus->name)
                ->whereClass('class_name', $className);

        return $query->exists();
    }

    private function handleCount($count, $getplan)
    {
        if ($count >= 150 && $getplan->id == 1) {
            return $this->error(null, self::COUNT_MESSAGE, 400);
        }

        if ($count >= 350 && $getplan->id == 2) {
            return $this->error(null, self::COUNT_MESSAGE, 400);
        }

        if ($count >= 1000 && $getplan->id == 3) {
            return $this->error(null, self::COUNT_MESSAGE, 400);
        }

        return null;
    }
}
