<?php

namespace App\Http\Controllers;

use App\Http\Requests\FeeRequest;
use App\Http\Resources\FeeResource;
use App\Models\Fee;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FeeController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    /**
     * General accountants see every fee. Campus accountants see their campus
     * fees plus fees shared as "General".
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user, true);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Fee::where('sch_id', $user->sch_id)
            ->when($campus !== null, function ($query) use ($campus) {
                if ($campus === AccountingContextService::GENERAL_CAMPUS) {
                    $query->where('campus', AccountingContextService::GENERAL_CAMPUS);
                } else {
                    $query->whereIn('campus', [$campus, AccountingContextService::GENERAL_CAMPUS]);
                }
            })
            ->when($context['term'], fn ($query) => $query->where('term', $context['term']))
            ->when($context['session'], fn ($query) => $query->where('session', $context['session']))
            ->when($context['period'], fn ($query) => $query->where('period', $context['period']))
            ->orderBy('campus')
            ->orderBy('feetype');

        $fee = FeeResource::collection($query->get());

        return [
            'status' => 'true',
            'message' => 'Fee List',
            'data' => $fee,
        ];
    }

    public function store(FeeRequest $request)
    {
        $request->validated($request->all());

        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true, allowGeneral: true);
        $context = $this->accountingContext->resolveContext($request, $campus, required: true);

        $fees = Fee::create([
            'sch_id' => $user->sch_id,
            'campus' => $campus,
            'feetype' => $request->feetype,
            'amount' => $request->amount,
            'term' => $context['term'],
            'session' => $context['session'],
            'period' => $context['period'],
            'fee_status' => $request->fee_status ?? 'active',
            'category' => $request->category,
            'created_by' => $user->id,
        ]);

        return [
            'status' => 'true',
            'message' => 'Fee Added Successfully',
            'data' => new FeeResource($fees),
        ];
    }

    public function show(Fee $fee)
    {
        $user = Auth::user();
        $this->assertVisible($fee, $user);

        return [
            'status' => 'true',
            'message' => 'Fee Detail',
            'data' => new FeeResource($fee),
        ];
    }

    public function update(Request $request, Fee $fee)
    {
        $user = Auth::user();
        $this->assertVisible($fee, $user);

        $validated = $request->only([
            'feetype',
            'amount',
            'term',
            'session',
            'period',
            'fee_status',
            'category',
        ]);

        if ($request->filled('campus')) {
            if (! $this->accountingContext->isGeneralAccountant($user)) {
                abort(403, 'You cannot move a fee to another campus.');
            }

            if ($request->campus !== AccountingContextService::GENERAL_CAMPUS) {
                $this->accountingContext->assertCampusBelongsToSchool($request->campus, $user);
            }

            $validated['campus'] = $request->campus;
        }

        if ($fee->campus === AccountingContextService::GENERAL_CAMPUS
            && ! $this->accountingContext->isGeneralAccountant($user)) {
            abort(403, 'Only a general accountant can manage a General fee.');
        }

        $fee->update($validated);

        return [
            'status' => 'true',
            'message' => 'Updated Successfully',
            'data' => new FeeResource($fee->fresh()),
        ];
    }

    public function destroy(Fee $fee)
    {
        $user = Auth::user();
        $this->assertVisible($fee, $user);

        if ($fee->campus === AccountingContextService::GENERAL_CAMPUS
            && ! $this->accountingContext->isGeneralAccountant($user)) {
            abort(403, 'Only a general accountant can delete a General fee.');
        }

        $fee->delete();

        return response(null, 204);
    }

    private function assertVisible(Fee $fee, $user): void
    {
        abort_unless((string) $fee->sch_id === (string) $user->sch_id, 404, 'Fee not found.');

        $assigned = $this->accountingContext->assignedCampus($user);
        if ($assigned !== null
            && ! in_array($fee->campus, [$assigned, AccountingContextService::GENERAL_CAMPUS], true)) {
            abort(403, 'You can only access fees for your assigned campus.');
        }
    }
}
