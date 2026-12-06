<?php

namespace App\Services\Accounting;

use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\ChartAccount;
use App\Models\Student;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Resolves the accounting context (campus, period, term, session) for the
 * currently authenticated staff member.
 *
 * The accounting system is shared by two kinds of users:
 *  - General accountants: no campus assigned. They must select a campus
 *    before selecting a period/term/session. They can read across campuses.
 *  - Campus accountants: a campus is assigned on the staff record. Every
 *    accounting request is forced into that campus.
 */
class AccountingContextService
{
    public const GENERAL_CAMPUS = 'General';

    public const ACCOUNT_DESIGNATION_ID = 2;

    public const SUPER_ADMIN_DESIGNATION_ID = 6;

    public const ADMIN_DESIGNATION_ID = 1;

    public const ACCOUNTING_DESIGNATION_IDS = [
        self::ADMIN_DESIGNATION_ID,
        self::ACCOUNT_DESIGNATION_ID,
        self::SUPER_ADMIN_DESIGNATION_ID,
    ];

    public function user()
    {
        return Auth::user();
    }

    public function designationId($user = null): int
    {
        $user ??= $this->user();

        return (int) ($user->designation_id ?? 0);
    }

    public function isAccountingUser($user = null): bool
    {
        return in_array($this->designationId($user), self::ACCOUNTING_DESIGNATION_IDS, true);
    }

    public function assignedCampus($user = null): ?string
    {
        $user ??= $this->user();
        $campus = trim((string) ($user->campus ?? ''));

        if ($campus === '') {
            return null;
        }

        // Non-accounting roles keep the legacy campus value (e.g. a teacher
        // whose campus column contains the school name). The fallback below is
        // only used to identify general accounting users.
        if (! $this->isAccountingUser($user)) {
            return $campus;
        }

        // Superadmins are always general accounting users.
        if ($this->designationId($user) === self::SUPER_ADMIN_DESIGNATION_ID) {
            return null;
        }

        // Some legacy general users store the school name (or another
        // non-campus label) in the campus column. Only a real campus of the
        // school counts as an assigned campus.
        $isRealCampus = Campus::where('sch_id', $user->sch_id)
            ->where('name', $campus)
            ->exists();

        return $isRealCampus ? $campus : null;
    }

    public function isGeneralAccountant($user = null): bool
    {
        $user ??= $this->user();

        return $this->assignedCampus($user) === null
            && $this->isAccountingUser($user);
    }

    public function isCampusAccountant($user = null): bool
    {
        $user ??= $this->user();

        return $this->assignedCampus($user) !== null
            && $this->designationId($user) === self::ACCOUNT_DESIGNATION_ID;
    }

    public function requiresCampusSelection($user = null): bool
    {
        return $this->isGeneralAccountant($user);
    }

    /**
     * Campuses that belong to the current school.
     *
     * @return Collection<int, Campus>
     */
    public function schoolCampuses($user = null)
    {
        $user ??= $this->user();

        return Campus::where('sch_id', $user->sch_id)
            ->orderBy('name')
            ->get();
    }

    /**
     * Campuses the current user is allowed to work with.
     *
     * @return array<int, string>
     */
    public function visibleCampuses($user = null): array
    {
        $user ??= $this->user();
        $assigned = $this->assignedCampus($user);

        if ($assigned !== null) {
            return [$assigned];
        }

        return $this->schoolCampuses($user)->pluck('name')->all();
    }

    public function requestedCampus(Request $request): ?string
    {
        $campus = $request->input('campus')
            ?? $request->query('campus')
            ?? $request->header('X-Accounting-Campus');

        if (! is_string($campus)) {
            return null;
        }

        $campus = trim($campus);

        return $campus === '' ? null : $campus;
    }

    /**
     * Resolve the campus that the request should operate on.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function resolveCampus(Request $request, bool $required = false, bool $allowGeneral = false): ?string
    {
        $user = $this->user();
        $assigned = $this->assignedCampus($user);
        $requested = $this->requestedCampus($request);

        if ($assigned !== null) {
            $isGeneralRequest = $allowGeneral && $requested === self::GENERAL_CAMPUS;

            if ($requested !== null && $requested !== $assigned && ! $isGeneralRequest) {
                throw new AuthorizationException('You can only access accounting records for your assigned campus.');
            }

            return $assigned;
        }

        if ($allowGeneral && $requested === self::GENERAL_CAMPUS) {
            return self::GENERAL_CAMPUS;
        }

        if ($requested !== null) {
            $this->assertCampusBelongsToSchool($requested, $user);

            return $requested;
        }

        if ($required) {
            throw ValidationException::withMessages([
                'campus' => 'Select a campus before selecting an academic period, term or session.',
            ]);
        }

        return null;
    }

    /**
     * Resolve a campus for read/listing endpoints. Unlike resolveCampus() this
     * never fails when a general accountant has not selected a campus yet.
     */
    public function resolveListCampus(Request $request, $user = null, bool $allowGeneral = false): ?string
    {
        $user ??= $this->user();
        $assigned = $this->assignedCampus($user);

        if ($assigned !== null) {
            return $assigned;
        }

        $requested = $this->requestedCampus($request);

        if ($requested !== null) {
            if ($requested === self::GENERAL_CAMPUS) {
                if (! $allowGeneral) {
                    throw ValidationException::withMessages([
                        'campus' => 'The General campus is only valid for shared chart-of-accounts and fee records.',
                    ]);
                }
            } else {
                $this->assertCampusBelongsToSchool($requested, $user);
            }
        }

        return $requested;
    }

    public function assertCampusBelongsToSchool(string $campus, $user = null): void
    {
        $user ??= $this->user();

        $exists = Campus::where('sch_id', $user->sch_id)
            ->where('name', $campus)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'campus' => 'The selected campus does not belong to your school.',
            ]);
        }
    }

    /**
     * Ensure a campus-specific write is allowed for the current user.
     *
     * @throws AuthorizationException
     */
    public function assertCampusAccessible(string $campus, $user = null): void
    {
        $user ??= $this->user();
        $assigned = $this->assignedCampus($user);

        if ($assigned !== null && $assigned !== $campus) {
            throw new AuthorizationException('You can only access accounting records for your assigned campus.');
        }
    }

    /**
     * Bank accounts are shared across both campuses and are managed centrally.
     *
     * @throws AuthorizationException
     */
    public function assertCanManageBankAccounts($user = null): void
    {
        if (! $this->isGeneralAccountant($user)) {
            throw new AuthorizationException('Only a general accountant can manage bank accounts.');
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function assertCanManageGeneralExpenses($user = null): void
    {
        if (! $this->isGeneralAccountant($user)) {
            throw new AuthorizationException('Only a general accountant can manage general expenses and fund allocations.');
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function assertAccountingRole($user = null): void
    {
        if (! $this->isAccountingUser($user)) {
            throw new AuthorizationException('You do not have accounting access.');
        }
    }

    /**
     * Resolve the academic context for the request.
     *
     * Explicit request values win. Missing values fall back to the campus'
     * current academic period. For a general accountant with no campus the
     * request values are used as-is so the caller can aggregate campuses.
     *
     * @return array{period: ?string, term: ?string, session: ?string, campus: ?string, academic_period_id: ?int}
     */
    public function resolveContext(Request $request, ?string $campus = null, bool $required = false): array
    {
        $period = $request->input('period') ?? $request->route('period');
        $term = $request->input('term') ?? $request->route('term');
        $session = $request->input('session')
            ?? $request->input('academic_session')
            ?? $request->route('session');

        $current = null;
        if ($campus !== null && $campus !== self::GENERAL_CAMPUS) {
            $current = $this->currentPeriod($campus);
        }

        $period = $this->cleanString($period) ?? $current?->period;
        $term = $this->cleanString($term) ?? $current?->term;
        $session = $this->cleanString($session) ?? $current?->session;

        if ($required && ($term === null || $session === null)) {
            throw ValidationException::withMessages([
                'term' => 'A term and session must be selected (or a current academic period must be set for the campus).',
            ]);
        }

        return [
            'period' => $period,
            'term' => $term,
            'session' => $session,
            'campus' => $campus,
            'academic_period_id' => $current?->id,
        ];
    }

    public function currentPeriod(string $campus): ?AcademicPeriod
    {
        $user = $this->user();

        $period = AcademicPeriod::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->where('is_current_period', true)
            ->first();

        if ($period) {
            return $period;
        }

        return AcademicPeriod::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Apply the resolved context to a query. Null context values are ignored
     * so that a general accountant can intentionally view all records.
     */
    public function applyContext($query, array $context, array $columns = ['period', 'term', 'session'])
    {
        foreach ($columns as $column) {
            if (! empty($context[$column])) {
                $query->where($column, $context[$column]);
            }
        }

        return $query;
    }

    public function applyCampus($query, ?string $campus, string $column = 'campus', bool $includeGeneral = false)
    {
        if ($campus === null) {
            return $query;
        }

        if ($includeGeneral) {
            return $query->whereIn($column, [$campus, self::GENERAL_CAMPUS]);
        }

        return $query->where($column, $campus);
    }

    /**
     * Ensure a student belongs to the selected campus.
     *
     * @throws AuthorizationException
     */
    public function assertStudentBelongsToCampus($studentId, string $campus): void
    {
        $user = $this->user();

        $exists = Student::where('sch_id', $user->sch_id)
            ->where('id', $studentId)
            ->where('campus', $campus)
            ->exists();

        if (! $exists) {
            throw new AuthorizationException('The selected student does not belong to the selected campus.');
        }
    }

    /**
     * Resolve an optional chart-of-accounts link for an invoice/expense/payment.
     * Campus users may use their own campus accounts or General accounts.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function resolveChartAccount($chartAccountId, ?string $campus = null): ?ChartAccount
    {
        if ($chartAccountId === null || $chartAccountId === '') {
            return null;
        }

        $user = $this->user();

        $account = ChartAccount::where('sch_id', $user->sch_id)
            ->where('id', $chartAccountId)
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'chart_account_id' => 'The selected chart of account does not exist.',
            ]);
        }

        $assigned = $this->assignedCampus($user);

        if ($assigned !== null
            && ! in_array($account->campus, [$assigned, self::GENERAL_CAMPUS], true)) {
            throw new AuthorizationException('You can only use chart of accounts for your assigned campus.');
        }

        if ($campus !== null
            && $campus !== self::GENERAL_CAMPUS
            && $account->campus !== self::GENERAL_CAMPUS
            && $account->campus !== $campus) {
            throw ValidationException::withMessages([
                'chart_account_id' => 'The selected chart of account does not belong to the selected campus.',
            ]);
        }

        return $account;
    }

    /**
     * Permissions exposed to the frontend so it can render the correct
     * accounting dashboard without making assumptions.
     */
    public function permissions($user = null): array
    {
        $user ??= $this->user();
        $general = $this->isGeneralAccountant($user);

        return [
            'switch_campus' => $general,
            'view_bank_accounts' => true,
            'create_bank_accounts' => $general,
            'update_bank_accounts' => $general,
            'delete_bank_accounts' => $general,
            'create_chart_of_accounts' => $general,
            'view_all_chart_of_accounts' => $general,
            'create_general_expenses' => $general,
            'disburse_funds' => $general,
            'record_campus_expenses' => true,
            'view_all_expense_reports' => $general,
            'view_all_students' => $general,
            'create_fees_for_all_campuses' => $general,
            'manage_all_fees' => $general,
            'view_all_invoices' => $general,
            'raise_invoices_for_all_campuses' => $general,
            'requires_campus_selection' => $general,
        ];
    }

    public function contextPayload(?string $campus = null): array
    {
        $user = $this->user();
        $selected = $campus ?? $this->assignedCampus($user);
        $current = $selected ? $this->currentPeriod($selected) : null;

        return [
            'role' => $this->isGeneralAccountant($user) ? 'general_accountant' : ($this->isCampusAccountant($user) ? 'campus_accountant' : 'accounting_user'),
            'designation_id' => (string) $this->designationId($user),
            'assigned_campus' => $this->assignedCampus($user),
            'campus' => $selected,
            'requires_campus_selection' => $this->requiresCampusSelection($user),
            'campuses' => $this->schoolCampuses($user)->map(fn (Campus $campus) => [
                'id' => (string) $campus->id,
                'name' => (string) $campus->name,
                'slug' => (string) $campus->slug,
                'is_general' => false,
            ])->values()->all(),
            'campus_options' => $this->schoolCampuses($user)->map(fn (Campus $campus) => [
                'id' => (string) $campus->id,
                'name' => (string) $campus->name,
                'slug' => (string) $campus->slug,
                'is_general' => false,
            ])->push([
                'id' => 'general',
                'name' => self::GENERAL_CAMPUS,
                'slug' => 'general',
                'is_general' => true,
            ])->values()->all(),
            'current_period' => $current instanceof AcademicPeriod ? [
                'id' => $current->id,
                'period' => $current->period,
                'term' => $current->term,
                'session' => $current->session,
                'is_current_period' => (bool) $current->is_current_period,
            ] : null,
            'permissions' => $this->permissions($user),
        ];
    }

    private function cleanString($value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
