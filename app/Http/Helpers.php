<?php

use App\Enum\PeriodicName;
use App\Enum\StudentStatus;
use App\Models\AcademicPeriod;
use App\Models\AcademicSessions;
use App\Models\PreSchoolResult;
use App\Models\Result;
use App\Models\Stationary;
use App\Models\Student;
use App\Services\ImageKit\ImageKitService;
use GuzzleHttp\Client;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use ImageKit\ImageKit;

if (! function_exists('defer_email')) {
    function defer_email($email, $action)
    {
        defer(function () use ($email, $action) {
            Mail::to($email)->send($action);
        });
    }
}

if (! function_exists('userAuth')) {
    function userAuth()
    {
        return Auth::user();
    }
}

if (! function_exists('getLocation')) {
    function getLocation($lat, $lon)
    {
        $client = new Client;

        $response = $client->get("https://nominatim.openstreetmap.org/reverse?format=json&lat={$lat}&lon={$lon}");
        $data = json_decode($response->getBody(), true);

        return $data['display_name'] ?? 'Location not found';
    }
}

if (! function_exists('getImageKit')) {
    function getImageKit()
    {
        return new ImageKit(
            config('services.imagekit.public_key'),
            config('services.imagekit.private_key'),
            config('services.imagekit.endpoint_key')
        );
    }
}

if (! function_exists('isDataImage')) {
    function isDataImage($payload): bool
    {
        return is_string($payload) && Str::startsWith($payload, 'data:image');
    }
}

if (! function_exists('mimeToExt')) {
    function mimeToExt(string $mime): string
    {
        // e.g. image/jpeg -> jpg
        $type = strtolower(explode('/', $mime, 2)[1] ?? 'jpeg');

        return $type === 'jpeg' ? 'jpg' : $type;
    }
}

if (! function_exists('parseDataImage')) {
    /**
     * @return array{mime:string, ext:string, base64:string}|null
     */
    function parseDataImage(string $payload): ?array
    {
        if (! isDataImage($payload)) {
            return null;
        }

        // Expect "data:image/<ext>;base64,<data>"
        if (! preg_match('#^data:(image/[-+\w.]+);base64,#i', $payload, $m)) {
            return null;
        }

        $mime = $m[1];
        $ext = mimeToExt($mime);

        // Split on the first comma only; guard missing comma
        $pos = strpos($payload, ',');
        if ($pos === false) {
            return null;
        }

        return [
            'mime' => $mime,
            'ext' => $ext,
            'base64' => substr($payload, $pos + 1),
        ];
    }
}

if (! function_exists('uploadImage')) {
    function uploadImage($file, $folder, $schId, $fileId = null): ?array
    {
        $result = null;
        $folderName = "{$folder}/{$schId}";
        $folderPath = null;
        $payload = null;

        // Base64 Image
        if (is_string($file) && Str::startsWith($file, 'data:image')) {
            $parsed = parseDataImage($file);

            if ($parsed) {
                $folderPath = time().'.'.$parsed['ext'];
                $payload = $file;
            }
        }

        // Uploaded File
        elseif ($file instanceof UploadedFile && $file->isValid()) {
            if (Str::startsWith($file->getMimeType(), 'image/')) {
                $extension = $file->getClientOriginalExtension() ?: $file->extension();
                $folderPath = time().'.'.$extension;
                $payload = 'data:'.$file->getMimeType().';base64,'.base64_encode(file_get_contents($file->getRealPath()));
            }
        }

        // Process if valid
        if ($payload && $folderPath) {
            $result = new ImageKitService($payload, $folderPath, $folderName, $fileId)->run();
        }

        return $result;
    }
}

if (! function_exists('uploadSignature')) {
    function uploadSignature($file, $folder, $schId, $fileId = null)
    {
        $parsed = is_string($file) ? parseDataImage($file) : null;
        if (! $parsed) {
            return null;
        }

        $file_name = uniqid().'.'.$parsed['ext'];
        $folderPath = $file_name;
        $folderName = "{$folder}/{$schId}";

        return new ImageKitService($file, $folderPath, $folderName, $fileId)->run();
    }
}

if (! function_exists('generateUniqueId')) {
    function generateUniqueId()
    {
        do {
            $id = 'STA'.strtoupper(Str::random(8));
        } while (Stationary::where('unique_id', $id)->exists());

        return $id;
    }
}

if (! function_exists('normalizeClassName')) {
    /**
     * Normalize a class name to the canonical DB format regardless of how it is sent.
     */
    function normalizeClassName(?string $className): ?string
    {
        if ($className === null) {
            return null;
        }

        $upper = preg_replace('/\s+/', ' ', strtoupper(trim($className)));

        // Pattern: one or more letters, optional spaces, one or more digits,
        // then an optional suffix (e.g. "SS 1A" or "Year 6 Diamond").
        if (preg_match('/^([A-Z]+)\s*(\d+)\s*(.*)$/', $upper, $m)) {
            $letters = $m[1];           // e.g. "SS", "JSS", "YEAR"
            $number = $m[2];           // e.g. "1", "6"
            $suffix = trim($m[3]);     // e.g. "A", "DIAMOND"

            if ($suffix === '') {
                return "{$letters} {$number}";
            }

            // A single trailing letter is an arm (e.g. "SS 1A"), so keep it
            // attached to the number.
            if (preg_match('/^[A-Z]$/', $suffix)) {
                return "{$letters} {$number}{$suffix}";
            }

            // A stream/name (e.g. "Year 6 Diamond") keeps its space so it does
            // not become "YEAR 6DIAMOND".
            return "{$letters} {$number} {$suffix}";
        }

        // Not a recognisable class name pattern — return uppercased as-is.
        return $upper;
    }
}

if (! function_exists('classNameLookupKey')) {
    /**
     * Build a comparison key for class names so variants such as "SS 1",
     * "Ss1" and "ss 1" all resolve to the same value.
     */
    function classNameLookupKey(?string $className): ?string
    {
        $normalized = normalizeClassName($className);

        return $normalized === null ? null : str_replace(' ', '', $normalized);
    }
}

if (! function_exists('currentAcademicSession')) {
    /**
     * Resolve the session the school is currently operating in. The academic
     * period is the source of truth; older schools that have not set one yet
     * fall back to their latest configured academic session.
     */
    function currentAcademicSession($user): ?string
    {
        if (! $user) {
            return null;
        }

        $session = AcademicPeriod::where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->where('is_current_period', true)
            ->value('session');

        if ($session) {
            return $session;
        }

        // Some schools create the new session without marking a period as
        // current. The latest configured session is the best fallback.
        $latestSession = AcademicSessions::where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->max('academic_session');

        if ($latestSession) {
            return $latestSession;
        }

        return AcademicPeriod::where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('session');
    }
}

if (! function_exists('sameAcademicSession')) {
    /**
     * Compare two session labels, ignoring whitespace and casing.
     */
    function sameAcademicSession(?string $first, ?string $second): bool
    {
        if ($first === null || $second === null) {
            return false;
        }

        $normalize = fn (string $session) => strtoupper(
            preg_replace('/\s+/', '', $session)
        );

        return $normalize($first) === $normalize($second);
    }
}

if (! function_exists('studentsWithResultsForClassSession')) {
    /**
     * Resolve a class cohort from result rows only. Students without a result
     * for the class, session and (optionally) term are excluded.
     *
     * @return Collection<int, Student>
     */
    function studentsWithResultsForClassSession(
        $user,
        ?string $class,
        ?string $session,
        ?string $term = null,
    ) {
        if (! $user || ! $class || ! $session) {
            return collect();
        }

        $query = Result::where('sch_id', $user->sch_id)
            ->whereClass('campus', $user->campus)
            ->whereClass('class_name', $class)
            ->where('session', $session)
            ->whereIn('period', [
                PeriodicName::FIRSTHALF,
                PeriodicName::SECONDHALF,
            ]);

        if ($term !== null) {
            $query->where('term', $term);
        }

        $studentIds = $query->distinct()->pluck('student_id');

        // Preschool classes keep their results in a separate table, so include
        // those result-bearing learners in the same cohort.
        $preschoolStudentIds = PreSchoolResult::where('sch_id', $user->sch_id)
            ->whereClass('campus', $user->campus)
            ->whereClass('class_name', $class)
            ->where('session', $session)
            ->whereIn('period', [
                PeriodicName::FIRSTHALF,
                PeriodicName::SECONDHALF,
            ])
            ->when($term !== null, fn ($preschoolQuery) => $preschoolQuery->where('term', $term))
            ->distinct()
            ->pluck('student_id');

        $studentIds = $studentIds
            ->merge($preschoolStudentIds)
            ->unique()
            ->values();

        if ($studentIds->isEmpty()) {
            return collect();
        }

        $currentSession = currentAcademicSession($user);
        $isCurrentSession = $currentSession === null
            || sameAcademicSession($currentSession, $session);

        // Historical result pages must keep every learner who has a result,
        // including disabled/graduated learners. Only the live session roster
        // should be limited to active students.
        $students = Student::where('sch_id', $user->sch_id)
            ->whereClass('campus', $user->campus)
            ->whereIn('id', $studentIds)
            ->when(
                $isCurrentSession,
                fn ($query) => $query->where('status', StudentStatus::ACTIVE),
            )
            ->get();

        // These students are being returned for the requested class, so show
        // that class in the response even if they have since been promoted.
        // This only changes the in-memory model; nothing is persisted.
        $displayClass = normalizeClassName($class);

        $students->each(function (Student $student) use ($displayClass) {
            $student->present_class = $displayClass;
        });

        return $students;
    }
}

if (! function_exists('studentsForClassSession')) {
    /**
     * Resolve class membership for a session. A current session uses the live
     * roster plus students whose result rows belong to the class that session;
     * a past session is built from its result rows so students who have since
     * been promoted keep their historical class.
     *
     * Current-class students stay first so callers that rely on the first row
     * keep their existing behaviour.
     *
     * @return Collection<int, Student>
     */
    function studentsForClassSession($user, ?string $class, ?string $session = null)
    {
        if (! $user || ! $class) {
            return collect();
        }

        $currentSession = currentAcademicSession($user);
        $requestedSession = $session ?: $currentSession;
        $isCurrentSession = $currentSession === null
            || sameAcademicSession($currentSession, $requestedSession);

        $students = collect();

        if ($isCurrentSession) {
            $students = Student::where('sch_id', $user->sch_id)
                ->whereClass('campus', $user->campus)
                ->whereClass('present_class', $class)
                ->where('status', StudentStatus::ACTIVE)
                ->get();
        }

        if ($requestedSession === null) {
            return $students;
        }

        $resultStudentIds = Result::where('sch_id', $user->sch_id)
            ->whereClass('campus', $user->campus)
            ->whereClass('class_name', $class)
            ->where('session', $requestedSession)
            ->whereIn('period', [
                PeriodicName::FIRSTHALF,
                PeriodicName::SECONDHALF,
            ])
            ->whereNotIn('student_id', $students->pluck('id')->all())
            ->distinct()
            ->pluck('student_id');

        // Preschool results live in their own table.
        $preschoolStudentIds = PreSchoolResult::where('sch_id', $user->sch_id)
            ->whereClass('campus', $user->campus)
            ->whereClass('class_name', $class)
            ->where('session', $requestedSession)
            ->whereIn('period', [
                PeriodicName::FIRSTHALF,
                PeriodicName::SECONDHALF,
            ])
            ->whereNotIn('student_id', $students->pluck('id')->all())
            ->distinct()
            ->pluck('student_id');

        $resultStudentIds = $resultStudentIds
            ->merge($preschoolStudentIds)
            ->unique()
            ->values();

        if ($resultStudentIds->isEmpty()) {
            return $students;
        }

        return $students->concat(
            Student::where('sch_id', $user->sch_id)
                ->whereClass('campus', $user->campus)
                ->whereIn('id', $resultStudentIds)
                ->when(
                    $isCurrentSession,
                    fn ($query) => $query->where('status', StudentStatus::ACTIVE),
                )
                ->get()
        );
    }
}
