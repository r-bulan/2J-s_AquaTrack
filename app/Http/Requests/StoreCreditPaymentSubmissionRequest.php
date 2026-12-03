<?php

namespace App\Http\Requests;

use App\Models\CreditPaymentSubmission;
use App\Models\PaymentQrCode;
use Illuminate\Foundation\Http\FormRequest;

class StoreCreditPaymentSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()
            && $this->user()->isCustomer()
            && $this->user()->customer !== null;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_qr_code_id' => ['nullable', 'integer', 'exists:payment_qr_codes,id'],
            'payment_method' => ['required_without:payment_qr_code_id', 'nullable', 'string', 'max:100', 'not_in:Credit,credit,CREDIT'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'proof_of_payment' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'mimetypes:image/jpeg,image/png,image/webp,application/pdf',
                'max:5120', // 5MB max
            ],
            'customer_notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Payment amount is required.',
            'amount.numeric' => 'Payment amount must be a valid number.',
            'amount.gt' => 'Payment amount must be greater than zero.',
            'payment_method.required_without' => 'Please select an online payment option.',
            'payment_method.not_in' => 'Credit cannot be used as an online repayment method.',
            'proof_of_payment.required' => 'Please upload proof of payment (screenshot or receipt).',
            'proof_of_payment.mimes' => 'Proof of payment must be a JPG, JPEG, PNG, WEBP image, or PDF document.',
            'proof_of_payment.mimetypes' => 'Invalid file content type. Upload a valid JPG, PNG, WEBP image, or PDF.',
            'proof_of_payment.max' => 'Proof of payment file size must not exceed 5MB.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->filled('payment_qr_code_id')) {
                $qr = PaymentQrCode::find($this->input('payment_qr_code_id'));
                if (!$qr || !$qr->is_enabled) {
                    $validator->errors()->add('payment_qr_code_id', 'The selected payment option is currently unavailable or disabled.');
                }
            } elseif ($this->filled('payment_method')) {
                $method = trim((string) $this->input('payment_method'));
                $matchesEnabledQr = PaymentQrCode::where('is_enabled', true)
                    ->where('provider_name', $method)
                    ->exists();

                if (!in_array($method, CreditPaymentSubmission::ONLINE_METHODS, true) && !$matchesEnabledQr) {
                    $validator->errors()->add('payment_method', 'Please select a valid enabled online payment method.');
                }
            }

            $customer = $this->user()?->customer;
            if (!$customer) {
                return;
            }

            $ledger = $customer->creditLedger;
            $amountOwed = $ledger ? (float) $ledger->amount_owed : 0.0;

            if ($amountOwed <= 0) {
                $validator->errors()->add('amount', 'You currently have no outstanding credit balance.');
            } elseif ($this->filled('amount') && is_numeric($this->amount)) {
                $submittedStr = number_format((float) $this->amount, 2, '.', '');
                $owedStr = number_format($amountOwed, 2, '.', '');
                if (bccomp($submittedStr, $owedStr, 2) === 1) {
                    $validator->errors()->add('amount', 'Payment amount cannot exceed your current outstanding balance.');
                }
            }
        });
    }
}
