<?php

namespace App\Http\Controllers;

use App\Http\Requests\BankRequest;
use App\Http\Resources\BankResource;
use App\Models\Bank;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BankController extends Controller
{
    public function __construct(protected AccountingContextService $accountingContext) {}

    /**
     * Bank accounts are shared by both campuses, so every accounting user can
     * view all of them. Only a general accountant may manage them.
     */
    public function index()
    {
        $user = Auth::user();

        $banks = BankResource::collection(
            Bank::where('sch_id', $user->sch_id)
                ->orderBy('bank_name')
                ->get()
        );

        return [
            'status' => 'true',
            'message' => 'Bank List',
            'data' => $banks,
        ];
    }

    public function store(BankRequest $request)
    {
        $request->validated($request->all());

        $user = Auth::user();
        $this->accountingContext->assertCanManageBankAccounts($user);

        Bank::create([
            'sch_id' => $user->sch_id,
            'campus' => AccountingContextService::GENERAL_CAMPUS,
            'bank_name' => $request->bank_name,
            'account_name' => $request->account_name,
            'opening_balance' => $request->opening_balance,
            'account_number' => $request->account_number,
            'account_purpose' => $request->account_purpose,
        ]);

        return [
            'status' => 'true',
            'message' => 'Bank Added Successfully',
        ];
    }

    public function show(Bank $bank)
    {
        $user = Auth::user();
        $this->assertSameSchool($bank, $user);

        $bank_det = new BankResource($bank);

        return [
            'status' => 'true',
            'message' => 'Bank Detail',
            'data' => $bank_det,
        ];
    }

    public function update(Request $request, Bank $bank)
    {
        $user = Auth::user();
        $this->accountingContext->assertCanManageBankAccounts($user);
        $this->assertSameSchool($bank, $user);

        $bank->update($request->only([
            'bank_name',
            'account_name',
            'opening_balance',
            'account_number',
            'account_purpose',
        ]));

        $banks = new BankResource($bank);

        return [
            'status' => 'true',
            'message' => 'Updated Successfully',
            'data' => $banks,
        ];
    }

    public function destroy(Bank $bank)
    {
        $user = Auth::user();
        $this->accountingContext->assertCanManageBankAccounts($user);
        $this->assertSameSchool($bank, $user);

        $bank->delete();

        return response(null, 204);
    }

    private function assertSameSchool(Bank $bank, $user): void
    {
        abort_unless((string) $bank->sch_id === (string) $user->sch_id, 404, 'Bank record not found.');
    }
}
