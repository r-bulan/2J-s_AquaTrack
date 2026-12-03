<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentQrCodeRequest;
use App\Http\Requests\UpdatePaymentQrCodeRequest;
use App\Models\PaymentQrCode;
use App\Services\PaymentQrCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PaymentQrCodeController extends Controller
{
    public function __construct(
        protected PaymentQrCodeService $qrCodeService
    ) {}

    public function index()
    {
        $qrCodes = PaymentQrCode::withCount('submissions')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $totalCount = $qrCodes->count();
        $enabledCount = $qrCodes->where('is_enabled', true)->count();
        $disabledCount = $totalCount - $enabledCount;

        return view('payment_qr_codes.index', compact(
            'qrCodes',
            'totalCount',
            'enabledCount',
            'disabledCount'
        ));
    }

    public function store(StorePaymentQrCodeRequest $request)
    {
        $validated = $request->validated();
        $validated['is_enabled'] = $request->has('is_enabled') ? $request->boolean('is_enabled') : true;

        $qrCode = $this->qrCodeService->create(
            $validated,
            $request->file('qr_image'),
            $request->user()
        );

        return back()->with('success', "Payment QR code for {$qrCode->provider_name} uploaded!");
    }

    public function update(UpdatePaymentQrCodeRequest $request, PaymentQrCode $paymentQrCode)
    {
        $validated = $request->validated();
        $validated['is_enabled'] = $request->boolean('is_enabled');

        $updated = $this->qrCodeService->update(
            $paymentQrCode,
            $validated,
            $request->file('qr_image'),
            $request->user()
        );

        return back()->with('success', "Payment QR code for {$updated->provider_name} updated!");
    }

    public function toggle(Request $request, PaymentQrCode $paymentQrCode)
    {
        $updated = $this->qrCodeService->toggleStatus($paymentQrCode, $request->user());
        $stateText = $updated->is_enabled ? 'enabled' : 'disabled';

        return back()->with('success', "{$updated->provider_name} payment option is now {$stateText}.");
    }

    public function destroy(Request $request, PaymentQrCode $paymentQrCode)
    {
        $provider = $paymentQrCode->provider_name;
        $this->qrCodeService->delete($paymentQrCode, $request->user());

        return back()->with('success', "Deleted {$provider} QR code. Existing pending and approved payment records remain preserved.");
    }

    public function showImage(PaymentQrCode $paymentQrCode)
    {
        $path = $this->qrCodeService->resolveSafeImagePath($paymentQrCode);
        $mime = Storage::disk('local')->mimeType($path) ?: ($paymentQrCode->qr_mime_type ?: 'image/png');

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
