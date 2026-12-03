<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReconcileJugInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'physical_available_count' => ['required', 'integer', 'min:0'],
            'variance_resolution' => ['required', 'string', 'in:mark_missing,adjust_total,recover_missing'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'movement_date' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'physical_available_count.required' => 'Physical available jug count is required.',
            'physical_available_count.integer' => 'Physical count must be a whole number.',
            'physical_available_count.min' => 'Physical count cannot be negative.',
            'variance_resolution.in' => 'Invalid reconciliation resolution mode.',
            'reason.required' => 'A reconciliation reason or note is required.',
            'reason.min' => 'Reason must be at least 3 characters.',
        ];
    }
}
