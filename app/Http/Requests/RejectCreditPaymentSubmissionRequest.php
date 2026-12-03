<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectCreditPaymentSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'rejection_remarks' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'rejection_remarks.required' => 'Please enter remarks explaining why this payment submission is rejected.',
            'rejection_remarks.min' => 'Rejection remarks must be at least 3 characters.',
        ];
    }
}
