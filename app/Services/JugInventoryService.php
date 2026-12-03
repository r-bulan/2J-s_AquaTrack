<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\InventoryItem;
use App\Models\JugInventory;
use App\Models\JugInventoryMovement;
use App\Models\JugLedger;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JugInventoryService
{
    public function __construct(
        protected ActivityLogService $activityLogService
    ) {}

    /**
     * Fetch the singleton owner jug inventory record, initializing it cleanly
     * from existing authoritative station records if not yet created.
     */
    public function getOrInitializeInventory(bool $lock = false): JugInventory
    {
        $query = JugInventory::query();
        if ($lock) {
            $query->lockForUpdate();
        }

        $inventory = $query->first();

        if (!$inventory) {
            $withCustomers = (int) JugLedger::sum('jugs_held');
            $withRiders = (int) Delivery::whereIn('status', ['Assigned', 'En Route'])->sum('jug_count');
            $gallonItems = (int) InventoryItem::where('category', 'Gallons')->sum('quantity');

            $initialOwned = max($gallonItems, $withCustomers + $withRiders);

            $inventory = JugInventory::create([
                'total_owned_jugs' => $initialOwned,
                'damaged_jugs' => 0,
                'missing_jugs' => 0,
                'notes' => 'Auto-initialized from existing station gallon records',
            ]);

            if ($lock) {
                $inventory = JugInventory::where('id', $inventory->id)->lockForUpdate()->firstOrFail();
            }
        }

        return $inventory;
    }

    /**
     * Compute real-time jug inventory summary and reconciliation metrics,
     * reusing jug_ledgers and active deliveries without duplicating records.
     */
    public function getSummary(?JugInventory $inventory = null): array
    {
        $inventory = $inventory ?? $this->getOrInitializeInventory();

        $withCustomers = (int) JugLedger::sum('jugs_held');
        $customersWithJugsCount = JugLedger::where('jugs_held', '>', 0)->count();

        $withRiders = (int) Delivery::whereIn('status', ['Assigned', 'En Route'])->sum('jug_count');
        $activeRiderDeliveriesCount = Delivery::whereIn('status', ['Assigned', 'En Route'])->count();

        $pendingOrderJugs = (int) Order::where('status', 'Pending')->sum('jug_count');
        $pendingOrdersCount = Order::where('status', 'Pending')->count();

        $totalOwned = (int) $inventory->total_owned_jugs;
        $damaged = (int) $inventory->damaged_jugs;
        $missing = (int) $inventory->missing_jugs;
        $nonUsable = $damaged + $missing;
        $usable = max(0, $totalOwned - $nonUsable);

        $rawAvailable = $totalOwned - $damaged - $missing - $withCustomers - $withRiders;
        $available = max(0, $rawAvailable);
        $discrepancy = $rawAvailable < 0 ? abs($rawAvailable) : 0;
        $accountedTotal = $available + $withCustomers + $withRiders + $damaged + $missing;

        return [
            'inventory' => $inventory,
            'total_owned_jugs' => $totalOwned,
            'available_jugs' => $available,
            'raw_available' => $rawAvailable,
            'jugs_with_customers' => $withCustomers,
            'customers_with_jugs_count' => $customersWithJugsCount,
            'jugs_with_riders' => $withRiders,
            'active_rider_deliveries_count' => $activeRiderDeliveriesCount,
            'pending_order_jugs' => $pendingOrderJugs,
            'pending_orders_count' => $pendingOrdersCount,
            'damaged_jugs' => $damaged,
            'missing_jugs' => $missing,
            'non_usable_jugs' => $nonUsable,
            'usable_jugs' => $usable,
            'accounted_total' => $accountedTotal,
            'reconciliation_discrepancy' => $discrepancy,
            'is_balanced' => $rawAvailable >= 0,
        ];
    }

    /**
     * Record a manual owner inventory adjustment with non-negative safeguards and audit logging.
     *
     * @throws ValidationException
     */
    public function recordManualAdjustment(
        string $adjustmentType,
        int $quantity,
        string $reason,
        User $user,
        ?string $movementDate = null
    ): JugInventoryMovement {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['Adjustment quantity must be greater than zero.'],
            ]);
        }

        return DB::transaction(function () use ($adjustmentType, $quantity, $reason, $user, $movementDate) {
            $inventory = $this->getOrInitializeInventory(lock: true);
            $summary = $this->getSummary($inventory);
            $prevAvailable = $summary['raw_available'];
            $availableUsable = $summary['available_jugs'];

            $oldValues = [
                'total_owned_jugs' => $inventory->total_owned_jugs,
                'damaged_jugs' => $inventory->damaged_jugs,
                'missing_jugs' => $inventory->missing_jugs,
                'available_jugs' => $availableUsable,
            ];

            switch ($adjustmentType) {
                case JugInventoryMovement::TYPE_ADD_STOCK:
                    $targetBucket = 'total_owned';
                    $prevQty = $inventory->total_owned_jugs;
                    $delta = $quantity;
                    $newQty = $prevQty + $quantity;
                    $inventory->total_owned_jugs = $newQty;
                    break;

                case JugInventoryMovement::TYPE_REMOVE_STOCK:
                    if ($quantity > $availableUsable) {
                        throw ValidationException::withMessages([
                            'quantity' => ["Cannot remove more jugs than currently available at the station ({$availableUsable})."],
                        ]);
                    }
                    $targetBucket = 'total_owned';
                    $prevQty = $inventory->total_owned_jugs;
                    $delta = -$quantity;
                    $newQty = $prevQty - $quantity;
                    $inventory->total_owned_jugs = $newQty;
                    break;

                case JugInventoryMovement::TYPE_MARKED_DAMAGED:
                    if ($quantity > $availableUsable) {
                        throw ValidationException::withMessages([
                            'quantity' => ["Cannot mark more jugs as damaged than available at the station ({$availableUsable})."],
                        ]);
                    }
                    $targetBucket = 'damaged';
                    $prevQty = $inventory->damaged_jugs;
                    $delta = $quantity;
                    $newQty = $prevQty + $quantity;
                    $inventory->damaged_jugs = $newQty;
                    break;

                case JugInventoryMovement::TYPE_RESTORE_DAMAGED:
                    if ($quantity > $inventory->damaged_jugs) {
                        throw ValidationException::withMessages([
                            'quantity' => ["Cannot restore more jugs than currently marked damaged ({$inventory->damaged_jugs})."],
                        ]);
                    }
                    $targetBucket = 'damaged';
                    $prevQty = $inventory->damaged_jugs;
                    $delta = -$quantity;
                    $newQty = $prevQty - $quantity;
                    $inventory->damaged_jugs = $newQty;
                    break;

                case JugInventoryMovement::TYPE_DISPOSE_DAMAGED:
                    if ($quantity > $inventory->damaged_jugs) {
                        throw ValidationException::withMessages([
                            'quantity' => ["Cannot dispose more jugs than currently marked damaged ({$inventory->damaged_jugs})."],
                        ]);
                    }
                    $targetBucket = 'damaged';
                    $prevQty = $inventory->damaged_jugs;
                    $delta = -$quantity;
                    $newQty = $prevQty - $quantity;
                    $inventory->damaged_jugs = $newQty;
                    $inventory->total_owned_jugs = max(0, $inventory->total_owned_jugs - $quantity);
                    break;

                case JugInventoryMovement::TYPE_MARKED_MISSING:
                    if ($quantity > $availableUsable) {
                        throw ValidationException::withMessages([
                            'quantity' => ["Cannot mark more jugs as missing than available at the station ({$availableUsable})."],
                        ]);
                    }
                    $targetBucket = 'missing';
                    $prevQty = $inventory->missing_jugs;
                    $delta = $quantity;
                    $newQty = $prevQty + $quantity;
                    $inventory->missing_jugs = $newQty;
                    break;

                case JugInventoryMovement::TYPE_RECOVER_MISSING:
                    if ($quantity > $inventory->missing_jugs) {
                        throw ValidationException::withMessages([
                            'quantity' => ["Cannot recover more jugs than currently marked missing ({$inventory->missing_jugs})."],
                        ]);
                    }
                    $targetBucket = 'missing';
                    $prevQty = $inventory->missing_jugs;
                    $delta = -$quantity;
                    $newQty = $prevQty - $quantity;
                    $inventory->missing_jugs = $newQty;
                    break;

                default:
                    throw ValidationException::withMessages([
                        'adjustment_type' => ['Invalid jug inventory adjustment type selected.'],
                    ]);
            }

            $inventory->save();
            $newSummary = $this->getSummary($inventory->fresh());
            $newAvailable = $newSummary['raw_available'];

            $movement = JugInventoryMovement::create([
                'jug_inventory_id' => $inventory->id,
                'movement_type' => $adjustmentType,
                'target_bucket' => $targetBucket,
                'previous_quantity' => $prevQty,
                'quantity_change' => $delta,
                'new_quantity' => $newQty,
                'previous_available' => $prevAvailable,
                'new_available' => $newAvailable,
                'reason' => trim($reason),
                'movement_date' => $movementDate ?: now()->toDateString(),
                'recorded_by' => $user->id,
                'recorded_by_name' => $user->name,
            ]);

            $label = JugInventoryMovement::TYPE_LABELS[$adjustmentType] ?? $adjustmentType;
            $this->activityLogService->log(
                action: 'Jug Inventory Adjusted',
                entityType: 'JugInventory',
                entityId: $inventory->id,
                description: sprintf(
                    '%s (%+d jugs on %s). Station available: %d -> %d. Reason: %s',
                    $label,
                    $delta,
                    $targetBucket,
                    $prevAvailable,
                    $newAvailable,
                    trim($reason)
                ),
                oldValues: $oldValues,
                newValues: [
                    'total_owned_jugs' => $inventory->total_owned_jugs,
                    'damaged_jugs' => $inventory->damaged_jugs,
                    'missing_jugs' => $inventory->missing_jugs,
                    'available_jugs' => $newSummary['available_jugs'],
                ]
            );

            return $movement;
        });
    }

    /**
     * Reconcile the physical available jug count at the station against calculated expected availability.
     *
     * @throws ValidationException
     */
    public function reconcilePhysicalCount(
        int $physicalAvailableCount,
        string $varianceResolution,
        string $reason,
        User $user,
        ?string $movementDate = null
    ): JugInventoryMovement {
        if ($physicalAvailableCount < 0) {
            throw ValidationException::withMessages([
                'physical_available_count' => ['Physical count cannot be negative.'],
            ]);
        }

        return DB::transaction(function () use ($physicalAvailableCount, $varianceResolution, $reason, $user, $movementDate) {
            $inventory = $this->getOrInitializeInventory(lock: true);
            $summary = $this->getSummary($inventory);
            $expectedAvailable = $summary['raw_available'];
            $variance = $physicalAvailableCount - $expectedAvailable;

            $oldValues = [
                'total_owned_jugs' => $inventory->total_owned_jugs,
                'damaged_jugs' => $inventory->damaged_jugs,
                'missing_jugs' => $inventory->missing_jugs,
                'expected_available' => $expectedAvailable,
            ];

            if ($variance > 0) {
                if ($varianceResolution === 'recover_missing' && $inventory->missing_jugs > 0) {
                    $recovered = min($variance, $inventory->missing_jugs);
                    $inventory->missing_jugs -= $recovered;
                    $remainingSurplus = $variance - $recovered;
                    if ($remainingSurplus > 0) {
                        $inventory->total_owned_jugs += $remainingSurplus;
                    }
                } else {
                    $inventory->total_owned_jugs += $variance;
                }
            } elseif ($variance < 0) {
                $shortage = abs($variance);
                if ($varianceResolution === 'adjust_total') {
                    if ($shortage > $inventory->total_owned_jugs) {
                        throw ValidationException::withMessages([
                            'physical_available_count' => ['Adjustment exceeds total owned jugs.'],
                        ]);
                    }
                    $inventory->total_owned_jugs -= $shortage;
                } else {
                    // Default: mark_missing (keeps total_owned accurate while flagging unaccounted shortage)
                    $inventory->missing_jugs += $shortage;
                }
            }

            $inventory->last_reconciled_at = now();
            $inventory->save();

            $newSummary = $this->getSummary($inventory->fresh());
            $newAvailable = $newSummary['raw_available'];

            $movement = JugInventoryMovement::create([
                'jug_inventory_id' => $inventory->id,
                'movement_type' => JugInventoryMovement::TYPE_MANUAL_RECONCILIATION,
                'target_bucket' => 'available',
                'previous_quantity' => $expectedAvailable,
                'quantity_change' => $variance,
                'new_quantity' => $physicalAvailableCount,
                'previous_available' => $expectedAvailable,
                'new_available' => $newAvailable,
                'reason' => trim($reason),
                'movement_date' => $movementDate ?: now()->toDateString(),
                'recorded_by' => $user->id,
                'recorded_by_name' => $user->name,
            ]);

            $this->activityLogService->log(
                action: 'Jug Inventory Reconciled',
                entityType: 'JugInventory',
                entityId: $inventory->id,
                description: sprintf(
                    'Physical count reconciled: Expected %d, Counted %d (Variance: %+d, Resolution: %s). Reason: %s',
                    $expectedAvailable,
                    $physicalAvailableCount,
                    $variance,
                    $varianceResolution,
                    trim($reason)
                ),
                oldValues: $oldValues,
                newValues: [
                    'total_owned_jugs' => $inventory->total_owned_jugs,
                    'damaged_jugs' => $inventory->damaged_jugs,
                    'missing_jugs' => $inventory->missing_jugs,
                    'new_available' => $newAvailable,
                ]
            );

            return $movement;
        });
    }

    /**
     * Record an operational jug movement triggered by deliveries, cancellations, or customer adjustments.
     */
    public function recordOperationalMovement(
        string $movementType,
        string $targetBucket,
        int $previousQuantity,
        int $quantityChange,
        int $newQuantity,
        int $previousAvailable,
        int $newAvailable,
        string $reason,
        ?int $customerId = null,
        ?string $customerName = null,
        ?int $orderId = null,
        ?int $deliveryId = null,
        ?User $user = null
    ): JugInventoryMovement {
        $inventory = $this->getOrInitializeInventory();
        $actor = $user ?? Auth::user();

        return JugInventoryMovement::create([
            'jug_inventory_id' => $inventory->id,
            'movement_type' => $movementType,
            'target_bucket' => $targetBucket,
            'previous_quantity' => $previousQuantity,
            'quantity_change' => $quantityChange,
            'new_quantity' => $newQuantity,
            'previous_available' => $previousAvailable,
            'new_available' => $newAvailable,
            'reason' => $reason,
            'movement_date' => now()->toDateString(),
            'customer_id' => $customerId,
            'customer_name' => $customerName,
            'order_id' => $orderId,
            'delivery_id' => $deliveryId,
            'recorded_by' => $actor?->id,
            'recorded_by_name' => $actor?->name ?? 'System',
        ]);
    }
}
