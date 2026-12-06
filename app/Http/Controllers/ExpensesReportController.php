<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExpensesReportResource;
use App\Models\Expenses;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ExpensesReportController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function expensesearch(Request $request)
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Expenses::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus))
            ->when($request->query('fund_allocation_id'), fn ($query, $allocationId) => $query->where('fund_allocation_id', $allocationId));

        $this->accountingContext->applyContext($query, $context);

        $search = $query->latest()->get();

        return [
            'status' => 'true',
            'message' => 'Expenses Report',
            'data' => ExpensesReportResource::collection($search),
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
                'total' => (float) $search->sum('amount'),
            ],
        ];
    }
}
