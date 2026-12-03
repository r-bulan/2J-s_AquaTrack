<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\DeliveryUpdate;
use App\Models\JugInventoryMovement;
use App\Models\Order;
use App\Models\Rider;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DeliveryService
{
    public function __construct(
        protected RevenueService $revenueService,
        protected CustomerSyncService $customerSyncService,
        protected ActivityLogService $activityLogService,
        protected JugInventoryService $jugInventoryService
    ) {}

    /**
     * Create or update delivery record when an order is confirmed and assigned a rider.
     */
    public function assignRiderToOrder(Order $order, Rider $rider, int $routeOrder = 99, ?array $etaData = null): Delivery
    {
        return DB::transaction(function () use ($order, $rider, $routeOrder, $etaData) {
            $existingDelivery = Delivery::where('order_id', $order->id)->first();
            $wasAlreadyActiveWithRider = $existingDelivery && in_array($existingDelivery->status, ['Assigned', 'En Route'], true);
            $prevSummary = $this->jugInventoryService->getSummary();
            $prevRiderJugs = $prevSummary['jugs_with_riders'];
            $prevAvail = $prevSummary['raw_available'];

            $order->update([
                'rider_id' => $rider->id,
                'rider_name' => $rider->name,
                'route_order' => $routeOrder,
                'status' => 'Confirmed',
            ]);

            $deliveryPayload = [
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer?->phone,
                'address' => $order->delivery_address ?: ($order->customer?->address ?? 'Station Pickup'),
                'area' => $order->customer?->area,
                'rider_id' => $rider->id,
                'rider_name' => $rider->name,
                'route_order' => $routeOrder,
                'status' => 'Assigned',
                'is_delayed' => false,
                'jug_count' => $order->jug_count,
                'round_count' => $order->round_count,
                'flat_count' => $order->flat_count,
                'gallon_type' => $order->gallon_type,
                'notes' => $order->notes,
            ];

            if ($etaData !== null) {
                $etaStart = !empty($etaData['eta_start']) ? Carbon::parse($etaData['eta_start']) : null;
                $etaEnd = ($etaStart && !empty($etaData['eta_end'])) ? Carbon::parse($etaData['eta_end']) : null;
                if ($etaStart && $etaEnd && $etaEnd->lt($etaStart)) {
                    throw new \InvalidArgumentException('Estimated arrival end time must be after or equal to the start time.');
                }
                $etaNotes = isset($etaData['eta_notes']) && trim((string) $etaData['eta_notes']) !== ''
                    ? trim((string) $etaData['eta_notes'])
                    : null;

                if ($etaStart !== null || $etaNotes !== null) {
                    $deliveryPayload['eta_start'] = $etaStart;
                    $deliveryPayload['eta_end'] = $etaEnd;
                    $deliveryPayload['eta_notes'] = $etaNotes;
                    $deliveryPayload['eta_updated_at'] = now();
                    $deliveryPayload['eta_updated_by_user_id'] = Auth::id();
                }
            }

            $delivery = Delivery::updateOrCreate(
                ['order_id' => $order->id],
                $deliveryPayload
            );

            // Record initial delivery attempt if none exists yet
            $existingAttempt = DeliveryAttempt::where('delivery_id', $delivery->id)
                ->orderBy('attempt_number', 'asc')
                ->first();

            if (!$existingAttempt) {
                DeliveryAttempt::create([
                    'delivery_id' => $delivery->id,
                    'rider_id' => $rider->id,
                    'rider_name' => $rider->name,
                    'attempt_number' => 1,
                    'status' => 'Assigned',
                    'assigned_at' => now(),
                ]);
            } else {
                // If still pending initial start, update rider details on attempt #1
                if ($existingAttempt->status === 'Assigned') {
                    $existingAttempt->update([
                        'rider_id' => $rider->id,
                        'rider_name' => $rider->name,
                        'assigned_at' => now(),
                    ]);
                }
            }

            $this->activityLogService->log(
                action: 'Rider Assigned',
                entityType: 'Order',
                entityId: $order->id,
                description: sprintf('Assigned Rider %s to Order #%d (Route #%d)', $rider->name, $order->id, $routeOrder)
            );

            $formattedEta = $delivery->formatted_eta;
            $assignMsg = $formattedEta
                ? "Rider {$rider->name} has been assigned to your order. Estimated arrival: {$formattedEta} (estimate only, not guaranteed)."
                : "Rider {$rider->name} has been assigned to your order and will prepare for dispatch.";
            $this->recordDeliveryUpdate(
                $delivery,
                DeliveryUpdate::EVENT_RIDER_ASSIGNED,
                'Rider Assigned',
                $assignMsg,
                $delivery->eta_notes
            );

            if (!$wasAlreadyActiveWithRider) {
                $newSummary = $this->jugInventoryService->getSummary();
                $this->jugInventoryService->recordOperationalMovement(
                    movementType: JugInventoryMovement::TYPE_DELIVERY_ASSIGNED,
                    targetBucket: 'rider',
                    previousQuantity: $prevRiderJugs,
                    quantityChange: (int) $order->jug_count,
                    newQuantity: $newSummary['jugs_with_riders'],
                    previousAvailable: $prevAvail,
                    newAvailable: $newSummary['raw_available'],
                    reason: sprintf('Order #%d assigned to Rider %s (%d jugs dispatched)', $order->id, $rider->name, $order->jug_count),
                    customerId: $order->customer_id,
                    customerName: $order->customer_name,
                    orderId: $order->id,
                    deliveryId: $delivery->id
                );
            }

            return $delivery;
        });
    }

    /**
     * Rider starts delivery: Assigned -> En Route
     */
    public function startDelivery(Delivery $delivery, ?array $etaData = null): Delivery
    {
        return DB::transaction(function () use ($delivery, $etaData) {
            $lockedDelivery = Delivery::lockForUpdate()->with('order')->findOrFail($delivery->id);

            if ($lockedDelivery->status !== 'Assigned') {
                throw new \DomainException("Cannot start delivery in '{$lockedDelivery->status}' status.");
            }

            $updates = ['status' => 'En Route'];
            if ($etaData !== null) {
                if (!empty($etaData['eta_start'])) {
                    $etaStart = Carbon::parse($etaData['eta_start']);
                    $etaEnd = !empty($etaData['eta_end']) ? Carbon::parse($etaData['eta_end']) : null;
                    if ($etaEnd && $etaEnd->lt($etaStart)) {
                        throw new \InvalidArgumentException('Estimated arrival end time must be after or equal to the start time.');
                    }
                    $updates['eta_start'] = $etaStart;
                    $updates['eta_end'] = $etaEnd;
                    $updates['eta_updated_at'] = now();
                    $updates['eta_updated_by_user_id'] = Auth::id();
                }
                if (array_key_exists('eta_notes', $etaData)) {
                    $updates['eta_notes'] = isset($etaData['eta_notes']) && trim((string) $etaData['eta_notes']) !== ''
                        ? trim((string) $etaData['eta_notes'])
                        : null;
                    $updates['eta_updated_at'] = now();
                    $updates['eta_updated_by_user_id'] = Auth::id();
                }
            }

            $lockedDelivery->update($updates);
            $lockedDelivery->order->update(['status' => 'Out for Delivery']);

            // Update current attempt status to En Route
            $attempt = DeliveryAttempt::where('delivery_id', $lockedDelivery->id)
                ->orderBy('attempt_number', 'desc')
                ->first();

            if ($attempt && $attempt->status === 'Assigned') {
                $attempt->update([
                    'status' => 'En Route',
                    'started_at' => now(),
                ]);
            }

            $this->activityLogService->log(
                action: 'Delivery En Route',
                entityType: 'Delivery',
                entityId: $lockedDelivery->id,
                description: sprintf('Delivery #%d for Order #%d is now En Route', $lockedDelivery->id, $lockedDelivery->order_id)
            );

            $formattedEta = $lockedDelivery->formatted_eta;
            $enRouteMsg = $formattedEta
                ? "Rider {$lockedDelivery->rider_name} is on the way. Estimated arrival: {$formattedEta} (estimate only, not guaranteed)."
                : "Rider {$lockedDelivery->rider_name} is now out for delivery with your order.";
            $this->recordDeliveryUpdate(
                $lockedDelivery,
                DeliveryUpdate::EVENT_EN_ROUTE,
                'Out for Delivery',
                $enRouteMsg,
                $lockedDelivery->eta_notes
            );

            return $lockedDelivery;
        });
    }

    /**
     * Complete delivery: En Route -> Delivered with Proof of Delivery
     */
    public function completeDelivery(
        Delivery $delivery,
        ?UploadedFile $proofPhoto = null,
        ?string $signatureBase64 = null,
        ?string $notes = null,
        ?int $returnedJugs = null
    ): Delivery {
        return DB::transaction(function () use ($delivery, $proofPhoto, $signatureBase64, $notes, $returnedJugs) {
            $lockedDelivery = Delivery::lockForUpdate()->with('order')->findOrFail($delivery->id);

            if ($lockedDelivery->status !== 'En Route') {
                throw new \DomainException("Cannot complete delivery in '{$lockedDelivery->status}' status. Delivery must be En Route first.");
            }

            $photoPath = $lockedDelivery->proof_photo;
            if ($proofPhoto) {
                $filename = 'pod_' . $lockedDelivery->id . '_' . Str::random(10) . '.' . $proofPhoto->getClientOriginalExtension();
                $photoPath = $proofPhoto->storeAs('proofs', $filename, 'public');
            }

            $signaturePath = $lockedDelivery->signature;
            if ($signatureBase64 && str_starts_with($signatureBase64, 'data:image')) {
                $data = explode(',', $signatureBase64);
                $encoded = end($data);
                $decoded = base64_decode($encoded);
                if ($decoded !== false) {
                    $sigFilename = 'sig_' . $lockedDelivery->id . '_' . Str::random(10) . '.png';
                    Storage::disk('public')->put('signatures/' . $sigFilename, $decoded);
                    $signaturePath = 'signatures/' . $sigFilename;
                }
            }

            $returnedCount = max(0, (int) ($returnedJugs ?? $lockedDelivery->returned_jugs ?? 0));

            $prevSummary = $this->jugInventoryService->getSummary();
            $prevAvail = $prevSummary['raw_available'];
            $prevCustomerHeld = (int) ($lockedDelivery->order->customer?->jugLedger?->jugs_held ?? 0);

            $lockedDelivery->update([
                'status' => 'Delivered',
                'is_delayed' => false,
                'failure_resolution' => Delivery::RESOLUTION_RESOLVED,
                'delivery_date' => now()->toDateString(),
                'proof_photo' => $photoPath,
                'signature' => $signaturePath,
                'returned_jugs' => $returnedCount,
                'notes' => $notes ?: $lockedDelivery->notes,
            ]);

            // Update latest attempt record to Delivered
            $attempt = DeliveryAttempt::where('delivery_id', $lockedDelivery->id)
                ->orderBy('attempt_number', 'desc')
                ->first();

            if ($attempt && $attempt->status === 'En Route') {
                $attempt->update([
                    'status' => 'Delivered',
                    'delivered_at' => now(),
                ]);
            } elseif (!$attempt) {
                DeliveryAttempt::create([
                    'delivery_id' => $lockedDelivery->id,
                    'rider_id' => $lockedDelivery->rider_id,
                    'rider_name' => $lockedDelivery->rider_name,
                    'attempt_number' => 1,
                    'status' => 'Delivered',
                    'delivered_at' => now(),
                ]);
            }

            // Synchronize parent order
            $order = $lockedDelivery->order;
            $order->update([
                'status' => 'Delivered',
                'payment_status' => (strcasecmp($order->payment_method, 'Credit') === 0) ? 'Credit' : 'Paid',
            ]);

            // Synchronize revenue idempotently
            $this->revenueService->recordOrderDeliveredIncome($order);

            // Synchronize customer loyalty, ledger, last order date
            $this->customerSyncService->syncDeliveredOrder($order);

            $this->activityLogService->log(
                action: 'Delivery Completed',
                entityType: 'Delivery',
                entityId: $lockedDelivery->id,
                description: sprintf('Delivery #%d (Order #%d) marked Delivered by Rider %s (Returned Jugs: %d)', $lockedDelivery->id, $order->id, $lockedDelivery->rider_name, $returnedCount)
            );

            $this->recordDeliveryUpdate(
                $lockedDelivery,
                DeliveryUpdate::EVENT_DELIVERED,
                'Delivery Completed',
                "Your water delivery has been completed by Rider {$lockedDelivery->rider_name}.",
                $notes ?: null
            );

            $newSummary = $this->jugInventoryService->getSummary();
            $newCustomerHeld = (int) ($order->customer()->first()?->jugLedger?->jugs_held ?? 0);
            $this->jugInventoryService->recordOperationalMovement(
                movementType: JugInventoryMovement::TYPE_DELIVERY_COMPLETED,
                targetBucket: 'customer',
                previousQuantity: $prevCustomerHeld,
                quantityChange: $newCustomerHeld - $prevCustomerHeld,
                newQuantity: $newCustomerHeld,
                previousAvailable: $prevAvail,
                newAvailable: $newSummary['raw_available'],
                reason: sprintf(
                    'Order #%d delivered to %s (%d delivered, %d empty returned)',
                    $order->id,
                    $order->customer_name,
                    $order->jug_count,
                    $returnedCount
                ),
                customerId: $order->customer_id,
                customerName: $order->customer_name,
                orderId: $order->id,
                deliveryId: $lockedDelivery->id
            );

            return $lockedDelivery;
        });
    }

    /**
     * Mark delivery as failed.
     */
    public function failDelivery(Delivery $delivery, string $reason, ?string $notes = null, ?User $user = null): Delivery
    {
        return DB::transaction(function () use ($delivery, $reason, $notes, $user) {
            $lockedDelivery = Delivery::lockForUpdate()->with('order')->findOrFail($delivery->id);

            if (!in_array($lockedDelivery->status, ['Assigned', 'En Route'])) {
                throw new \DomainException("Cannot mark delivery as Failed in '{$lockedDelivery->status}' status.");
            }

            $userId = $user?->id ?? Auth::id();
            $actorName = $user?->name ?? (Auth::user()?->name ?? 'System');
            $prevSummary = $this->jugInventoryService->getSummary();
            $prevRiderJugs = $prevSummary['jugs_with_riders'];
            $prevAvail = $prevSummary['raw_available'];

            $lockedDelivery->update([
                'status' => 'Failed',
                'is_delayed' => false,
                'failure_reason' => $reason,
                'failure_notes' => $notes,
                'failed_at' => now(),
                'failed_by_user_id' => $userId,
                'failure_resolution' => Delivery::RESOLUTION_PENDING_REVIEW,
            ]);

            // Parent order moves to Delivery Failed status
            $lockedDelivery->order->update([
                'status' => 'Delivery Failed',
            ]);

            // Update existing active attempt or create a new attempt
            $attempt = DeliveryAttempt::where('delivery_id', $lockedDelivery->id)
                ->orderBy('attempt_number', 'desc')
                ->first();

            if ($attempt && in_array($attempt->status, ['Assigned', 'En Route'])) {
                $attempt->update([
                    'status' => 'Failed',
                    'failure_reason' => $reason,
                    'failure_notes' => $notes,
                    'failed_at' => now(),
                ]);
            } else {
                $latestAttemptNum = DeliveryAttempt::where('delivery_id', $lockedDelivery->id)->max('attempt_number') ?? 0;
                DeliveryAttempt::create([
                    'delivery_id' => $lockedDelivery->id,
                    'rider_id' => $lockedDelivery->rider_id,
                    'rider_name' => $lockedDelivery->rider_name,
                    'attempt_number' => $latestAttemptNum + 1,
                    'status' => 'Failed',
                    'failure_reason' => $reason,
                    'failure_notes' => $notes,
                    'failed_at' => now(),
                ]);
            }

            $this->activityLogService->log(
                action: 'Delivery Failed',
                entityType: 'Delivery',
                entityId: $lockedDelivery->id,
                description: sprintf(
                    'Delivery #%d marked Failed by %s. Reason: %s%s',
                    $lockedDelivery->id,
                    $actorName,
                    $reason,
                    $notes ? " ({$notes})" : ''
                )
            );

            $this->recordDeliveryUpdate(
                $lockedDelivery,
                DeliveryUpdate::EVENT_FAILED,
                'Delivery Unsuccessful',
                "Delivery could not be completed ({$reason}). Our station team will review and coordinate a rescheduled delivery.",
                $notes ?: null,
                $user
            );

            $newSummary = $this->jugInventoryService->getSummary();
            $this->jugInventoryService->recordOperationalMovement(
                movementType: JugInventoryMovement::TYPE_DELIVERY_FAILED,
                targetBucket: 'rider',
                previousQuantity: $prevRiderJugs,
                quantityChange: -(int) $lockedDelivery->jug_count,
                newQuantity: $newSummary['jugs_with_riders'],
                previousAvailable: $prevAvail,
                newAvailable: $newSummary['raw_available'],
                reason: sprintf('Delivery #%d (Order #%d) failed — %d jugs returned to station (%s)', $lockedDelivery->id, $lockedDelivery->order_id, $lockedDelivery->jug_count, $reason),
                customerId: $lockedDelivery->order?->customer_id,
                customerName: $lockedDelivery->customer_name,
                orderId: $lockedDelivery->order_id,
                deliveryId: $lockedDelivery->id,
                user: $user
            );

            return $lockedDelivery;
        });
    }

    /**
     * Owner retries/reschedules a failed delivery.
     */
    public function retryDelivery(
        Delivery $delivery,
        Rider $rider,
        string $newDate,
        ?string $preferredTime = null,
        ?int $routeOrder = 99,
        ?User $user = null,
        ?array $etaData = null
    ): Delivery {
        return DB::transaction(function () use ($delivery, $rider, $newDate, $preferredTime, $routeOrder, $user, $etaData) {
            $lockedDelivery = Delivery::lockForUpdate()->with('order')->findOrFail($delivery->id);

            if ($lockedDelivery->status !== 'Failed') {
                throw new \DomainException("Cannot retry delivery in '{$lockedDelivery->status}' status. Only Failed deliveries can be retried.");
            }

            $userId = $user?->id ?? Auth::id();
            $actorName = $user?->name ?? (Auth::user()?->name ?? 'Admin');

            $newRetryCount = $lockedDelivery->retry_count + 1;
            $latestAttemptNum = DeliveryAttempt::where('delivery_id', $lockedDelivery->id)->max('attempt_number') ?? 0;
            $nextAttemptNum = $latestAttemptNum + 1;
            $prevSummary = $this->jugInventoryService->getSummary();
            $prevRiderJugs = $prevSummary['jugs_with_riders'];
            $prevAvail = $prevSummary['raw_available'];

            $etaStart = ($etaData && !empty($etaData['eta_start'])) ? Carbon::parse($etaData['eta_start']) : null;
            $etaEnd = ($etaStart && $etaData && !empty($etaData['eta_end'])) ? Carbon::parse($etaData['eta_end']) : null;
            if ($etaStart && $etaEnd && $etaEnd->lt($etaStart)) {
                throw new \InvalidArgumentException('Estimated arrival end time must be after or equal to the start time.');
            }
            $etaNotes = ($etaData && isset($etaData['eta_notes']) && trim((string) $etaData['eta_notes']) !== '')
                ? trim((string) $etaData['eta_notes'])
                : null;
            $hasNewEtaFields = $etaStart !== null || $etaNotes !== null;

            $lockedDelivery->update([
                'status' => 'Assigned',
                'rider_id' => $rider->id,
                'rider_name' => $rider->name,
                'delivery_date' => $newDate,
                'route_order' => $routeOrder ?? 99,
                'retry_count' => $newRetryCount,
                'failure_resolution' => Delivery::RESOLUTION_RESCHEDULED,
                'resolved_at' => now(),
                'resolved_by_user_id' => $userId,
                'eta_start' => $etaStart,
                'eta_end' => $etaEnd,
                'eta_notes' => $etaNotes,
                'is_delayed' => false,
                'eta_updated_at' => $hasNewEtaFields ? now() : null,
                'eta_updated_by_user_id' => $hasNewEtaFields ? $userId : null,
            ]);

            // Parent order returns to Confirmed status
            $orderUpdates = [
                'status' => 'Confirmed',
                'rider_id' => $rider->id,
                'rider_name' => $rider->name,
                'route_order' => $routeOrder ?? 99,
            ];
            if ($preferredTime) {
                $orderUpdates['preferred_time'] = $preferredTime;
            }
            $lockedDelivery->order->update($orderUpdates);

            // Create new DeliveryAttempt for the retry
            DeliveryAttempt::create([
                'delivery_id' => $lockedDelivery->id,
                'rider_id' => $rider->id,
                'rider_name' => $rider->name,
                'attempt_number' => $nextAttemptNum,
                'status' => 'Assigned',
                'assigned_at' => now(),
            ]);

            $this->activityLogService->log(
                action: 'Delivery Retried',
                entityType: 'Delivery',
                entityId: $lockedDelivery->id,
                description: sprintf(
                    '%s retried Delivery #%d (Order #%d). Assigned to Rider %s for %s (Attempt #%d)',
                    $actorName,
                    $lockedDelivery->id,
                    $lockedDelivery->order_id,
                    $rider->name,
                    $newDate,
                    $nextAttemptNum
                )
            );

            $formattedEta = $lockedDelivery->formatted_eta;
            $formattedDate = Carbon::parse($newDate)->format('M d, Y');
            $rescheduleMsg = $formattedEta
                ? "Your delivery has been rescheduled to {$formattedDate} with Rider {$rider->name}. Estimated arrival: {$formattedEta} (estimate only, not guaranteed)."
                : "Your delivery has been rescheduled to {$formattedDate} with Rider {$rider->name}.";
            $this->recordDeliveryUpdate(
                $lockedDelivery,
                DeliveryUpdate::EVENT_RESCHEDULED,
                'Delivery Rescheduled',
                $rescheduleMsg,
                $etaNotes,
                $user
            );

            $newSummary = $this->jugInventoryService->getSummary();
            $this->jugInventoryService->recordOperationalMovement(
                movementType: JugInventoryMovement::TYPE_DELIVERY_ASSIGNED,
                targetBucket: 'rider',
                previousQuantity: $prevRiderJugs,
                quantityChange: (int) $lockedDelivery->jug_count,
                newQuantity: $newSummary['jugs_with_riders'],
                previousAvailable: $prevAvail,
                newAvailable: $newSummary['raw_available'],
                reason: sprintf('Retry Attempt #%d: Order #%d re-assigned to Rider %s (%d jugs)', $nextAttemptNum, $lockedDelivery->order_id, $rider->name, $lockedDelivery->jug_count),
                customerId: $lockedDelivery->order?->customer_id,
                customerName: $lockedDelivery->customer_name,
                orderId: $lockedDelivery->order_id,
                deliveryId: $lockedDelivery->id,
                user: $user
            );

            return $lockedDelivery;
        });
    }

    /**
     * Owner cancels order after failed delivery.
     */
    public function cancelFailedDelivery(Delivery $delivery, string $reason, ?User $user = null): Delivery
    {
        return DB::transaction(function () use ($delivery, $reason, $user) {
            $lockedDelivery = Delivery::lockForUpdate()->with('order')->findOrFail($delivery->id);

            if ($lockedDelivery->status !== 'Failed') {
                throw new \DomainException("Cannot cancel delivery in '{$lockedDelivery->status}' status through the failed-delivery review workflow.");
            }

            $userId = $user?->id ?? Auth::id();
            $actorName = $user?->name ?? (Auth::user()?->name ?? 'Admin');

            $lockedDelivery->update([
                'status' => 'Failed',
                'is_delayed' => false,
                'failure_resolution' => Delivery::RESOLUTION_CANCELLED,
                'resolved_at' => now(),
                'resolved_by_user_id' => $userId,
            ]);

            // Parent order marked Cancelled
            $order = $lockedDelivery->order;
            $order->update([
                'status' => 'Cancelled',
                'notes' => $order->notes ? ($order->notes . " | Cancelled after failed delivery: " . $reason) : "Cancelled after failed delivery: " . $reason,
            ]);

            $this->activityLogService->log(
                action: 'Order Cancelled After Failed Delivery',
                entityType: 'Order',
                entityId: $order->id,
                description: sprintf(
                    'Order #%d (Delivery #%d) cancelled by %s after failed delivery. Reason: %s',
                    $order->id,
                    $lockedDelivery->id,
                    $actorName,
                    $reason
                )
            );

            $this->recordDeliveryUpdate(
                $lockedDelivery,
                DeliveryUpdate::EVENT_CANCELLED,
                'Order Cancelled',
                "Your order could not be completed and was cancelled. Reason: {$reason}.",
                $reason,
                $user
            );

            return $lockedDelivery;
        });
    }

    /**
     * Set, update, mark delayed, or clear optional Estimated Time of Delivery (ETA).
     */
    public function updateEta(Delivery $delivery, array $data, ?User $user = null): Delivery
    {
        return DB::transaction(function () use ($delivery, $data, $user) {
            $lockedDelivery = Delivery::lockForUpdate()->with('order')->findOrFail($delivery->id);

            if (!in_array($lockedDelivery->status, ['Assigned', 'En Route'], true) || $lockedDelivery->order?->status === 'Cancelled') {
                throw new \DomainException("Cannot update estimated delivery time for a delivery in '{$lockedDelivery->status}' status.");
            }

            $actorId = $user?->id ?? Auth::id();
            $clearEta = !empty($data['clear_eta']);
            $isDelayed = !empty($data['is_delayed']);
            $etaNotes = isset($data['eta_notes']) && trim((string) $data['eta_notes']) !== ''
                ? trim((string) $data['eta_notes'])
                : null;

            if ($clearEta) {
                $etaStart = null;
                $etaEnd = null;
            } else {
                $etaStart = !empty($data['eta_start']) ? Carbon::parse($data['eta_start']) : null;
                $etaEnd = ($etaStart && !empty($data['eta_end'])) ? Carbon::parse($data['eta_end']) : null;
            }

            if ($etaStart && $etaEnd && $etaEnd->lt($etaStart)) {
                throw new \InvalidArgumentException('Estimated arrival end time must be after or equal to the start time.');
            }

            $hadEta = $lockedDelivery->eta_start !== null;

            $lockedDelivery->update([
                'eta_start' => $etaStart,
                'eta_end' => $etaEnd,
                'eta_notes' => $etaNotes,
                'is_delayed' => $isDelayed,
                'eta_updated_at' => now(),
                'eta_updated_by_user_id' => $actorId,
            ]);

            $formattedEta = Delivery::formatEtaRange($etaStart, $etaEnd);

            if ($isDelayed) {
                $eventType = DeliveryUpdate::EVENT_ETA_DELAYED;
                $title = 'Delivery Delayed';
                $message = $formattedEta
                    ? "Your delivery is experiencing a delay. Updated estimated arrival: {$formattedEta} (estimate only, not guaranteed)."
                    : "Your delivery is experiencing a delay. An updated estimated arrival time will be shared once available.";
            } elseif ($etaStart && !$hadEta) {
                $eventType = DeliveryUpdate::EVENT_ETA_SET;
                $title = 'Estimated Arrival Time Set';
                $message = "Estimated arrival time is {$formattedEta} (estimate only, subject to route conditions).";
            } elseif ($etaStart && $hadEta) {
                $eventType = DeliveryUpdate::EVENT_ETA_UPDATED;
                $title = 'Estimated Arrival Time Updated';
                $message = "Your estimated arrival time has been updated to {$formattedEta} (estimate only, subject to route conditions).";
            } else {
                $eventType = DeliveryUpdate::EVENT_ETA_UPDATED;
                $title = 'Delivery Update Posted';
                if ($clearEta) {
                    $message = 'Estimated arrival time is currently unavailable. We will update you when a new estimate is ready.';
                } elseif ($etaNotes) {
                    $message = "Delivery update: {$etaNotes}";
                } else {
                    $message = 'Your delivery details were updated.';
                }
            }

            $this->recordDeliveryUpdate(
                $lockedDelivery,
                $eventType,
                $title,
                $message,
                $etaNotes,
                $user
            );

            $this->activityLogService->log(
                action: 'Delivery ETA Updated',
                entityType: 'Delivery',
                entityId: $lockedDelivery->id,
                description: sprintf(
                    'Delivery #%d (Order #%d) ETA updated%s%s',
                    $lockedDelivery->id,
                    $lockedDelivery->order_id,
                    $formattedEta ? " to {$formattedEta}" : ' (cleared/unavailable)',
                    $isDelayed ? ' [Marked Delayed]' : ''
                )
            );

            return $lockedDelivery->fresh(['order', 'updates']);
        });
    }

    private function recordDeliveryUpdate(
        Delivery $delivery,
        string $eventType,
        string $title,
        string $message,
        ?string $notes = null,
        ?User $user = null
    ): DeliveryUpdate {
        $actor = $user ?? Auth::user();

        return DeliveryUpdate::create([
            'delivery_id' => $delivery->id,
            'order_id' => $delivery->order_id,
            'customer_id' => $delivery->order?->customer_id,
            'event_type' => $eventType,
            'status' => $delivery->status,
            'title' => $title,
            'message' => $message,
            'eta_start' => $delivery->eta_start,
            'eta_end' => $delivery->eta_end,
            'is_delayed' => (bool) $delivery->is_delayed,
            'notes' => $notes,
            'updated_by_user_id' => $actor?->id,
            'updated_by_name' => $actor?->name ?? 'System',
        ]);
    }
}
