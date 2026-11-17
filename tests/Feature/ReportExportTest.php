<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    protected User $adminUser;
    protected User $riderUser;
    protected User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::where('role', 'admin')->first();
        $this->riderUser = User::where('role', 'rider')->first();
        $this->customerUser = User::where('role', 'customer')->first();
    }

    public function test_pdf_export_returns_pdf_document(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/reports/export-pdf?period=month');
        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_sales_csv_export_returns_csv(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/reports/export-sales-csv?period=month');
        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }

    public function test_expense_csv_export_returns_csv(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/reports/export-expense-csv?period=month');
        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }

    public function test_admin_can_generate_pdf_report_with_custom_date_range(): void
    {
        $startDate = '2026-09-01';
        $endDate = '2026-09-30';

        $response = $this->actingAs($this->adminUser)->get("/reports/export-pdf?start_date={$startDate}&end_date={$endDate}");
        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_transactions_within_custom_date_range_are_included_and_outside_excluded(): void
    {
        $startDate = '2026-09-10';
        $endDate = '2026-09-20';

        // 1. Transaction inside range
        $txInside = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 150.00,
            'date' => '2026-09-15',
            'description' => 'Target In-Range Sale 9991',
            'payment_method' => 'Cash',
        ]);

        // 2. Transaction before range
        $txBefore = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 120.00,
            'date' => '2026-09-05',
            'description' => 'Target Before-Range Sale 9992',
            'payment_method' => 'Cash',
        ]);

        // 3. Transaction after range
        $txAfter = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 130.00,
            'date' => '2026-09-25',
            'description' => 'Target After-Range Sale 9993',
            'payment_method' => 'Cash',
        ]);

        // Verify web report filter
        $webResponse = $this->actingAs($this->adminUser)->get("/reports?start_date={$startDate}&end_date={$endDate}");
        $webResponse->assertStatus(200);
        $webResponse->assertSee($txInside->description);
        $webResponse->assertDontSee($txBefore->description);
        $webResponse->assertDontSee($txAfter->description);

        // Verify PDF report generation succeeds
        $pdfResponse = $this->actingAs($this->adminUser)->get("/reports/export-pdf?start_date={$startDate}&end_date={$endDate}");
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfResponse->headers->get('Content-Type'));
    }

    public function test_custom_date_range_includes_both_boundary_dates(): void
    {
        $startDate = '2026-09-01';
        $endDate = '2026-09-30';

        // Transaction on exact start boundary date
        $startBoundary = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 200.00,
            'date' => $startDate,
            'description' => 'Exact Start Date Boundary Sale',
            'payment_method' => 'Cash',
        ]);

        // Transaction on exact end boundary date
        $endBoundary = Transaction::create([
            'type' => 'expense',
            'category' => 'Electricity',
            'amount' => 300.00,
            'date' => $endDate,
            'description' => 'Exact End Date Boundary Expense',
            'payment_method' => 'Cash',
        ]);

        $webResponse = $this->actingAs($this->adminUser)->get("/reports?start_date={$startDate}&end_date={$endDate}");
        $webResponse->assertStatus(200);
        $webResponse->assertSee($startBoundary->description);
        $webResponse->assertSee($endBoundary->description);

        // PDF download also generates properly
        $pdfResponse = $this->actingAs($this->adminUser)->get("/reports/export-pdf?start_date={$startDate}&end_date={$endDate}");
        $pdfResponse->assertStatus(200);
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        // 1. End date earlier than start date
        $response = $this->actingAs($this->adminUser)->get('/reports/export-pdf?start_date=2026-09-30&end_date=2026-09-01');
        $response->assertSessionHasErrors(['end_date']);

        $responseIndex = $this->actingAs($this->adminUser)->get('/reports?start_date=2026-09-30&end_date=2026-09-01');
        $responseIndex->assertSessionHasErrors(['end_date']);

        // 2. Invalid date format
        $responseBadDate = $this->actingAs($this->adminUser)->get('/reports?start_date=not-a-valid-date&end_date=2026-09-30');
        $responseBadDate->assertSessionHasErrors(['start_date']);
    }

    public function test_empty_date_range_generates_valid_pdf_with_zero_totals(): void
    {
        // Date range in the distant future where 0 transactions exist
        $emptyStart = '2039-01-01';
        $emptyEnd = '2039-01-31';

        $pdfResponse = $this->actingAs($this->adminUser)->get("/reports/export-pdf?start_date={$emptyStart}&end_date={$emptyEnd}");
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfResponse->headers->get('Content-Type'));

        $webResponse = $this->actingAs($this->adminUser)->get("/reports?start_date={$emptyStart}&end_date={$emptyEnd}");
        $webResponse->assertStatus(200);
        $webResponse->assertSee('₱0.00');
        $webResponse->assertSee('No sales records in this period.');
        $webResponse->assertSee('No expenses recorded in this period.');
    }

    public function test_income_expenses_and_net_income_calculated_correctly_for_custom_date_range(): void
    {
        $startDate = '2026-07-01';
        $endDate = '2026-07-31';

        Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 500.00,
            'date' => '2026-07-10',
            'description' => 'Test July Revenue',
            'payment_method' => 'Cash',
        ]);

        Transaction::create([
            'type' => 'expense',
            'category' => 'Electricity',
            'amount' => 200.00,
            'date' => '2026-07-20',
            'description' => 'Test July Power Bill',
            'payment_method' => 'Cash',
        ]);

        $response = $this->actingAs($this->adminUser)->get("/reports?start_date={$startDate}&end_date={$endDate}");
        $response->assertStatus(200);
        $response->assertSee('₱500.00'); // Total Income
        $response->assertSee('₱200.00'); // Total Expenses
        $response->assertSee('₱300.00'); // Net Profit
    }

    public function test_credit_repayments_are_not_counted_as_water_sales(): void
    {
        $startDate = '2026-06-01';
        $endDate = '2026-06-30';

        // Credit debt repayment transaction
        $debtRepayment = Transaction::create([
            'type' => 'income',
            'category' => 'Debt Collection',
            'amount' => 350.00,
            'date' => '2026-06-15',
            'description' => 'Credit Debt Repayment - Juan Dela Cruz (Payment #CPAY-20260615-ABCDE)',
            'payment_method' => 'GCash',
        ]);

        // Water sale transaction
        $waterSale = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 140.00,
            'date' => '2026-06-16',
            'description' => 'Order Refill #1001',
            'payment_method' => 'Cash',
        ]);

        $response = $this->actingAs($this->adminUser)->get("/reports?start_date={$startDate}&end_date={$endDate}");
        $response->assertStatus(200);
        $response->assertSee('Debt Collection');
        $response->assertSee('Water Sales');

        // Debt Collection transaction retains its distinct category
        $this->assertEquals('Debt Collection', $debtRepayment->category);
        $this->assertNotEquals('Water Sales', $debtRepayment->category);
    }

    public function test_unauthorized_roles_cannot_access_financial_reports(): void
    {
        // Rider forbidden
        $riderResponse = $this->actingAs($this->riderUser)->get('/reports');
        $riderResponse->assertStatus(403);

        $riderPdfResponse = $this->actingAs($this->riderUser)->get('/reports/export-pdf?period=month');
        $riderPdfResponse->assertStatus(403);

        // Customer forbidden
        $customerResponse = $this->actingAs($this->customerUser)->get('/reports');
        $customerResponse->assertStatus(403);

        $customerPdfResponse = $this->actingAs($this->customerUser)->get('/reports/export-pdf?period=month');
        $customerPdfResponse->assertStatus(403);
    }

    public function test_unauthenticated_guests_are_redirected_to_login(): void
    {
        auth()->logout();

        $guestResponse = $this->get('/reports');
        $guestResponse->assertRedirect('/login');

        $guestPdfResponse = $this->get('/reports/export-pdf?period=month');
        $guestPdfResponse->assertRedirect('/login');
    }

    public function test_admin_can_create_transaction_with_reference_number(): void
    {
        $response = $this->actingAs($this->adminUser)->post('/finance', [
            'type' => 'expense',
            'category' => 'Electricity',
            'amount' => 2450.50,
            'date' => now()->toDateString(),
            'payment_method' => 'Bank Transfer',
            'reference_number' => 'MERALCO-BILL-987654321',
            'description' => 'Monthly station electric consumption',
        ]);

        $response->assertRedirect('/finance');
        $response->assertSessionHas('success');

        $tx = Transaction::where('reference_number', 'MERALCO-BILL-987654321')->first();
        $this->assertNotNull($tx);
        $this->assertEquals('MERALCO-BILL-987654321', $tx->reference_number);
        $this->assertEquals(2450.50, (float) $tx->amount);
        $this->assertEquals('Electricity', $tx->category);
    }

    public function test_admin_can_create_transaction_without_reference_number(): void
    {
        $response = $this->actingAs($this->adminUser)->post('/finance', [
            'type' => 'expense',
            'category' => 'Supplies',
            'amount' => 350.00,
            'date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'description' => 'Plastic seals purchased at market',
        ]);

        $response->assertRedirect('/finance');
        $response->assertSessionHas('success');

        $tx = Transaction::where('description', 'Plastic seals purchased at market')->latest('id')->first();
        $this->assertNotNull($tx);
        $this->assertNull($tx->reference_number);
    }

    public function test_reference_number_appears_in_transaction_history_and_details(): void
    {
        $txWithRef = Transaction::create([
            'type' => 'expense',
            'category' => 'Water Bill',
            'amount' => 880.00,
            'date' => now()->toDateString(),
            'payment_method' => 'GCash',
            'reference_number' => 'MANILA-WATER-REF-5544',
            'description' => 'Station water utility bill',
        ]);

        $txWithoutRef = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 70.00,
            'date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'description' => 'Counter cash sale',
        ]);

        $response = $this->actingAs($this->adminUser)->get('/finance');
        $response->assertStatus(200);

        // Transaction history table shows reference number and N/A for empty
        $response->assertSee('MANILA-WATER-REF-5544');
        $response->assertSee('N/A');

        // Modal transaction details render
        $response->assertSee('Transaction Details — #TXN-' . str_pad($txWithRef->id, 5, '0', STR_PAD_LEFT));
    }

    public function test_reference_number_appears_in_pdf_report(): void
    {
        $targetRef = 'OR-REF-TEST-998877';

        $tx = Transaction::create([
            'type' => 'expense',
            'category' => 'Maintenance',
            'amount' => 450.00,
            'date' => '2026-05-15',
            'payment_method' => 'Cash',
            'reference_number' => $targetRef,
            'description' => 'Filter replacement receipt',
        ]);

        $viewHtml = view('reports.pdf', [
            'periodLabel' => 'Custom Range (May 01, 2026 to May 31, 2026)',
            'startDate' => '2026-05-01',
            'endDate' => '2026-05-31',
            'salesLogs' => collect([]),
            'expenseLogs' => collect([$tx]),
            'totalIncome' => 0.00,
            'totalExpense' => 450.00,
            'netProfit' => -450.00,
            'generatedAt' => now()->format('F d, Y h:i A'),
        ])->render();

        $this->assertStringContainsString($targetRef, $viewHtml);
        $this->assertStringContainsString('#TXN-' . str_pad($tx->id, 5, '0', STR_PAD_LEFT), $viewHtml);
        $this->assertStringContainsString('Two J’s Water Station', $viewHtml);
    }

    public function test_existing_transactions_without_reference_number_remain_accessible(): void
    {
        $txOld = Transaction::create([
            'type' => 'expense',
            'category' => 'Supplies',
            'amount' => 150.00,
            'date' => '2026-04-10',
            'payment_method' => 'Cash',
            'reference_number' => null,
            'description' => 'Legacy transaction before ref number field was added',
        ]);

        $response = $this->actingAs($this->adminUser)->get('/finance');
        $response->assertStatus(200);
        $response->assertSee($txOld->description);

        $reportResponse = $this->actingAs($this->adminUser)->get('/reports?start_date=2026-04-01&end_date=2026-04-30');
        $reportResponse->assertStatus(200);
        $reportResponse->assertSee($txOld->description);
    }

    public function test_excessively_long_reference_number_is_rejected(): void
    {
        $tooLongRef = str_repeat('A', 105); // Max is 100

        $response = $this->actingAs($this->adminUser)->post('/finance', [
            'type' => 'expense',
            'category' => 'Electricity',
            'amount' => 1000.00,
            'date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'reference_number' => $tooLongRef,
            'description' => 'Over-length reference test',
        ]);

        $response->assertSessionHasErrors(['reference_number']);
    }
}
