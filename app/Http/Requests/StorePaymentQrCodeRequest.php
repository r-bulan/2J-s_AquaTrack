<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentQrCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'provider_name' => ['required', 'string', 'min:2', 'max:100', 'not_in:Credit,credit,CREDIT'],
            'account_name' => ['nullable', 'string', 'max:150'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'qr_image' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:5120', // 5MB max
            ],
            'is_enabled' => ['nullable', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    public function messages(): array
    {
        return [
            'provider_name.required' => 'Payment provider name is required (e.g., GCash, Maya).',
            'provider_name.not_in' => 'Credit cannot be added as an online payment QR option.',
            'qr_image.required' => 'Please upload a payment QR code image.',
            'qr_image.mimes' => 'QR code image must be JPG, JPEG, PNG, or WEBP.',
            'qr_image.mimetypes' => 'Invalid image content type. Upload a valid JPG, PNG, or WEBP image.',
            'qr_image.max' => 'QR code image size must not exceed 5MB.',
        ];
    }
}
