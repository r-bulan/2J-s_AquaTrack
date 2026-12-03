<?php

namespace Tests\Feature;

use App\Models\Payroll;
use App\Models\Rider;
use App\Models\Transaction;
use App\Models\User;
use App\Services\FinancialReportService;
use Tests\TestCase;

class PayrollManagementTest extends TestCase
{
    protected User $admin;
    protected User $riderUser;
    protected Rider $rider;
    protected User $customerUser;
    protected FinancialReportService $financialReportService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financialReportService = app(FinancialReportService::class);

        $this->admin = User::firstOrCreate(
            ['email' => 'admin@twojs.test'],
            ['name' => 'Admin Owner', 'password' => bcrypt('password'), 'role' => 'admin', 'email_verified_at' => now()]
        );

        $this->riderUser = User::firstOrCreate(
            ['email' => 'payroll.rider@twojs.test'],
            ['name' => 'Payroll Rider One', 'password' => bcrypt('password'), 'role' => 'rider', 'email_verified_at' => now()]
        );

        $this->rider = Rider::firstOrCreate(
            ['user_id' => $this->riderUser->id],
            [
                'name' => 'Original Rider Name',
                'phone' => '09170001111',
                'status' => 'Active',
                'wage_rate' => 500.00,
                'cash_advance' => 200.00,
            ]
        );

        $this->customerUser = User::firstOrCreate(
            ['email' => 'payroll.customer@twojs.test'],
            ['name' => 'Payroll Customer Test', 'password' => bcrypt('password'), 'role' => 'customer', 'email_verified_at' => now()]
        );
    }

    public function test_owner_can_create_unpaid_payroll_with_accurate_net_pay_and_no_cash_outflow(): void
    {
        $periodStart = '2026-12-01';
        $periodEnd = '2026-12-15';

        $beforeSummary = $this->financialReportService->getFinancialSummary($periodStart, $periodEnd);
        $beforeTxCount = Transaction::count();

        $response = $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'period_label' => 'Dec 1–15, 2026',
            'basic_salary' => '4500.50',
            'additional_compensation' => '500.25',
            'additional_compensation_notes' => 'Delivery bonus',
            'deductions' => '350.75',
            'deduction_notes' => 'Cash advance partial deduction',
            'status' => Payroll::STATUS_UNPAID,
            'notes' => 'Pending payday release',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $payroll = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();
        $this->assertEquals(5000.75, (float) $payroll->gross_pay);
        $this->assertEquals(4650.00, (float) $payroll->net_pay);
        $this->assertEquals(Payroll::STATUS_UNPAID, $payroll->status);
        $this->assertNull($payroll->transaction_id);
        $this->assertNull($payroll->payment_date);
        $this->assertNull($payroll->payment_method);

        // Unpaid payroll MUST NOT create any Transaction or cash outflow
        $this->assertEquals($beforeTxCount, Transaction::count());

        $afterSummary = $this->financialReportService->getFinancialSummary($periodStart, $periodEnd);
        $this->assertEquals($beforeSummary['totalCashOutflows'], $afterSummary['totalCashOutflows']);
        $this->assertEquals($beforeSummary['totalExpense'], $afterSummary['totalExpense']);
    }

    public function test_marking_payroll_paid_creates_single_expense_transaction_and_updates_cash_flow(): void
    {
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '5000.00',
            'additional_compensation' => '400.00',
            'deductions' => '150.00',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHas('success');

        $payroll = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();
        $this->assertEquals(5250.00, (float) $payroll->net_pay);

        $payDate = '2026-12-16';
        $beforeSummary = $this->financialReportService->getFinancialSummary($payDate, $payDate);
        $beforeTxCount = Transaction::count();

        // Mark Paid
        $payResp = $this->actingAs($this->admin)->post(route('payrolls.pay', $payroll), [
            'payment_date' => $payDate,
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-PAY-001',
            'notes' => 'Released via GCash',
        ]);

        $payResp->assertSessionHas('success');

        $payroll->refresh();
        $this->assertEquals(Payroll::STATUS_PAID, $payroll->status);
        $this->assertNotNull($payroll->transaction_id);
        $this->assertEquals($payDate, $payroll->payment_date->toDateString());
        $this->assertEquals('GCash', $payroll->payment_method);

        $this->assertEquals($beforeTxCount + 1, Transaction::count());
        $this->assertDatabaseHas('transactions', [
            'id' => $payroll->transaction_id,
            'type' => 'expense',
            'category' => Payroll::EXPENSE_CATEGORY,
            'amount' => 5250.00,
            'date' => $payDate,
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-PAY-001',
        ]);

        $afterSummary = $this->financialReportService->getFinancialSummary($payDate, $payDate);
        $this->assertEquals(round($beforeSummary['totalCashOutflows'] + 5250.00, 2), $afterSummary['totalCashOutflows']);
        $this->assertEquals(round($beforeSummary['totalExpense'] + 5250.00, 2), $afterSummary['totalExpense']);

        // Attempt to mark the same already-paid payroll as Paid again -> must reject & NOT duplicate expense
        $duplicatePayResp = $this->actingAs($this->admin)->post(route('payrolls.pay', $payroll), [
            'payment_date' => $payDate,
            'payment_method' => 'Cash',
        ]);
        $duplicatePayResp->assertSessionHasErrors('payroll');
        $this->assertEquals($beforeTxCount + 1, Transaction::count());
    }

    public function test_editing_paid_payroll_updates_linked_expense_without_creating_duplicates(): void
    {
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '4000.00',
            'additional_compensation' => '200.00',
            'deductions' => '100.00',
            'status' => Payroll::STATUS_PAID,
            'payment_date' => '2026-12-15',
            'payment_method' => 'Cash',
        ])->assertSessionHas('success');

        $payroll = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();
        $originalTxId = $payroll->transaction_id;
        $txCountAfterCreate = Transaction::count();

        // Edit Paid payroll figures & payment method
        $updateResp = $this->actingAs($this->admin)->put(route('payrolls.update', $payroll), [
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '4500.00',
            'additional_compensation' => '500.00',
            'deductions' => '250.00',
            'payment_date' => '2026-12-16',
            'payment_method' => 'Bank Transfer',
            'reference_number' => 'BANK-9988',
            'notes' => 'Adjusted overtime bonus',
        ]);

        $updateResp->assertRedirect();
        $updateResp->assertSessionHas('success');

        $payroll->refresh();
        $this->assertEquals(4750.00, (float) $payroll->net_pay);
        $this->assertEquals($originalTxId, $payroll->transaction_id);
        $this->assertEquals($txCountAfterCreate, Transaction::count(), 'Editing paid payroll must update existing expense rather than creating a duplicate.');

        $tx = Transaction::findOrFail($originalTxId);
        $this->assertEquals(4750.00, (float) $tx->amount);
        $this->assertEquals('Bank Transfer', $tx->payment_method);
        $this->assertEquals('BANK-9988', $tx->reference_number);
        $this->assertEquals('2026-12-16', $tx->date->toDateString());
    }

    public function test_reopening_paid_payroll_removes_expense_and_repaying_avoids_duplicate_expenses(): void
    {
        $payDate = '2026-12-15';
        $beforeSummary = $this->financialReportService->getFinancialSummary($payDate, $payDate);

        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '3000.00',
            'status' => Payroll::STATUS_PAID,
            'payment_date' => $payDate,
            'payment_method' => 'Cash',
        ])->assertSessionHas('success');

        $payroll = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();
        $firstTxId = $payroll->transaction_id;

        $paidSummary = $this->financialReportService->getFinancialSummary($payDate, $payDate);
        $this->assertEquals(round($beforeSummary['totalCashOutflows'] + 3000.00, 2), $paidSummary['totalCashOutflows']);

        // Reopen payroll back to Unpaid
        $this->actingAs($this->admin)->post(route('payrolls.reopen', $payroll), [
            'reason' => 'Hold for deduction verification',
        ])->assertSessionHas('success');

        $payroll->refresh();
        $this->assertEquals(Payroll::STATUS_UNPAID, $payroll->status);
        $this->assertNull($payroll->transaction_id);
        $this->assertNull(Transaction::find($firstTxId));

        $reopenedSummary = $this->financialReportService->getFinancialSummary($payDate, $payDate);
        $this->assertEquals($beforeSummary['totalCashOutflows'], $reopenedSummary['totalCashOutflows']);

        // Mark Paid again -> creates exactly one replacement expense
        $this->actingAs($this->admin)->post(route('payrolls.pay', $payroll), [
            'payment_date' => $payDate,
            'payment_method' => 'Maya',
            'reference_number' => 'MAYA-REPAY-01',
        ])->assertSessionHas('success');

        $payroll->refresh();
        $this->assertEquals(Payroll::STATUS_PAID, $payroll->status);
        $this->assertNotNull($payroll->transaction_id);
        $this->assertEquals(1, Transaction::where('reference_number', 'MAYA-REPAY-01')->count());

        $repaidSummary = $this->financialReportService->getFinancialSummary($payDate, $payDate);
        $this->assertEquals(round($beforeSummary['totalCashOutflows'] + 3000.00, 2), $repaidSummary['totalCashOutflows']);
    }

    public function test_duplicate_payroll_for_same_employee_and_period_is_blocked_unless_explicitly_permitted(): void
    {
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '4000.00',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHas('success');

        $this->assertEquals(1, Payroll::where('rider_id', $this->rider->id)->count());

        // Attempt overlapping payroll without allow_duplicate -> blocked
        $blockedResp = $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-10',
            'period_end' => '2026-12-20',
            'basic_salary' => '2000.00',
            'status' => Payroll::STATUS_UNPAID,
        ]);

        $blockedResp->assertSessionHasErrors('payroll');
        $this->assertEquals(1, Payroll::where('rider_id', $this->rider->id)->count());

        // Explicitly permit duplicate -> succeeds
        $allowedResp = $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-10',
            'period_end' => '2026-12-20',
            'basic_salary' => '1500.00',
            'status' => Payroll::STATUS_UNPAID,
            'allow_duplicate' => '1',
        ]);

        $allowedResp->assertSessionHas('success');
        $this->assertEquals(2, Payroll::where('rider_id', $this->rider->id)->count());

        $second = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();
        $this->assertTrue($second->is_duplicate_override);
    }

    public function test_historical_payroll_records_are_preserved_when_rider_or_employee_details_change(): void
    {
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '5000.00',
            'status' => Payroll::STATUS_PAID,
            'payment_date' => '2026-12-15',
            'payment_method' => 'Cash',
        ])->assertSessionHas('success');

        $payroll = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();

        // Rider record changes later (name, phone, wage_rate, status)
        $this->rider->update([
            'name' => 'Renamed New Rider',
            'phone' => '09179998888',
            'wage_rate' => 750.00,
            'status' => 'Inactive',
        ]);

        $payroll->refresh();
        $this->assertEquals('Original Rider Name', $payroll->employee_name);
        $this->assertEquals('09170001111', $payroll->employee_contact);
        $this->assertEquals(500.00, (float) $payroll->wage_rate_snapshot);

        $showResp = $this->actingAs($this->admin)->get(route('payrolls.show', $payroll));
        $showResp->assertStatus(200);
        $showResp->assertSee('Original Rider Name');
        $showResp->assertSee('09170001111');
        $showResp->assertSee('500.00');
    }

    public function test_payroll_validation_rejects_negative_values_excess_deductions_invalid_period_and_credit_method(): void
    {
        // Negative basic salary
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_STAFF,
            'employee_name' => 'Juan Helper',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '-100',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHasErrors('basic_salary');

        // Deductions exceeding gross pay
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_STAFF,
            'employee_name' => 'Juan Helper',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '1000',
            'additional_compensation' => '200',
            'deductions' => '1500',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHasErrors('deductions');

        // Period end earlier than start
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_STAFF,
            'employee_name' => 'Juan Helper',
            'period_start' => '2026-12-15',
            'period_end' => '2026-12-01',
            'basic_salary' => '1000',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHasErrors('period_end');

        // Customer user rejected for user payee_type
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_USER,
            'user_id' => $this->customerUser->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '1000',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHasErrors('user_id');

        // Custom staff employee succeeds, and Credit payment_method when paying is rejected
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_STAFF,
            'employee_name' => 'Juan Station Helper',
            'employee_role' => 'Refiller',
            'employee_contact' => '09175554444',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '3500',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHas('success');

        $staffPayroll = Payroll::where('employee_name', 'Juan Station Helper')->firstOrFail();

        $this->actingAs($this->admin)->post(route('payrolls.pay', $staffPayroll), [
            'payment_date' => '2026-12-16',
            'payment_method' => 'Credit',
        ])->assertSessionHasErrors('payment_method');
    }

    public function test_payroll_detail_view_and_pdf_export_render_cleanly_for_paid_and_unpaid_records(): void
    {
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '4200.00',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHas('success');

        $unpaid = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();

        $this->actingAs($this->admin)->get(route('payrolls.index'))
            ->assertStatus(200)
            ->assertSee($unpaid->payroll_number);

        $this->actingAs($this->admin)->get(route('payrolls.show', $unpaid))
            ->assertStatus(200)
            ->assertSee('Unpaid Payroll');

        $unpaidPdf = $this->actingAs($this->admin)->get(route('payrolls.pdf', $unpaid));
        $unpaidPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $unpaidPdf->headers->get('content-type'));

        // Pay it and verify detail view + PDF export again
        $this->actingAs($this->admin)->post(route('payrolls.pay', $unpaid), [
            'payment_date' => '2026-12-16',
            'payment_method' => 'Cash',
        ])->assertSessionHas('success');

        $this->actingAs($this->admin)->get(route('payrolls.show', $unpaid))
            ->assertStatus(200)
            ->assertSee('Linked Finance Expense');

        $paidPdf = $this->actingAs($this->admin)->get(route('payrolls.pdf', $unpaid));
        $paidPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $paidPdf->headers->get('content-type'));
    }

    public function test_unauthorized_users_cannot_access_or_mutate_payroll(): void
    {
        $this->actingAs($this->admin)->post(route('payrolls.store'), [
            'payee_type' => Payroll::PAYEE_RIDER,
            'rider_id' => $this->rider->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'basic_salary' => '4000.00',
            'status' => Payroll::STATUS_UNPAID,
        ])->assertSessionHas('success');

        $payroll = Payroll::where('rider_id', $this->rider->id)->latest('id')->firstOrFail();

        // Guest redirected to login
        auth()->logout();
        $this->flushSession();
        $this->get(route('payrolls.index'))->assertRedirect('/login');
        $this->post(route('payrolls.store'), [])->assertRedirect('/login');
        $this->get(route('payrolls.show', $payroll))->assertRedirect('/login');
        $this->post(route('payrolls.pay', $payroll), [])->assertRedirect('/login');
        $this->get(route('payrolls.pdf', $payroll))->assertRedirect('/login');

        // Rider forbidden (403)
        foreach ([$this->riderUser, $this->customerUser] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)->get(route('payrolls.index'))->assertStatus(403);
            $this->actingAs($unauthorizedUser)->post(route('payrolls.store'), [])->assertStatus(403);
            $this->actingAs($unauthorizedUser)->get(route('payrolls.show', $payroll))->assertStatus(403);
            $this->actingAs($unauthorizedUser)->put(route('payrolls.update', $payroll), [])->assertStatus(403);
            $this->actingAs($unauthorizedUser)->post(route('payrolls.pay', $payroll), [])->assertStatus(403);
            $this->actingAs($unauthorizedUser)->post(route('payrolls.reopen', $payroll), [])->assertStatus(403);
            $this->actingAs($unauthorizedUser)->get(route('payrolls.pdf', $payroll))->assertStatus(403);
        }
    }
}
