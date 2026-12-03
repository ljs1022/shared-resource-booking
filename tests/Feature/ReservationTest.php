<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_a_user_can_sign_in_view_slots_and_reserve_three_slots(): void
    {
        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
        $resource = $this->meetingRoom();
        $user = User::factory()->create();
        $day = ['resource_id' => $resource->id, 'date' => '2026-12-07'];

        $this->get(route('calendar'))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('calendar'));
        $this->get(route('calendar', $day))
            ->assertOk()
            ->assertViewHas('slots', fn (array $slots): bool => count($slots) === 48
                && $slots[0]['status'] === 'past'
                && $slots[28]['status'] === 'available'
                && $slots[47]['end'] === '24:00'
            );

        $this->post(route('reservations.store', $resource), [
            'date' => $day['date'], 'first_slot' => 28, 'last_slot' => 30,
        ])->assertRedirect(route('calendar', $day))->assertSessionHas('status', '預約成功。');

        $this->assertDatabaseHas('reservations', [
            'user_id' => $user->id,
            'resource_id' => $resource->id,
            'starts_at' => '2026-12-07 06:00:00',
            'ends_at' => '2026-12-07 07:30:00',
        ]);
        $this->assertDatabaseCount('resource_slot_allocations', 3);
        $this->get(route('calendar', $day))
            ->assertViewHas('slots', fn (array $slots): bool => $slots[28]['status'] === 'booked'
                && $slots[30]['status'] === 'booked'
                && $slots[31]['status'] === 'available'
            );
    }

    public function test_invalid_ranges_receive_a_reason_without_creating_a_reservation(): void
    {
        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
        $resource = $this->meetingRoom();
        $this->actingAs(User::factory()->create());

        foreach ([
            [17, 18, '所選範圍包含未開放的時段。'],
            [18, 22, '此資源單次最多可預約 120 分鐘。'],
            [16, 16, '所選時段已開始。'],
        ] as [$first, $last, $reason]) {
            $this->post(route('reservations.store', $resource), [
                'date' => '2026-12-07', 'first_slot' => $first, 'last_slot' => $last,
            ])->assertRedirect(route('calendar', ['resource_id' => $resource->id, 'date' => '2026-12-07']))
                ->assertSessionHasErrors(['selection' => $reason]);
        }

        $this->assertDatabaseEmpty('reservations');
        $this->assertDatabaseEmpty('resource_slot_allocations');
    }

    public function test_a_conflict_returns_a_reason_and_the_calendar_shows_the_taken_slot(): void
    {
        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
        $resource = $this->meetingRoom();
        $route = route('reservations.store', $resource);
        $this->actingAs(User::factory()->create())->post($route, [
            'date' => '2026-12-07', 'first_slot' => 23, 'last_slot' => 25,
        ])->assertSessionHasNoErrors();

        $conflict = $this->actingAs(User::factory()->create())->post($route, [
            'date' => '2026-12-07', 'first_slot' => 25, 'last_slot' => 26,
        ])->assertSessionHasErrors(['selection' => '所選時段已被預約。']);

        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $conflict->getCookie($sessionCookie)->getValue())
            ->get($conflict->headers->get('Location'))
            ->assertSee('所選時段已被預約。')
            ->assertViewHas('slots', fn (array $slots): bool => $slots[25]['status'] === 'booked' && $slots[26]['status'] === 'available'
            );
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('resource_slot_allocations', 3);
    }

    public function test_the_last_slot_can_end_at_midnight(): void
    {
        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
        $resource = $this->meetingRoom();
        $resource->openingHours()->update(['closes_at' => '24:00:00']);

        $this->actingAs(User::factory()->create())->post(route('reservations.store', $resource), [
            'date' => '2026-12-07', 'first_slot' => 47, 'last_slot' => 47,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'starts_at' => '2026-12-07 15:30:00',
            'ends_at' => '2026-12-07 16:00:00',
        ]);
        $this->assertDatabaseCount('resource_slot_allocations', 1);
    }

    private function meetingRoom(): Resource
    {
        $resource = Resource::create([
            'name' => '三樓 A 會議室', 'type' => 'meeting_room', 'max_duration_minutes' => 120,
        ]);
        $resource->openingHours()->create(['weekday' => 1, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00']);

        return $resource;
    }
}
