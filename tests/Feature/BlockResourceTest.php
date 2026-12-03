<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\ResourceSlotAllocation;
use App\Models\User;
use App\Services\CreateReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BlockResourceTest extends TestCase
{
    use DatabaseMigrations;

    private Resource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
        config(['queue.default' => 'database']);
        $this->resource = Resource::create(['name' => '三樓 A 會議室', 'type' => 'meeting_room']);
        $this->resource->openingHours()->create(['weekday' => 1, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00']);
    }

    public function test_only_an_admin_can_preview_or_confirm_a_block(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.resources.blocks.create', $this->resource))->assertForbidden();
        $this->post($this->storeUrl(), $this->input())->assertForbidden();
        $this->assertDatabaseEmpty('resource_blocks');
        $this->assertDatabaseEmpty('jobs');
    }

    public function test_confirmation_replaces_the_affected_reservation_slots_and_queues_its_notification(): void
    {
        $owner = User::factory()->create(['name' => '受影響的人']);
        $other = User::factory()->create(['name' => '未受影響的人']);
        $affected = $this->book($owner, '10:00', '11:00');
        $unaffected = $this->book($other, '12:00', '12:30');
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $preview = $this->post($this->storeUrl(), $this->input())
            ->assertOk()->assertSee('受影響的預約（1 筆）')
            ->assertSee('受影響的人')->assertDontSee('未受影響的人')
            ->viewData('preview');
        $this->assertDatabaseEmpty('resource_blocks');
        $this->assertDatabaseEmpty('jobs');
        $this->assertDatabaseCount('resource_slot_allocations', 3);

        $this->post($this->storeUrl(), $this->input() + ['confirmation' => $preview['confirmation']])
            ->assertRedirect(route('admin.resources.blocks.create', $this->resource));

        $block = $this->resource->blocks()->sole();
        $this->assertDatabaseHas('reservations', [
            'id' => $affected->id, 'status' => Reservation::STATUS_CANCELLED,
            'cancellation_reason' => Reservation::CANCELLED_BY_BLOCK,
            'cancelled_by' => $admin->id, 'cancelled_at' => '2026-12-07 00:00:00',
        ]);
        $this->assertDatabaseMissing('resource_slot_allocations', ['reservation_id' => $affected->id]);
        $this->assertDatabaseHas('resource_slot_allocations', [
            'resource_block_id' => $block->id, 'reservation_id' => null, 'starts_at' => '2026-12-07 02:30:00',
        ]);
        $this->assertDatabaseHas('resource_slot_allocations', [
            'resource_block_id' => $block->id, 'reservation_id' => null, 'starts_at' => '2026-12-07 03:00:00',
        ]);
        $this->assertDatabaseHas('reservations', ['id' => $unaffected->id, 'status' => Reservation::STATUS_CONFIRMED]);
        $this->assertDatabaseCount('resource_slot_allocations', 3);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseEmpty('notifications');

        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1]));
        $this->assertDatabaseCount('notifications', 1);
        $this->actingAs($owner)->get(route('notifications.index'))->assertOk()->assertSee('投影設備維修');
        $this->actingAs($other)->get(route('notifications.index'))->assertOk()->assertDontSee('投影設備維修');
        $this->get(route('calendar', ['resource_id' => $this->resource->id, 'date' => '2026-12-07']))
            ->assertViewHas('slots', fn (array $slots): bool => $slots[20]['status'] === 'available' && $slots[21]['status'] === 'blocked' && $slots[24]['status'] === 'booked'
            );
        $blocked = ['date' => '2026-12-07', 'first_slot' => 21, 'last_slot' => 21];
        $this->post(route('reservations.store', $this->resource), $blocked)
            ->assertSessionHasErrors(['selection' => '所選範圍包含臨時停用的時段。']);
        $this->patch(route('reservations.update', $unaffected), $blocked)
            ->assertSessionHasErrors(['selection' => '所選範圍包含臨時停用的時段。']);
        $this->actingAs($admin)->post($this->storeUrl(), $this->input())
            ->assertSessionHasErrors(['block' => '所選範圍與既有臨時停用時段重疊。']);
        $this->assertDatabaseCount('resource_blocks', 1);
    }

    public function test_a_new_reservation_invalidates_the_previous_confirmation(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $old = $this->post($this->storeUrl(), $this->input())
            ->assertOk()->assertSee('受影響的預約（0 筆）')->viewData('preview');

        $reservation = $this->book(User::factory()->create(['name' => '預覽後預約的人']), '10:30', '11:00');
        $new = $this->post($this->storeUrl(), $this->input() + ['confirmation' => $old['confirmation']])
            ->assertOk()->assertSee('預覽後預約的人')->viewData('preview');
        $this->assertDatabaseEmpty('resource_blocks');
        $this->assertDatabaseEmpty('jobs');
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => Reservation::STATUS_CONFIRMED]);

        $this->post($this->storeUrl(), $this->input() + ['confirmation' => $new['confirmation']])
            ->assertRedirect(route('admin.resources.blocks.create', $this->resource));
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => Reservation::STATUS_CANCELLED]);
    }

    public function test_rolling_back_the_transaction_never_enqueues_the_notification(): void
    {
        $reservation = $this->book(User::factory()->create(), '10:30', '11:00');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $preview = $this->post($this->storeUrl(), $this->input())->assertOk()->viewData('preview');

        DB::beginTransaction();
        try {
            $this->post($this->storeUrl(), $this->input() + ['confirmation' => $preview['confirmation']])
                ->assertRedirect(route('admin.resources.blocks.create', $this->resource));
            $this->assertDatabaseCount('resource_blocks', 1);
            $this->assertDatabaseEmpty('jobs');
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseEmpty('resource_blocks');
        $this->assertDatabaseEmpty('jobs');
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => Reservation::STATUS_CONFIRMED]);
        $this->assertDatabaseHas('resource_slot_allocations', ['reservation_id' => $reservation->id]);
    }

    public function test_mysql_rejects_an_allocation_without_a_source(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('allocation_single_source');

        ResourceSlotAllocation::insert([
            'resource_id' => $this->resource->id,
            'starts_at' => '2026-12-07 03:00:00',
        ]);
    }

    private function storeUrl(): string
    {
        return route('admin.resources.blocks.store', $this->resource);
    }

    private function input(): array
    {
        return [
            'start_date' => '2026-12-07', 'start_time' => '10:30',
            'end_date' => '2026-12-07', 'end_time' => '11:30', 'reason' => '投影設備維修',
        ];
    }

    private function book(User $user, string $start, string $end): Reservation
    {
        return app(CreateReservationService::class)->handle(
            $user,
            $this->resource,
            CarbonImmutable::parse("2026-12-07 {$start}", Resource::TIMEZONE),
            CarbonImmutable::parse("2026-12-07 {$end}", Resource::TIMEZONE),
        );
    }
}
