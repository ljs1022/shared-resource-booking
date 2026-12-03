<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\User;
use App\Services\CreateReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class CancelReservationTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
    }

    public function test_the_list_only_shows_the_authenticated_users_reservations(): void
    {
        $own = $this->book(User::factory()->create(), $this->meetingRoom('自己預約的會議室'));
        $this->book(User::factory()->create(), $this->meetingRoom('他人預約的會議室'));

        $this->get(route('reservations.index'))->assertRedirect(route('login'));

        $this->actingAs(User::findOrFail($own->user_id))->get(route('reservations.index'))
            ->assertOk()
            ->assertSee('自己預約的會議室')
            ->assertSee('2026-12-07 10:00–11:00')
            ->assertSee(route('reservations.cancel', $own))
            ->assertDontSee('他人預約的會議室');
    }

    public function test_cancelling_preserves_history_and_allows_another_user_to_book_the_same_slots(): void
    {
        $owner = User::factory()->create();
        $resource = $this->meetingRoom('三樓 A 會議室');
        $reservation = $this->book($owner, $resource);
        $cancelUrl = route('reservations.cancel', $reservation);

        $this->actingAs($owner)->patch($cancelUrl)
            ->assertRedirect(route('reservations.index'))
            ->assertSessionHas('status', '預約已取消，時段已釋出。');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => Reservation::STATUS_CANCELLED,
            'cancelled_at' => '2026-12-07 00:00:00',
            'cancelled_by' => $owner->id,
            'cancellation_reason' => 'user_cancelled',
        ]);
        $this->assertDatabaseEmpty('resource_slot_allocations');

        $this->get(route('reservations.index'))
            ->assertSee('已取消')
            ->assertDontSee($cancelUrl);

        $this->actingAs(User::factory()->create())->post(route('reservations.store', $resource), [
            'date' => '2026-12-07', 'first_slot' => 20, 'last_slot' => 21,
        ])->assertSessionHasNoErrors();

        $this->actingAs($owner)->patch($cancelUrl)
            ->assertSessionHasErrors(['reservation' => '只能取消尚未開始且仍有效的預約。']);

        $this->assertDatabaseCount('reservations', 2);
        $this->assertDatabaseCount('resource_slot_allocations', 2);
        $this->assertDatabaseMissing('resource_slot_allocations', ['reservation_id' => $reservation->id]);
    }

    public function test_a_user_cannot_cancel_someone_elses_reservation(): void
    {
        $reservation = $this->book(User::factory()->create(), $this->meetingRoom('三樓 A 會議室'));
        $url = route('reservations.cancel', $reservation);

        $this->patch($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->patch($url)->assertForbidden();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id, 'status' => Reservation::STATUS_CONFIRMED, 'cancelled_at' => null,
        ]);
        $this->assertDatabaseCount('resource_slot_allocations', 2);
    }

    public function test_a_reservation_cannot_be_cancelled_at_its_start_time(): void
    {
        $owner = User::factory()->create();
        $reservation = $this->book($owner, $this->meetingRoom('三樓 A 會議室'));
        $this->travelTo($reservation->starts_at);

        $this->actingAs($owner)->patch(route('reservations.cancel', $reservation))
            ->assertSessionHasErrors(['reservation' => '只能取消尚未開始且仍有效的預約。']);

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id, 'status' => Reservation::STATUS_CONFIRMED, 'cancelled_at' => null,
        ]);
        $this->assertDatabaseCount('resource_slot_allocations', 2);
    }

    private function meetingRoom(string $name): Resource
    {
        $resource = Resource::create(['name' => $name, 'type' => 'meeting_room']);
        $resource->openingHours()->create(['weekday' => 1, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00']);

        return $resource;
    }

    private function book(User $user, Resource $resource): Reservation
    {
        return app(CreateReservationService::class)->handle(
            $user,
            $resource,
            CarbonImmutable::parse('2026-12-07 10:00', Resource::TIMEZONE),
            CarbonImmutable::parse('2026-12-07 11:00', Resource::TIMEZONE),
        );
    }
}
