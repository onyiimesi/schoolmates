<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChartAccountRequest;
use App\Http\Resources\ChartAccountResource;
use App\Models\ChartAccount;
use App\Models\Expenses;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChartAccountController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    /**
     * General accountants see all chart of accounts. Campus accountants see
     * their own campus accounts plus the shared "General" accounts.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user, true);
        $acctType = $request->query('acct_type');

        $query = ChartAccount::where('sch_id', $user->sch_id)
            ->when($campus !== null, function ($query) use ($campus) {
                if ($campus === AccountingContextService::GENERAL_CAMPUS) {
                    $query->where('campus', AccountingContextService::GENERAL_CAMPUS);
                } else {
                    $query->whereIn('campus', [$campus, AccountingContextService::GENERAL_CAMPUS]);
                }
            })
            ->when($acctType, fn ($query) => $query->where('acct_type', $acctType))
            ->orderBy('campus')
            ->orderBy('name');

        $chart = ChartAccountResource::collection($query->get());

        return [
            'status' => 'true',
            'message' => 'Chart of Account List',
            'data' => $chart,
        ];
    }

    public function store(ChartAccountRequest $request)
    {
        $request->validated($request->all());

        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true, allowGeneral: true);

        $chartacct = ChartAccount::create([
            'sch_id' => $user->sch_id,
            'campus' => $campus,
            'name' => $request->name,
            'acct_type' => $request->acct_type,
        ]);

        return [
            'status' => 'true',
            'message' => 'Added Successfully',
            'data' => new ChartAccountResource($chartacct),
        ];
    }

    public function show(ChartAccount $chartaccount)
    {
        $user = Auth::user();
        $this->assertVisible($chartaccount, $user);

        return [
            'status' => 'true',
            'message' => 'Chart of Account Detail',
            'data' => new ChartAccountResource($chartaccount),
        ];
    }

    public function update(Request $request, ChartAccount $chartaccount)
    {
        $user = Auth::user();
        $this->assertVisible($chartaccount, $user);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'acct_type' => ['sometimes', 'string', 'max:255'],
            'campus' => ['sometimes', 'string', 'max:255'],
        ]);

        if ($chartaccount->campus === AccountingContextService::GENERAL_CAMPUS
            && ! $this->accountingContext->isGeneralAccountant($user)) {
            abort(403, 'Only a general accountant can manage a General account.');
        }

        if (array_key_exists('campus', $validated)) {
            // Only a general accountant may move an account between campuses.
            if (! $this->accountingContext->isGeneralAccountant($user)) {
                abort(403, 'You cannot move an account to another campus.');
            }

            if ($validated['campus'] !== AccountingContextService::GENERAL_CAMPUS) {
                $this->accountingContext->assertCampusBelongsToSchool($validated['campus'], $user);
            }
        }

        $chartaccount->update($validated);

        return [
            'status' => 'true',
            'message' => 'Updated Successfully',
            'data' => new ChartAccountResource($chartaccount->fresh()),
        ];
    }

    public function destroy(ChartAccount $chartaccount)
    {
        $user = Auth::user();
        $this->assertVisible($chartaccount, $user);

        if ($chartaccount->campus === AccountingContextService::GENERAL_CAMPUS
            && ! $this->accountingContext->isGeneralAccountant($user)) {
            abort(403, 'Only a general accountant can delete a General account.');
        }

        $chartaccount->delete();

        return response(null, 204);
    }

    /**
     * Income and expense transactions posted against this account.
     * A General account aggregates both campuses for the general accountant;
     * a campus accountant only sees their own campus transactions.
     */
    public function transactions(ChartAccount $chartaccount)
    {
        $user = Auth::user();
        $this->assertVisible($chartaccount, $user);

        $assigned = $this->accountingContext->assignedCampus($user);

        $invoiceQuery = Invoice::where('sch_id', $user->sch_id)
            ->where('chart_account_id', $chartaccount->id)
            ->when($assigned !== null, fn ($query) => $query->where('campus', $assigned))
            ->latest();

        $expenseQuery = Expenses::where('sch_id', $user->sch_id)
            ->where('chart_account_id', $chartaccount->id)
            ->when($assigned !== null, fn ($query) => $query->where('campus', $assigned))
            ->latest();

        $paymentQuery = Payment::where('sch_id', $user->sch_id)
            ->where('chart_account_id', $chartaccount->id)
            ->when($assigned !== null, fn ($query) => $query->where('campus', $assigned))
            ->latest();

        $invoices = $invoiceQuery->get();
        $expenses = $expenseQuery->get();
        $payments = $paymentQuery->get();

        return [
            'status' => 'true',
            'message' => 'Chart of Account Transactions',
            'data' => [
                'account' => new ChartAccountResource($chartaccount),
                'invoices' => $invoices,
                'expenses' => $expenses,
                'payments' => $payments,
                'totals' => [
                    'invoiced' => (float) $invoices->sum('amount'),
                    'expenses' => (float) $expenses->sum('amount'),
                    'payments' => (float) $payments->sum('amount'),
                ],
            ],
        ];
    }

    private function assertVisible(ChartAccount $chartAccount, $user): void
    {
        abort_unless((string) $chartAccount->sch_id === (string) $user->sch_id, 404, 'Chart of account not found.');

        $assigned = $this->accountingContext->assignedCampus($user);
        if ($assigned !== null
            && ! in_array($chartAccount->campus, [$assigned, AccountingContextService::GENERAL_CAMPUS], true)) {
            abort(403, 'You can only access chart of accounts for your assigned campus.');
        }
    }
}
