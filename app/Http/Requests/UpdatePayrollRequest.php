<?php

namespace App\Http\Requests;

use App\Models\Payroll;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePayrollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        /** @var Payroll|null $payroll */
        $payroll = $this->route('payroll');
        $isPaid = $payroll && $payroll->isPaid();

        return [
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'period_label' => ['nullable', 'string', 'max:120'],
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'additional_compensation' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'additional_compensation_notes' => ['nullable', 'string', 'max:255'],
            'deductions' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'deduction_notes' => ['nullable', 'string', 'max:255'],
            'payment_date' => [$isPaid ? 'required' : 'nullable', 'date'],
            'payment_method' => [$isPaid ? 'required' : 'nullable', Rule::in(Payroll::PAYMENT_METHODS)],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'allow_duplicate' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->any()) {
                return;
            }

            $basic = number_format((float) $this->input('basic_salary', 0), 2, '.', '');
            $additional = number_format((float) ($this->input('additional_compensation') ?: 0), 2, '.', '');
            $deductions = number_format((float) ($this->input('deductions') ?: 0), 2, '.', '');

            $gross = bcadd($basic, $additional, 2);
            $net = bcsub($gross, $deductions, 2);

            if (bccomp($deductions, $gross, 2) > 0) {
                $validator->errors()->add('deductions', 'Deductions cannot exceed gross pay (basic salary + additional compensation).');
                return;
            }

            if (bccomp($net, '0.00', 2) <= 0) {
                $validator->errors()->add('basic_salary', 'Net pay must be greater than zero.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'period_end.after_or_equal' => 'Salary period end date must be on or after the start date.',
            'payment_method.in' => 'Payment method must be Cash, GCash, Maya, or Bank Transfer.',
        ];
    }
}
