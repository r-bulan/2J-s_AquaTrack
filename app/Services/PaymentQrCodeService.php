<?php

namespace App\Services;

use App\Models\PaymentQrCode;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentQrCodeService
{
    public function __construct(
        protected ActivityLogService $activityLogService
    ) {}

    /**
     * Upload and create a new owner payment QR code option.
     *
     * @throws ValidationException
     */
    public function create(array $data, UploadedFile $image, User $owner): PaymentQrCode
    {
        $provider = trim((string) ($data['provider_name'] ?? ''));
        if ($provider === '' || strcasecmp($provider, 'Credit') === 0) {
            throw ValidationException::withMessages([
                'provider_name' => ['Please enter a valid online payment provider (Credit is not permitted).'],
            ]);
        }

        $storedPath = $this->storeQrImage($image);

        try {
            return DB::transaction(function () use ($data, $image, $owner, $provider, $storedPath) {
                $qr = PaymentQrCode::create([
                    'provider_name' => $provider,
                    'account_name' => !empty($data['account_name']) ? trim((string) $data['account_name']) : null,
                    'account_number' => !empty($data['account_number']) ? trim((string) $data['account_number']) : null,
                    'instructions' => !empty($data['instructions']) ? trim((string) $data['instructions']) : null,
                    'qr_image_path' => $storedPath,
                    'qr_original_name' => Str::limit(basename((string) $image->getClientOriginalName()), 240, ''),
                    'qr_mime_type' => $image->getMimeType() ?: $image->getClientMimeType(),
                    'qr_size' => $image->getSize(),
                    'is_enabled' => isset($data['is_enabled']) ? (bool) $data['is_enabled'] : true,
                    'display_order' => (int) ($data['display_order'] ?? 0),
                    'created_by' => $owner->id,
                    'updated_by' => $owner->id,
                ]);

                $this->activityLogService->log(
                    action: 'Payment QR Code Created',
                    entityType: 'PaymentQrCode',
                    entityId: $qr->id,
                    description: sprintf('Added payment QR option: %s (%s)', $qr->provider_name, $qr->is_enabled ? 'Enabled' : 'Disabled'),
                    newValues: [
                        'provider_name' => $qr->provider_name,
                        'account_name' => $qr->account_name,
                        'is_enabled' => $qr->is_enabled,
                    ]
                );

                return $qr;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath);
            throw $e;
        }
    }

    /**
     * Update an existing payment QR code's details and optionally replace its QR image.
     *
     * @throws ValidationException
     */
    public function update(PaymentQrCode $qrCode, array $data, ?UploadedFile $newImage, User $owner): PaymentQrCode
    {
        $provider = trim((string) ($data['provider_name'] ?? ''));
        if ($provider === '' || strcasecmp($provider, 'Credit') === 0) {
            throw ValidationException::withMessages([
                'provider_name' => ['Please enter a valid online payment provider (Credit is not permitted).'],
            ]);
        }

        $oldPath = $qrCode->qr_image_path;
        $newPath = $newImage ? $this->storeQrImage($newImage) : null;

        try {
            $updated = DB::transaction(function () use ($qrCode, $data, $newImage, $owner, $provider, $newPath) {
                $oldValues = [
                    'provider_name' => $qrCode->provider_name,
                    'account_name' => $qrCode->account_name,
                    'is_enabled' => $qrCode->is_enabled,
                ];

                $payload = [
                    'provider_name' => $provider,
                    'account_name' => !empty($data['account_name']) ? trim((string) $data['account_name']) : null,
                    'account_number' => !empty($data['account_number']) ? trim((string) $data['account_number']) : null,
                    'instructions' => !empty($data['instructions']) ? trim((string) $data['instructions']) : null,
                    'is_enabled' => isset($data['is_enabled']) ? (bool) $data['is_enabled'] : $qrCode->is_enabled,
                    'display_order' => isset($data['display_order']) ? (int) $data['display_order'] : $qrCode->display_order,
                    'updated_by' => $owner->id,
                ];

                if ($newPath && $newImage) {
                    $payload['qr_image_path'] = $newPath;
                    $payload['qr_original_name'] = Str::limit(basename((string) $newImage->getClientOriginalName()), 240, '');
                    $payload['qr_mime_type'] = $newImage->getMimeType() ?: $newImage->getClientMimeType();
                    $payload['qr_size'] = $newImage->getSize();
                }

                $qrCode->update($payload);

                $this->activityLogService->log(
                    action: 'Payment QR Code Updated',
                    entityType: 'PaymentQrCode',
                    entityId: $qrCode->id,
                    description: sprintf(
                        'Updated payment QR option: %s%s',
                        $qrCode->provider_name,
                        $newPath ? ' (QR image replaced)' : ''
                    ),
                    oldValues: $oldValues,
                    newValues: [
                        'provider_name' => $qrCode->provider_name,
                        'account_name' => $qrCode->account_name,
                        'is_enabled' => $qrCode->is_enabled,
                        'image_replaced' => (bool) $newPath,
                    ]
                );

                return $qrCode->fresh();
            });
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $e;
        }

        // Safely remove old QR image only after DB transaction succeeds
        if ($newPath && $oldPath && $oldPath !== $newPath && str_starts_with($oldPath, 'payment-qr-codes/')) {
            Storage::disk('local')->delete($oldPath);
        }

        return $updated;
    }

    /**
     * Enable or disable an owner payment QR code option.
     */
    public function toggleStatus(PaymentQrCode $qrCode, User $owner): PaymentQrCode
    {
        return DB::transaction(function () use ($qrCode, $owner) {
            $oldState = $qrCode->is_enabled;
            $newState = !$oldState;

            $qrCode->update([
                'is_enabled' => $newState,
                'updated_by' => $owner->id,
            ]);

            $this->activityLogService->log(
                action: 'Payment QR Code Status Changed',
                entityType: 'PaymentQrCode',
                entityId: $qrCode->id,
                description: sprintf(
                    '%s payment QR option: %s',
                    $newState ? 'Enabled' : 'Disabled',
                    $qrCode->provider_name
                ),
                oldValues: ['is_enabled' => $oldState],
                newValues: ['is_enabled' => $newState]
            );

            return $qrCode->fresh();
        });
    }

    /**
     * Safely delete an obsolete QR code without deleting historical payment submissions.
     * `credit_payment_submissions.payment_qr_code_id` is set to NULL via ON DELETE SET NULL.
     */
    public function delete(PaymentQrCode $qrCode, User $owner): void
    {
        $oldPath = $qrCode->qr_image_path;
        $snapshot = [
            'id' => $qrCode->id,
            'provider_name' => $qrCode->provider_name,
            'account_name' => $qrCode->account_name,
        ];

        DB::transaction(function () use ($qrCode, $owner, $snapshot) {
            $qrCode->delete();

            $this->activityLogService->log(
                action: 'Payment QR Code Deleted',
                entityType: 'PaymentQrCode',
                entityId: $snapshot['id'],
                description: sprintf(
                    'Deleted payment QR option: %s (%s). Historical payment submissions preserved.',
                    $snapshot['provider_name'],
                    $snapshot['account_name'] ?? 'No account name'
                ),
                oldValues: $snapshot,
                newValues: ['deleted_by' => $owner->name]
            );
        });

        if ($oldPath && str_starts_with($oldPath, 'payment-qr-codes/')) {
            Storage::disk('local')->delete($oldPath);
        }
    }

    /**
     * Validate and resolve a safe private QR image path on the 'local' disk.
     */
    public function resolveSafeImagePath(PaymentQrCode $qrCode): string
    {
        $path = (string) $qrCode->qr_image_path;

        if (
            $path === ''
            || !str_starts_with($path, 'payment-qr-codes/')
            || str_contains($path, '..')
            || str_contains($path, "\0")
            || !Storage::disk('local')->exists($path)
        ) {
            abort(404, 'Payment QR code image not found.');
        }

        return $path;
    }

    protected function storeQrImage(UploadedFile $image): string
    {
        $ext = strtolower((string) ($image->guessExtension() ?: $image->getClientOriginalExtension()));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                'qr_image' => ['Invalid QR image format. Allowed formats: JPG, JPEG, PNG, or WEBP.'],
            ]);
        }

        $filename = Str::uuid()->toString() . '.' . $ext;
        $storedPath = $image->storeAs('payment-qr-codes', $filename, 'local');
        if (!$storedPath) {
            throw ValidationException::withMessages([
                'qr_image' => ['Failed to store uploaded QR image. Please try again.'],
            ]);
        }

        return $storedPath;
    }
}
