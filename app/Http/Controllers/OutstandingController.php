<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OutstandingController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function outstanding(Request $request)
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $invoiceQuery = Invoice::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));
        $this->accountingContext->applyContext($invoiceQuery, $context);

        $paymentQuery = Payment::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));
        $this->accountingContext->applyContext($paymentQuery, $context);

        $invoiceAmount = (float) (clone $invoiceQuery)->sum('amount');
        $discount = (float) (clone $invoiceQuery)->sum('discount');
        $amountPaid = (float) $paymentQuery->sum('amount_paid');

        $total = ($invoiceAmount - $discount) - $amountPaid;

        return [
            'status' => 'true',
            'message' => 'Outstanding',
            'data' => $total,
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
                'expected_income' => $invoiceAmount - $discount,
                'received_income' => $amountPaid,
            ],
        ];
    }
}
