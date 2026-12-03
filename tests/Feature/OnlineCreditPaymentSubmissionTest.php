<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CreditPayment;
use App\Models\CreditPaymentSubmission;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CreditPaymentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OnlineCreditPaymentSubmissionTest extends TestCase
{
    protected User $adminUser;
    protected User $riderUser;
    protected User $customerUser1;
    protected Customer $customer1;
    protected User $customerUser2;
    protected Customer $customer2;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->adminUser = User::where('role', 'admin')->first();
        $this->riderUser = User::where('role', 'rider')->first();

        $customerUsers = User::where('role', 'customer')->orderBy('id')->take(2)->get();
        $this->customerUser1 = $customerUsers[0];
        $this->customer1 = $this->customerUser1->customer;

        $this->customerUser2 = $customerUsers[1] ?? $this->createSecondCustomerUser();
        $this->customer2 = $this->customerUser2->customer;
    }

    protected function createSecondCustomerUser(): User
    {
        $user = User::create([
            'name' => 'Second Test Customer',
            'email' => 'second.customer@twojs.test',
            'password' => bcrypt('Password123!'),
            'role' => 'customer',
            'email_verified_at' => now(),
        ]);

        $customer = $user->customer()->create([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '0917-000-0002',
            'address' => 'Test Address 2',
            'status' => 'Active',
        ]);
        $customer->jugLedger()->create(['customer_name' => $customer->name]);
        $customer->creditLedger()->create(['customer_name' => $customer->name, 'amount_owed' => 0, 'status' => 'Settled']);
        $customer->loyaltyRecord()->create(['customer_name' => $customer->name]);

        return $user;
    }

    protected function setDebt(Customer $customer, float $amount, string $status = 'Outstanding'): void
    {
        $customer->creditLedger->update([
            'amount_owed' => $amount,
            'status' => $status,
        ]);
        $customer->refresh();
    }

    protected function fakePngProof(string $name = 'gcash_receipt.png'): UploadedFile
    {
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    protected function fakePdfProof(string $name = 'bank_receipt.pdf'): UploadedFile
    {
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
        return UploadedFile::fake()->createWithContent($name, $pdfBytes);
    }

    public function test_customer_can_submit_pending_online_payment_without_altering_balance_or_creating_finance_transaction(): void
    {
        $this->setDebt($this->customer1, 500.00);
        $initialPaymentsCount = CreditPayment::count();
        $initialTxCount = Transaction::count();

        $response = $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 200.00,
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-REF-112233',
            'proof_of_payment' => $this->fakePngProof(),
            'customer_notes' => 'Sent via GCash express send',
            // Attempted status tampering must be ignored
            'status' => 'Approved',
        ]);

        $response->assertRedirect(route('portal.index', ['tab' => 'home']));
        $response->assertSessionHas('success');

        $submission = CreditPaymentSubmission::where('reference_number', 'GCASH-REF-112233')->first();
        $this->assertNotNull($submission);
        $this->assertEquals(CreditPaymentSubmission::STATUS_PENDING, $submission->status);
        $this->assertEquals($this->customer1->id, $submission->customer_id);
        $this->assertEquals(200.00, (float) $submission->amount);
        $this->assertEquals('GCash', $submission->payment_method);
        $this->assertNull($submission->credit_payment_id);
        $this->assertStringStartsWith('CPSUB-', $submission->submission_number);
        $this->assertStringStartsWith('credit-payment-proofs/', $submission->proof_path);
        Storage::disk('local')->assertExists($submission->proof_path);

        // Credit balance MUST remain untouched while Pending
        $this->customer1->refresh();
        $this->assertEquals(500.00, (float) $this->customer1->creditLedger->amount_owed);
        $this->assertEquals('Outstanding', $this->customer1->creditLedger->status);

        // No CreditPayment or Finance Transaction created yet
        $this->assertEquals($initialPaymentsCount, CreditPayment::count());
        $this->assertEquals($initialTxCount, Transaction::count());

        // Customer sees submission in portal
        $portal = $this->actingAs($this->customerUser1)->get('/portal');
        $portal->assertStatus(200);
        $portal->assertSee($submission->submission_number);
        $portal->assertSee('GCASH-REF-112233');
        $portal->assertSee('Pending');
    }

    public function test_submission_rejects_excess_amount_zero_balance_and_invalid_payment_method(): void
    {
        // 1. Exceeds balance
        $this->setDebt($this->customer1, 300.00);
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 450.00,
            'payment_method' => 'GCash',
            'reference_number' => 'REF-TOO-HIGH',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHasErrors(['amount']);

        // 2. Credit is not a valid online method
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 100.00,
            'payment_method' => 'Credit',
            'reference_number' => 'REF-CREDIT-BAD',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHasErrors(['payment_method']);

        // 3. Zero debt customer cannot submit
        $this->setDebt($this->customer1, 0.00, 'Settled');
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 50.00,
            'payment_method' => 'Maya',
            'reference_number' => 'REF-NO-DEBT',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHasErrors(['amount']);

        $this->assertEquals(0, CreditPaymentSubmission::whereIn('reference_number', ['REF-TOO-HIGH', 'REF-CREDIT-BAD', 'REF-NO-DEBT'])->count());
    }

    public function test_invalid_proof_files_are_rejected_and_valid_pdf_is_accepted(): void
    {
        $this->setDebt($this->customer1, 500.00);

        // 1. Missing file
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 100.00,
            'payment_method' => 'GCash',
            'reference_number' => 'REF-NO-FILE',
        ])->assertSessionHasErrors(['proof_of_payment']);

        // 2. Executable / PHP file disguised or plain text rejected
        $phpFile = UploadedFile::fake()->createWithContent('malicious.php', '<?php echo "hack"; ?>');
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 100.00,
            'payment_method' => 'GCash',
            'reference_number' => 'REF-PHP-BAD',
            'proof_of_payment' => $phpFile,
        ])->assertSessionHasErrors(['proof_of_payment']);

        $txtFile = UploadedFile::fake()->createWithContent('notes.txt', 'just plain text');
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 100.00,
            'payment_method' => 'GCash',
            'reference_number' => 'REF-TXT-BAD',
            'proof_of_payment' => $txtFile,
        ])->assertSessionHasErrors(['proof_of_payment']);

        // 3. Oversized file (> 5MB = 5120 KB) rejected
        $largeFile = UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf');
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 100.00,
            'payment_method' => 'Bank Transfer',
            'reference_number' => 'REF-HUGE-PDF',
            'proof_of_payment' => $largeFile,
        ])->assertSessionHasErrors(['proof_of_payment']);

        // 4. Valid PDF receipt accepted
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 150.00,
            'payment_method' => 'Bank Transfer',
            'reference_number' => 'BPI-REF-998877',
            'proof_of_payment' => $this->fakePdfProof(),
        ])->assertSessionHasNoErrors();

        $submission = CreditPaymentSubmission::where('reference_number', 'BPI-REF-998877')->first();
        $this->assertNotNull($submission);
        $this->assertTrue($submission->isProofPdf());
    }

    public function test_owner_approval_records_credit_payment_updates_balance_once_and_creates_finance_transaction(): void
    {
        $this->setDebt($this->customer1, 500.00);

        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 300.00,
            'payment_method' => 'Maya',
            'reference_number' => 'MAYA-VERIFY-4455',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHas('success');

        $submission = CreditPaymentSubmission::where('reference_number', 'MAYA-VERIFY-4455')->firstOrFail();

        // Owner views pending queue
        $queueResp = $this->actingAs($this->adminUser)->get(route('credit-payment-submissions.index'));
        $queueResp->assertStatus(200);
        $queueResp->assertSee($submission->submission_number);
        $queueResp->assertSee('MAYA-VERIFY-4455');

        // Owner approves submission
        $approveResp = $this->actingAs($this->adminUser)->post(
            route('credit-payment-submissions.approve', $submission),
            ['owner_notes' => 'Matched Maya transaction history']
        );
        $approveResp->assertSessionHas('success');

        $submission->refresh();
        $this->customer1->refresh();

        $this->assertEquals(CreditPaymentSubmission::STATUS_APPROVED, $submission->status);
        $this->assertNotNull($submission->credit_payment_id);
        $this->assertEquals($this->adminUser->id, $submission->reviewed_by);
        $this->assertNotNull($submission->reviewed_at);

        // Balance reduced once from 500 -> 200
        $this->assertEquals(200.00, (float) $this->customer1->creditLedger->amount_owed);
        $this->assertEquals('Outstanding', $this->customer1->creditLedger->status);

        // Official CreditPayment & Debt Collection Transaction created
        $payment = $submission->creditPayment;
        $this->assertNotNull($payment);
        $this->assertEquals(300.00, (float) $payment->amount);
        $this->assertEquals('MAYA-VERIFY-4455', $payment->reference_number);
        $this->assertEquals('Debt Collection', $payment->transaction->category);
        $this->assertEquals(300.00, (float) $payment->transaction->amount);

        // Activity log recorded
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Credit Payment Submission Approved',
            'entity_id' => $submission->id,
        ]);

        // Customer portal shows Approved & official receipt number
        $portalResp = $this->actingAs($this->customerUser1)->get('/portal');
        $portalResp->assertSee('Approved');
        $portalResp->assertSee($payment->payment_number);
    }

    public function test_owner_rejection_requires_remarks_preserves_balance_and_displays_remarks_to_customer(): void
    {
        $this->setDebt($this->customer1, 400.00);
        $initialPaymentsCount = CreditPayment::count();
        $initialTxCount = Transaction::count();

        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 200.00,
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-FAKE-0001',
            'proof_of_payment' => $this->fakePngProof(),
        ]);

        $submission = CreditPaymentSubmission::where('reference_number', 'GCASH-FAKE-0001')->firstOrFail();

        // Reject without remarks must fail validation
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.reject', $submission), [
            'rejection_remarks' => '',
        ])->assertSessionHasErrors(['rejection_remarks']);

        // Reject with valid remarks
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.reject', $submission), [
            'rejection_remarks' => 'Reference number not found in GCash merchant inbox.',
        ])->assertSessionHas('success');

        $submission->refresh();
        $this->customer1->refresh();

        $this->assertEquals(CreditPaymentSubmission::STATUS_REJECTED, $submission->status);
        $this->assertEquals('Reference number not found in GCash merchant inbox.', $submission->rejection_remarks);
        $this->assertNull($submission->credit_payment_id);

        // Balance unchanged & zero payments/transactions created
        $this->assertEquals(400.00, (float) $this->customer1->creditLedger->amount_owed);
        $this->assertEquals($initialPaymentsCount, CreditPayment::count());
        $this->assertEquals($initialTxCount, Transaction::count());

        // Customer sees Rejected status & owner remarks in portal
        $portalResp = $this->actingAs($this->customerUser1)->get('/portal');
        $portalResp->assertSee('Rejected');
        $portalResp->assertSee('Reference number not found in GCash merchant inbox.');
    }

    public function test_duplicate_approval_and_post_decision_mutations_are_blocked(): void
    {
        $this->setDebt($this->customer1, 500.00);

        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 200.00,
            'payment_method' => 'GCash',
            'reference_number' => 'DUP-APPROVE-01',
            'proof_of_payment' => $this->fakePngProof(),
        ]);

        $submission = CreditPaymentSubmission::where('reference_number', 'DUP-APPROVE-01')->firstOrFail();

        // First approval succeeds: 500 -> 300
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.approve', $submission))
            ->assertSessionHas('success');

        $this->customer1->refresh();
        $this->assertEquals(300.00, (float) $this->customer1->creditLedger->amount_owed);

        // Second approval attempt MUST fail without deducting again
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.approve', $submission))
            ->assertSessionHasErrors(['submission']);

        // Rejecting an already approved submission MUST fail
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.reject', $submission), [
            'rejection_remarks' => 'Attempted post-approval reject',
        ])->assertSessionHasErrors(['submission']);

        $this->customer1->refresh();
        $this->assertEquals(300.00, (float) $this->customer1->creditLedger->amount_owed);
        $this->assertEquals(1, CreditPayment::where('idempotency_key', 'submission-' . $submission->id)->count());
    }

    public function test_balance_revalidation_prevents_over_settlement_across_concurrent_or_multiple_submissions(): void
    {
        $this->setDebt($this->customer1, 500.00);

        // Customer submits two separate Pending submissions of ₱350 each while balance is ₱500
        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 350.00,
            'payment_method' => 'GCash',
            'reference_number' => 'CONC-SUB-01',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHas('success');

        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 350.00,
            'payment_method' => 'Maya',
            'reference_number' => 'CONC-SUB-02',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHas('success');

        $sub1 = CreditPaymentSubmission::where('reference_number', 'CONC-SUB-01')->firstOrFail();
        $sub2 = CreditPaymentSubmission::where('reference_number', 'CONC-SUB-02')->firstOrFail();

        // Approve first submission: 500 -> 150
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.approve', $sub1))
            ->assertSessionHas('success');

        // Approve second submission (350 > remaining 150): MUST be blocked on revalidation!
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.approve', $sub2))
            ->assertSessionHasErrors(['submission']);

        $sub2->refresh();
        $this->customer1->refresh();
        $this->assertEquals(CreditPaymentSubmission::STATUS_PENDING, $sub2->status);
        $this->assertEquals(150.00, (float) $this->customer1->creditLedger->amount_owed);
    }

    public function test_balance_reduced_before_approval_blocks_exceeding_submission(): void
    {
        $this->setDebt($this->customer1, 400.00);

        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 300.00,
            'payment_method' => 'GCash',
            'reference_number' => 'BEFORE-APPROVE-01',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHas('success');

        $submission = CreditPaymentSubmission::where('reference_number', 'BEFORE-APPROVE-01')->firstOrFail();

        // Before approving online submission, owner manually records ₱250 cash payment (remaining = ₱150)
        app(CreditPaymentService::class)->recordPayment($this->customer1, [
            'amount' => 250.00,
            'payment_method' => 'Cash',
            'payment_date' => now()->toDateString(),
            'notes' => 'Walk-in cash payment',
        ], $this->adminUser);

        // Now approving the ₱300 submission must fail because only ₱150 remains
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.approve', $submission))
            ->assertSessionHasErrors(['submission']);

        $this->customer1->refresh();
        $this->assertEquals(150.00, (float) $this->customer1->creditLedger->amount_owed);
        $this->assertEquals(CreditPaymentSubmission::STATUS_PENDING, $submission->fresh()->status);
    }

    public function test_authorization_and_customer_isolation_protect_submissions_and_proof_files(): void
    {
        $this->setDebt($this->customer1, 500.00);

        $this->actingAs($this->customerUser1)->post(route('portal.credit-payments.store'), [
            'amount' => 200.00,
            'payment_method' => 'GCash',
            'reference_number' => 'ISOLATION-TEST-01',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertSessionHas('success');

        $submission = CreditPaymentSubmission::where('reference_number', 'ISOLATION-TEST-01')->firstOrFail();

        // 1. Owner can view proof
        $this->actingAs($this->adminUser)
            ->get(route('credit-payment-submissions.proof', $submission))
            ->assertStatus(200);

        // 2. Owning customer can view their own proof
        $this->actingAs($this->customerUser1)
            ->get(route('portal.credit-payments.proof', $submission))
            ->assertStatus(200);

        // 3. Another customer CANNOT view customer1's proof (403)
        $this->actingAs($this->customerUser2)
            ->get(route('portal.credit-payments.proof', $submission))
            ->assertStatus(403);

        // 4. Customers and Riders CANNOT access owner verification routes or approve/reject
        foreach ([$this->customerUser1, $this->riderUser] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get(route('credit-payment-submissions.index'))->assertStatus(403);
            $this->actingAs($nonAdmin)->post(route('credit-payment-submissions.approve', $submission))->assertStatus(403);
            $this->actingAs($nonAdmin)->post(route('credit-payment-submissions.reject', $submission), [
                'rejection_remarks' => 'Unauthorized reject',
            ])->assertStatus(403);
            $this->actingAs($nonAdmin)->get(route('credit-payment-submissions.proof', $submission))->assertStatus(403);
        }

        // 5. Rider and Admin cannot post to customer submission endpoint
        $this->actingAs($this->riderUser)->post(route('portal.credit-payments.store'), [
            'amount' => 100.00,
            'payment_method' => 'GCash',
            'reference_number' => 'RIDER-TRY',
            'proof_of_payment' => $this->fakePngProof(),
        ])->assertStatus(403);

        // 6. Unauthenticated guest redirected to login
        auth()->logout();
        $this->post(route('portal.credit-payments.store'), [])->assertRedirect('/login');
        $this->get(route('credit-payment-submissions.index'))->assertRedirect('/login');
    }
}
