<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlaceOrderRequest;
use App\Http\Requests\StoreCreditPaymentSubmissionRequest;
use App\Http\Requests\StoreFeedbackRequest;
use App\Http\Requests\StoreRecurringOrderRequest;
use App\Models\CreditPaymentSubmission;
use App\Models\DeliveryUpdate;
use App\Models\Feedback;
use App\Models\Order;
use App\Models\PaymentQrCode;
use App\Models\RecurringOrder;
use App\Services\CreditPaymentSubmissionService;
use App\Services\OrderService;
use App\Services\PaymentQrCodeService;
use App\Services\PricingService;
use App\Services\RecurringOrderService;
use App\Services\ReorderForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class PortalController extends Controller
{
    public function __construct(
        protected PricingService $pricingService,
        protected OrderService $orderService,
        protected ReorderForecastService $reorderForecastService,
        protected RecurringOrderService $recurringOrderService,
        protected CreditPaymentSubmissionService $creditPaymentSubmissionService,
        protected PaymentQrCodeService $paymentQrCodeService
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $customer = $user->customer;

        if (!$customer) {
            // Automatically initialize customer profile if somehow missing
            $customer = $user->customer()->create([
                'name' => $user->name,
                'email' => $user->email,
                'phone' => 'N/A',
                'address' => 'Customer Address',
                'status' => 'Active',
            ]);
            $customer->jugLedger()->create(['customer_name' => $customer->name]);
            $customer->creditLedger()->create(['customer_name' => $customer->name]);
            $customer->loyaltyRecord()->create(['customer_name' => $customer->name]);
        }

        $customer->load(['jugLedger', 'creditLedger', 'loyaltyRecord', 'creditPayments', 'creditPaymentSubmissions.creditPayment']);

        $tab = $request->query('tab', 'home'); // home, place-order, recurring, orders, feedback

        // Predictive refill reminder
        $refillForecast = $this->reorderForecastService->checkCustomerRefillDue($customer);

        // Prices for ordering
        $prices = $this->pricingService->getPrices();

        // Customer's Orders
        $orders = Order::where('customer_id', $customer->id)
            ->with(['rider', 'delivery.updates', 'delivery.etaUpdatedBy', 'delivery.latestUpdate'])
            ->orderBy('order_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10, ['*'], 'orders_page');

        // Active / Tracked Orders & Delivery Updates
        $activeTrackedOrders = Order::where('customer_id', $customer->id)
            ->whereIn('status', ['Pending', 'Confirmed', 'Out for Delivery', 'Delivery Failed'])
            ->with(['rider', 'delivery.updates', 'delivery.latestUpdate'])
            ->orderBy('order_date', 'desc')
            ->orderBy('id', 'desc')
            ->take(5)
            ->get();

        $recentDeliveryUpdates = DeliveryUpdate::where('customer_id', $customer->id)
            ->with('order')
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->take(8)
            ->get();

        $unreadDeliveryUpdatesCount = DeliveryUpdate::where('customer_id', $customer->id)
            ->whereNull('read_at')
            ->count();

        // Customer's Recurring Orders
        $recurringOrders = RecurringOrder::where('customer_id', $customer->id)
            ->orderBy('created_at', 'desc')
            ->get();

        // Customer's Feedback
        $feedbackList = Feedback::where('customer_id', $customer->id)
            ->orderBy('created_at', 'desc')
            ->get();

        // Enabled Owner Payment QR Options
        $enabledPaymentQrCodes = PaymentQrCode::enabled()->get();

        return view('portal.index', compact(
            'customer',
            'tab',
            'refillForecast',
            'prices',
            'orders',
            'activeTrackedOrders',
            'recentDeliveryUpdates',
            'unreadDeliveryUpdatesCount',
            'recurringOrders',
            'feedbackList',
            'enabledPaymentQrCodes'
        ));
    }

    public function placeOrder(PlaceOrderRequest $request)
    {
        $user = Auth::user();
        $customer = $user->customer;

        $data = $request->validated();
        $data['customer_id'] = $customer->id;
        $data['type'] = 'Online';
        $data['order_date'] = now()->toDateString();

        $order = $this->orderService->createOrder($data);

        return redirect()->route('portal.index', ['tab' => 'orders'])
            ->with('success', "Your order #{$order->id} ({$order->breakdown}) has been placed successfully!");
    }

    public function storeRecurringOrder(StoreRecurringOrderRequest $request)
    {
        $user = Auth::user();
        $customer = $user->customer;

        $recurringOrder = $this->recurringOrderService->createRecurringOrder($request->validated(), $customer);

        return redirect()->route('portal.index', ['tab' => 'recurring'])
            ->with('success', "Recurring refill schedule #{$recurringOrder->id} ({$recurringOrder->breakdown}) created successfully!");
    }

    public function pauseRecurringOrder(RecurringOrder $recurringOrder)
    {
        $user = Auth::user();
        $customer = $user->customer;

        $this->recurringOrderService->pauseRecurringOrder($recurringOrder, $customer);

        return redirect()->route('portal.index', ['tab' => 'recurring'])
            ->with('success', "Recurring schedule #{$recurringOrder->id} has been paused.");
    }

    public function resumeRecurringOrder(RecurringOrder $recurringOrder)
    {
        $user = Auth::user();
        $customer = $user->customer;

        $this->recurringOrderService->resumeRecurringOrder($recurringOrder, $customer);

        return redirect()->route('portal.index', ['tab' => 'recurring'])
            ->with('success', "Recurring schedule #{$recurringOrder->id} has been resumed. Next delivery scheduled on {$recurringOrder->fresh()->next_order_date->format('M d, Y')}.");
    }

    public function cancelRecurringOrder(RecurringOrder $recurringOrder)
    {
        $user = Auth::user();
        $customer = $user->customer;

        $this->recurringOrderService->cancelRecurringOrder($recurringOrder, $customer);

        return redirect()->route('portal.index', ['tab' => 'recurring'])
            ->with('success', "Recurring schedule #{$recurringOrder->id} has been cancelled.");
    }

    public function submitFeedback(StoreFeedbackRequest $request)
    {
        $user = Auth::user();
        $customer = $user->customer;

        Feedback::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'type' => $request->input('type'),
            'rating' => $request->input('rating'),
            'message' => $request->input('message'),
            'status' => 'Open',
        ]);

        return redirect()->route('portal.index', ['tab' => 'feedback'])
            ->with('success', 'Thank you for your feedback! Our team will review it promptly.');
    }

    public function submitCreditPayment(StoreCreditPaymentSubmissionRequest $request)
    {
        $user = Auth::user();
        $customer = $user->customer;

        $submission = $this->creditPaymentSubmissionService->submit(
            $customer,
            $request->validated(),
            $request->file('proof_of_payment'),
            $user
        );

        return redirect()->route('portal.index', ['tab' => 'home'])
            ->with(
                'success',
                "Payment submission {$submission->submission_number} (₱" . number_format((float) $submission->amount, 2) . ") received! Status is Pending owner verification — your balance will update once approved."
            );
    }

    public function showCreditPaymentProof(Request $request, CreditPaymentSubmission $submission)
    {
        $customer = $request->user()?->customer;
        if (!$customer || $submission->customer_id !== $customer->id) {
            abort(403, 'You are not authorized to view this payment proof.');
        }

        $path = $this->creditPaymentSubmissionService->resolveSafeProofPath($submission);
        $mime = Storage::disk('local')->mimeType($path) ?: ($submission->proof_mime_type ?: 'application/octet-stream');

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function showPaymentQrImage(PaymentQrCode $paymentQrCode)
    {
        if (!$paymentQrCode->is_enabled) {
            abort(403, 'This payment QR option is currently unavailable.');
        }

        $path = $this->paymentQrCodeService->resolveSafeImagePath($paymentQrCode);
        $mime = Storage::disk('local')->mimeType($path) ?: ($paymentQrCode->qr_mime_type ?: 'image/png');

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function markDeliveryUpdatesRead(Request $request)
    {
        $customer = $request->user()?->customer;

        if ($customer) {
            DeliveryUpdate::where('customer_id', $customer->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        return back()->with('success', 'All delivery updates marked as read.');
    }
}
