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

class ManageResourceSettingsTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Date::parse('2026-12-07 08:00', Resource::TIMEZONE));
    }

    public function test_a_regular_user_cannot_open_or_write_resource_settings(): void
    {
        $resource = Resource::create(['name' => '三樓 A 會議室', 'type' => 'meeting_room']);
        $this->get(route('admin.resources.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        $this->get(route('admin.resources.index'))->assertForbidden();
        $this->get(route('admin.resources.create'))->assertForbidden();
        $this->post(route('admin.resources.store'), $this->settings())->assertForbidden();
        $this->get(route('admin.resources.edit', $resource))->assertForbidden();
        $this->patch(route('admin.resources.update', $resource), $this->settings())->assertForbidden();

        $this->assertDatabaseCount('resources', 1);
        $this->assertDatabaseEmpty('resource_opening_hours');
    }

    public function test_an_admin_can_create_a_resource_with_multiple_periods_and_a_midnight_end(): void
    {
        $this->actingAs($this->admin())->get(route('admin.resources.create'))->assertOk();

        $settings = $this->settings();
        $settings['opening_hours'] = [
            ['weekday' => 1, 'opens_at' => '13:00', 'closes_at' => '24:00'],
            ['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '12:00'],
        ];
        $this->post(route('admin.resources.store'), $settings)
            ->assertRedirect(route('admin.resources.index'));

        $resource = Resource::sole();
        $this->assertSame(120, $resource->max_duration_minutes);
        $this->assertDatabaseHas('resource_opening_hours', [
            'resource_id' => $resource->id, 'weekday' => 1, 'opens_at' => '13:00:00', 'closes_at' => '24:00:00',
        ]);
        $this->get(route('admin.resources.edit', $resource))->assertOk()->assertSee('24:00');
        $this->get(route('calendar', ['resource_id' => $resource->id, 'date' => '2026-12-07']))
            ->assertViewHas('slots', fn (array $slots): bool => $slots[24]['status'] === 'closed' && $slots[47]['status'] === 'available'
            );
    }

    public function test_an_admin_cannot_save_overlapping_periods_or_an_unaligned_limit(): void
    {
        $this->actingAs($this->admin());
        $settings = $this->settings();
        $settings['opening_hours'][] = ['weekday' => 1, 'opens_at' => '15:30', 'closes_at' => '16:30'];

        $this->post(route('admin.resources.store'), $settings)
            ->assertSessionHasErrors(['opening_hours.1.opens_at' => '同一天的開放時間不可重疊。']);
        $settings['max_duration_minutes'] = 45;
        $this->post(route('admin.resources.store'), $settings)->assertSessionHasErrors('max_duration_minutes');

        $this->assertDatabaseEmpty('resources');
        $this->assertDatabaseEmpty('resource_opening_hours');
    }

    public function test_a_schedule_change_previews_its_impact_then_preserves_existing_reservations(): void
    {
        $resource = $this->resource();
        $user = User::factory()->create();
        $existing = $this->book($resource, $user, '16:30');
        $updateUrl = route('admin.resources.update', $resource);
        $this->actingAs($this->admin());

        $confirmation = $this->patch($updateUrl, $this->settings())
            ->assertOk()->assertSee('開放時間變更影響 1 筆既有預約。')
            ->viewData('preview')['confirmation'];

        $this->assertDatabaseHas('resource_opening_hours', ['resource_id' => $resource->id, 'closes_at' => '18:00:00']);
        $this->patch($updateUrl, $this->settings() + ['confirmation' => $confirmation])
            ->assertRedirect(route('admin.resources.index'));

        $this->assertDatabaseHas('resource_opening_hours', ['resource_id' => $resource->id, 'closes_at' => '16:00:00']);
        $this->assertDatabaseHas('reservations', ['id' => $existing->id, 'status' => Reservation::STATUS_CONFIRMED]);
        $this->assertDatabaseCount('resource_slot_allocations', 1);
        $this->actingAs($user)->post(route('reservations.store', $resource), [
            'date' => '2026-12-07', 'first_slot' => 34, 'last_slot' => 34,
        ])->assertSessionHasErrors(['selection' => '所選範圍包含未開放的時段。']);
        $this->patch(route('reservations.update', $existing), [
            'date' => '2026-12-07', 'first_slot' => 34, 'last_slot' => 34,
        ])->assertSessionHasErrors(['selection' => '所選範圍包含未開放的時段。']);
        $this->assertDatabaseHas('resource_slot_allocations', [
            'reservation_id' => $existing->id, 'starts_at' => '2026-12-07 08:30:00',
        ]);
    }

    public function test_a_new_affected_reservation_requires_a_fresh_preview(): void
    {
        $resource = $this->resource();
        $updateUrl = route('admin.resources.update', $resource);
        $this->actingAs($this->admin());
        $confirmation = $this->patch($updateUrl, $this->settings())
            ->assertOk()->assertSee('開放時間變更影響 0 筆既有預約。')
            ->viewData('preview')['confirmation'];

        $this->book($resource, User::factory()->create(), '17:00');
        $newConfirmation = $this->patch($updateUrl, $this->settings() + ['confirmation' => $confirmation])
            ->assertOk()->assertSee('開放時間變更影響 1 筆既有預約。')
            ->viewData('preview')['confirmation'];

        $this->assertDatabaseHas('resource_opening_hours', ['resource_id' => $resource->id, 'closes_at' => '18:00:00']);
        $this->patch($updateUrl, $this->settings() + ['confirmation' => $newConfirmation])
            ->assertRedirect(route('admin.resources.index'));
        $this->assertDatabaseHas('resource_opening_hours', ['resource_id' => $resource->id, 'closes_at' => '16:00:00']);
    }

    private function settings(): array
    {
        return [
            'name' => '三樓 A 會議室', 'type' => 'meeting_room', 'max_duration_minutes' => 120,
            'opening_hours' => [['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '16:00']],
        ];
    }

    private function resource(): Resource
    {
        $resource = Resource::create(['name' => '三樓 A 會議室', 'type' => 'meeting_room']);
        $resource->openingHours()->create(['weekday' => 1, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00']);

        return $resource;
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function book(Resource $resource, User $user, string $time): Reservation
    {
        $start = CarbonImmutable::parse("2026-12-07 {$time}", Resource::TIMEZONE);

        return app(CreateReservationService::class)->handle($user, $resource, $start, $start->addMinutes(30));
    }
}
