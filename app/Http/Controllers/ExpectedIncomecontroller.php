<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ExpectedIncomecontroller extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function expected(Request $request)
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Invoice::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));

        $this->accountingContext->applyContext($query, $context);

        $amount = (float) (clone $query)->sum('amount');
        $discount = (float) (clone $query)->sum('discount');
        $total = $amount - $discount;

        return [
            'status' => 'true',
            'message' => 'Expected Income',
            'data' => $total,
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
                'invoice_amount' => $amount,
                'discount' => $discount,
            ],
        ];
    }
}
