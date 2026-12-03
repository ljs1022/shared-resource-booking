<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\User;
use App\Services\CreateReservationService;
use App\Services\RescheduleReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Date;
use RuntimeException;
use Tests\TestCase;

class RescheduleReservationTest extends TestCase
{
    use DatabaseMigrations;

    private Resource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
        $this->resource = Resource::create([
            'name' => '三樓 A 會議室', 'type' => 'meeting_room', 'max_duration_minutes' => 120,
        ]);
        foreach ([1, 2] as $weekday) {
            $this->resource->openingHours()->create([
                'weekday' => $weekday, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00',
            ]);
        }
    }

    public function test_an_owner_can_reuse_a_current_slot_and_release_only_the_slot_they_leave(): void
    {
        $owner = User::factory()->create();
        $reservation = $this->book($owner);
        $retainedSlot = $this->resource->slotAllocations()->where('starts_at', '2026-12-07 02:30:00')->sole();

        $this->actingAs($owner)->get(route('reservations.edit', $reservation))
            ->assertOk()
            ->assertSee('原預約 2026-12-07 10:00–11:00')
            ->assertViewHas('slots', fn (array $slots): bool => $slots[20]['status'] === 'current'
                && $slots[21]['status'] === 'current'
                && $slots[22]['status'] === 'available'
            );

        $this->patch(route('reservations.update', $reservation), [
            'date' => '2026-12-07', 'first_slot' => 21, 'last_slot' => 22,
        ])->assertRedirect(route('reservations.index'))->assertSessionHas('status', '改期成功。');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'resource_id' => $this->resource->id,
            'starts_at' => '2026-12-07 02:30:00',
            'ends_at' => '2026-12-07 03:30:00',
        ]);
        $this->assertDatabaseMissing('resource_slot_allocations', ['starts_at' => '2026-12-07 02:00:00']);
        $this->assertDatabaseHas('resource_slot_allocations', ['id' => $retainedSlot->id, 'reservation_id' => $reservation->id]);
        $this->assertDatabaseHas('resource_slot_allocations', [
            'reservation_id' => $reservation->id, 'starts_at' => '2026-12-07 03:00:00',
        ]);
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('resource_slot_allocations', 2);
    }

    public function test_moving_to_another_date_keeps_the_same_resource(): void
    {
        $owner = User::factory()->create();
        $reservation = $this->book($owner);
        $otherResource = Resource::create(['name' => '其他資源', 'type' => 'meeting_room']);

        $this->actingAs($owner)->patch(route('reservations.update', $reservation), [
            'date' => '2026-12-08', 'first_slot' => 20, 'last_slot' => 21, 'resource_id' => $otherResource->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id, 'resource_id' => $this->resource->id,
            'starts_at' => '2026-12-08 02:00:00', 'ends_at' => '2026-12-08 03:00:00',
        ]);
        $this->assertDatabaseCount('resource_slot_allocations', 2);
        $this->assertDatabaseHas('resource_slot_allocations', [
            'resource_id' => $this->resource->id, 'reservation_id' => $reservation->id, 'starts_at' => '2026-12-08 02:00:00',
        ]);
    }

    public function test_a_new_conflict_or_closed_slot_keeps_the_original_reservation(): void
    {
        $owner = User::factory()->create();
        $reservation = $this->book($owner);
        $target = route('reservations.edit', ['reservation' => $reservation, 'date' => '2026-12-07']);
        $this->actingAs($owner)->get($target)->assertOk()->assertViewHas('slots', fn (array $slots): bool => $slots[22]['status'] === 'available'
        );
        $this->book(User::factory()->create(), '11:00', '12:00');

        foreach ([
            [21, 22, '所選時段已被預約。'],
            [17, 18, '所選範圍包含未開放的時段。'],
        ] as [$first, $last, $reason]) {
            $this->patch(route('reservations.update', $reservation), [
                'date' => '2026-12-07', 'first_slot' => $first, 'last_slot' => $last,
            ])->assertRedirect($target)->assertSessionHasErrors(['selection' => $reason]);
        }

        $this->assertOriginalReservation($reservation);
        $this->assertDatabaseCount('resource_slot_allocations', 4);
    }

    public function test_only_the_owner_can_edit_and_the_reservation_must_not_have_started(): void
    {
        $owner = User::factory()->create();
        $reservation = $this->book($owner);
        $editUrl = route('reservations.edit', $reservation);
        $updateUrl = route('reservations.update', $reservation);
        $newTime = ['date' => '2026-12-07', 'first_slot' => 24, 'last_slot' => 25];

        $this->actingAs(User::factory()->create())->get($editUrl)->assertForbidden();
        $this->patch($updateUrl, $newTime)->assertForbidden();

        $this->travelTo($reservation->starts_at);
        $this->actingAs($owner)->get($editUrl)->assertRedirect(route('reservations.index'));
        $this->patch($updateUrl, $newTime)
            ->assertSessionHasErrors(['reservation' => '只能改期尚未開始且仍有效的預約。']);

        $this->assertOriginalReservation($reservation);
        $this->assertDatabaseCount('resource_slot_allocations', 2);
    }

    public function test_an_error_after_replacing_slots_rolls_back_the_transaction(): void
    {
        $owner = User::factory()->create();
        $reservation = $this->book($owner);
        Reservation::updating(static fn () => throw new RuntimeException('Simulated update failure'));

        $failure = null;
        try {
            app(RescheduleReservationService::class)->handle(
                $owner,
                $reservation,
                CarbonImmutable::parse('2026-12-07 12:00', Resource::TIMEZONE),
                CarbonImmutable::parse('2026-12-07 13:00', Resource::TIMEZONE),
            );
        } catch (RuntimeException $exception) {
            $failure = $exception->getMessage();
        }

        $this->assertSame('Simulated update failure', $failure);
        $this->assertOriginalReservation($reservation);
        $this->assertDatabaseCount('resource_slot_allocations', 2);
    }

    private function book(User $owner, string $start = '10:00', string $end = '11:00'): Reservation
    {
        return app(CreateReservationService::class)->handle(
            $owner,
            $this->resource,
            CarbonImmutable::parse("2026-12-07 {$start}", Resource::TIMEZONE),
            CarbonImmutable::parse("2026-12-07 {$end}", Resource::TIMEZONE),
        );
    }

    private function assertOriginalReservation(Reservation $reservation): void
    {
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id, 'starts_at' => '2026-12-07 02:00:00', 'ends_at' => '2026-12-07 03:00:00',
        ]);
        foreach (['2026-12-07 02:00:00', '2026-12-07 02:30:00'] as $slot) {
            $this->assertDatabaseHas('resource_slot_allocations', ['reservation_id' => $reservation->id, 'starts_at' => $slot]);
        }
    }
}
