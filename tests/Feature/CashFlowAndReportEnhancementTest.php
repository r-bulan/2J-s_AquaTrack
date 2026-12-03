<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Rider;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CreditPaymentService;
use App\Services\DeliveryService;
use App\Services\FinancialReportService;
use App\Services\OrderService;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashFlowAndReportEnhancementTest extends TestCase
{
    protected User $adminUser;
    protected User $riderUser;
    protected Customer $customer;
    protected Rider $rider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::where('role', 'admin')->first();
        $this->riderUser = User::where('role', 'rider')->first();
        $this->rider = $this->riderUser->rider;
        $this->customer = User::where('role', 'customer')->first()->customer;
    }

    public function test_pdf_report_all_transactions_includes_income_expenses_and_cash_flow_summary(): void
    {
        $startDate = '2027-02-01';
        $endDate = '2027-02-28';

        $incomeTx = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 600.00,
            'date' => '2027-02-10',
            'description' => 'Feb Cash Refills #A1',
            'payment_method' => 'Cash',
            'reference_number' => 'INV-2027-001',
        ]);

        $expenseTx = Transaction::create([
            'type' => 'expense',
            'category' => 'Electricity',
            'amount' => 250.00,
            'date' => '2027-02-15',
            'description' => 'Feb Power Utility #E1',
            'payment_method' => 'Bank Transfer',
            'reference_number' => 'MERALCO-2027-001',
        ]);

        // Verify PDF endpoint returns valid PDF binary
        $pdfResponse = $this->actingAs($this->adminUser)->get("/reports/export-pdf?period=custom&start_date={$startDate}&end_date={$endDate}&type=all");
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        // Verify rendered PDF template contents match All Transactions
        $summary = app(FinancialReportService::class)->getFinancialSummary($startDate, $endDate, 'asc');
        $html = view('reports.pdf', array_merge($summary, [
            'period' => 'custom',
            'periodLabel' => 'Custom Range (Feb 01, 2027 to Feb 28, 2027)',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'reportType' => 'all',
            'reportTypeLabel' => 'All Transactions',
            'salesLogs' => $summary['salesLogs'],
            'expenseLogs' => $summary['expenseLogs'],
            'generatedAt' => now()->format('F d, Y h:i A'),
        ]))->render();

        $this->assertStringContainsString('All Transactions', $html);
        $this->assertStringContainsString($incomeTx->description, $html);
        $this->assertStringContainsString($expenseTx->description, $html);
        $this->assertStringContainsString('INV-2027-001', $html);
        $this->assertStringContainsString('MERALCO-2027-001', $html);
        $this->assertStringContainsString('PHP 600.00', $html);
        $this->assertStringContainsString('PHP 250.00', $html);
        $this->assertStringContainsString('PHP 350.00', $html);
    }

    public function test_pdf_report_income_only_includes_income_and_excludes_expenses(): void
    {
        $startDate = '2027-03-01';
        $endDate = '2027-03-31';

        $incomeTx = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 450.00,
            'date' => '2027-03-10',
            'description' => 'March Income Only Entry',
            'payment_method' => 'GCash',
            'reference_number' => 'GC-MAR-101',
        ]);

        $expenseTx = Transaction::create([
            'type' => 'expense',
            'category' => 'Supplies',
            'amount' => 180.00,
            'date' => '2027-03-12',
            'description' => 'March Excluded Expense Entry',
            'payment_method' => 'Cash',
        ]);

        // Web report view with type=income hides expense section
        $webResponse = $this->actingAs($this->adminUser)->get("/reports?period=custom&start_date={$startDate}&end_date={$endDate}&type=income");
        $webResponse->assertStatus(200);
        $webResponse->assertSee('Income Only');
        $webResponse->assertSee($incomeTx->description);
        $webResponse->assertDontSee($expenseTx->description);

        // PDF endpoint download succeeds
        $pdfResponse = $this->actingAs($this->adminUser)->get("/reports/export-pdf?period=custom&start_date={$startDate}&end_date={$endDate}&type=income");
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('twojs_report_income_20270301_20270331.pdf', $pdfResponse->headers->get('Content-Disposition'));

        // Rendered PDF view contains income and omits expense log
        $summary = app(FinancialReportService::class)->getFinancialSummary($startDate, $endDate, 'asc');
        $html = view('reports.pdf', array_merge($summary, [
            'period' => 'custom',
            'periodLabel' => 'Custom Range (Mar 01, 2027 to Mar 31, 2027)',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'reportType' => 'income',
            'reportTypeLabel' => 'Income Only',
            'salesLogs' => $summary['salesLogs'],
            'expenseLogs' => collect([]),
            'generatedAt' => now()->format('F d, Y h:i A'),
        ]))->render();

        $this->assertStringContainsString('Income Only', $html);
        $this->assertStringContainsString($incomeTx->description, $html);
        $this->assertStringContainsString('PHP 450.00', $html);
        $this->assertStringNotContainsString($expenseTx->description, $html);
        $this->assertStringNotContainsString('Operating Expense Details', $html);
    }

    public function test_pdf_report_expense_only_includes_expenses_and_excludes_income(): void
    {
        $startDate = '2027-04-01';
        $endDate = '2027-04-30';

        $incomeTx = Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 700.00,
            'date' => '2027-04-05',
            'description' => 'April Excluded Income Entry',
            'payment_method' => 'Cash',
        ]);

        $expenseTx = Transaction::create([
            'type' => 'expense',
            'category' => 'Water Bill',
            'amount' => 320.00,
            'date' => '2027-04-18',
            'description' => 'April Water Utility Expense Only',
            'payment_method' => 'Maya',
            'reference_number' => 'MW-APR-888',
        ]);

        // Web report view with type=expense hides income table
        $webResponse = $this->actingAs($this->adminUser)->get("/reports?period=custom&start_date={$startDate}&end_date={$endDate}&type=expense");
        $webResponse->assertStatus(200);
        $webResponse->assertSee('Expenses Only');
        $webResponse->assertSee($expenseTx->description);
        $webResponse->assertDontSee($incomeTx->description);

        // PDF endpoint download succeeds
        $pdfResponse = $this->actingAs($this->adminUser)->get("/reports/export-pdf?period=custom&start_date={$startDate}&end_date={$endDate}&type=expense");
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('twojs_report_expense_20270401_20270430.pdf', $pdfResponse->headers->get('Content-Disposition'));

        // Rendered PDF view contains expense and omits income log
        $summary = app(FinancialReportService::class)->getFinancialSummary($startDate, $endDate, 'asc');
        $html = view('reports.pdf', array_merge($summary, [
            'period' => 'custom',
            'periodLabel' => 'Custom Range (Apr 01, 2027 to Apr 30, 2027)',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'reportType' => 'expense',
            'reportTypeLabel' => 'Expenses Only',
            'salesLogs' => collect([]),
            'expenseLogs' => $summary['expenseLogs'],
            'generatedAt' => now()->format('F d, Y h:i A'),
        ]))->render();

        $this->assertStringContainsString('Expenses Only', $html);
        $this->assertStringContainsString($expenseTx->description, $html);
        $this->assertStringContainsString('MW-APR-888', $html);
        $this->assertStringContainsString('PHP 320.00', $html);
        $this->assertStringNotContainsString($incomeTx->description, $html);
        $this->assertStringNotContainsString('Income &amp; Cash Collections Details', $html);
    }

    public function test_invalid_report_type_is_rejected(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/reports?period=month&type=invalid_filter');
        $response->assertSessionHasErrors(['type']);

        $pdfResponse = $this->actingAs($this->adminUser)->get('/reports/export-pdf?period=month&type=bogus');
        $pdfResponse->assertSessionHasErrors(['type']);
    }

    public function test_daily_weekly_monthly_and_custom_date_range_filtering_on_reports_and_cash_flow(): void
    {
        Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 111.00,
            'date' => now()->toDateString(),
            'description' => 'Today Unique Sale Marker',
            'payment_method' => 'Cash',
        ]);

        Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 222.00,
            'date' => now()->subDays(4)->toDateString(),
            'description' => 'Four Days Ago Sale Marker',
            'payment_method' => 'Cash',
        ]);

        Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 333.00,
            'date' => now()->subDays(18)->toDateString(),
            'description' => 'Eighteen Days Ago Sale Marker',
            'payment_method' => 'GCash',
        ]);

        // Daily view: only today's transaction
        $dayResponse = $this->actingAs($this->adminUser)->get('/reports?period=day');
        $dayResponse->assertStatus(200);
        $dayResponse->assertSee('Today (Daily Summary)');
        $dayResponse->assertSee('Today Unique Sale Marker');
        $dayResponse->assertDontSee('Four Days Ago Sale Marker');
        $dayResponse->assertDontSee('Eighteen Days Ago Sale Marker');

        // Weekly view: includes today & 4 days ago, excludes 18 days ago
        $weekResponse = $this->actingAs($this->adminUser)->get('/reports?period=week');
        $weekResponse->assertStatus(200);
        $weekResponse->assertSee('Past 7 Days (Weekly Summary)');
        $weekResponse->assertSee('Today Unique Sale Marker');
        $weekResponse->assertSee('Four Days Ago Sale Marker');
        $weekResponse->assertDontSee('Eighteen Days Ago Sale Marker');

        // Monthly view: includes all three
        $monthResponse = $this->actingAs($this->adminUser)->get('/reports?period=month');
        $monthResponse->assertStatus(200);
        $monthResponse->assertSee('Past 30 Days (Monthly Summary)');
        $monthResponse->assertSee('Today Unique Sale Marker');
        $monthResponse->assertSee('Four Days Ago Sale Marker');
        $monthResponse->assertSee('Eighteen Days Ago Sale Marker');

        // Daily PDF download works
        $dayPdf = $this->actingAs($this->adminUser)->get('/reports/export-pdf?period=day&type=all');
        $dayPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $dayPdf->headers->get('Content-Type'));
    }

    public function test_cash_flow_calculations_for_inflows_outflows_and_net_cash_flow(): void
    {
        $startDate = '2027-05-01';
        $endDate = '2027-05-31';

        Transaction::create([
            'type' => 'income',
            'category' => 'Water Sales',
            'amount' => 1000.00,
            'date' => '2027-05-05',
            'description' => 'May Sales Day 5',
            'payment_method' => 'Cash',
        ]);

        Transaction::create([
            'type' => 'income',
            'category' => 'Debt Collection',
            'amount' => 350.00,
            'date' => '2027-05-05',
            'description' => 'May Credit Collection Day 5',
            'payment_method' => 'GCash',
        ]);

        Transaction::create([
            'type' => 'expense',
            'category' => 'Electricity',
            'amount' => 450.00,
            'date' => '2027-05-10',
            'description' => 'May Electric Bill',
            'payment_method' => 'Bank Transfer',
        ]);

        Transaction::create([
            'type' => 'expense',
            'category' => 'Supplies',
            'amount' => 150.00,
            'date' => '2027-05-05',
            'description' => 'May Caps Supply',
            'payment_method' => 'Cash',
        ]);

        $summary = app(FinancialReportService::class)->getFinancialSummary($startDate, $endDate, 'asc');

        // Inflows = 1000 (Sales) + 350 (Credit Collections) = 1350
        $this->assertEquals(1000.00, $summary['collectedSalesTotal']);
        $this->assertEquals(350.00, $summary['creditCollectionsTotal']);
        $this->assertEquals(1350.00, $summary['totalCashInflows']);

        // Outflows = 450 + 150 = 600
        $this->assertEquals(600.00, $summary['totalCashOutflows']);

        // Net Cash Flow = 1350 - 600 = 750
        $this->assertEquals(750.00, $summary['netCashFlow']);

        // Payment channels net check
        $this->assertEquals(850.00, $summary['paymentChannels']['Cash']['net']); // +1000 - 150
        $this->assertEquals(350.00, $summary['paymentChannels']['GCash']['net']);
        $this->assertEquals(-450.00, $summary['paymentChannels']['Bank Transfer']['net']);

        // Daily cash flow breakdown check (May 5 & May 10)
        $this->assertCount(2, $summary['dailyCashFlow']);
        $this->assertEquals('2027-05-05', $summary['dailyCashFlow'][0]['date']);
        $this->assertEquals(1000.00, $summary['dailyCashFlow'][0]['collected_sales']);
        $this->assertEquals(350.00, $summary['dailyCashFlow'][0]['credit_collections']);
        $this->assertEquals(1350.00, $summary['dailyCashFlow'][0]['inflow']);
        $this->assertEquals(150.00, $summary['dailyCashFlow'][0]['outflow']);
        $this->assertEquals(1200.00, $summary['dailyCashFlow'][0]['net']);

        // Verify page displays formatted cash flow figures
        $response = $this->actingAs($this->adminUser)->get("/reports?period=custom&start_date={$startDate}&end_date={$endDate}");
        $response->assertStatus(200);
        $response->assertSee('Total Cash Inflows');
        $response->assertSee('Total Cash Outflows');
        $response->assertSee('Net Cash Flow');
        $response->assertSee('₱1,350.00');
        $response->assertSee('₱600.00');
        $response->assertSee('₱750.00');
    }

    public function test_credit_collections_included_in_cash_inflows_without_duplicating_credit_sales_or_income(): void
    {
        // Use a dedicated isolated custom range spanning today
        $today = now()->toDateString();
        $baseline = app(FinancialReportService::class)->getFinancialSummary($today, $today, 'asc');

        $initialOwed = (float) ($this->customer->creditLedger?->amount_owed ?? 0);

        // Step 1: Create and deliver a ₱500 Credit Order (10 Flat @ 40? Let's use OrderService with settings or direct Order)
        $order = app(OrderService::class)->createOrder([
            'customer_id' => $this->customer->id,
            'round_count' => 10,
            'flat_count' => 0,
            'payment_method' => 'Credit',
        ]);
        $orderTotal = (float) $order->total_amount; // e.g. 350.00

        $delivery = app(DeliveryService::class)->assignRiderToOrder($order, $this->rider, 1);
        app(DeliveryService::class)->startDelivery($delivery);
        app(DeliveryService::class)->completeDelivery($delivery, null, null, 'Delivered on Credit');

        // Verify CreditLedger increased by $orderTotal and a 'Credit' transaction was created by RevenueService
        $this->customer->refresh();
        $this->assertEquals($initialOwed + $orderTotal, (float) $this->customer->creditLedger->amount_owed);

        // Immediately check Cash Flow: Credit sale must NOT increase Total Cash Inflows!
        $afterDeliverySummary = app(FinancialReportService::class)->getFinancialSummary($today, $today, 'asc');
        $this->assertEquals(
            $baseline['totalCashInflows'],
            $afterDeliverySummary['totalCashInflows'],
            'Credit-term delivery must NOT increase actual collected Cash Inflows'
        );
        $this->assertEquals(
            round($baseline['creditSalesTotal'] + $orderTotal, 2),
            $afterDeliverySummary['creditSalesTotal'],
            'Credit-term delivery should be tracked under non-cash Credit-Term Sales'
        );

        // Step 2: Admin records a partial credit repayment of ₱150.00 in Cash
        $repaymentAmount = 150.00;
        app(CreditPaymentService::class)->recordPayment(
            $this->customer,
            [
                'amount' => $repaymentAmount,
                'payment_method' => 'Cash',
                'payment_date' => $today,
                'notes' => 'Partial credit settlement',
                'idempotency_key' => (string) Str::uuid(),
            ],
            $this->adminUser
        );

        $afterPaymentSummary = app(FinancialReportService::class)->getFinancialSummary($today, $today, 'asc');

        // Credit Collections should increase by exactly ₱150.00 (NOT ₱300.00 or ₱500.00)
        $this->assertEquals(
            round($baseline['creditCollectionsTotal'] + $repaymentAmount, 2),
            $afterPaymentSummary['creditCollectionsTotal']
        );

        // Collected Sales (non-credit Water Sales) must remain unchanged
        $this->assertEquals(
            $baseline['collectedSalesTotal'],
            $afterPaymentSummary['collectedSalesTotal']
        );

        // Total Cash Inflows must increase by ONLY ₱150.00 (no double counting!)
        $this->assertEquals(
            round($baseline['totalCashInflows'] + $repaymentAmount, 2),
            $afterPaymentSummary['totalCashInflows']
        );

        // Outstanding Credit Receivables increased by ($orderTotal - $repaymentAmount)
        $this->assertEquals(
            round($baseline['outstandingCreditTotal'] + ($orderTotal - $repaymentAmount), 2),
            $afterPaymentSummary['outstandingCreditTotal']
        );
    }

    public function test_unpaid_orders_and_outstanding_credit_are_distinguished_from_collected_cash_inflows(): void
    {
        $startDate = '2027-06-01';
        $endDate = '2027-06-30';

        // Create an unpaid pending Cash order
        $unpaidOrder = Order::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'order_date' => '2027-06-10',
            'status' => 'Pending',
            'type' => 'Online',
            'jug_count' => 2,
            'round_count' => 2,
            'flat_count' => 0,
            'gallon_type' => 'Round',
            'unit_price' => 35.00,
            'total_amount' => 70.00,
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'delivery_address' => $this->customer->address,
        ]);

        // Ensure customer has ₱400 outstanding credit
        $this->customer->creditLedger->update([
            'amount_owed' => 400.00,
            'status' => 'Outstanding',
        ]);

        $summary = app(FinancialReportService::class)->getFinancialSummary($startDate, $endDate, 'asc');

        // Unpaid orders & outstanding credit do NOT inflate June 2027 Cash Inflows
        $this->assertEquals(0.00, $summary['totalCashInflows']);
        $this->assertGreaterThanOrEqual(70.00, $summary['unpaidOrdersTotal']);
        $this->assertGreaterThanOrEqual(400.00, $summary['outstandingCreditTotal']);

        $response = $this->actingAs($this->adminUser)->get("/reports?period=custom&start_date={$startDate}&end_date={$endDate}");
        $response->assertStatus(200);
        $response->assertSee('Receivables &amp; Uncollected Balances', false);
        $response->assertSee('Outstanding Credit Balance (Utang)');
        $response->assertSee('Unpaid Active Orders');
    }

    public function test_empty_report_period_renders_zero_totals_for_all_income_and_expense_pdf_modes(): void
    {
        $emptyStart = '2039-02-01';
        $emptyEnd = '2039-02-28';

        foreach (['all', 'income', 'expense'] as $type) {
            $pdfResponse = $this->actingAs($this->adminUser)->get("/reports/export-pdf?period=custom&start_date={$emptyStart}&end_date={$emptyEnd}&type={$type}");
            $pdfResponse->assertStatus(200);
            $this->assertStringContainsString('application/pdf', $pdfResponse->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

            $webResponse = $this->actingAs($this->adminUser)->get("/reports?period=custom&start_date={$emptyStart}&end_date={$emptyEnd}&type={$type}");
            $webResponse->assertStatus(200);
            $webResponse->assertSee('₱0.00');
            $webResponse->assertSee('No cash flow movements recorded in this period.');
        }
    }

    public function test_finance_page_displays_cash_flow_overview_and_pdf_report_type_selector(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/finance');
        $response->assertStatus(200);
        $response->assertSee('Cash Flow &amp; Receivables Overview', false);
        $response->assertSee('Cash Inflows (30d)');
        $response->assertSee('Cash Outflows (30d)');
        $response->assertSee('Net Cash Flow (30d)');
        $response->assertSee('Outstanding Credit');
        $response->assertSee('Unpaid Active Orders');
        $response->assertSee('Report Filter *');
        $response->assertSee('All Transactions');
        $response->assertSee('Income Only');
        $response->assertSee('Expenses Only');
    }

    public function test_finance_search_matches_reference_number(): void
    {
        Transaction::create([
            'type' => 'expense',
            'category' => 'Electricity',
            'amount' => 1234.00,
            'date' => now()->toDateString(),
            'description' => 'Searchable Reference Transaction',
            'payment_method' => 'Cash',
            'reference_number' => 'UNIQUE-SEARCH-REF-7744',
        ]);

        $response = $this->actingAs($this->adminUser)->get('/finance?search=UNIQUE-SEARCH-REF-7744');
        $response->assertStatus(200);
        $response->assertSee('UNIQUE-SEARCH-REF-7744');
        $response->assertSee('Searchable Reference Transaction');
    }
}
