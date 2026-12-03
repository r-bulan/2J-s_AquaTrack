<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustJugInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'adjustment_type' => [
                'required',
                'string',
                'in:add_stock,remove_stock,marked_damaged,restore_damaged,dispose_damaged,marked_missing,recover_missing',
            ],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'movement_date' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'adjustment_type.required' => 'Please select an adjustment type.',
            'adjustment_type.in' => 'The selected adjustment type is invalid.',
            'quantity.required' => 'Quantity is required.',
            'quantity.integer' => 'Quantity must be a whole number.',
            'quantity.min' => 'Quantity must be at least 1.',
            'reason.required' => 'A reason for the inventory adjustment is required.',
            'reason.min' => 'Reason must be at least 3 characters.',
        ];
    }
}
