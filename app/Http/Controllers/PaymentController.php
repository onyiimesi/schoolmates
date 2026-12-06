<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    use HttpResponses;

    public function __construct(protected AccountingContextService $accountingContext) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $pay = Payment::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus))
            ->when($context['term'], fn ($query) => $query->where('term', $context['term']))
            ->when($context['session'], fn ($query) => $query->where('session', $context['session']))
            ->when($context['period'], fn ($query) => $query->where('period', $context['period']))
            ->with('invoice')
            ->get();

        $group = $pay->groupBy(['student_id']);
        $data = $group->map(function ($students, $studentId) {
            $name = $students->first();

            return [
                'sch_id' => $name->sch_id,
                'campus' => $name->campus,
                'period' => $name->period,
                'term' => $name->term,
                'session' => $name->session,
                'student_id' => $studentId,
                'class_name' => $name->invoice?->class,
                'student_fullname' => $name->student_fullname,
                'payment' => $students->map(fn ($payment) => [
                    'id' => $payment->id,
                    'invoice_id' => $payment->invoice_id,
                    'bank_id' => $payment->bank_id,
                    'bank_name' => $payment->bank_name,
                    'account_name' => $payment->account_name,
                    'payment_method' => $payment->payment_method,
                    'amount_paid' => $payment->amount_paid,
                    'total_amount' => $payment->total_amount,
                    'amount_due' => $payment->amount_due,
                    'type' => $payment->type,
                    'status' => $payment->status,
                    'paid_at' => Date::parse($payment->created_at)->format('j M Y'),
                ])->toArray(),
            ];
        })->values()->toArray();

        if ($data) {
            return response()->json([
                'status' => 'true',
                'message' => 'Payment List',
                'data' => $data,
            ], 200);
        }

        return $this->success([], 'Payment List', 200);
    }

    public function store(PaymentRequest $request)
    {
        $request->validated($request->all());

        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true);
        $context = $this->accountingContext->resolveContext($request, $campus, required: true);

        $invoice = Invoice::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->where('id', $request->invoice_id)
            ->first();

        if (! $invoice) {
            throw ValidationException::withMessages([
                'invoice_id' => 'The selected invoice does not belong to the selected campus.',
            ]);
        }

        $chartAccount = $this->accountingContext->resolveChartAccount($request->chart_account_id, $campus);

        $amountPaid = (float) $request->amount_paid;
        $totalAmount = (float) $request->total_amount;

        $pays = Payment::where('invoice_id', $request->invoice_id)->get();

        $amount = 0;
        $due = 0;
        $status = 'debtor';

        if (! $pays->isEmpty()) {
            foreach ($pays as $pay) {
                if ($pay->type == 'part-payment') {
                    $amount = $pay->amount_due;
                    $due = $amount - $amountPaid;
                    $status = 'debtor';
                }
                if ($request->type == 'complete-payment') {
                    $amount = $pay->amount_due;
                    $due = $amount - $amountPaid;
                    $status = 'creditor';
                }
            }
        } else {
            $amount = (float) $request->amount_paid;
            $due = $totalAmount - $amount;
            $status = $due == 0 ? 'creditor' : 'debtor';
        }

        Payment::create([
            'sch_id' => $user->sch_id,
            'campus' => $campus,
            'student_id' => $request->student_id,
            'invoice_id' => $request->invoice_id,
            'period' => $context['period'],
            'term' => $context['term'],
            'session' => $context['session'],
            'bank_id' => $request->bank_id,
            'bank_name' => $request->bank_name,
            'account_name' => $request->account_name,
            'student_fullname' => $request->student_fullname,
            'payment_method' => $request->payment_method,
            'amount_paid' => $request->amount_paid,
            'total_amount' => $request->total_amount,
            'amount_due' => $due,
            'type' => $request->type,
            'status' => $status,
            'created_by' => $user->id,
            'chart_account_id' => $chartAccount?->id,
        ]);

        return $this->success(null, 'Payment Added Successfully', 200);
    }

    public function show(Payment $payment)
    {
        $this->assertVisible($payment, Auth::user());

        return $this->success(new PaymentResource($payment), '', 200);
    }

    public function update(Request $request, Payment $payment)
    {
        $this->assertVisible($payment, Auth::user());

        $payment->update($request->only([
            'bank_id',
            'bank_name',
            'account_name',
            'payment_method',
            'amount_paid',
            'total_amount',
            'amount_due',
            'type',
            'status',
        ]));

        return $this->success(new PaymentResource($payment->fresh()), 'Updated Successfully', 200);
    }

    public function destroy(Payment $payment)
    {
        $this->assertVisible($payment, Auth::user());
        $payment->delete();

        return response(null, 204);
    }

    private function assertVisible(Payment $payment, $user): void
    {
        abort_unless((string) $payment->sch_id === (string) $user->sch_id, 404, 'Payment not found.');

        $assigned = $this->accountingContext->assignedCampus($user);
        if ($assigned !== null && $payment->campus !== $assigned) {
            abort(403, 'You can only access payments for your assigned campus.');
        }
    }
}
