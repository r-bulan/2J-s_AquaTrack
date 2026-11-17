<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CreditLedger;
use App\Models\CreditPayment;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CreditPaymentService;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreditPaymentWorkflowTest extends TestCase
{
    protected User $adminUser;
    protected User $riderUser;
    protected User $customerUser;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::where('role', 'admin')->first();
        $this->riderUser = User::where('role', 'rider')->first();
        $this->customerUser = User::where('role', 'customer')->first();
        $this->customer = $this->customerUser->customer;

        // Ensure credit ledger exists for test customer
        if (!$this->customer->creditLedger) {
            $this->customer->creditLedger()->create([
                'customer_name' => $this->customer->name,
                'amount_owed' => 0.00,
                'status' => 'Settled',
            ]);
            $this->customer->refresh();
        }
    }

    /**
     * Helper to set customer outstanding balance before a test.
     */
    protected function setCustomerDebt(float $amount, string $status = 'Outstanding'): void
    {
        $this->customer->creditLedger->update([
            'amount_owed' => $amount,
            'status' => $status,
        ]);
        $this->customer->refresh();
    }

    public function test_admin_can_record_partial_credit_payment(): void
    {
        $this->setCustomerDebt(500.00);

        $response = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
                'reference_number' => 'RCPT-001',
                'notes' => 'Partial cash payment at station counter',
                'idempotency_key' => (string) Str::uuid(),
            ]
        );

        $response->assertSessionHas('success');

        // Check customer ledger updated
        $this->customer->refresh();
        $this->assertEquals(300.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals('Outstanding', $this->customer->creditLedger->status);
        $this->assertEquals(now()->toDateString(), $this->customer->creditLedger->last_payment_date->toDateString());

        // Check credit payment record created
        $payment = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->first();
        $this->assertNotNull($payment);
        $this->assertEquals(200.00, (float) $payment->amount);
        $this->assertEquals(500.00, (float) $payment->previous_balance);
        $this->assertEquals(300.00, (float) $payment->remaining_balance);
        $this->assertEquals('Cash', $payment->payment_method);
        $this->assertEquals('RCPT-001', $payment->reference_number);
        $this->assertEquals($this->customer->name, $payment->customer_name);
        $this->assertEquals($this->adminUser->id, $payment->recorded_by);
        $this->assertStringStartsWith('CPAY-', $payment->payment_number);

        // Check finance transaction created with 'Debt Collection' category (NOT 'Water Sales')
        $transaction = Transaction::find($payment->transaction_id);
        $this->assertNotNull($transaction);
        $this->assertEquals('income', $transaction->type);
        $this->assertEquals('Debt Collection', $transaction->category);
        $this->assertEquals(200.00, (float) $transaction->amount);
        $this->assertEquals('Cash', $transaction->payment_method);
        $this->assertStringContainsString($payment->payment_number, $transaction->description);

        // Check activity log recorded
        $log = ActivityLog::where('entity_type', 'Customer')
            ->where('entity_id', $this->customer->id)
            ->where('action', 'Credit Payment Recorded')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertStringContainsString('₱200.00', $log->description);
        $this->assertStringContainsString($payment->payment_number, $log->description);
    }

    public function test_admin_can_record_full_payment_settling_debt(): void
    {
        $this->setCustomerDebt(350.00);

        $response = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 350.00,
                'payment_method' => 'GCash',
                'payment_date' => now()->toDateString(),
                'reference_number' => 'GCASH-987654',
                'notes' => 'Settled in full via GCash',
            ]
        );

        $response->assertSessionHas('success');

        $this->customer->refresh();
        $this->assertEquals(0.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals('Settled', $this->customer->creditLedger->status);

        $payment = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->first();
        $this->assertNotNull($payment);
        $this->assertEquals(350.00, (float) $payment->amount);
        $this->assertEquals(0.00, (float) $payment->remaining_balance);
        $this->assertEquals('GCash', $payment->payment_method);
    }

    public function test_multiple_sequential_partial_payments_eventually_settle_debt(): void
    {
        $this->setCustomerDebt(1000.00);

        // Payment 1: ₱300 via Cash
        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 300.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $this->customer->refresh();
        $this->assertEquals(700.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals('Outstanding', $this->customer->creditLedger->status);

        // Payment 2: ₱200 via GCash
        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'GCash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $this->customer->refresh();
        $this->assertEquals(500.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals('Outstanding', $this->customer->creditLedger->status);

        // Payment 3: ₱500 via Maya (final full settlement)
        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 500.00,
                'payment_method' => 'Maya',
                'payment_date' => now()->toDateString(),
            ]
        );

        $this->customer->refresh();
        $this->assertEquals(0.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals('Settled', $this->customer->creditLedger->status);

        // Total payments recorded
        $payments = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->take(3)->get()->reverse()->values();
        $this->assertCount(3, $payments);
        $this->assertEquals(300.00, (float) $payments[0]->amount);
        $this->assertEquals(200.00, (float) $payments[1]->amount);
        $this->assertEquals(500.00, (float) $payments[2]->amount);
        $this->assertEquals(0.00, (float) $payments[2]->remaining_balance);
    }

    public function test_overpayment_is_rejected_and_balance_remains_unchanged(): void
    {
        $this->setCustomerDebt(300.00);
        $initialPaymentCount = CreditPayment::where('customer_id', $this->customer->id)->count();
        $initialTxCount = Transaction::where('category', 'Debt Collection')->count();

        $response = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 500.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertSessionHasErrors(['amount']);

        $this->customer->refresh();
        $this->assertEquals(300.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals('Outstanding', $this->customer->creditLedger->status);

        // Verify no new payment or transaction created
        $this->assertEquals($initialPaymentCount, CreditPayment::where('customer_id', $this->customer->id)->count());
        $this->assertEquals($initialTxCount, Transaction::where('category', 'Debt Collection')->count());
    }

    public function test_zero_payment_amount_is_rejected(): void
    {
        $this->setCustomerDebt(300.00);

        $response = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 0.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertSessionHasErrors(['amount']);

        $this->customer->refresh();
        $this->assertEquals(300.00, (float) $this->customer->creditLedger->amount_owed);
    }

    public function test_negative_payment_amount_is_rejected(): void
    {
        $this->setCustomerDebt(300.00);

        $response = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => -50.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertSessionHasErrors(['amount']);

        $this->customer->refresh();
        $this->assertEquals(300.00, (float) $this->customer->creditLedger->amount_owed);
    }

    public function test_non_credit_customer_with_zero_balance_cannot_record_payment(): void
    {
        $this->setCustomerDebt(0.00, 'Settled');

        $response = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 100.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertSessionHasErrors(['amount']);

        $this->customer->refresh();
        $this->assertEquals(0.00, (float) $this->customer->creditLedger->amount_owed);
    }

    public function test_credit_payment_method_is_strictly_rejected(): void
    {
        $this->setCustomerDebt(300.00);

        // Attempting to use "Credit" as repayment method must be rejected
        $response = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 100.00,
                'payment_method' => 'Credit',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertSessionHasErrors(['payment_method']);

        $this->customer->refresh();
        $this->assertEquals(300.00, (float) $this->customer->creditLedger->amount_owed);
    }

    public function test_valid_payment_methods_are_accepted(): void
    {
        $validMethods = ['Cash', 'GCash', 'Maya', 'Bank Transfer'];

        foreach ($validMethods as $method) {
            $this->setCustomerDebt(200.00);

            $response = $this->actingAs($this->adminUser)->post(
                route('customers.credit-payments.store', $this->customer),
                [
                    'amount' => 50.00,
                    'payment_method' => $method,
                    'payment_date' => now()->toDateString(),
                ]
            );

            $response->assertSessionHasNoErrors();
            $payment = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->first();
            $this->assertEquals($method, $payment->payment_method);
        }
    }

    public function test_rider_cannot_record_credit_payment(): void
    {
        $this->setCustomerDebt(500.00);

        $response = $this->actingAs($this->riderUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertStatus(403);

        $this->customer->refresh();
        $this->assertEquals(500.00, (float) $this->customer->creditLedger->amount_owed);
    }

    public function test_customer_cannot_record_credit_payment(): void
    {
        $this->setCustomerDebt(500.00);

        $response = $this->actingAs($this->customerUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertStatus(403);

        $this->customer->refresh();
        $this->assertEquals(500.00, (float) $this->customer->creditLedger->amount_owed);
    }

    public function test_unauthenticated_user_cannot_record_credit_payment(): void
    {
        $this->setCustomerDebt(500.00);

        $response = $this->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response->assertRedirect('/login');

        $this->customer->refresh();
        $this->assertEquals(500.00, (float) $this->customer->creditLedger->amount_owed);
    }

    public function test_idempotency_prevents_duplicate_payment_submission(): void
    {
        $this->setCustomerDebt(500.00);
        $idempotencyKey = (string) Str::uuid();

        // First submission
        $response1 = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => $idempotencyKey,
            ]
        );
        $response1->assertSessionHas('success');

        $this->customer->refresh();
        $this->assertEquals(300.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals(1, CreditPayment::where('idempotency_key', $idempotencyKey)->count());

        // Repeated submission with same idempotency_key
        $response2 = $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => $idempotencyKey,
            ]
        );
        $response2->assertSessionHas('success');

        // Balance must STILL be 300.00 (NOT deducted twice)
        $this->customer->refresh();
        $this->assertEquals(300.00, (float) $this->customer->creditLedger->amount_owed);
        $this->assertEquals(1, CreditPayment::where('idempotency_key', $idempotencyKey)->count());
    }

    public function test_finance_transaction_is_categorized_as_debt_collection_not_water_sales(): void
    {
        $this->setCustomerDebt(400.00);

        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 150.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $payment = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->first();
        $this->assertNotNull($payment->transaction);

        $this->assertEquals('income', $payment->transaction->type);
        $this->assertEquals('Debt Collection', $payment->transaction->category);
        $this->assertNotEquals('Water Sales', $payment->transaction->category);
    }

    public function test_admin_can_view_credit_payments_history_page(): void
    {
        $this->setCustomerDebt(500.00);

        // Record a payment first
        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 250.00,
                'payment_method' => 'GCash',
                'payment_date' => now()->toDateString(),
                'reference_number' => 'REF-PAGE-TEST',
            ]
        );

        $response = $this->actingAs($this->adminUser)->get(route('credit-payments.index'));
        $response->assertStatus(200);
        $response->assertSee('Credit Debt Repayments');
        $response->assertSee('REF-PAGE-TEST');
        $response->assertSee($this->customer->name);
        $response->assertSee('250.00');
    }

    public function test_admin_can_fetch_customer_payment_history_json(): void
    {
        $this->setCustomerDebt(500.00);

        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 150.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $response = $this->actingAs($this->adminUser)->get(
            route('customers.credit-payments.history', $this->customer)
        );

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'customer' => ['id', 'name'],
            'current_balance',
            'status',
            'payments',
        ]);
        $response->assertJson([
            'current_balance' => 350.00,
            'status' => 'Outstanding',
        ]);
    }

    public function test_customer_can_view_own_credit_repayment_history_in_portal(): void
    {
        $this->setCustomerDebt(500.00);

        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Maya',
                'payment_date' => now()->toDateString(),
                'reference_number' => 'MAYA-PORTAL-01',
                'notes' => 'Station payment test',
            ]
        );

        $payment = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->first();

        // Customer views portal
        $response = $this->actingAs($this->customerUser)->get('/portal');
        $response->assertStatus(200);
        $response->assertSee('Outstanding Credit (Utang)');
        $response->assertSee('Credit Repayment History');
        $response->assertSee($payment->payment_number);
        $response->assertSee('200.00');
        $response->assertSee('300.00');
        $response->assertSee('Maya');
        $response->assertSee('MAYA-PORTAL-01');
    }

    public function test_customer_cannot_access_admin_credit_payment_history(): void
    {
        $response = $this->actingAs($this->customerUser)->get(route('credit-payments.index'));
        $response->assertStatus(403);
    }

    public function test_deleting_customer_with_credit_payments_is_prevented_by_restrict_constraint(): void
    {
        $this->setCustomerDebt(500.00);

        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 200.00,
                'payment_method' => 'Cash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $payment = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->first();
        $this->assertNotNull($payment);

        // Attempting to delete the customer must be blocked by RESTRICT foreign key
        $exceptionCaught = false;
        try {
            $this->customer->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            $exceptionCaught = true;
            // Verify MySQL Integrity constraint violation 1451 (foreign key constraint fails)
            $this->assertStringContainsString('Integrity constraint violation', $e->getMessage());
        }

        $this->assertTrue($exceptionCaught, 'Deleting a customer with historical credit payments must throw an IntegrityConstraintViolationException.');

        // Historical credit payment record must NOT be deleted
        $this->assertNotNull(CreditPayment::find($payment->id));
        $this->assertEquals(200.00, (float) CreditPayment::find($payment->id)->amount);
    }

    public function test_deleting_credit_ledger_with_credit_payments_is_prevented_by_restrict_constraint(): void
    {
        $this->setCustomerDebt(500.00);

        $this->actingAs($this->adminUser)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 150.00,
                'payment_method' => 'GCash',
                'payment_date' => now()->toDateString(),
            ]
        );

        $payment = CreditPayment::where('customer_id', $this->customer->id)->latest('id')->first();
        $this->assertNotNull($payment);

        // Attempting to delete the credit ledger directly must be blocked by RESTRICT foreign key
        $exceptionCaught = false;
        try {
            $this->customer->creditLedger->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            $exceptionCaught = true;
            $this->assertStringContainsString('Integrity constraint violation', $e->getMessage());
        }

        $this->assertTrue($exceptionCaught, 'Deleting a credit ledger with historical payments must throw an IntegrityConstraintViolationException.');

        // Historical credit payment record must NOT be deleted
        $this->assertNotNull(CreditPayment::find($payment->id));
    }

    public function test_deleting_user_who_recorded_payment_nullifies_foreign_key_and_preserves_payment_and_recorder_name(): void
    {
        // Create a temporary admin user
        $tempAdmin = User::create([
            'name' => 'Temporary Manager',
            'email' => 'temp.manager@twojs.test',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $this->setCustomerDebt(300.00);

        $this->actingAs($tempAdmin)->post(
            route('customers.credit-payments.store', $this->customer),
            [
                'amount' => 100.00,
                'payment_method' => 'Maya',
                'payment_date' => now()->toDateString(),
                'reference_number' => 'REF-DEL-RECORDER',
            ]
        );

        $payment = CreditPayment::where('reference_number', 'REF-DEL-RECORDER')->first();
        $this->assertNotNull($payment);
        $this->assertEquals($tempAdmin->id, $payment->recorded_by);
        $this->assertEquals('Temporary Manager', $payment->recorded_by_name);
        $this->assertEquals($this->customer->name, $payment->customer_name);

        // Delete the temporary admin user
        $tempAdmin->delete();

        // Refresh payment record
        $payment->refresh();

        // Payment record must still exist
        $this->assertNotNull($payment);
        $this->assertEquals(100.00, (float) $payment->amount);
        // recorded_by foreign key is set to null (nullOnDelete)
        $this->assertNull($payment->recorded_by);
        // recorded_by_name and customer_name remain preserved forever
        $this->assertEquals('Temporary Manager', $payment->recorded_by_name);
        $this->assertEquals($this->customer->name, $payment->customer_name);
    }
}
