<?php

namespace App\Http\Controllers;

use App\Models\Expenses;
use App\Models\Payment;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountBalanceController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function account(Request $request): JsonResponse
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $paymentQuery = Payment::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));
        $this->accountingContext->applyContext($paymentQuery, $context);

        $expenseQuery = Expenses::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));
        $this->accountingContext->applyContext($expenseQuery, $context);

        $received = (float) $paymentQuery->sum('amount_paid');
        $expenses = (float) $expenseQuery->sum('amount');

        return response()->json([
            'status' => true,
            'message' => 'Account Balance',
            'data' => $received - $expenses,
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
                'received' => $received,
                'expenses' => $expenses,
            ],
        ]);
    }
}
