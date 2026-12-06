<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Student;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    use HttpResponses;

    public function __construct(protected AccountingContextService $accountingContext) {}

    /**
     * General accountants see both campuses (optionally filtered by campus).
     * Campus accountants are forced to their assigned campus.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);
        $context = $this->accountingContext->resolveContext($request, $campus);

        $query = Invoice::where('sch_id', $user->sch_id)
            ->when($campus !== null, fn ($query) => $query->where('campus', $campus))
            ->when($request->query('class'), fn ($query, $class) => $query->where('class', $class))
            ->when($request->query('student_id'), fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->when($request->query('admission_number'), fn ($query, $admission) => $query->where('admission_number', $admission))
            ->when($request->query('invoice_no'), fn ($query, $invoiceNo) => $query->where('invoice_no', $invoiceNo))
            ->when($context['term'], fn ($query) => $query->where('term', $context['term']))
            ->when($context['session'], fn ($query) => $query->where('session', $context['session']))
            ->when($context['period'], fn ($query) => $query->where('period', $context['period']))
            ->latest();

        $invoice = InvoiceResource::collection($query->get());

        return [
            'status' => 'true',
            'message' => 'Invoice List',
            'data' => $invoice,
        ];
    }

    public function store(InvoiceRequest $request)
    {
        $request->validated($request->all());

        $user = Auth::user();
        $campus = $this->accountingContext->resolveCampus($request, required: true);
        $context = $this->accountingContext->resolveContext($request, $campus, required: true);

        $this->accountingContext->assertStudentBelongsToCampus($request->student_id, $campus);
        $chartAccount = $this->accountingContext->resolveChartAccount($request->chart_account_id, $campus);

        $existing = Invoice::where('student_id', $request->student_id)
            ->where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->where('term', $context['term'])
            ->where('session', $context['session'])
            ->when($context['period'], fn ($query) => $query->where('period', $context['period']))
            ->first();

        if ($existing) {
            return $this->error(null, 'Invoice already created', 400);
        }

        $fees = $this->normaliseFees($request->fee ?? []);
        $amount = $request->filled('amount')
            ? (string) $request->amount
            : (string) collect($fees)->sum('amount');
        $discount = $request->filled('discount')
            ? (string) $request->discount
            : (string) collect($fees)->sum('discount_amount');

        $invoice = Invoice::create([
            'sch_id' => $user->sch_id,
            'campus' => $campus,
            'admission_number' => $request->admission_number,
            'student_id' => $request->student_id,
            'fullname' => $request->fullname,
            'class' => $request->class,
            'feetype' => $fees,
            'amount' => $amount,
            'notation' => $request->notation,
            'discount' => $discount,
            'discount_amount' => $request->discount_amount ?? $discount,
            'term' => $context['term'],
            'session' => $context['session'],
            'period' => $context['period'],
            'invoice_no' => random_int(10, 9999999),
            'due_date' => $request->due_date,
            'created_by' => $user->id,
            'chart_account_id' => $chartAccount?->id,
        ]);

        return [
            'status' => 'true',
            'message' => 'Invoice Added Successfully',
            'data' => new InvoiceResource($invoice),
        ];
    }

    /**
     * Raise invoices for every student in a class (or an explicit subset).
     */
    public function bulkStore(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $validated = $request->validate([
            'class' => ['required', 'string', 'max:255'],
            'student_ids' => ['sometimes', 'array'],
            'student_ids.*' => ['required'],
            'fee' => ['required', 'array', 'min:1'],
            'fee.*.feetype' => ['required', 'string'],
            'fee.*.amount' => ['required'],
            'fee.*.discount' => ['sometimes'],
            'fee.*.discount_amount' => ['sometimes'],
            'due_date' => ['sometimes', 'string'],
            'notation' => ['sometimes', 'string'],
            'chart_account_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $campus = $this->accountingContext->resolveCampus($request, required: true);
        $context = $this->accountingContext->resolveContext($request, $campus, required: true);
        $chartAccount = $this->accountingContext->resolveChartAccount($request->chart_account_id, $campus);
        $className = normalizeClassName($validated['class']);

        $studentsQuery = Student::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->whereClass('present_class', $className)
            ->where('status', 'active');

        if (! empty($validated['student_ids'])) {
            $studentsQuery->whereIn('id', $validated['student_ids']);
        }

        $students = $studentsQuery->get();

        if ($students->isEmpty()) {
            throw ValidationException::withMessages([
                'class' => 'No active students were found in the selected class for this campus.',
            ]);
        }

        $fees = $this->normaliseFees($validated['fee']);
        $amount = (string) collect($fees)->sum('amount');
        $discount = (string) collect($fees)->sum('discount_amount');

        $created = [];
        $skipped = [];

        DB::transaction(function () use ($students, $user, $campus, $context, $className, $fees, $amount, $discount, $validated, $chartAccount, &$created, &$skipped) {
            foreach ($students as $student) {
                $exists = Invoice::where('sch_id', $user->sch_id)
                    ->where('campus', $campus)
                    ->where('student_id', $student->id)
                    ->where('term', $context['term'])
                    ->where('session', $context['session'])
                    ->when($context['period'], fn ($query) => $query->where('period', $context['period']))
                    ->exists();

                if ($exists) {
                    $skipped[] = $student->id;

                    continue;
                }

                $invoice = Invoice::create([
                    'sch_id' => $user->sch_id,
                    'campus' => $campus,
                    'admission_number' => $student->admission_number,
                    'student_id' => $student->id,
                    'fullname' => trim("{$student->surname} {$student->firstname} {$student->middlename}"),
                    'class' => $className,
                    'feetype' => $fees,
                    'amount' => $amount,
                    'notation' => $validated['notation'] ?? null,
                    'discount' => $discount,
                    'discount_amount' => $discount,
                    'term' => $context['term'],
                    'session' => $context['session'],
                    'period' => $context['period'],
                    'invoice_no' => random_int(10, 9999999),
                    'due_date' => $validated['due_date'] ?? null,
                    'created_by' => $user->id,
                    'chart_account_id' => $chartAccount?->id,
                ]);

                $created[] = $invoice;
            }
        });

        return $this->success([
            'campus' => $campus,
            'class' => $className,
            'created_count' => count($created),
            'skipped_count' => count($skipped),
            'created' => InvoiceResource::collection(collect($created)),
            'skipped_student_ids' => $skipped,
        ], 'Invoices generated successfully');
    }

    public function show(Invoice $invoice)
    {
        $this->assertVisible($invoice, Auth::user());

        return [
            'status' => 'true',
            'message' => 'Invoice Detail',
            'data' => new InvoiceResource($invoice),
        ];
    }

    public function update(Request $request, Invoice $invoice)
    {
        $this->assertVisible($invoice, Auth::user());

        $validated = $request->validate([
            'fee' => ['sometimes', 'array'],
            'fee.*.feetype' => ['required_with:fee', 'string'],
            'fee.*.amount' => ['required_with:fee'],
            'fee.*.discount' => ['sometimes'],
            'fee.*.discount_amount' => ['sometimes'],
            'due_date' => ['sometimes', 'string'],
            'notation' => ['sometimes', 'string', 'max:255'],
            'chart_account_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $update = [];

        if (array_key_exists('chart_account_id', $validated)) {
            $chartAccount = $this->accountingContext->resolveChartAccount($validated['chart_account_id'], $invoice->campus);
            $update['chart_account_id'] = $chartAccount?->id;
        }

        if (array_key_exists('fee', $validated)) {
            $fees = $this->normaliseFees($validated['fee']);
            $update['feetype'] = $fees;
            $update['amount'] = (string) collect($fees)->sum('amount');
            $update['discount'] = (string) collect($fees)->sum('discount_amount');
            $update['discount_amount'] = $update['discount'];
        }

        if (array_key_exists('due_date', $validated)) {
            $update['due_date'] = $validated['due_date'];
        }

        if (array_key_exists('notation', $validated)) {
            $update['notation'] = $validated['notation'];
        }

        $invoice->update($update);

        return [
            'status' => 'true',
            'message' => 'Updated Successfully',
            'data' => new InvoiceResource($invoice->fresh()),
        ];
    }

    public function destroy(Invoice $invoice)
    {
        $this->assertVisible($invoice, Auth::user());
        $invoice->delete();

        return response(null, 204);
    }

    private function normaliseFees(array $fees): array
    {
        return collect($fees)->map(fn ($fee) => [
            'feetype' => (string) ($fee['feetype'] ?? ''),
            'amount' => (string) ($fee['amount'] ?? 0),
            'discount' => (string) ($fee['discount'] ?? 0),
            'discount_amount' => (string) ($fee['discount_amount'] ?? 0),
        ])->values()->all();
    }

    private function assertVisible(Invoice $invoice, $user): void
    {
        abort_unless((string) $invoice->sch_id === (string) $user->sch_id, 404, 'Invoice not found.');

        $assigned = $this->accountingContext->assignedCampus($user);
        if ($assigned !== null && $invoice->campus !== $assigned) {
            abort(403, 'You can only access invoices for your assigned campus.');
        }
    }
}
