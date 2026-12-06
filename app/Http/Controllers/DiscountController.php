<?php

namespace App\Http\Controllers;

use App\Models\Discounts;
use App\Models\Invoice;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DiscountController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    public function discount(Request $request)
    {
        $user = Auth::user();
        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Invoice::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus));

        $this->accountingContext->applyContext($query, $context);

        $discountAmount = (float) $query->sum('discount_amount');

        return [
            'status' => 'true',
            'message' => 'Discount',
            'data' => $discountAmount,
            'meta' => [
                'campus' => $campus,
                'period' => $context['period'],
                'term' => $context['term'],
                'session' => $context['session'],
            ],
        ];
    }

    public function setupDiscount(Request $request)
    {
        $request->validate([
            'value' => ['required'],
        ]);

        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true, allowGeneral: true);

        $dis = Discounts::create([
            'sch_id' => $user->sch_id,
            'campus' => $campus,
            'value' => $request->value,
        ]);

        return [
            'status' => 'true',
            'message' => 'Created Successfully',
            'data' => $dis,
        ];
    }
}
