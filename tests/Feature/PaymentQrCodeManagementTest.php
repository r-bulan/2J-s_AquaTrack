<?php

namespace Tests\Feature;

use App\Models\CreditPayment;
use App\Models\CreditPaymentSubmission;
use App\Models\Customer;
use App\Models\PaymentQrCode;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentQrCodeManagementTest extends TestCase
{
    protected User $adminUser;
    protected User $riderUser;
    protected User $customerUser;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->adminUser = User::where('role', 'admin')->first();
        $this->riderUser = User::where('role', 'rider')->first();
        $this->customerUser = User::where('role', 'customer')->first();
        $this->customer = $this->customerUser->customer;
    }

    protected function fakePng(string $name = 'qr_code.png'): UploadedFile
    {
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    protected function setDebt(float $amount): void
    {
        $this->customer->creditLedger->update([
            'amount_owed' => $amount,
            'status' => $amount > 0 ? 'Outstanding' : 'Settled',
        ]);
        $this->customer->refresh();
    }

    public function test_owner_can_upload_payment_qr_code_and_view_management_page(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'GCash',
            'account_name' => 'Two Js Water Station',
            'account_number' => '0917-555-8888',
            'instructions' => 'Scan QR and include your customer name in notes.',
            'qr_image' => $this->fakePng('gcash_qr.png'),
            'is_enabled' => '1',
            'display_order' => 1,
        ]);

        $response->assertSessionHas('success');

        $qr = PaymentQrCode::where('account_number', '0917-555-8888')->first();
        $this->assertNotNull($qr);
        $this->assertEquals('GCash', $qr->provider_name);
        $this->assertEquals('Two Js Water Station', $qr->account_name);
        $this->assertTrue($qr->is_enabled);
        $this->assertStringStartsWith('payment-qr-codes/', $qr->qr_image_path);
        Storage::disk('local')->assertExists($qr->qr_image_path);

        // Management page lists uploaded QR code and image endpoint serves it
        $index = $this->actingAs($this->adminUser)->get(route('payment-qr-codes.index'));
        $index->assertStatus(200);
        $index->assertSee('GCash');
        $index->assertSee('Two Js Water Station');
        $index->assertSee('0917-555-8888');

        $this->actingAs($this->adminUser)->get(route('payment-qr-codes.image', $qr))->assertStatus(200);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Payment QR Code Created',
            'entity_id' => $qr->id,
        ]);
    }

    public function test_owner_can_update_metadata_and_replace_qr_code_image_removing_old_file(): void
    {
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'Maya',
            'account_name' => 'Old Account Name',
            'instructions' => 'Old instructions',
            'qr_image' => $this->fakePng('maya_old.png'),
            'is_enabled' => '1',
        ]);

        $qr = PaymentQrCode::where('account_name', 'Old Account Name')->firstOrFail();
        $oldPath = $qr->qr_image_path;
        Storage::disk('local')->assertExists($oldPath);

        // Update metadata + replace QR image
        $updateResp = $this->actingAs($this->adminUser)->put(route('payment-qr-codes.update', $qr), [
            'provider_name' => 'Maya Business',
            'account_name' => 'Two Js Maya Verified',
            'account_number' => '0918-999-0000',
            'instructions' => 'Updated Maya QR instructions',
            'qr_image' => $this->fakePng('maya_new.png'),
            'is_enabled' => '1',
            'display_order' => 2,
        ]);

        $updateResp->assertSessionHas('success');

        $qr->refresh();
        $this->assertEquals('Maya Business', $qr->provider_name);
        $this->assertEquals('Two Js Maya Verified', $qr->account_name);
        $this->assertEquals('Updated Maya QR instructions', $qr->instructions);
        $this->assertNotEquals($oldPath, $qr->qr_image_path);

        Storage::disk('local')->assertExists($qr->qr_image_path);
        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_owner_can_enable_and_disable_payment_qr_codes(): void
    {
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'BPI QR',
            'account_name' => 'Station BPI',
            'qr_image' => $this->fakePng(),
            'is_enabled' => '1',
        ]);

        $qr = PaymentQrCode::where('provider_name', 'BPI QR')->firstOrFail();
        $this->assertTrue($qr->is_enabled);

        // Toggle off -> disabled
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.toggle', $qr))
            ->assertSessionHas('success');
        $this->assertFalse($qr->fresh()->is_enabled);

        // Toggle on -> enabled
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.toggle', $qr))
            ->assertSessionHas('success');
        $this->assertTrue($qr->fresh()->is_enabled);
    }

    public function test_owner_can_safely_delete_qr_code_while_preserving_pending_and_approved_payment_records(): void
    {
        $this->setDebt(800.00);

        // Upload custom QR code
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'GoTyme Bank',
            'account_name' => 'Two Js GoTyme',
            'qr_image' => $this->fakePng('gotyme.png'),
            'is_enabled' => '1',
        ]);
        $qr = PaymentQrCode::where('provider_name', 'GoTyme Bank')->firstOrFail();
        $qrFilePath = $qr->qr_image_path;

        // Customer submits two payments using this QR code
        $this->actingAs($this->customerUser)->post(route('portal.credit-payments.store'), [
            'payment_qr_code_id' => $qr->id,
            'amount' => 250.00,
            'reference_number' => 'GOTYME-APPROVED-01',
            'proof_of_payment' => $this->fakePng('proof1.png'),
        ])->assertSessionHas('success');

        $this->actingAs($this->customerUser)->post(route('portal.credit-payments.store'), [
            'payment_qr_code_id' => $qr->id,
            'amount' => 150.00,
            'reference_number' => 'GOTYME-PENDING-02',
            'proof_of_payment' => $this->fakePng('proof2.png'),
        ])->assertSessionHas('success');

        $approvedSub = CreditPaymentSubmission::where('reference_number', 'GOTYME-APPROVED-01')->firstOrFail();
        $pendingSub = CreditPaymentSubmission::where('reference_number', 'GOTYME-PENDING-02')->firstOrFail();

        // Owner approves first submission before deleting QR code
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.approve', $approvedSub))
            ->assertSessionHas('success');

        // Owner deletes the obsolete QR code
        $this->actingAs($this->adminUser)->delete(route('payment-qr-codes.destroy', $qr))
            ->assertSessionHas('success');

        $this->assertNull(PaymentQrCode::find($qr->id));
        Storage::disk('local')->assertMissing($qrFilePath);

        // BOTH approved and pending submissions are preserved (payment_qr_code_id nullified cleanly)
        $approvedSub->refresh();
        $pendingSub->refresh();
        $this->assertNotNull($approvedSub);
        $this->assertEquals(CreditPaymentSubmission::STATUS_APPROVED, $approvedSub->status);
        $this->assertNull($approvedSub->payment_qr_code_id);
        $this->assertNotNull($approvedSub->creditPayment);

        $this->assertNotNull($pendingSub);
        $this->assertEquals(CreditPaymentSubmission::STATUS_PENDING, $pendingSub->status);
        $this->assertNull($pendingSub->payment_qr_code_id);
        $this->assertEquals('GoTyme Bank', $pendingSub->payment_method);

        // Pending submission from the deleted QR code can still be approved cleanly!
        $this->actingAs($this->adminUser)->post(route('credit-payment-submissions.approve', $pendingSub))
            ->assertSessionHas('success');

        $pendingSub->refresh();
        $this->assertEquals(CreditPaymentSubmission::STATUS_APPROVED, $pendingSub->status);
        $this->customer->refresh();
        $this->assertEquals(400.00, (float) $this->customer->creditLedger->amount_owed); // 800 - 250 - 150
    }

    public function test_customer_sees_only_enabled_qr_codes_with_instructions_and_can_submit_without_reference_number(): void
    {
        $this->setDebt(500.00);

        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'GCash Express',
            'account_name' => 'Juan Owner GCash',
            'account_number' => '0917-111-2222',
            'instructions' => 'Send exact pesos and attach screenshot.',
            'qr_image' => $this->fakePng('enabled_gcash.png'),
            'is_enabled' => '1',
        ]);

        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'Hidden Old Bank',
            'account_name' => 'Do Not Show Account',
            'instructions' => 'Secret hidden instruction',
            'qr_image' => $this->fakePng('disabled_bank.png'),
            'is_enabled' => '0',
        ]);

        $hiddenQr = PaymentQrCode::where('provider_name', 'Hidden Old Bank')->firstOrFail();
        $this->assertFalse($hiddenQr->is_enabled);

        $enabledQr = PaymentQrCode::where('provider_name', 'GCash Express')->firstOrFail();

        // Clear admin session flash before customer visits portal
        $this->flushSession();

        // Customer portal shows enabled QR info, hides disabled QR
        $portal = $this->actingAs($this->customerUser)->get('/portal');
        $portal->assertStatus(200);
        $portal->assertSee('GCash Express');
        $portal->assertSee('Juan Owner GCash');
        $portal->assertSee('0917-111-2222');
        $portal->assertSee('Send exact pesos and attach screenshot.');
        $portal->assertDontSee('Hidden Old Bank');
        $portal->assertDontSee('Do Not Show Account');

        // Customer can access enabled QR image
        $this->actingAs($this->customerUser)->get(route('portal.payment-qr-codes.image', $enabledQr))
            ->assertStatus(200);

        // Customer submits payment selecting enabled QR, WITHOUT optional reference number
        $submitResp = $this->actingAs($this->customerUser)->post(route('portal.credit-payments.store'), [
            'payment_qr_code_id' => $enabledQr->id,
            'amount' => 250.00,
            'reference_number' => '',
            'proof_of_payment' => $this->fakePng('my_proof.png'),
        ]);
        $submitResp->assertRedirect(route('portal.index', ['tab' => 'home']));
        $submitResp->assertSessionHas('success');

        $submission = CreditPaymentSubmission::where('payment_qr_code_id', $enabledQr->id)->latest('id')->first();
        $this->assertNotNull($submission);
        $this->assertEquals('GCash Express', $submission->payment_method);
        $this->assertNull($submission->reference_number);
        $this->assertEquals(CreditPaymentSubmission::STATUS_PENDING, $submission->status);
    }

    public function test_customer_cannot_view_disabled_qr_code_or_submit_using_disabled_qr_option(): void
    {
        $this->setDebt(500.00);

        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'Disabled QR Provider',
            'qr_image' => $this->fakePng(),
            'is_enabled' => '0',
        ]);
        $disabledQr = PaymentQrCode::where('provider_name', 'Disabled QR Provider')->firstOrFail();
        $this->assertFalse($disabledQr->is_enabled);

        // Customer blocked from fetching disabled QR image (403)
        $this->actingAs($this->customerUser)
            ->get(route('portal.payment-qr-codes.image', $disabledQr))
            ->assertStatus(403);

        // Customer blocked from submitting payment referencing disabled QR
        $this->actingAs($this->customerUser)->post(route('portal.credit-payments.store'), [
            'payment_qr_code_id' => $disabledQr->id,
            'amount' => 100.00,
            'proof_of_payment' => $this->fakePng(),
        ])->assertSessionHasErrors(['payment_qr_code_id']);
    }

    public function test_invalid_qr_code_files_and_credit_provider_name_are_rejected(): void
    {
        // 1. Missing QR image on upload
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'GCash',
        ])->assertSessionHasErrors(['qr_image']);

        // 2. Non-image files (.php, .pdf, .txt) rejected
        $phpFile = UploadedFile::fake()->createWithContent('shell.php', '<?php phpinfo(); ?>');
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'GCash',
            'qr_image' => $phpFile,
        ])->assertSessionHasErrors(['qr_image']);

        $pdfFile = UploadedFile::fake()->createWithContent('qr.pdf', "%PDF-1.4\n%%EOF");
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'GCash',
            'qr_image' => $pdfFile,
        ])->assertSessionHasErrors(['qr_image']);

        // 3. Oversized file (> 5MB) rejected
        $hugeImg = UploadedFile::fake()->create('huge_qr.png', 6000, 'image/png');
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'GCash',
            'qr_image' => $hugeImg,
        ])->assertSessionHasErrors(['qr_image']);

        // 4. 'Credit' rejected as QR provider name
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'Credit',
            'qr_image' => $this->fakePng(),
        ])->assertSessionHasErrors(['provider_name']);
    }

    public function test_unauthorized_users_cannot_manage_payment_qr_codes(): void
    {
        $this->actingAs($this->adminUser)->post(route('payment-qr-codes.store'), [
            'provider_name' => 'Test Auth QR',
            'qr_image' => $this->fakePng(),
            'is_enabled' => '1',
        ]);
        $qr = PaymentQrCode::where('provider_name', 'Test Auth QR')->firstOrFail();

        // Rider & Customer forbidden (403)
        foreach ([$this->riderUser, $this->customerUser] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get(route('payment-qr-codes.index'))->assertStatus(403);
            $this->actingAs($nonAdmin)->post(route('payment-qr-codes.store'), [
                'provider_name' => 'Unauthorized',
                'qr_image' => $this->fakePng(),
            ])->assertStatus(403);
            $this->actingAs($nonAdmin)->put(route('payment-qr-codes.update', $qr), [
                'provider_name' => 'Hacked',
            ])->assertStatus(403);
            $this->actingAs($nonAdmin)->post(route('payment-qr-codes.toggle', $qr))->assertStatus(403);
            $this->actingAs($nonAdmin)->delete(route('payment-qr-codes.destroy', $qr))->assertStatus(403);
            $this->actingAs($nonAdmin)->get(route('payment-qr-codes.image', $qr))->assertStatus(403);
        }

        // Unauthenticated guest redirected to login
        auth()->logout();
        $this->get(route('payment-qr-codes.index'))->assertRedirect('/login');
        $this->get(route('portal.payment-qr-codes.image', $qr))->assertRedirect('/login');
    }
}
