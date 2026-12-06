<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpensesRequest;
use App\Http\Resources\ExpensesResource;
use App\Models\Expenses;
use App\Models\GeneralExpenseAllocation;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ExpensesController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $exp = Expenses::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus))
            ->when($request->query('fund_allocation_id'), fn ($query, $allocationId) => $query->where('fund_allocation_id', $allocationId))
            ->when($context['term'], fn ($query) => $query->where('term', $context['term']))
            ->when($context['session'], fn ($query) => $query->where('session', $context['session']))
            ->when($context['period'], fn ($query) => $query->where('period', $context['period']))
            ->latest()
            ->get();

        return [
            'status' => 'true',
            'message' => 'Expenses List',
            'data' => ExpensesResource::collection($exp),
        ];
    }

    public function store(ExpensesRequest $request)
    {
        $request->validated($request->all());

        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true);
        $context = $this->accountingContext->resolveContext($request, $campus, required: true);
        $chartAccount = $this->accountingContext->resolveChartAccount($request->chart_account_id, $campus);

        $amount = (float) $request->amount;

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'The expense amount must be greater than zero.',
            ]);
        }

        $allocation = null;
        if ($request->filled('fund_allocation_id')) {
            $allocation = GeneralExpenseAllocation::where('sch_id', $user->sch_id)
                ->where('id', $request->fund_allocation_id)
                ->where('campus', $campus)
                ->first();

            if (! $allocation) {
                throw ValidationException::withMessages([
                    'fund_allocation_id' => 'The selected fund allocation does not belong to this campus.',
                ]);
            }

            foreach (['period', 'term', 'session'] as $contextKey) {
                if (! empty($allocation->{$contextKey})
                    && ! empty($context[$contextKey])
                    && $allocation->{$contextKey} !== $context[$contextKey]) {
                    throw ValidationException::withMessages([
                        'fund_allocation_id' => 'The selected fund allocation belongs to a different accounting context.',
                    ]);
                }
            }

            if ($allocation->balance() < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'The expense exceeds the remaining balance of this fund allocation.',
                ]);
            }
        }

        $expen = Expenses::create([
            'sch_id' => $user->sch_id,
            'campus' => $campus,
            'period' => $context['period'],
            'term' => $context['term'],
            'session' => $context['session'],
            'fund_allocation_id' => $allocation?->id,
            'chart_account_id' => $chartAccount?->id,
            'expense_category' => $request->expense_category,
            'bank_name' => $request->bank_name,
            'account_name' => $request->account_name,
            'payment_type' => $request->payment_type,
            'beneficiary' => $request->beneficiary,
            'transaction_id' => $request->transaction_id,
            'amount' => (string) $amount,
            'purpose' => $request->purpose,
            'created_by' => $user->id,
        ]);

        return [
            'status' => 'true',
            'message' => 'Added Successfully',
            'data' => new ExpensesResource($expen),
        ];
    }

    public function show(Expenses $expense)
    {
        $this->assertVisible($expense, Auth::user());

        return [
            'status' => 'true',
            'message' => 'Expense Detail',
            'data' => new ExpensesResource($expense),
        ];
    }

    public function update(Request $request, Expenses $expense)
    {
        $this->assertVisible($expense, Auth::user());

        $validated = $request->validate([
            'expense_category' => ['sometimes', 'string', 'max:255'],
            'bank_name' => ['sometimes', 'string', 'max:255'],
            'account_name' => ['sometimes', 'string', 'max:255'],
            'payment_type' => ['sometimes', 'string', 'max:255'],
            'beneficiary' => ['sometimes', 'string', 'max:255'],
            'transaction_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'amount' => ['sometimes', 'numeric', 'gt:0'],
            'purpose' => ['sometimes', 'string', 'max:255'],
            'chart_account_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        if (array_key_exists('chart_account_id', $validated)) {
            $chartAccount = $this->accountingContext->resolveChartAccount($validated['chart_account_id'], $expense->campus);
            $validated['chart_account_id'] = $chartAccount?->id;
        }

        if ($expense->fund_allocation_id) {
            $allocation = GeneralExpenseAllocation::find($expense->fund_allocation_id);
            $otherSpent = (float) Expenses::where('fund_allocation_id', $expense->fund_allocation_id)
                ->where('id', '!=', $expense->id)
                ->sum('amount');

            $newAmount = (float) ($validated['amount'] ?? $expense->amount);

            if ($allocation && ($otherSpent + $newAmount) > (float) $allocation->amount) {
                throw ValidationException::withMessages([
                    'amount' => 'The expense exceeds the remaining balance of this fund allocation.',
                ]);
            }
        }

        $expense->update($validated);

        return [
            'status' => 'true',
            'message' => 'Updated Successfully',
            'data' => new ExpensesResource($expense->fresh()),
        ];
    }

    public function destroy(Expenses $expense)
    {
        $this->assertVisible($expense, Auth::user());

        if ($expense->fund_allocation_id) {
            return response()->json([
                'status' => false,
                'message' => 'Allocated expenses cannot be deleted; they are part of the audit trail.',
                'data' => null,
            ], 409);
        }

        $expense->delete();

        return response(null, 204);
    }

    private function assertVisible(Expenses $expense, $user): void
    {
        abort_unless((string) $expense->sch_id === (string) $user->sch_id, 404, 'Expense not found.');

        $assigned = $this->accountingContext->assignedCampus($user);
        if ($assigned !== null && $expense->campus !== $assigned) {
            abort(403, 'You can only access expenses for your assigned campus.');
        }
    }
}
