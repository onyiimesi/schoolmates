<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReceivedIncomeController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function received(Request $request)
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Payment::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));

        $this->accountingContext->applyContext($query, $context);

        return [
            'status' => 'true',
            'message' => 'Received Income',
            'data' => (float) $query->sum('amount_paid'),
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
            ],
        ];
    }
}
