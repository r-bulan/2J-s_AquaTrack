<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdjustJugInventoryRequest;
use App\Http\Requests\ReconcileJugInventoryRequest;
use App\Models\Delivery;
use App\Models\JugInventoryMovement;
use App\Models\JugLedger;
use App\Services\JugInventoryService;
use Illuminate\Http\Request;

class JugInventoryController extends Controller
{
    public function __construct(
        protected JugInventoryService $jugInventoryService
    ) {}

    public function index(Request $request)
    {
        $summary = $this->jugInventoryService->getSummary();

        // Reuse existing customer jug ledgers without duplicating customer jug records
        $customerLedgers = JugLedger::with('customer')
            ->where('jugs_held', '>', 0)
            ->orderByDesc('jugs_held')
            ->orderBy('customer_name')
            ->get();

        // Reuse existing active rider deliveries
        $riderDeliveries = Delivery::with(['rider', 'order'])
            ->whereIn('status', ['Assigned', 'En Route'])
            ->orderBy('rider_name')
            ->orderBy('route_order')
            ->get();

        $filter = $request->query('filter', 'all');
        $search = $request->query('search');

        $movementsQuery = JugInventoryMovement::with(['customer', 'order', 'recorder'])
            ->orderBy('movement_date', 'desc')
            ->orderBy('id', 'desc');

        if ($filter === 'manual') {
            $movementsQuery->whereIn('movement_type', [
                JugInventoryMovement::TYPE_ADD_STOCK,
                JugInventoryMovement::TYPE_REMOVE_STOCK,
                JugInventoryMovement::TYPE_MANUAL_RECONCILIATION,
                JugInventoryMovement::TYPE_CUSTOMER_ADJUSTMENT,
            ]);
        } elseif ($filter === 'damaged_missing') {
            $movementsQuery->whereIn('movement_type', [
                JugInventoryMovement::TYPE_MARKED_DAMAGED,
                JugInventoryMovement::TYPE_RESTORE_DAMAGED,
                JugInventoryMovement::TYPE_DISPOSE_DAMAGED,
                JugInventoryMovement::TYPE_MARKED_MISSING,
                JugInventoryMovement::TYPE_RECOVER_MISSING,
            ]);
        } elseif ($filter === 'operations') {
            $movementsQuery->whereIn('movement_type', [
                JugInventoryMovement::TYPE_DELIVERY_ASSIGNED,
                JugInventoryMovement::TYPE_DELIVERY_COMPLETED,
                JugInventoryMovement::TYPE_DELIVERY_FAILED,
                JugInventoryMovement::TYPE_ORDER_CANCELLED,
            ]);
        }

        if ($search) {
            $movementsQuery->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('recorded_by_name', 'like', "%{$search}%");
            });
        }

        $movements = $movementsQuery->paginate(15)->withQueryString();

        return view('jug_inventory.index', array_merge($summary, [
            'customerLedgers' => $customerLedgers,
            'riderDeliveries' => $riderDeliveries,
            'movements' => $movements,
            'filter' => $filter,
            'search' => $search,
        ]));
    }

    public function adjust(AdjustJugInventoryRequest $request)
    {
        $validated = $request->validated();

        $movement = $this->jugInventoryService->recordManualAdjustment(
            adjustmentType: $validated['adjustment_type'],
            quantity: (int) $validated['quantity'],
            reason: $validated['reason'],
            user: $request->user(),
            movementDate: $validated['movement_date'] ?? null
        );

        return back()->with('success', "Jug inventory adjusted ({$movement->type_label}: " . ($movement->quantity_change > 0 ? "+{$movement->quantity_change}" : $movement->quantity_change) . "). Station available: {$movement->new_available}.");
    }

    public function reconcile(ReconcileJugInventoryRequest $request)
    {
        $validated = $request->validated();

        $movement = $this->jugInventoryService->reconcilePhysicalCount(
            physicalAvailableCount: (int) $validated['physical_available_count'],
            varianceResolution: $validated['variance_resolution'],
            reason: $validated['reason'],
            user: $request->user(),
            movementDate: $validated['movement_date'] ?? null
        );

        $varianceText = $movement->quantity_change === 0
            ? 'No variance — physical count matches system records.'
            : 'Variance recorded: ' . ($movement->quantity_change > 0 ? "+{$movement->quantity_change}" : $movement->quantity_change) . ' jugs.';

        return back()->with('success', "Physical jug inventory reconciled to {$movement->new_available} available jugs. {$varianceText}");
    }
}
