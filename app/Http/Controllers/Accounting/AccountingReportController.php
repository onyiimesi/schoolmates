<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Expenses;
use App\Models\GeneralExpenseAllocation;
use App\Models\GeneralExpenseFund;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountingReportController extends Controller
{
    use HttpResponses;

    public function __construct(protected AccountingContextService $accountingContext) {}

    /**
     * Consolidated accounting dashboard. Respects the selected campus,
     * period, term and session.
     */
    public function dashboard(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $invoiceQuery = Invoice::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));
        $this->accountingContext->applyContext($invoiceQuery, $context);

        $paymentQuery = Payment::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));
        $this->accountingContext->applyContext($paymentQuery, $context);

        $expenseQuery = Expenses::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));
        $this->accountingContext->applyContext($expenseQuery, $context);

        $expectedIncome = (float) (clone $invoiceQuery)->sum('amount')
            - (float) (clone $invoiceQuery)->sum('discount');
        $discount = (float) (clone $invoiceQuery)->sum('discount_amount');
        $receivedIncome = (float) (clone $paymentQuery)->sum('amount_paid');
        $expenditure = (float) (clone $expenseQuery)->sum('amount');

        $generalExpenses = $campus !== null
            ? $this->campusGeneralExpenseTotals($campus, $context)
            : $this->centralGeneralExpenseTotals($context);

        return $this->success([
            'campus' => $campus,
            'context' => $context,
            'expected_income' => $expectedIncome,
            'received_income' => $receivedIncome,
            'outstanding' => $expectedIncome - $receivedIncome,
            'discount' => $discount,
            'expenditure' => $expenditure,
            'account_balance' => $receivedIncome - $expenditure,
            'general_expenses' => $generalExpenses,
        ], 'Accounting Dashboard');
    }

    /**
     * Per-campus summary for the general accountant. A campus accountant gets
     * only their own campus row.
     */
    public function campusSummary(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $selectedCampus = $this->accountingContext->resolveListCampus($request, $user);

        $campuses = $selectedCampus !== null
            ? [$selectedCampus]
            : $this->accountingContext->schoolCampuses($user)->pluck('name')->all();

        $rows = [];

        foreach ($campuses as $campus) {
            $context = $this->accountingContext->resolveContext($request, $campus);

            $invoiceQuery = Invoice::where('sch_id', $user->sch_id)->where('campus', $campus);
            $this->accountingContext->applyContext($invoiceQuery, $context);

            $paymentQuery = Payment::where('sch_id', $user->sch_id)->where('campus', $campus);
            $this->accountingContext->applyContext($paymentQuery, $context);

            $expenseQuery = Expenses::where('sch_id', $user->sch_id)->where('campus', $campus);
            $this->accountingContext->applyContext($expenseQuery, $context);

            $expectedIncome = (float) (clone $invoiceQuery)->sum('amount')
                - (float) (clone $invoiceQuery)->sum('discount');
            $receivedIncome = (float) (clone $paymentQuery)->sum('amount_paid');
            $expenditure = (float) (clone $expenseQuery)->sum('amount');

            $general = $this->campusGeneralExpenseTotals($campus, $context);

            $rows[] = [
                'campus' => $campus,
                'context' => $context,
                'expected_income' => $expectedIncome,
                'received_income' => $receivedIncome,
                'outstanding' => $expectedIncome - $receivedIncome,
                'expenditure' => $expenditure,
                'account_balance' => $receivedIncome - $expenditure,
                'general_expenses_allocated' => $general['total_allocated'],
                'general_expenses_spent' => $general['total_spent'],
                'general_expenses_remaining' => $general['remaining'],
            ];
        }

        return $this->success([
            'campuses' => $rows,
            'totals' => [
                'expected_income' => collect($rows)->sum('expected_income'),
                'received_income' => collect($rows)->sum('received_income'),
                'outstanding' => collect($rows)->sum('outstanding'),
                'expenditure' => collect($rows)->sum('expenditure'),
                'account_balance' => collect($rows)->sum('account_balance'),
            ],
        ], 'Campus Accounting Summary');
    }

    private function campusGeneralExpenseTotals(string $campus, array $context): array
    {
        $user = Auth::user();

        $allocations = GeneralExpenseAllocation::where('sch_id', $user->sch_id)
            ->where('campus', $campus);
        $this->accountingContext->applyContext($allocations, $context);
        $allocated = (float) $allocations->sum('amount');

        $expenses = Expenses::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->whereNotNull('fund_allocation_id');
        $this->accountingContext->applyContext($expenses, $context);
        $spent = (float) $expenses->sum('amount');

        return [
            'total_allocated' => $allocated,
            'total_spent' => $spent,
            'remaining' => $allocated - $spent,
        ];
    }

    private function centralGeneralExpenseTotals(array $context): array
    {
        $user = Auth::user();

        $funds = GeneralExpenseFund::where('sch_id', $user->sch_id);
        $this->accountingContext->applyContext($funds, $context);
        $received = (float) $funds->sum('amount');

        $allocations = GeneralExpenseAllocation::where('sch_id', $user->sch_id);
        $this->accountingContext->applyContext($allocations, $context);
        $allocated = (float) $allocations->sum('amount');

        return [
            'total_received' => $received,
            'total_allocated' => $allocated,
            'remaining' => $received - $allocated,
        ];
    }
}
