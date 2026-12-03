<?php

namespace App\Http\Requests;

use App\Models\Payroll;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePayrollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'payee_type' => ['required', Rule::in([Payroll::PAYEE_RIDER, Payroll::PAYEE_USER, Payroll::PAYEE_STAFF])],
            'rider_id' => ['nullable', 'required_if:payee_type,rider', 'exists:riders,id'],
            'user_id' => ['nullable', 'required_if:payee_type,user', 'exists:users,id'],
            'employee_name' => ['nullable', 'required_if:payee_type,staff', 'string', 'max:150'],
            'employee_role' => ['nullable', 'string', 'max:80'],
            'employee_contact' => ['nullable', 'string', 'max:120'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'period_label' => ['nullable', 'string', 'max:120'],
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'additional_compensation' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'additional_compensation_notes' => ['nullable', 'string', 'max:255'],
            'deductions' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'deduction_notes' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in([Payroll::STATUS_UNPAID, Payroll::STATUS_PAID])],
            'payment_date' => ['nullable', 'required_if:status,Paid', 'date'],
            'payment_method' => ['nullable', 'required_if:status,Paid', Rule::in(Payroll::PAYMENT_METHODS)],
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

            if ($this->input('payee_type') === Payroll::PAYEE_USER && $this->filled('user_id')) {
                $targetUser = User::find($this->input('user_id'));
                if ($targetUser && $targetUser->isCustomer()) {
                    $validator->errors()->add('user_id', 'Customers cannot be selected as payroll employees.');
                }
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
