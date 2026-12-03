<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\JugInventory;
use App\Models\JugInventoryMovement;
use App\Models\Order;
use App\Models\Rider;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\JugInventoryService;
use App\Services\OrderService;
use Tests\TestCase;

class OwnerJugInventoryTest extends TestCase
{
    protected User $adminUser;
    protected User $riderUser;
    protected User $customerUser;
    protected Customer $customer;
    protected Rider $rider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::where('role', 'admin')->first();
        $this->riderUser = User::where('role', 'rider')->first();
        $this->rider = $this->riderUser->rider;
        $this->customerUser = User::where('role', 'customer')->first();
        $this->customer = $this->customerUser->customer;

        // Initialize deterministic JugInventory baseline inside test transaction
        $inventory = app(JugInventoryService::class)->getOrInitializeInventory();
        $inventory->update([
            'total_owned_jugs' => 200,
            'damaged_jugs' => 0,
            'missing_jugs' => 0,
        ]);
    }

    public function test_owner_can_view_jug_inventory_dashboard_and_reconciliation_summary(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('jug-inventory.index'));
        $response->assertStatus(200);
        $response->assertSee('Owner Jug Inventory');
        $response->assertSee('Total Owned Jugs');
        $response->assertSee('Available at Station');
        $response->assertSee('With Customers');
        $response->assertSee('Assigned to Riders');
        $response->assertSee('Damaged Jugs');
        $response->assertSee('Missing / Unaccounted');
        $response->assertSee('Fleet Reconciliation Summary');
        $response->assertSee('Jugs With Customers');
        $response->assertSee('Jugs Assigned to Riders');
    }

    public function test_only_admin_can_access_and_adjust_owner_jug_inventory(): void
    {
        // Rider forbidden
        $this->actingAs($this->riderUser)->get(route('jug-inventory.index'))->assertStatus(403);
        $this->actingAs($this->riderUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'add_stock',
            'quantity' => 5,
            'reason' => 'Unauthorized attempt',
        ])->assertStatus(403);

        // Customer forbidden
        $this->actingAs($this->customerUser)->get(route('jug-inventory.index'))->assertStatus(403);
        $this->actingAs($this->customerUser)->post(route('jug-inventory.reconcile'), [
            'physical_available_count' => 100,
            'variance_resolution' => 'mark_missing',
            'reason' => 'Unauthorized attempt',
        ])->assertStatus(403);

        // Unauthenticated redirected
        auth()->logout();
        $this->get(route('jug-inventory.index'))->assertRedirect('/login');
    }

    public function test_new_order_and_rider_assignment_updates_rider_and_available_jugs_and_logs_movement(): void
    {
        $jugService = app(JugInventoryService::class);
        $before = $jugService->getSummary();

        // Create Pending order for 6 jugs
        $order = app(OrderService::class)->createOrder([
            'customer_id' => $this->customer->id,
            'round_count' => 4,
            'flat_count' => 2,
            'payment_method' => 'Cash',
        ]);

        // Pending order does not yet assign jugs to rider, but shows under pending_order_jugs
        $afterOrder = $jugService->getSummary();
        $this->assertEquals($before['jugs_with_riders'], $afterOrder['jugs_with_riders']);
        $this->assertEquals($before['pending_order_jugs'] + 6, $afterOrder['pending_order_jugs']);

        // Assign rider -> 6 jugs move from station available to assigned to riders
        $delivery = app(DeliveryService::class)->assignRiderToOrder($order, $this->rider, 1);

        $afterAssign = $jugService->getSummary();
        $this->assertEquals($before['jugs_with_riders'] + 6, $afterAssign['jugs_with_riders']);
        $this->assertEquals($before['available_jugs'] - 6, $afterAssign['available_jugs']);
        $this->assertEquals($before['total_owned_jugs'], $afterAssign['total_owned_jugs']);

        $movement = JugInventoryMovement::where('order_id', $order->id)
            ->where('movement_type', JugInventoryMovement::TYPE_DELIVERY_ASSIGNED)
            ->first();

        $this->assertNotNull($movement);
        $this->assertEquals(6, $movement->quantity_change);
        $this->assertEquals($delivery->id, $movement->delivery_id);
    }

    public function test_completed_delivery_with_returned_jugs_updates_customer_rider_and_station_available_balances(): void
    {
        $jugService = app(JugInventoryService::class);
        $deliveryService = app(DeliveryService::class);

        $before = $jugService->getSummary();
        $initialCustomerHeld = (int) $this->customer->jugLedger->jugs_held;

        // Order 5 jugs, assign rider, start, complete returning 2 empty jugs (net +3 held by customer)
        $order = app(OrderService::class)->createOrder([
            'customer_id' => $this->customer->id,
            'round_count' => 5,
            'flat_count' => 0,
            'payment_method' => 'Cash',
        ]);

        $delivery = $deliveryService->assignRiderToOrder($order, $this->rider, 1);
        $deliveryService->startDelivery($delivery);
        $deliveryService->completeDelivery($delivery, returnedJugs: 2, notes: '2 empties collected');

        $this->customer->refresh();
        $after = $jugService->getSummary();

        // Customer ledger incremented by 5 - 2 = +3
        $this->assertEquals($initialCustomerHeld + 3, $this->customer->jugLedger->jugs_held);
        $this->assertEquals($before['jugs_with_customers'] + 3, $after['jugs_with_customers']);

        // Rider count returns to baseline (delivery completed)
        $this->assertEquals($before['jugs_with_riders'], $after['jugs_with_riders']);

        // Station available decreased by net 3 jugs kept by customer (5 out, 2 returned)
        $this->assertEquals($before['available_jugs'] - 3, $after['available_jugs']);
        $this->assertEquals($before['total_owned_jugs'], $after['total_owned_jugs']);

        $movement = JugInventoryMovement::where('order_id', $order->id)
            ->where('movement_type', JugInventoryMovement::TYPE_DELIVERY_COMPLETED)
            ->first();

        $this->assertNotNull($movement);
        $this->assertEquals(3, $movement->quantity_change);
        $this->assertEquals($this->customer->id, $movement->customer_id);
    }

    public function test_failed_delivery_and_cancelled_order_return_rider_jugs_to_station_available(): void
    {
        $jugService = app(JugInventoryService::class);
        $deliveryService = app(DeliveryService::class);
        $orderService = app(OrderService::class);

        $baseline = $jugService->getSummary();

        // Scenario A: Delivery assigned -> Started -> Failed
        $order1 = $orderService->createOrder([
            'customer_id' => $this->customer->id,
            'round_count' => 4,
            'flat_count' => 0,
            'payment_method' => 'Cash',
        ]);
        $del1 = $deliveryService->assignRiderToOrder($order1, $this->rider, 1);
        $this->assertEquals($baseline['available_jugs'] - 4, $jugService->getSummary()['available_jugs']);

        $deliveryService->startDelivery($del1);
        $deliveryService->failDelivery($del1, 'Customer unavailable', 'Gate locked', $this->riderUser);

        $afterFail = $jugService->getSummary();
        $this->assertEquals($baseline['jugs_with_riders'], $afterFail['jugs_with_riders']);
        $this->assertEquals($baseline['available_jugs'], $afterFail['available_jugs']);

        $this->assertDatabaseHas('jug_inventory_movements', [
            'order_id' => $order1->id,
            'movement_type' => JugInventoryMovement::TYPE_DELIVERY_FAILED,
            'quantity_change' => -4,
        ]);

        // Scenario B: Order assigned -> Cancelled by Admin
        $order2 = $orderService->createOrder([
            'customer_id' => $this->customer->id,
            'round_count' => 3,
            'flat_count' => 0,
            'payment_method' => 'Cash',
        ]);
        $deliveryService->assignRiderToOrder($order2, $this->rider, 2);
        $this->assertEquals($baseline['available_jugs'] - 3, $jugService->getSummary()['available_jugs']);

        $orderService->cancelOrder($order2, 'Customer called to cancel');

        $afterCancel = $jugService->getSummary();
        $this->assertEquals($baseline['jugs_with_riders'], $afterCancel['jugs_with_riders']);
        $this->assertEquals($baseline['available_jugs'], $afterCancel['available_jugs']);

        $this->assertDatabaseHas('jug_inventory_movements', [
            'order_id' => $order2->id,
            'movement_type' => JugInventoryMovement::TYPE_ORDER_CANCELLED,
            'quantity_change' => -3,
        ]);
    }

    public function test_owner_can_add_and_remove_owned_jug_stock_with_adjustment_history(): void
    {
        $before = app(JugInventoryService::class)->getSummary();

        // Add 25 new owned jugs
        $addResp = $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'add_stock',
            'quantity' => 25,
            'reason' => 'Purchased 25 new polycarbonate containers',
            'movement_date' => now()->toDateString(),
        ]);
        $addResp->assertSessionHas('success');

        $afterAdd = app(JugInventoryService::class)->getSummary();
        $this->assertEquals($before['total_owned_jugs'] + 25, $afterAdd['total_owned_jugs']);
        $this->assertEquals($before['available_jugs'] + 25, $afterAdd['available_jugs']);

        // Remove 10 owned jugs
        $removeResp = $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'remove_stock',
            'quantity' => 10,
            'reason' => 'Retired 10 old containers from circulation',
        ]);
        $removeResp->assertSessionHas('success');

        $afterRemove = app(JugInventoryService::class)->getSummary();
        $this->assertEquals($before['total_owned_jugs'] + 15, $afterRemove['total_owned_jugs']);
        $this->assertEquals($before['available_jugs'] + 15, $afterRemove['available_jugs']);

        // Verify movement history records
        $addMovement = JugInventoryMovement::where('movement_type', JugInventoryMovement::TYPE_ADD_STOCK)
            ->latest('id')
            ->first();
        $this->assertNotNull($addMovement);
        $this->assertEquals(200, $addMovement->previous_quantity);
        $this->assertEquals(25, $addMovement->quantity_change);
        $this->assertEquals(225, $addMovement->new_quantity);
        $this->assertEquals($this->adminUser->id, $addMovement->recorded_by);
        $this->assertEquals($this->adminUser->name, $addMovement->recorded_by_name);
        $this->assertEquals('Purchased 25 new polycarbonate containers', $addMovement->reason);

        // Activity log recorded
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Jug Inventory Adjusted',
            'entity_type' => 'JugInventory',
        ]);
    }

    public function test_owner_can_mark_restore_and_dispose_damaged_jugs_distinct_from_usable_fleet(): void
    {
        $jugService = app(JugInventoryService::class);
        $before = $jugService->getSummary();

        // 1. Mark 12 station jugs as damaged -> total owned stays 200, usable & available drop by 12
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'marked_damaged',
            'quantity' => 12,
            'reason' => 'Cracked rims found during wash inspection',
        ])->assertSessionHas('success');

        $afterDamage = $jugService->getSummary();
        $this->assertEquals(200, $afterDamage['total_owned_jugs']);
        $this->assertEquals(12, $afterDamage['damaged_jugs']);
        $this->assertEquals(188, $afterDamage['usable_jugs']);
        $this->assertEquals($before['available_jugs'] - 12, $afterDamage['available_jugs']);

        // 2. Repair/restore 4 damaged jugs -> damaged drops to 8, available increases by 4
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'restore_damaged',
            'quantity' => 4,
            'reason' => 'Replaced damaged caps/handles on 4 jugs',
        ])->assertSessionHas('success');

        $afterRestore = $jugService->getSummary();
        $this->assertEquals(200, $afterRestore['total_owned_jugs']);
        $this->assertEquals(8, $afterRestore['damaged_jugs']);
        $this->assertEquals(192, $afterRestore['usable_jugs']);
        $this->assertEquals($before['available_jugs'] - 8, $afterRestore['available_jugs']);

        // 3. Dispose 5 damaged jugs permanently -> damaged drops to 3, total owned drops to 195, available unchanged
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'dispose_damaged',
            'quantity' => 5,
            'reason' => 'Scrapped 5 cracked containers beyond repair',
        ])->assertSessionHas('success');

        $afterDispose = $jugService->getSummary();
        $this->assertEquals(195, $afterDispose['total_owned_jugs']);
        $this->assertEquals(3, $afterDispose['damaged_jugs']);
        $this->assertEquals(192, $afterDispose['usable_jugs']);
        $this->assertEquals($before['available_jugs'] - 8, $afterDispose['available_jugs']);
    }

    public function test_owner_can_mark_and_recover_missing_jugs_distinct_from_usable_fleet(): void
    {
        $jugService = app(JugInventoryService::class);
        $before = $jugService->getSummary();

        // Mark 7 jugs missing -> total_owned stays 200, missing=7, usable=193, available drops by 7
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'marked_missing',
            'quantity' => 7,
            'reason' => '7 empty jugs unaccounted after Zone 2 shift',
        ])->assertSessionHas('success');

        $afterMissing = $jugService->getSummary();
        $this->assertEquals(200, $afterMissing['total_owned_jugs']);
        $this->assertEquals(7, $afterMissing['missing_jugs']);
        $this->assertEquals(193, $afterMissing['usable_jugs']);
        $this->assertEquals($before['available_jugs'] - 7, $afterMissing['available_jugs']);

        // Recover 3 missing jugs -> missing=4, available increases by 3
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'recover_missing',
            'quantity' => 3,
            'reason' => '3 missing jugs returned by store delivery driver',
        ])->assertSessionHas('success');

        $afterRecover = $jugService->getSummary();
        $this->assertEquals(200, $afterRecover['total_owned_jugs']);
        $this->assertEquals(4, $afterRecover['missing_jugs']);
        $this->assertEquals(196, $afterRecover['usable_jugs']);
        $this->assertEquals($before['available_jugs'] - 4, $afterRecover['available_jugs']);
    }

    public function test_negative_and_over_limit_inventory_adjustments_are_rejected(): void
    {
        $jugService = app(JugInventoryService::class);
        $before = $jugService->getSummary();

        // 1. Zero or negative quantity rejected
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'add_stock',
            'quantity' => 0,
            'reason' => 'Zero quantity test',
        ])->assertSessionHasErrors(['quantity']);

        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'add_stock',
            'quantity' => -5,
            'reason' => 'Negative quantity test',
        ])->assertSessionHasErrors(['quantity']);

        // 2. Empty reason rejected
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'add_stock',
            'quantity' => 5,
            'reason' => '',
        ])->assertSessionHasErrors(['reason']);

        // 3. Marking damaged/missing or removing more than station available rejected
        $tooMany = $before['available_jugs'] + 50;
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'marked_damaged',
            'quantity' => $tooMany,
            'reason' => 'Exceeds available',
        ])->assertSessionHasErrors(['quantity']);

        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'remove_stock',
            'quantity' => $tooMany,
            'reason' => 'Exceeds available',
        ])->assertSessionHasErrors(['quantity']);

        // 4. Restoring/disposing more than damaged rejected (currently 0 damaged)
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'restore_damaged',
            'quantity' => 1,
            'reason' => 'No damaged jugs exist',
        ])->assertSessionHasErrors(['quantity']);

        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'dispose_damaged',
            'quantity' => 1,
            'reason' => 'No damaged jugs exist',
        ])->assertSessionHasErrors(['quantity']);

        // 5. Recovering more than missing rejected (currently 0 missing)
        $this->actingAs($this->adminUser)->post(route('jug-inventory.adjust'), [
            'adjustment_type' => 'recover_missing',
            'quantity' => 1,
            'reason' => 'No missing jugs exist',
        ])->assertSessionHasErrors(['quantity']);

        // Balances remain untouched
        $after = $jugService->getSummary();
        $this->assertEquals($before['total_owned_jugs'], $after['total_owned_jugs']);
        $this->assertEquals($before['damaged_jugs'], $after['damaged_jugs']);
        $this->assertEquals($before['missing_jugs'], $after['missing_jugs']);
    }

    public function test_physical_count_reconciliation_handles_shortage_surplus_and_balanced_counts(): void
    {
        $jugService = app(JugInventoryService::class);
        $baseline = $jugService->getSummary();
        $expectedAvail = $baseline['available_jugs'];

        // 1. Shortage of 6 jugs -> resolution 'mark_missing' adds 6 to missing_jugs, available matches physical count
        $shortageCount = max(0, $expectedAvail - 6);
        $this->actingAs($this->adminUser)->post(route('jug-inventory.reconcile'), [
            'physical_available_count' => $shortageCount,
            'variance_resolution' => 'mark_missing',
            'reason' => 'Evening stack count found 6 fewer jugs',
        ])->assertSessionHas('success');

        $afterShortage = $jugService->getSummary();
        $this->assertEquals($shortageCount, $afterShortage['available_jugs']);
        $this->assertEquals(6, $afterShortage['missing_jugs']);
        $this->assertNotNull($afterShortage['inventory']->last_reconciled_at);

        // 2. Surplus of 4 jugs found -> resolution 'recover_missing' reduces missing from 6 to 2
        $surplusCount = $shortageCount + 4;
        $this->actingAs($this->adminUser)->post(route('jug-inventory.reconcile'), [
            'physical_available_count' => $surplusCount,
            'variance_resolution' => 'recover_missing',
            'reason' => 'Found 4 jugs behind delivery bay',
        ])->assertSessionHas('success');

        $afterSurplus = $jugService->getSummary();
        $this->assertEquals($surplusCount, $afterSurplus['available_jugs']);
        $this->assertEquals(2, $afterSurplus['missing_jugs']);

        // 3. Balanced reconciliation (variance = 0)
        $this->actingAs($this->adminUser)->post(route('jug-inventory.reconcile'), [
            'physical_available_count' => $surplusCount,
            'variance_resolution' => 'mark_missing',
            'reason' => 'Morning verification count matches system',
        ])->assertSessionHas('success');

        $latestMovement = JugInventoryMovement::where('movement_type', JugInventoryMovement::TYPE_MANUAL_RECONCILIATION)
            ->latest('id')
            ->first();
        $this->assertEquals(0, $latestMovement->quantity_change);
    }

    public function test_customer_manual_jug_adjustment_reflects_in_owner_jug_inventory_without_duplicating_records(): void
    {
        $jugService = app(JugInventoryService::class);
        $before = $jugService->getSummary();
        $oldCustomerJugs = (int) $this->customer->jugLedger->jugs_held;
        $newCustomerJugs = $oldCustomerJugs + 5;

        // Admin manually adjusts customer's jug balance on Customer page
        $this->actingAs($this->adminUser)->post(route('customers.adjust-jugs', $this->customer), [
            'new_balance' => $newCustomerJugs,
            'reason' => 'Customer borrowed 5 extra spare jugs',
        ])->assertSessionHas('success');

        $after = $jugService->getSummary();

        // Owner Jug Inventory reflects the exact jug ledger change without creating duplicate customer ledger records
        $this->assertEquals($before['jugs_with_customers'] + 5, $after['jugs_with_customers']);
        $this->assertEquals($before['available_jugs'] - 5, $after['available_jugs']);

        $this->assertDatabaseHas('jug_inventory_movements', [
            'customer_id' => $this->customer->id,
            'movement_type' => JugInventoryMovement::TYPE_CUSTOMER_ADJUSTMENT,
            'quantity_change' => 5,
        ]);
    }
}
