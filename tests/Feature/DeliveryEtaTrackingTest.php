<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\DeliveryUpdate;
use App\Models\Order;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\OrderService;
use Carbon\Carbon;
use Tests\TestCase;

class DeliveryEtaTrackingTest extends TestCase
{
    protected User $admin;
    protected User $riderUserA;
    protected Rider $riderA;
    protected User $riderUserB;
    protected Rider $riderB;
    protected User $customerUser;
    protected Customer $customer;
    protected User $otherCustomerUser;
    protected Customer $otherCustomer;
    protected OrderService $orderService;
    protected DeliveryService $deliveryService;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('round_gallon_price', '35.00');
        Setting::set('flat_gallon_price', '40.00');

        $this->orderService = app(OrderService::class);
        $this->deliveryService = app(DeliveryService::class);

        $this->admin = User::firstOrCreate(
            ['email' => 'admin@twojs.test'],
            ['name' => 'Admin Owner', 'password' => bcrypt('password'), 'role' => 'admin', 'email_verified_at' => now()]
        );

        $this->riderUserA = User::firstOrCreate(
            ['email' => 'eta.rider.a@twojs.test'],
            ['name' => 'Rider Eta Alpha', 'password' => bcrypt('password'), 'role' => 'rider', 'email_verified_at' => now()]
        );
        $this->riderA = Rider::firstOrCreate(
            ['user_id' => $this->riderUserA->id],
            ['name' => 'Rider Eta Alpha', 'phone' => '09171110001', 'status' => 'Active', 'wage_rate' => 50]
        );

        $this->riderUserB = User::firstOrCreate(
            ['email' => 'eta.rider.b@twojs.test'],
            ['name' => 'Rider Eta Bravo', 'password' => bcrypt('password'), 'role' => 'rider', 'email_verified_at' => now()]
        );
        $this->riderB = Rider::firstOrCreate(
            ['user_id' => $this->riderUserB->id],
            ['name' => 'Rider Eta Bravo', 'phone' => '09171110002', 'status' => 'Active', 'wage_rate' => 50]
        );

        $this->customerUser = User::firstOrCreate(
            ['email' => 'eta.customer.a@twojs.test'],
            ['name' => 'ETA Customer Alpha', 'password' => bcrypt('password'), 'role' => 'customer', 'email_verified_at' => now()]
        );
        $this->customer = Customer::firstOrCreate(
            ['user_id' => $this->customerUser->id],
            ['name' => 'ETA Customer Alpha', 'email' => 'eta.customer.a@twojs.test', 'phone' => '09181110001', 'address' => '101 Aqua Lane, Zone 1', 'status' => 'Active']
        );

        $this->otherCustomerUser = User::firstOrCreate(
            ['email' => 'eta.customer.b@twojs.test'],
            ['name' => 'ETA Customer Bravo', 'password' => bcrypt('password'), 'role' => 'customer', 'email_verified_at' => now()]
        );
        $this->otherCustomer = Customer::firstOrCreate(
            ['user_id' => $this->otherCustomerUser->id],
            ['name' => 'ETA Customer Bravo', 'email' => 'eta.customer.b@twojs.test', 'phone' => '09181110002', 'address' => '202 River St, Zone 2', 'status' => 'Active']
        );
    }

    protected function createCustomerOrder(?Customer $customer = null): Order
    {
        $cust = $customer ?? $this->customer;

        return $this->orderService->createOrder([
            'customer_id' => $cust->id,
            'round_count' => 2,
            'flat_count' => 0,
            'payment_method' => 'Cash',
        ]);
    }

    public function test_owner_can_set_single_eta_and_time_range_with_notes_and_timestamp(): void
    {
        $order = $this->createCustomerOrder();
        $singleEta = Carbon::parse('2026-12-05 14:30:00');

        // Assign rider with initial single ETA via OrderController
        $assignResp = $this->actingAs($this->admin)->post(route('orders.assign', $order), [
            'rider_id' => $this->riderA->id,
            'route_order' => 1,
            'eta_start' => $singleEta->format('Y-m-d\TH:i'),
            'eta_notes' => 'Scheduled for early afternoon batch.',
        ]);

        $assignResp->assertSessionHas('success');

        $delivery = Delivery::where('order_id', $order->id)->firstOrFail();
        $this->assertEquals(1, Delivery::where('order_id', $order->id)->count());
        $this->assertTrue($delivery->eta_start->equalTo($singleEta));
        $this->assertNull($delivery->eta_end);
        $this->assertEquals('Scheduled for early afternoon batch.', $delivery->eta_notes);
        $this->assertNotNull($delivery->eta_updated_at);
        $this->assertEquals($this->admin->id, $delivery->eta_updated_by_user_id);

        // Update ETA to a time range with updated notes
        $rangeStart = Carbon::parse('2026-12-05 15:00:00');
        $rangeEnd = Carbon::parse('2026-12-05 16:30:00');

        $updateResp = $this->actingAs($this->admin)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => $rangeStart->format('Y-m-d\TH:i'),
            'eta_end' => $rangeEnd->format('Y-m-d\TH:i'),
            'eta_notes' => 'Updated to afternoon window.',
            'is_delayed' => '0',
        ]);

        $updateResp->assertSessionHas('success');

        $delivery->refresh();
        $this->assertEquals(1, Delivery::where('order_id', $order->id)->count());
        $this->assertTrue($delivery->eta_start->equalTo($rangeStart));
        $this->assertTrue($delivery->eta_end->equalTo($rangeEnd));
        $this->assertEquals('Updated to afternoon window.', $delivery->eta_notes);
        $this->assertEquals('Dec 05, 2026, 3:00 PM – 4:30 PM', $delivery->formatted_eta);

        $this->assertDatabaseHas('delivery_updates', [
            'delivery_id' => $delivery->id,
            'order_id' => $order->id,
            'customer_id' => $this->customer->id,
            'event_type' => DeliveryUpdate::EVENT_ETA_UPDATED,
            'notes' => 'Updated to afternoon window.',
        ]);
    }

    public function test_assigned_rider_can_set_update_delay_and_clear_eta_without_touching_delivery_attempts(): void
    {
        $order = $this->createCustomerOrder();
        $delivery = $this->deliveryService->assignRiderToOrder($order, $this->riderA, 2);

        $initialAttempts = DeliveryAttempt::where('delivery_id', $delivery->id)->get()->toArray();
        $this->assertCount(1, $initialAttempts);

        // Rider sets initial ETA
        $start1 = Carbon::parse('2026-12-05 10:00:00');
        $this->actingAs($this->riderUserA)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => $start1->format('Y-m-d\TH:i'),
            'eta_notes' => 'Loading containers now.',
            'is_delayed' => '0',
        ])->assertSessionHas('success');

        // Rider marks delayed with updated ETA range
        $start2 = Carbon::parse('2026-12-05 10:45:00');
        $end2 = Carbon::parse('2026-12-05 11:30:00');
        $this->actingAs($this->riderUserA)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => $start2->format('Y-m-d\TH:i'),
            'eta_end' => $end2->format('Y-m-d\TH:i'),
            'eta_notes' => 'Heavy traffic along highway.',
            'is_delayed' => '1',
        ])->assertSessionHas('success');

        $delivery->refresh();
        $this->assertTrue($delivery->is_delayed);
        $this->assertEquals('Heavy traffic along highway.', $delivery->eta_notes);

        // Rider clears ETA (unavailable)
        $this->actingAs($this->riderUserA)->post(route('deliveries.eta.update', $delivery), [
            'clear_eta' => '1',
            'is_delayed' => '0',
            'eta_notes' => 'New time to be confirmed shortly.',
        ])->assertSessionHas('success');

        $delivery->refresh();
        $this->assertNull($delivery->eta_start);
        $this->assertNull($delivery->eta_end);
        $this->assertFalse($delivery->is_delayed);
        $this->assertNull($delivery->formatted_eta);

        // Verify delivery_attempts rows were completely untouched by ETA updates
        $afterAttempts = DeliveryAttempt::where('delivery_id', $delivery->id)->get()->toArray();
        $this->assertEquals($initialAttempts, $afterAttempts);
    }

    public function test_eta_validation_rejects_end_before_start_and_end_without_start(): void
    {
        $order = $this->createCustomerOrder();
        $delivery = $this->deliveryService->assignRiderToOrder($order, $this->riderA, 1);

        // End before start rejected
        $badRangeResp = $this->actingAs($this->admin)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => '2026-12-05T15:00',
            'eta_end' => '2026-12-05T14:00',
        ]);
        $badRangeResp->assertSessionHasErrors('eta_end');

        // End without start rejected
        $noStartResp = $this->actingAs($this->admin)->post(route('deliveries.eta.update', $delivery), [
            'eta_end' => '2026-12-05T16:00',
        ]);
        $noStartResp->assertSessionHasErrors('eta_end');

        $delivery->refresh();
        $this->assertNull($delivery->eta_start);
        $this->assertNull($delivery->eta_end);
    }

    public function test_customer_sees_delivery_status_non_guaranteed_eta_latest_update_and_delay_message(): void
    {
        $order = $this->createCustomerOrder($this->customer);
        $delivery = $this->deliveryService->assignRiderToOrder($order, $this->riderA, 1);

        // Rider starts delivery (Assigned -> En Route)
        $this->actingAs($this->riderUserA)->post(route('deliveries.start', $delivery))
            ->assertSessionHas('success');

        // Owner updates ETA and flags delayed with delivery notes
        $etaStart = Carbon::parse('2026-12-05 13:15:00');
        $etaEnd = Carbon::parse('2026-12-05 14:00:00');
        $this->actingAs($this->admin)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => $etaStart->format('Y-m-d\TH:i'),
            'eta_end' => $etaEnd->format('Y-m-d\TH:i'),
            'eta_notes' => 'Delayed by rain along Barangay 1.',
            'is_delayed' => '1',
        ])->assertSessionHas('success');

        $this->flushSession();

        // Customer A views Portal Home
        $homeResp = $this->actingAs($this->customerUser)->get('/portal');
        $homeResp->assertStatus(200);
        $homeResp->assertSee('Out for Delivery');
        $homeResp->assertSee('Dec 05, 2026, 1:15 PM');
        $homeResp->assertSee('2:00 PM');
        $homeResp->assertSee('not guaranteed');
        $homeResp->assertSee('Delayed');
        $homeResp->assertSee('Delayed by rain along Barangay 1.');
        $homeResp->assertSee('Delivery Delayed');

        // Customer A views Portal Orders tab
        $ordersResp = $this->actingAs($this->customerUser)->get('/portal?tab=orders');
        $ordersResp->assertStatus(200);
        $ordersResp->assertSee('Dec 05, 2026, 1:15 PM');
        $ordersResp->assertSee('Estimate only (not guaranteed)');

        // Customer A marks updates read
        $this->actingAs($this->customerUser)->post(route('portal.delivery-updates.mark-read'))
            ->assertSessionHas('success');
        $this->assertEquals(0, DeliveryUpdate::where('customer_id', $this->customer->id)->whereNull('read_at')->count());

        $this->flushSession();

        // Customer B isolation check: must NOT see Customer A's order notes or ETA
        $otherHomeResp = $this->actingAs($this->otherCustomerUser)->get('/portal');
        $otherHomeResp->assertStatus(200);
        $otherHomeResp->assertDontSee('Delayed by rain along Barangay 1.');
        $otherHomeResp->assertDontSee('Dec 05, 2026, 1:15 PM');
    }

    public function test_completed_delivery_shows_completion_message_and_blocks_further_eta_updates(): void
    {
        $order = $this->createCustomerOrder($this->customer);
        $delivery = $this->deliveryService->assignRiderToOrder($order, $this->riderA, 1);

        $this->actingAs($this->riderUserA)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => '2026-12-05T11:00',
            'is_delayed' => '1',
            'eta_notes' => 'Slight queue at station.',
        ])->assertSessionHas('success');

        $this->actingAs($this->riderUserA)->post(route('deliveries.start', $delivery))
            ->assertSessionHas('success');

        $this->actingAs($this->riderUserA)->post(route('deliveries.complete', $delivery), [
            'returned_jugs' => 2,
            'notes' => 'Left cleanly by front door.',
        ])->assertSessionHas('success');

        $delivery->refresh();
        $this->assertEquals('Delivered', $delivery->status);
        $this->assertFalse($delivery->is_delayed);
        $this->assertDatabaseHas('delivery_updates', [
            'delivery_id' => $delivery->id,
            'event_type' => DeliveryUpdate::EVENT_DELIVERED,
            'title' => 'Delivery Completed',
        ]);

        // Attempting to update ETA after completion is blocked
        $blockedResp = $this->actingAs($this->admin)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => '2026-12-05T18:00',
        ]);
        $blockedResp->assertSessionHasErrors('error');

        $this->flushSession();

        $portalOrders = $this->actingAs($this->customerUser)->get('/portal?tab=orders');
        $portalOrders->assertStatus(200);
        $portalOrders->assertSee('Your water delivery has been completed.');
    }

    public function test_failed_and_retried_delivery_shows_unsuccessful_message_and_preserves_attempts_workflow(): void
    {
        $order = $this->createCustomerOrder($this->customer);
        $delivery = $this->deliveryService->assignRiderToOrder($order, $this->riderA, 1);

        // Fail delivery
        $this->actingAs($this->riderUserA)->post(route('deliveries.fail', $delivery), [
            'reason' => 'Customer unavailable',
            'notes' => 'No one answered at gate.',
        ])->assertSessionHas('warning');

        $delivery->refresh();
        $this->assertEquals('Failed', $delivery->status);
        $this->assertDatabaseHas('delivery_updates', [
            'delivery_id' => $delivery->id,
            'event_type' => DeliveryUpdate::EVENT_FAILED,
            'title' => 'Delivery Unsuccessful',
        ]);

        // ETA updates blocked while delivery is Failed
        $this->actingAs($this->admin)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => '2026-12-06T09:00',
        ])->assertSessionHasErrors('error');

        $this->flushSession();

        // Customer sees unsuccessful message & reason
        $portalHome = $this->actingAs($this->customerUser)->get('/portal');
        $portalHome->assertStatus(200);
        $portalHome->assertSee('Delivery Failed');
        $portalHome->assertSee('Customer unavailable');

        // Owner retries failed delivery with a new optional ETA
        $this->flushSession();
        $retryResp = $this->actingAs($this->admin)->post(route('deliveries.retry', $delivery), [
            'rider_id' => $this->riderB->id,
            'delivery_date' => '2026-12-06',
            'preferred_time' => '9:00 AM - 11:00 AM',
            'route_order' => 1,
            'eta_start' => '2026-12-06T09:30',
            'eta_end' => '2026-12-06T10:30',
            'eta_notes' => 'Rescheduled morning slot.',
        ]);
        $retryResp->assertSessionHas('success');

        $delivery->refresh();
        $this->assertEquals('Assigned', $delivery->status);
        $this->assertEquals(1, $delivery->retry_count);
        $this->assertEquals(2, DeliveryAttempt::where('delivery_id', $delivery->id)->count());
        $this->assertEquals(1, Delivery::where('order_id', $order->id)->count());
        $this->assertEquals('Dec 06, 2026, 9:30 AM – 10:30 AM', $delivery->formatted_eta);

        $this->assertDatabaseHas('delivery_updates', [
            'delivery_id' => $delivery->id,
            'event_type' => DeliveryUpdate::EVENT_RESCHEDULED,
            'title' => 'Delivery Rescheduled',
        ]);

        $this->flushSession();
        $rescheduledPortal = $this->actingAs($this->customerUser)->get('/portal');
        $rescheduledPortal->assertStatus(200);
        $rescheduledPortal->assertSee('Dec 06, 2026, 9:30 AM');
        $rescheduledPortal->assertSee('Rescheduled morning slot.');
    }

    public function test_eta_is_optional_across_assignment_start_and_completion(): void
    {
        $order = $this->createCustomerOrder($this->customer);
        $delivery = $this->deliveryService->assignRiderToOrder($order, $this->riderA, 1);

        $this->assertNull($delivery->eta_start);
        $this->assertNull($delivery->formatted_eta);

        $this->flushSession();
        $portalBefore = $this->actingAs($this->customerUser)->get('/portal');
        $portalBefore->assertStatus(200);
        $portalBefore->assertSee('Estimated arrival time is not yet available.');

        $this->flushSession();
        $this->actingAs($this->riderUserA)->post(route('deliveries.start', $delivery))->assertSessionHas('success');
        $this->actingAs($this->riderUserA)->post(route('deliveries.complete', $delivery), [
            'returned_jugs' => 1,
        ])->assertSessionHas('success');

        $delivery->refresh();
        $this->assertEquals('Delivered', $delivery->status);
        $this->assertNull($delivery->eta_start);
    }

    public function test_access_restrictions_block_customers_unassigned_riders_and_guests_from_modifying_eta(): void
    {
        $order = $this->createCustomerOrder($this->customer);
        $delivery = $this->deliveryService->assignRiderToOrder($order, $this->riderA, 1);

        // Guest redirected to login
        $this->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => '2026-12-05T12:00',
        ])->assertRedirect('/login');

        // Customer forbidden (403)
        $this->actingAs($this->customerUser)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => '2026-12-05T12:00',
        ])->assertStatus(403);

        // Unassigned Rider B forbidden (403)
        $this->actingAs($this->riderUserB)->post(route('deliveries.eta.update', $delivery), [
            'eta_start' => '2026-12-05T12:00',
        ])->assertStatus(403);

        $delivery->refresh();
        $this->assertNull($delivery->eta_start);
    }
}
