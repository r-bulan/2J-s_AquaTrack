<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateDeliveryEtaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $delivery = $this->route('delivery');

        return $this->user() !== null && $delivery !== null && $this->user()->can('updateEta', $delivery);
    }

    public function rules(): array
    {
        return [
            'eta_start' => ['nullable', 'date'],
            'eta_end' => ['nullable', 'date', 'after_or_equal:eta_start'],
            'eta_notes' => ['nullable', 'string', 'max:500'],
            'is_delayed' => ['nullable', 'boolean'],
            'clear_eta' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->filled('eta_end') && !$this->filled('eta_start') && !$this->boolean('clear_eta')) {
                $validator->errors()->add('eta_end', 'An estimated start time is required when specifying an end time.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'eta_end.after_or_equal' => 'Estimated arrival end time must be after or equal to the start time.',
            'eta_notes.max' => 'Delivery notes cannot exceed 500 characters.',
        ];
    }
}
