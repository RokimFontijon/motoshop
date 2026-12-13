<?php

namespace Tests\Feature;

use App\Models\JobOrder;
use App\Models\Part;
use App\Models\ServiceReminderContact;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesShopData;
use Tests\TestCase;

/**
 * Tests for the upgrade: odometer fix, stock movements, payments, status timeline,
 * printable receipt, reminder follow-up, closed registration, mechanic list, monthly chart.
 */
class UpgradeTest extends TestCase
{
    use CreatesShopData;
    use RefreshDatabase;

    // ------------------------------------------------------------------
    // Odometer: a back-dated reading cannot be higher than a later visit
    // ------------------------------------------------------------------

    public function test_a_back_dated_job_order_cannot_have_a_higher_reading_than_a_later_visit(): void
    {
        $motorcycle = $this->makeMotorcycle(['current_odometer' => 5000]);
        $this->makeJobOrder($motorcycle, ['odometer_at_service' => 5000], [], 5);   // 5 days ago: 5,000 km

        $form = $this->jobOrderForm($motorcycle, [
            'service_date' => now()->subDays(10)->toDateString(),  // 10 days ago...
            'odometer_at_service' => 6000,                        // ...but MORE km than 5 days ago
        ]);

        $this->actingAs($this->makeUser('admin'))->post('/job-orders', $form)->assertSessionHasErrors('odometer_at_service');
        $this->assertSame(1, JobOrder::count());

        // A sensible back-dated reading is still fine.
        $this->post('/job-orders', array_merge($form, ['odometer_at_service' => 4500]))->assertSessionHasNoErrors();
        $this->assertSame(2, JobOrder::count());
    }

    // ------------------------------------------------------------------
    // Stock movements
    // ------------------------------------------------------------------

    public function test_a_new_part_records_its_opening_stock(): void
    {
        $this->actingAs($this->makeUser('admin'))
            ->post('/parts', ['part_code' => 'SPK-1', 'name' => 'Spark Plug', 'unit_price' => 180, 'stock_qty' => 20, 'reorder_level' => 5]);

        $movement = StockMovement::firstOrFail();
        $this->assertSame(['in', 20, 20, 'Opening stock'], [$movement->type, $movement->quantity, $movement->stock_after, $movement->note]);
    }

    public function test_an_admin_records_a_delivery_and_an_adjustment(): void
    {
        $part = $this->makePart('OIL-1L', 10);
        $this->actingAs($this->makeUser('admin'));

        $this->post("/parts/{$part->id}/stock-in", ['type' => 'in', 'quantity' => 15, 'note' => 'From supplier'])
            ->assertRedirect("/parts/{$part->id}");
        $this->assertSame(25, $part->fresh()->stock_qty);

        $this->post("/parts/{$part->id}/stock-in", ['type' => 'adjust', 'quantity' => -3, 'note' => 'Damaged']);
        $this->assertSame(22, $part->fresh()->stock_qty);

        $this->assertSame([[15, 25], [-3, 22]], StockMovement::orderBy('id')->get()->map(fn ($m) => [$m->quantity, $m->stock_after])->all());
    }

    public function test_stock_in_is_validated_and_never_goes_below_zero(): void
    {
        $part = $this->makePart('OIL-1L', 4);
        $this->actingAs($this->makeUser('admin'));

        $this->post("/parts/{$part->id}/stock-in", ['type' => 'in', 'quantity' => -5])->assertSessionHasErrors('quantity');
        $this->post("/parts/{$part->id}/stock-in", ['type' => 'in', 'quantity' => 0])->assertSessionHasErrors('quantity');
        $this->post("/parts/{$part->id}/stock-in", ['type' => 'adjust', 'quantity' => -9])->assertSessionHasErrors('quantity');
        $this->post("/parts/{$part->id}/stock-in", ['type' => 'steal', 'quantity' => 1])->assertSessionHasErrors('type');

        $this->assertSame(4, $part->fresh()->stock_qty);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_a_mechanic_cannot_change_stock_but_can_see_the_history(): void
    {
        $part = $this->makePart('OIL-1L', 10);
        $mechanic = $this->makeUser('mechanic');

        $this->actingAs($mechanic)->post("/parts/{$part->id}/stock-in", ['type' => 'in', 'quantity' => 5])->assertForbidden();
        $this->actingAs($mechanic)->get("/parts/{$part->id}")->assertOk()->assertSee('Stock history')->assertDontSee('Stock in / Adjust');
    }

    public function test_the_trigger_logs_parts_used_and_returned_for_a_job_order(): void
    {
        $part = $this->makePart('OIL-1L', 10);
        $mechanic = $this->makeUser('mechanic');
        $jobOrder = $this->makeJobOrder($this->makeMotorcycle(), ['mechanic_id' => $mechanic->id, 'status' => 'ongoing']);

        $this->actingAs($mechanic)->post("/job-orders/{$jobOrder->id}/parts", ['part_id' => $part->id, 'quantity' => 3]);
        $this->actingAs($mechanic)->post("/job-orders/{$jobOrder->id}/parts", ['part_id' => $part->id, 'quantity' => 2]); // same line, +2
        $line = $jobOrder->partLines()->firstOrFail();
        $this->actingAs($mechanic)->delete("/job-orders/{$jobOrder->id}/parts/{$line->id}");

        $rows = StockMovement::orderBy('id')->get();
        $this->assertSame([['used', -3, 7], ['used', -2, 5], ['returned', 5, 10]], $rows->map(fn ($m) => [$m->type, $m->quantity, $m->stock_after])->all());
        $this->assertTrue($rows->every(fn ($m) => $m->job_order_id === $jobOrder->id && $m->user_id === $mechanic->id));
        $this->assertSame(10, $part->fresh()->stock_qty);
    }

    public function test_deleting_a_job_order_logs_the_returned_parts(): void
    {
        $part = $this->makePart('OIL-1L', 10);
        $jobOrder = $this->makeJobOrder($this->makeMotorcycle());
        $jobOrder->partLines()->create(['part_id' => $part->id, 'quantity' => 4, 'unit_price' => 280]);

        $this->actingAs($this->makeUser('admin'))->delete("/job-orders/{$jobOrder->id}");

        $returned = StockMovement::where('type', 'returned')->firstOrFail();
        $this->assertSame(4, $returned->quantity);
        $this->assertNull($returned->job_order_id);
        $this->assertSame("Job order #{$jobOrder->id} was deleted", $returned->note);
        $this->assertSame(10, $part->fresh()->stock_qty);
    }

    // ------------------------------------------------------------------
    // Payments
    // ------------------------------------------------------------------

    public function test_a_job_order_is_released_only_when_fully_paid(): void
    {
        $part = $this->makePart('OIL-1L', 10, 280);
        $admin = $this->makeUser('admin');
        $jobOrder = $this->makeJobOrder($this->makeMotorcycle(), ['status' => 'completed', 'labor_cost' => 150], [], 1);
        $jobOrder->partLines()->create(['part_id' => $part->id, 'quantity' => 1, 'unit_price' => 280]); // total 430

        $form = $this->jobOrderForm($jobOrder->motorcycle, [
            'status' => 'released',
            'labor_cost' => 150,
            'odometer_at_service' => $jobOrder->odometer_at_service,
            'service_date' => $jobOrder->service_date->toDateString(),
        ]);

        $this->actingAs($admin)->put("/job-orders/{$jobOrder->id}", $form + ['amount_paid' => 400])->assertSessionHasErrors('amount_paid');
        $this->assertSame('completed', $jobOrder->fresh()->status);

        $this->put("/job-orders/{$jobOrder->id}", $form + ['amount_paid' => 500])->assertSessionHasErrors('amount_paid'); // more than total

        $this->put("/job-orders/{$jobOrder->id}", $form + ['amount_paid' => 430])->assertSessionHasNoErrors();
        $this->assertSame('released', $jobOrder->fresh()->status);
        $this->assertSame('paid', $jobOrder->fresh()->paymentStatus());
    }

    public function test_payment_status_is_paid_partial_or_unpaid(): void
    {
        $this->assertSame('unpaid', JobOrder::paymentStatusFor(500, 0));
        $this->assertSame('partial', JobOrder::paymentStatusFor(500, 200));
        $this->assertSame('paid', JobOrder::paymentStatusFor(500, 500));
        $this->assertSame('paid', JobOrder::paymentStatusFor(0, 0));
    }

    public function test_the_database_refuses_a_negative_payment(): void
    {
        $jobOrder = $this->makeJobOrder($this->makeMotorcycle());

        $this->expectException(\Illuminate\Database\QueryException::class);
        $jobOrder->update(['amount_paid' => -1]);
    }

    // ------------------------------------------------------------------
    // Status timeline (database trigger)
    // ------------------------------------------------------------------

    public function test_every_status_change_is_logged_with_who_did_it(): void
    {
        $mechanic = $this->makeUser('mechanic');
        $motorcycle = $this->makeMotorcycle(['current_odometer' => 1000]);

        $this->actingAs($mechanic)->post('/job-orders', $this->jobOrderForm($motorcycle, ['status' => 'pending']));
        $jobOrder = JobOrder::firstOrFail();

        $form = $this->jobOrderForm($motorcycle, ['odometer_at_service' => $jobOrder->odometer_at_service]);
        $this->put("/job-orders/{$jobOrder->id}", ['status' => 'ongoing'] + $form);
        $this->put("/job-orders/{$jobOrder->id}", ['status' => 'ongoing', 'complaint' => 'Changed only the notes'] + $form);
        $this->put("/job-orders/{$jobOrder->id}", ['status' => 'completed'] + $form);

        $logs = $jobOrder->statusLogs()->get();
        $this->assertSame([[null, 'pending'], ['pending', 'ongoing'], ['ongoing', 'completed']],
            $logs->map(fn ($log) => [$log->from_status, $log->to_status])->all());
        $this->assertTrue($logs->every(fn ($log) => $log->changed_by === $mechanic->id));

        $this->get("/job-orders/{$jobOrder->id}")->assertSee('Status timeline')->assertSee('from Ongoing');
    }

    // ------------------------------------------------------------------
    // Printable receipt
    // ------------------------------------------------------------------

    public function test_the_receipt_shows_the_charges_balance_and_next_service(): void
    {
        $oil = $this->makeServiceType('Change Oil');
        $motorcycle = $this->makeMotorcycle();
        $this->makeInterval($motorcycle, $oil, 3000, 3);
        $part = $this->makePart('OIL-1L', 10, 280);
        $jobOrder = $this->makeJobOrder($motorcycle, ['labor_cost' => 150, 'amount_paid' => 100, 'status' => 'completed'], [$oil]);
        $jobOrder->partLines()->create(['part_id' => $part->id, 'quantity' => 1, 'unit_price' => 280]);

        $this->actingAs($this->makeUser())->get("/job-orders/{$jobOrder->id}/print")
            ->assertOk()
            ->assertSee($jobOrder->job_number)
            ->assertSee('Part OIL-1L')
            ->assertSee('430.00')     // total
            ->assertSee('330.00')     // balance
            ->assertSee('partial')
            ->assertSee('Your next service');
    }

    // ------------------------------------------------------------------
    // Reminder follow-up
    // ------------------------------------------------------------------

    public function test_staff_can_record_that_a_customer_was_contacted(): void
    {
        $oil = $this->makeServiceType('Change Oil');
        $motorcycle = $this->makeMotorcycle();
        $this->makeInterval($motorcycle, $oil, 3000, 3);
        $this->makeJobOrder($motorcycle, ['status' => 'released'], [$oil], 150); // overdue
        $mechanic = $this->makeUser('mechanic');

        $this->actingAs($mechanic)->get('/dashboard')->assertSee('Mark contacted')->assertSee('Copy SMS');

        $this->post('/reminders/contacts', ['motorcycle_id' => $motorcycle->id, 'service_type_id' => $oil->id, 'method' => 'sms'])
            ->assertSessionHasNoErrors();

        $contact = ServiceReminderContact::firstOrFail();
        $this->assertSame([$motorcycle->id, $oil->id, $mechanic->id, 'sms'], [$contact->motorcycle_id, $contact->service_type_id, $contact->user_id, $contact->method]);

        $this->get('/dashboard')->assertSee('SMS '.now()->format('M d'));

        $this->post('/reminders/contacts', ['motorcycle_id' => $motorcycle->id, 'service_type_id' => $oil->id, 'method' => 'pigeon'])
            ->assertSessionHasErrors('method');
    }

    public function test_a_contact_made_before_the_last_service_is_not_shown(): void
    {
        $oil = $this->makeServiceType('Change Oil');
        $motorcycle = $this->makeMotorcycle();
        $this->makeInterval($motorcycle, $oil, 3000, 3);
        ServiceReminderContact::create([
            'motorcycle_id' => $motorcycle->id, 'service_type_id' => $oil->id, 'method' => 'call', 'contacted_at' => now()->subDays(200),
        ]);
        $this->makeJobOrder($motorcycle, ['status' => 'released'], [$oil], 150);

        $row = app(\App\Services\ServiceDueReport::class)->dueRows($motorcycle->id)[0];
        $this->assertNull($row['last_contact']);
    }

    // ------------------------------------------------------------------
    // Registration switch, mechanic list, monthly chart
    // ------------------------------------------------------------------

    public function test_public_registration_can_be_turned_off(): void
    {
        config(['app.allow_registration' => false]);

        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@test.local', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertNotFound();
        $this->get('/login')->assertDontSee('Register as a mechanic');
    }

    public function test_the_mechanic_list_does_not_show_other_admins(): void
    {
        $this->makeMotorcycle();
        $this->makeUser('mechanic', ['name' => 'Mang Kanor']);
        $this->makeUser('admin', ['name' => 'Other Admin']);
        $me = $this->makeUser('admin', ['name' => 'Me Admin']);

        $this->actingAs($me)->get('/job-orders/create')
            ->assertSee('Mang Kanor')
            ->assertSee('Me Admin')
            ->assertDontSee('Other Admin');
    }

    public function test_the_reports_page_shows_the_monthly_sales_chart(): void
    {
        $this->makeJobOrder($this->makeMotorcycle(), ['labor_cost' => 1500, 'status' => 'released']);

        $this->actingAs($this->makeUser())->get('/reports')
            ->assertOk()
            ->assertSee('Monthly sales')
            ->assertSee('1,500.00');
    }
}
