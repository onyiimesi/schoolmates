<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Expenses;
use App\Models\GeneralExpenseAllocation;
use App\Models\GeneralExpenseFund;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class GeneralExpenseController extends Controller
{
    use HttpResponses;

    public function __construct(protected AccountingContextService $accountingContext) {}

    /**
     * Central dashboard: amount received, amount disbursed and remaining
     * balance. Campus accountants receive their campus allocation summary.
     */
    public function summary(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        if ($campus !== null) {
            return $this->success($this->campusSummary($campus, $context), 'General Expenses Summary');
        }

        $this->accountingContext->assertCanManageGeneralExpenses($user);

        return $this->success($this->centralSummary($context), 'General Expenses Summary');
    }

    public function funds(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertCanManageGeneralExpenses($user);

        $context = $this->accountingContext->resolveContext($request, null);

        $query = GeneralExpenseFund::where('sch_id', $user->sch_id);
        $this->accountingContext->applyContext($query, $context);

        $funds = $query->latest()->get();

        return $this->success([
            'total_received' => (float) $funds->sum('amount'),
            'funds' => $funds,
            'context' => $context,
        ], 'General Expense Funds');
    }

    /**
     * Record funds received centrally for general expenses.
     */
    public function storeFund(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertCanManageGeneralExpenses($user);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'period' => ['sometimes', 'nullable', 'string', 'max:255'],
            'term' => ['sometimes', 'nullable', 'string', 'max:255'],
            'session' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'account_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'received_date' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $context = $this->accountingContext->resolveContext($request, null, required: true);

        $fund = GeneralExpenseFund::create([
            'sch_id' => $user->sch_id,
            'period' => $context['period'],
            'term' => $context['term'],
            'session' => $context['session'],
            'bank_name' => $validated['bank_name'] ?? null,
            'account_name' => $validated['account_name'] ?? null,
            'reference' => $validated['reference'] ?? null,
            'description' => $validated['description'] ?? null,
            'amount' => $validated['amount'],
            'received_date' => $validated['received_date'] ?? now()->toDateString(),
            'created_by' => $user->id,
        ]);

        return $this->success($fund, 'General expense funds recorded', 201);
    }

    public function allocations(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = GeneralExpenseAllocation::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus))
            ->with('fund');

        $this->accountingContext->applyContext($query, $context);

        $allocations = $query->latest()->get()->map(fn (GeneralExpenseAllocation $allocation) => $this->presentAllocation($allocation));

        return $this->success([
            'allocations' => $allocations,
            'context' => $context,
            'campus' => $campus,
        ], 'Campus Fund Allocations');
    }

    /**
     * Disburse central general-expense funds to a campus.
     */
    public function storeAllocation(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertCanManageGeneralExpenses($user);

        $validated = $request->validate([
            'campus' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'general_expense_fund_id' => ['sometimes', 'nullable', 'integer'],
            'period' => ['sometimes', 'nullable', 'string', 'max:255'],
            'term' => ['sometimes', 'nullable', 'string', 'max:255'],
            'session' => ['sometimes', 'nullable', 'string', 'max:255'],
            'memo' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $campus = $this->accountingContext->resolveCampus($request, required: true);
        $this->accountingContext->assertCampusBelongsToSchool($campus, $user);

        $context = $this->accountingContext->resolveContext($request, $campus, required: true);
        $amount = (float) $validated['amount'];

        $centralRemaining = $this->centralRemaining($context);
        if ($amount > $centralRemaining) {
            throw ValidationException::withMessages([
                'amount' => "The allocation exceeds the remaining central balance of {$centralRemaining}.",
            ]);
        }

        $fund = null;
        if (! empty($validated['general_expense_fund_id'])) {
            $fund = GeneralExpenseFund::where('sch_id', $user->sch_id)
                ->where('id', $validated['general_expense_fund_id'])
                ->first();

            if (! $fund) {
                throw ValidationException::withMessages([
                    'general_expense_fund_id' => 'The selected general expense fund does not exist.',
                ]);
            }

            $fundAllocated = (float) GeneralExpenseAllocation::where('general_expense_fund_id', $fund->id)->sum('amount');
            if ($amount > ((float) $fund->amount - $fundAllocated)) {
                throw ValidationException::withMessages([
                    'amount' => 'The allocation exceeds the remaining balance of the selected fund.',
                ]);
            }
        }

        $allocation = GeneralExpenseAllocation::create([
            'sch_id' => $user->sch_id,
            'general_expense_fund_id' => $fund?->id,
            'campus' => $campus,
            'period' => $context['period'],
            'term' => $context['term'],
            'session' => $context['session'],
            'amount' => $amount,
            'memo' => $validated['memo'] ?? null,
            'allocated_by' => $user->id,
            'allocated_at' => now()->toDateTimeString(),
        ]);

        return $this->success($this->presentAllocation($allocation->fresh('fund')), 'Funds allocated to campus successfully', 201);
    }

    /**
     * Detailed expenses recorded against campus allocations.
     */
    public function campusExpenses(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Expenses::where('sch_id', $user->sch_id)
            ->whereNotNull('fund_allocation_id')
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));

        $this->accountingContext->applyContext($query, $context);

        $expenses = $query->with('fundAllocation')->latest()->get();

        return $this->success([
            'campus' => $campus,
            'context' => $context,
            'total_spent' => (float) $expenses->sum('amount'),
            'expenses' => $expenses,
        ], 'Campus Expenses');
    }

    /**
     * Consolidated general-expenses report. General accountants see every
     * campus; campus accountants see only their campus.
     */
    public function report(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        if ($campus !== null) {
            $summary = $this->campusSummary($campus, $context);

            $expenses = Expenses::where('sch_id', $user->sch_id)
                ->where('campus', $campus)
                ->whereNotNull('fund_allocation_id');
            $this->accountingContext->applyContext($expenses, $context);

            $summary['expenses'] = $expenses->with('fundAllocation')->latest()->get();

            return $this->success($summary, 'General Expenses Report');
        }

        $this->accountingContext->assertCanManageGeneralExpenses($user);

        $summary = $this->centralSummary($context);

        $expenses = Expenses::where('sch_id', $user->sch_id)
            ->whereNotNull('fund_allocation_id');
        $this->accountingContext->applyContext($expenses, $context);

        $summary['expenses'] = $expenses->with('fundAllocation')->latest()->get();

        return $this->success($summary, 'General Expenses Report');
    }

    private function centralSummary(array $context): array
    {
        $user = Auth::user();

        $funds = GeneralExpenseFund::where('sch_id', $user->sch_id);
        $this->accountingContext->applyContext($funds, $context);
        $totalReceived = (float) $funds->sum('amount');

        $allocations = GeneralExpenseAllocation::where('sch_id', $user->sch_id);
        $this->accountingContext->applyContext($allocations, $context);
        $totalAllocated = (float) $allocations->sum('amount');

        $campuses = [];
        foreach ($this->accountingContext->schoolCampuses($user) as $campusModel) {
            $campuses[] = $this->campusSummary($campusModel->name, $context);
        }

        return [
            'scope' => 'central',
            'total_received' => $totalReceived,
            'total_allocated' => $totalAllocated,
            'total_spent' => (float) collect($campuses)->sum('total_spent'),
            'remaining' => $totalReceived - $totalAllocated,
            'campuses' => $campuses,
            'context' => $context,
        ];
    }

    private function campusSummary(string $campus, array $context): array
    {
        $user = Auth::user();

        $allocations = GeneralExpenseAllocation::where('sch_id', $user->sch_id)
            ->where('campus', $campus);
        $this->accountingContext->applyContext($allocations, $context);
        $totalAllocated = (float) $allocations->sum('amount');

        $expenses = Expenses::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->whereNotNull('fund_allocation_id');
        $this->accountingContext->applyContext($expenses, $context);
        $totalSpent = (float) $expenses->sum('amount');

        return [
            'scope' => 'campus',
            'campus' => $campus,
            'total_allocated' => $totalAllocated,
            'total_spent' => $totalSpent,
            'remaining' => $totalAllocated - $totalSpent,
            'allocation_count' => (clone $allocations)->count(),
            'context' => $context,
        ];
    }

    private function centralRemaining(array $context): float
    {
        $user = Auth::user();

        $funds = GeneralExpenseFund::where('sch_id', $user->sch_id);
        $this->accountingContext->applyContext($funds, $context);

        $allocations = GeneralExpenseAllocation::where('sch_id', $user->sch_id);
        $this->accountingContext->applyContext($allocations, $context);

        return (float) $funds->sum('amount') - (float) $allocations->sum('amount');
    }

    private function presentAllocation(GeneralExpenseAllocation $allocation): array
    {
        return [
            'id' => (string) $allocation->id,
            'sch_id' => (string) $allocation->sch_id,
            'general_expense_fund_id' => $allocation->general_expense_fund_id !== null ? (string) $allocation->general_expense_fund_id : null,
            'campus' => (string) $allocation->campus,
            'period' => (string) $allocation->period,
            'term' => (string) $allocation->term,
            'session' => (string) $allocation->session,
            'amount' => (float) $allocation->amount,
            'spent' => $allocation->spent(),
            'balance' => $allocation->balance(),
            'memo' => (string) $allocation->memo,
            'allocated_by' => $allocation->allocated_by !== null ? (string) $allocation->allocated_by : null,
            'allocated_at' => (string) $allocation->allocated_at,
            'fund' => $allocation->relationLoaded('fund') ? $allocation->fund : null,
        ];
    }
}
