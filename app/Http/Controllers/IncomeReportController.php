<?php

namespace App\Http\Controllers;

use App\Http\Resources\IncomeReportResource;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IncomeReportController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function incomesearch(Request $request)
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Payment::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));

        $this->accountingContext->applyContext($query, $context);

        $search = $query->get();

        return [
            'status' => 'true',
            'message' => 'Income Report',
            'data' => IncomeReportResource::collection($search),
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
                'total' => (float) $search->sum('amount_paid'),
            ],
        ];
    }

    public function invoicesearch(Request $request)
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Invoice::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));

        $this->accountingContext->applyContext($query, $context);

        $searchs = $query->get();

        return [
            'status' => 'true',
            'message' => 'Invoice Report',
            'data' => InvoiceResource::collection($searchs),
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
                'total' => (float) $searchs->sum('amount'),
            ],
        ];
    }
}
