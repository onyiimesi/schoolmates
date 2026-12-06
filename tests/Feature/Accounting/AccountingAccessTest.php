<?php

namespace Tests\Feature\Accounting;

use App\Models\AcademicPeriod;
use App\Models\AcademicSessions;
use App\Models\Bank;
use App\Models\Campus;
use App\Models\ChartAccount;
use App\Models\ClassModel;
use App\Models\Feature;
use App\Models\Fee;
use App\Models\Invoice;
use App\Models\Schools;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subscription;
use App\Services\Accounting\AccountingContextService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountingAccessTest extends TestCase
{
    use DatabaseTransactions;

    private Schools $school;

    private string $campusA;

    private string $campusB;

    private Staff $generalAccountant;

    private Staff $campusAAccountant;

    private Staff $campusBAccountant;

    private string $generalToken;

    private string $campusAToken;

    private string $campusBToken;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('features')
            || ! Schema::hasTable('plans')
            || ! Schema::hasTable('plan_feature')
            || ! Schema::hasTable('school_feature')
            || ! Schema::hasTable('subscriptions')
            || ! Schema::hasColumn('campuses', 'sch_id')
            || ! Schema::hasColumn('schools', 'plan_id')) {
            $this->markTestSkipped('The dedicated test database does not contain the shared admin/school fixture schema.');
        }

        $this->school = Schools::where('sch_id', 'SCHMATE/101258')->first()
            ?? Schools::has('campuses', '>=', 2)->first();

        if (! $this->school) {
            $this->markTestSkipped('No school with at least two campuses was found.');
        }

        $campuses = Campus::where('sch_id', $this->school->sch_id)->orderBy('id')->take(2)->get();

        if ($campuses->count() < 2) {
            $this->markTestSkipped('The test school does not have two campuses.');
        }

        $this->campusA = $campuses[0]->name;
        $this->campusB = $campuses[1]->name;

        // Ensure the finance features are enabled for this school.
        Feature::whereIn('key', [
            'account_management',
            'fee_management',
            'invoice_payment_management',
            'financial_report_management',
            'academic_period_management',
            'class_management',
        ])->update(['is_active' => true]);

        $features = Feature::whereIn('key', [
            'account_management',
            'fee_management',
            'invoice_payment_management',
            'financial_report_management',
            'academic_period_management',
            'class_management',
        ])->get();

        foreach ($features as $feature) {
            $this->school->featureOverrides()->syncWithoutDetaching([
                $feature->id => ['is_enabled' => true],
            ]);
        }

        Subscription::create([
            'school_id' => $this->school->id,
            'term' => 'First Term',
            'session' => '2026/2027',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
            'amount' => 0,
            'status' => 'active',
        ]);

        $this->seedPeriods();

        $this->generalAccountant = $this->makeAccountant(null);
        $this->campusAAccountant = $this->makeAccountant($this->campusA);
        $this->campusBAccountant = $this->makeAccountant($this->campusB);

        $this->generalToken = $this->generalAccountant->createToken('general-accountant')->plainTextToken;
        $this->campusAToken = $this->campusAAccountant->createToken('campus-a-accountant')->plainTextToken;
        $this->campusBToken = $this->campusBAccountant->createToken('campus-b-accountant')->plainTextToken;
    }

    public function test_general_accountant_sees_all_banks_and_campus_accountant_cannot_manage_them(): void
    {
        $this->assertSame(
            $this->campusA,
            resolve(AccountingContextService::class)->assignedCampus($this->campusAAccountant)
        );
        $this->assertFalse(
            resolve(AccountingContextService::class)->isGeneralAccountant($this->campusAAccountant)
        );

        Bank::create([
            'sch_id' => $this->school->sch_id,
            'campus' => 'General',
            'bank_name' => 'Shared Bank',
            'account_name' => 'School Account',
            'opening_balance' => '1000',
        ]);

        $this->asToken($this->generalToken)
            ->getJson('/api/bank')
            ->assertOk()
            ->assertJsonPath('status', 'true')
            ->assertJsonFragment(['bank_name' => 'Shared Bank']);

        $this->asToken($this->campusAToken)
            ->getJson('/api/bank')
            ->assertOk()
            ->assertJsonFragment(['bank_name' => 'Shared Bank']);

        $this->asToken($this->campusAToken)
            ->postJson('/api/bank', [
                'bank_name' => 'Campus Bank',
                'account_name' => 'Campus Account',
                'opening_balance' => '500',
            ])
            ->assertForbidden();

        $this->asToken($this->generalToken)
            ->postJson('/api/bank', [
                'bank_name' => 'General Bank',
                'account_name' => 'General Account',
                'opening_balance' => '500',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'true');
    }

    public function test_chart_of_accounts_are_isolated_by_campus_and_general_accounts_are_shared(): void
    {
        $general = ChartAccount::create([
            'sch_id' => $this->school->sch_id,
            'campus' => 'General',
            'name' => 'Shared Account',
            'acct_type' => 'Income',
        ]);

        $campusAccount = ChartAccount::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusA,
            'name' => 'Campus A Account',
            'acct_type' => 'Expenses',
        ]);

        $otherCampus = ChartAccount::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusB,
            'name' => 'Campus B Account',
            'acct_type' => 'Expenses',
        ]);

        $response = $this->asToken($this->campusAToken)
            ->getJson('/api/chartaccount')
            ->assertOk()
            ->json('data');

        $ids = collect($response)->pluck('id')->all();

        $this->assertContains((string) $general->id, $ids);
        $this->assertContains((string) $campusAccount->id, $ids);
        $this->assertNotContains((string) $otherCampus->id, $ids);

        $this->asToken($this->campusAToken)
            ->postJson('/api/chartaccount', [
                'campus' => $this->campusB,
                'name' => 'Forbidden Account',
                'acct_type' => 'Income',
            ])
            ->assertForbidden();

        $this->asToken($this->generalToken)
            ->postJson('/api/chartaccount', [
                'campus' => 'General',
                'name' => 'New General Account',
                'acct_type' => 'Income',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'true');

        $invoiceA = Invoice::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusA,
            'admission_number' => 'ADM-TX-A',
            'student_id' => '9001',
            'fullname' => 'Transaction Student A',
            'class' => 'PRIMARY 1',
            'feetype' => [['feetype' => 'Tuition', 'amount' => '1000', 'discount' => '0', 'discount_amount' => '0']],
            'amount' => '1000',
            'discount' => '0',
            'discount_amount' => '0',
            'term' => 'First Term',
            'session' => '2026/2027',
            'period' => 'First Half',
            'invoice_no' => '33333',
            'chart_account_id' => $general->id,
        ]);

        Invoice::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusB,
            'admission_number' => 'ADM-TX-B',
            'student_id' => '9002',
            'fullname' => 'Transaction Student B',
            'class' => 'PRIMARY 1',
            'feetype' => [['feetype' => 'Tuition', 'amount' => '2000', 'discount' => '0', 'discount_amount' => '0']],
            'amount' => '2000',
            'discount' => '0',
            'discount_amount' => '0',
            'term' => 'First Term',
            'session' => '2026/2027',
            'period' => 'First Half',
            'invoice_no' => '44444',
            'chart_account_id' => $general->id,
        ]);

        $generalTransactions = $this->asToken($this->generalToken)
            ->getJson('/api/chartaccount/'.$general->id.'/transactions')
            ->assertOk()
            ->json('data.invoices');

        $this->assertCount(2, $generalTransactions);

        $campusTransactions = $this->asToken($this->campusAToken)
            ->getJson('/api/chartaccount/'.$general->id.'/transactions')
            ->assertOk()
            ->json('data.invoices');

        $this->assertCount(1, $campusTransactions);
        $this->assertSame($this->campusA, $campusTransactions[0]['campus']);
        $this->assertSame((string) $invoiceA->id, (string) $campusTransactions[0]['id']);
    }

    public function test_fee_management_respects_campus_scope_and_shared_general_fees(): void
    {
        Fee::create([
            'sch_id' => $this->school->sch_id,
            'campus' => 'General',
            'feetype' => 'General Fee',
            'amount' => '1000',
            'term' => 'First Term',
            'session' => '2026/2027',
            'period' => 'First Half',
        ]);

        Fee::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusA,
            'feetype' => 'Campus A Fee',
            'amount' => '2000',
            'term' => 'First Term',
            'session' => '2026/2027',
            'period' => 'First Half',
        ]);

        Fee::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusB,
            'feetype' => 'Campus B Fee',
            'amount' => '3000',
            'term' => 'First Term',
            'session' => '2026/2027',
            'period' => 'First Half',
        ]);

        $response = $this->asToken($this->campusAToken)
            ->getJson('/api/fee')
            ->assertOk()
            ->json('data');

        $feeTypes = collect($response)->pluck('attributes.feetype')->all();

        $this->assertContains('General Fee', $feeTypes);
        $this->assertContains('Campus A Fee', $feeTypes);
        $this->assertNotContains('Campus B Fee', $feeTypes);

        $this->asToken($this->campusAToken)
            ->postJson('/api/fee', [
                'campus' => $this->campusB,
                'feetype' => 'Forbidden Fee',
                'amount' => '4000',
            ])
            ->assertForbidden();

        $this->asToken($this->generalToken)
            ->postJson('/api/fee', [
                'campus' => 'General',
                'feetype' => 'Shared General Fee',
                'amount' => '5000',
                'term' => 'First Term',
                'session' => '2026/2027',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'true');

        $generalFees = $this->asToken($this->generalToken)
            ->getJson('/api/fee?campus=General')
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $generalFees);
        $this->assertSame('General', $generalFees[0]['attributes']['campus']);
        $this->assertSame('General', $generalFees[1]['attributes']['campus']);
    }

    public function test_invoice_listing_is_campus_scoped_and_bulk_generation_works(): void
    {
        $studentA = $this->makeStudent($this->campusA, 'A');
        $studentA2 = $this->makeStudent($this->campusA, 'E');
        $studentB = $this->makeStudent($this->campusB, 'B');

        ClassModel::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusA,
            'class_name' => 'Primary 1',
        ]);

        $invoiceA = Invoice::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusA,
            'admission_number' => $studentA->admission_number,
            'student_id' => $studentA->id,
            'fullname' => 'Student A',
            'class' => 'PRIMARY 1',
            'feetype' => [['feetype' => 'Tuition', 'amount' => '1000', 'discount' => '0', 'discount_amount' => '0']],
            'amount' => '1000',
            'discount' => '0',
            'discount_amount' => '0',
            'term' => 'First Term',
            'session' => '2026/2027',
            'period' => 'First Half',
            'invoice_no' => '11111',
        ]);

        $invoiceB = Invoice::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusB,
            'admission_number' => $studentB->admission_number,
            'student_id' => $studentB->id,
            'fullname' => 'Student B',
            'class' => 'PRIMARY 1',
            'feetype' => [['feetype' => 'Tuition', 'amount' => '1000', 'discount' => '0', 'discount_amount' => '0']],
            'amount' => '1000',
            'discount' => '0',
            'discount_amount' => '0',
            'term' => 'First Term',
            'session' => '2026/2027',
            'period' => 'First Half',
            'invoice_no' => '22222',
        ]);

        $campusInvoices = $this->asToken($this->campusAToken)
            ->getJson('/api/invoice')
            ->assertOk()
            ->json('data');

        $campusInvoiceIds = collect($campusInvoices)->pluck('id')->all();
        $this->assertContains((string) $invoiceA->id, $campusInvoiceIds);
        $this->assertNotContains((string) $invoiceB->id, $campusInvoiceIds);

        $generalInvoices = $this->asToken($this->generalToken)
            ->getJson('/api/invoice')
            ->assertOk()
            ->json('data');

        $generalInvoiceIds = collect($generalInvoices)->pluck('id')->all();
        $this->assertContains((string) $invoiceA->id, $generalInvoiceIds);
        $this->assertContains((string) $invoiceB->id, $generalInvoiceIds);

        $this->asToken($this->campusAToken)
            ->postJson('/api/invoice/bulk', [
                'class' => 'Primary 1',
                'fee' => [
                    ['feetype' => 'Tuition', 'amount' => '1200'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.created_count', 1)
            ->assertJsonPath('data.campus', $this->campusA);
    }

    public function test_general_accountant_must_select_campus_before_switching_period(): void
    {
        $this->asToken($this->generalToken)
            ->getJson('/api/getacademicperiod')
            ->assertStatus(422)
            ->assertJsonValidationErrors('campus');

        $this->asToken($this->generalToken)
            ->getJson('/api/getacademicperiod?campus='.urlencode($this->campusA))
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->asToken($this->campusAToken)
            ->getJson('/api/getacademicperiod')
            ->assertOk()
            ->assertJsonPath('status', true);
    }

    public function test_general_expenses_are_allocated_to_campuses_and_campus_expenses_reduce_balances(): void
    {
        $this->asToken($this->generalToken)
            ->postJson('/api/accounting/general-expenses/funds', [
                'amount' => 500000,
                'term' => 'First Term',
                'session' => '2026/2027',
                'period' => 'First Half',
                'bank_name' => 'Shared Bank',
                'account_name' => 'General Expenses',
            ])
            ->assertStatus(201)
            ->assertJsonPath('status', true);

        $allocationA = $this->asToken($this->generalToken)
            ->postJson('/api/accounting/general-expenses/allocations', [
                'campus' => $this->campusA,
                'amount' => 100000,
                'memo' => 'Campus A allocation',
            ])
            ->assertStatus(201)
            ->assertJsonPath('status', true)
            ->json('data');

        $this->asToken($this->generalToken)
            ->postJson('/api/accounting/general-expenses/allocations', [
                'campus' => $this->campusB,
                'amount' => 150000,
                'memo' => 'Campus B allocation',
            ])
            ->assertStatus(201);

        $summary = $this->asToken($this->generalToken)
            ->getJson('/api/accounting/general-expenses/summary')
            ->assertOk()
            ->json('data');

        $this->assertEquals(500000, $summary['total_received']);
        $this->assertEquals(250000, $summary['total_allocated']);
        $this->assertEquals(250000, $summary['remaining']);

        $campusSummary = $this->asToken($this->campusAToken)
            ->getJson('/api/accounting/general-expenses/summary')
            ->assertOk()
            ->json('data');

        $this->assertEquals(100000, $campusSummary['total_allocated']);
        $this->assertEquals(0, $campusSummary['total_spent']);
        $this->assertEquals(100000, $campusSummary['remaining']);

        $this->asToken($this->campusAToken)
            ->postJson('/api/accounting/general-expenses/allocations', [
                'campus' => $this->campusA,
                'amount' => 1000,
            ])
            ->assertForbidden();

        $this->asToken($this->campusAToken)
            ->postJson('/api/expenses', [
                'fund_allocation_id' => $allocationA['id'],
                'expense_category' => 'Maintenance',
                'bank_name' => 'Shared Bank',
                'account_name' => 'General Expenses',
                'payment_type' => 'transfer',
                'beneficiary' => 'Vendor A',
                'amount' => 40000,
                'purpose' => 'Repairs',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'true');

        $campusSummary = $this->asToken($this->campusAToken)
            ->getJson('/api/accounting/general-expenses/summary')
            ->assertOk()
            ->json('data');

        $this->assertEquals(40000, $campusSummary['total_spent']);
        $this->assertEquals(60000, $campusSummary['remaining']);

        $report = $this->asToken($this->generalToken)
            ->getJson('/api/accounting/general-expenses/report')
            ->assertOk()
            ->json('data');

        $this->assertEquals(500000, $report['total_received']);
        $this->assertEquals(250000, $report['total_allocated']);
        $this->assertEquals(40000, $report['total_spent']);
        $this->assertEquals(250000, $report['remaining']);

        $this->asToken($this->campusAToken)
            ->getJson('/api/accounting/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.campus', $this->campusA);

        $this->asToken($this->generalToken)
            ->getJson('/api/accounting/reports/campus-summary')
            ->assertOk()
            ->assertJsonPath('status', true);
    }

    public function test_student_records_are_campus_scoped_for_campus_accountants_and_global_for_general_accountants(): void
    {
        $studentA = $this->makeStudent($this->campusA, 'C');
        $studentB = $this->makeStudent($this->campusB, 'D');

        $campusStudents = $this->asToken($this->campusAToken)
            ->getJson('/api/student')
            ->assertOk()
            ->json('data');

        $campusStudentIds = collect($campusStudents)->pluck('id')->all();
        $this->assertContains($studentA->id, $campusStudentIds);
        $this->assertNotContains($studentB->id, $campusStudentIds);

        $generalStudents = $this->asToken($this->generalToken)
            ->getJson('/api/student')
            ->assertOk()
            ->json('data');

        $generalStudentIds = collect($generalStudents)->pluck('id')->all();
        $this->assertContains($studentA->id, $generalStudentIds);
        $this->assertContains($studentB->id, $generalStudentIds);

        $this->asToken($this->campusAToken)
            ->getJson('/api/student/'.$studentB->id)
            ->assertForbidden();
    }

    public function test_accounting_classes_endpoint_requires_campus_for_general_accountant(): void
    {
        $this->asToken($this->generalToken)
            ->getJson('/api/accounting/context')
            ->assertOk()
            ->assertJsonPath('data.requires_campus_selection', true)
            ->assertJsonPath('data.role', 'general_accountant');

        $this->asToken($this->campusAToken)
            ->getJson('/api/accounting/context')
            ->assertOk()
            ->assertJsonPath('data.requires_campus_selection', false)
            ->assertJsonPath('data.role', 'campus_accountant');

        ClassModel::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $this->campusA,
            'class_name' => 'Primary 1',
        ]);

        $this->asToken($this->generalToken)
            ->getJson('/api/accounting/classes')
            ->assertStatus(422)
            ->assertJsonValidationErrors('campus');

        $classes = $this->asToken($this->generalToken)
            ->getJson('/api/accounting/classes?campus='.urlencode($this->campusA))
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $classes);
        $this->assertSame('PRIMARY 1', $classes[0]['class_name']);
    }

    private function asToken(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function makeAccountant(?string $campus): Staff
    {
        return Staff::create([
            'sch_id' => $this->school->sch_id,
            'campus' => $campus ?? '__GENERAL_ACCOUNTING__',
            'designation_id' => 2,
            'department' => 'Accounts',
            'surname' => 'Accountant',
            'firstname' => $campus ? 'Campus' : 'General',
            'middlename' => uniqid(),
            'username' => 'accountant_'.uniqid(),
            'email' => 'accountant_'.uniqid().'@example.test',
            'phoneno' => '08000000000',
            'address' => 'Test Address',
            'password' => bcrypt('password'),
            'pass_word' => 'password',
            'status' => 'active',
            'is_preschool' => 'false',
        ]);
    }

    private function makeStudent(string $campus, string $suffix): Student
    {
        return Student::create([
            'sch_id' => $this->school->sch_id,
            'designation_id' => '7',
            'campus' => $campus,
            'surname' => 'Student',
            'firstname' => $suffix,
            'middlename' => 'Test',
            'admission_number' => 'ADM-'.$suffix.'-'.uniqid(),
            'username' => 'student_'.uniqid(),
            'password' => bcrypt('password'),
            'pass_word' => 'password',
            'class' => 'PRIMARY 1',
            'present_class' => 'PRIMARY 1',
            'status' => 'active',
            'is_preschool' => 'false',
        ]);
    }

    private function seedPeriods(): void
    {
        foreach ([$this->campusA, $this->campusB] as $campus) {
            AcademicPeriod::where('sch_id', $this->school->sch_id)
                ->where('campus', $campus)
                ->update(['is_current_period' => 0]);

            $period = AcademicPeriod::firstOrCreate([
                'sch_id' => $this->school->sch_id,
                'campus' => $campus,
                'period' => 'First Half',
                'term' => 'First Term',
                'session' => '2026/2027',
            ]);

            $period->update(['is_current_period' => 1]);

            AcademicSessions::firstOrCreate([
                'sch_id' => $this->school->sch_id,
                'campus' => $campus,
                'academic_session' => '2026/2027',
            ]);
        }
    }
}
