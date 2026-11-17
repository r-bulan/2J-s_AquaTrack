<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCreditPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'in:Cash,GCash,Maya,Bank Transfer'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Payment amount is required.',
            'amount.numeric' => 'Payment amount must be a valid number.',
            'amount.gt' => 'Payment amount must be greater than zero.',
            'payment_method.required' => 'Please select a valid payment method.',
            'payment_method.in' => 'Please select a valid payment method (Cash, GCash, Maya, or Bank Transfer). Credit is not accepted for debt repayments.',
            'payment_date.required' => 'Payment date is required.',
            'payment_date.date' => 'Payment date must be a valid date.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $customer = $this->route('customer');
            if ($customer) {
                // Ensure ledger is loaded
                $ledger = $customer->creditLedger;
                $amountOwed = $ledger ? (float) $ledger->amount_owed : 0.0;

                if ($amountOwed <= 0) {
                    $validator->errors()->add('amount', 'This customer has no outstanding balance.');
                } elseif ($this->filled('amount') && is_numeric($this->amount) && (float) $this->amount > $amountOwed) {
                    $validator->errors()->add('amount', 'Payment cannot be greater than the outstanding balance.');
                }
            }
        });
    }
}
