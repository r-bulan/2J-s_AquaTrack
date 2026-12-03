<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarkPayrollPaidRequest;
use App\Http\Requests\StorePayrollRequest;
use App\Http\Requests\UpdatePayrollRequest;
use App\Models\Payroll;
use App\Models\Rider;
use App\Models\User;
use App\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PayrollController extends Controller
{
    public function __construct(
        protected PayrollService $payrollService
    ) {}

    public function index(Request $request)
    {
        $status = $request->query('status', 'All');
        $search = $request->query('search');
        $periodStart = $request->query('period_start');
        $periodEnd = $request->query('period_end');

        $query = Payroll::with(['rider', 'user', 'transaction', 'paidBy'])
            ->orderBy('period_end', 'desc')
            ->orderBy('id', 'desc');

        if ($status && in_array($status, [Payroll::STATUS_UNPAID, Payroll::STATUS_PAID], true)) {
            $query->where('status', $status);
        }

        if ($periodStart) {
            $query->whereDate('period_end', '>=', $periodStart);
        }

        if ($periodEnd) {
            $query->whereDate('period_start', '<=', $periodEnd);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('employee_name', 'like', "%{$search}%")
                    ->orWhere('employee_role', 'like', "%{$search}%")
                    ->orWhere('payroll_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('period_label', 'like', "%{$search}%");
            });
        }

        $payrolls = $query->paginate(15)->withQueryString();

        $totalPaidNet = (float) Payroll::where('status', Payroll::STATUS_PAID)->sum('net_pay');
        $paidCount = Payroll::where('status', Payroll::STATUS_PAID)->count();
        $totalUnpaidNet = (float) Payroll::where('status', Payroll::STATUS_UNPAID)->sum('net_pay');
        $unpaidCount = Payroll::where('status', Payroll::STATUS_UNPAID)->count();

        $riders = Rider::with('user')->orderBy('name')->get();
        $staffUsers = User::whereIn('role', ['admin', 'rider'])->orderBy('name')->get();

        return view('payrolls.index', compact(
            'payrolls',
            'status',
            'search',
            'periodStart',
            'periodEnd',
            'totalPaidNet',
            'paidCount',
            'totalUnpaidNet',
            'unpaidCount',
            'riders',
            'staffUsers'
        ));
    }

    public function store(StorePayrollRequest $request)
    {
        try {
            $payroll = $this->payrollService->create($request->validated(), Auth::user());

            return redirect()
                ->route('payrolls.show', $payroll)
                ->with('success', "Payroll {$payroll->payroll_number} for {$payroll->employee_name} ({$payroll->status}) created successfully!");
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function show(Payroll $payroll)
    {
        $payroll->load(['rider', 'user', 'transaction', 'paidBy', 'creator', 'updater']);

        return view('payrolls.show', compact('payroll'));
    }

    public function update(UpdatePayrollRequest $request, Payroll $payroll)
    {
        try {
            $updated = $this->payrollService->update($payroll, $request->validated(), Auth::user());

            return redirect()
                ->route('payrolls.show', $updated)
                ->with('success', "Payroll {$updated->payroll_number} updated successfully!");
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function markPaid(MarkPayrollPaidRequest $request, Payroll $payroll)
    {
        try {
            $paid = $this->payrollService->markAsPaid($payroll, $request->validated(), Auth::user());

            return back()->with(
                'success',
                "Payroll {$paid->payroll_number} marked Paid (₱" . number_format((float) $paid->net_pay, 2) . ") and recorded in Finance expenses."
            );
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function reopen(Request $request, Payroll $payroll)
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $reopened = $this->payrollService->reopen($payroll, $validated['reason'] ?? null, Auth::user());

            return back()->with(
                'success',
                "Payroll {$reopened->payroll_number} reopened as Unpaid. Any linked financial expense was reversed."
            );
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function exportPdf(Payroll $payroll)
    {
        $payroll->load(['rider', 'user', 'transaction', 'paidBy', 'creator']);
        $generatedAt = now()->format('F d, Y h:i A');

        $pdf = Pdf::loadView('payrolls.pdf', compact('payroll', 'generatedAt'));
        $filename = 'payroll_' . strtolower(preg_replace('/[^A-Za-z0-9\-]/', '_', $payroll->payroll_number)) . '.pdf';

        return $pdf->download($filename);
    }
}
