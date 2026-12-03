<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Models\Resource;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ResourceCalendarController extends Controller
{
    public function index(Request $request): View
    {
        return $this->renderCalendar($request);
    }

    public function edit(Request $request, Reservation $reservation): View|RedirectResponse
    {
        Gate::authorize('manage', $reservation);

        if (! $reservation->canBeChanged(Date::now())) {
            return redirect()->route('reservations.index')
                ->withErrors(['reservation' => '只能改期尚未開始且仍有效的預約。']);
        }

        return $this->renderCalendar($request, $reservation);
    }

    private function renderCalendar(Request $request, ?Reservation $reservation = null): View
    {
        $filters = $request->validate([
            'resource_id' => ['sometimes', 'required', 'integer', 'exists:resources,id'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-30'],
        ]);

        $now = Date::now(Resource::TIMEZONE);
        $defaultDay = $reservation?->starts_at->setTimezone(Resource::TIMEZONE) ?? $now;
        $day = CarbonImmutable::parse($filters['date'] ?? $defaultDay->toDateString(), Resource::TIMEZONE)->startOfDay();
        $resources = $reservation ? collect([$reservation->resource]) : Resource::orderBy('name')->get();
        $resource = $reservation || ! isset($filters['resource_id']) ? $resources->first() : $resources->find($filters['resource_id']);
        $slots = [];

        if ($resource !== null) {
            $resource->load('openingHours');
            $occupied = $resource->slotAllocations()
                ->where('starts_at', '>=', $day->utc()->toDateTimeString())
                ->where('starts_at', '<', $day->addDay()->utc()->toDateTimeString())
                ->get(['starts_at', 'reservation_id', 'resource_block_id'])
                ->keyBy(fn ($allocation): string => $allocation->starts_at->toDateTimeString());

            for ($index = 0; $index < Resource::SLOTS_PER_DAY; $index++) {
                $start = $day->addMinutes($index * Resource::SLOT_MINUTES);
                $end = $start->addMinutes(Resource::SLOT_MINUTES);
                $allocation = $occupied->get($start->utc()->toDateTimeString());
                $ownSlot = $allocation !== null && $allocation->reservation_id === $reservation?->id;
                $slots[] = [
                    'index' => $index,
                    'start' => $start->format('H:i'),
                    'end' => $end->isSameDay($day) ? $end->format('H:i') : '24:00',
                    'status' => match (true) {
                        $allocation?->resource_block_id !== null => 'blocked',
                        $allocation !== null && ! $ownSlot => 'booked',
                        $start <= $now => 'past',
                        ! $resource->isOpenForSlot($start) => 'closed',
                        $ownSlot => 'current',
                        default => 'available',
                    },
                ];
            }
        }

        return view('resources.calendar', compact('resources', 'resource', 'day', 'slots', 'reservation'));
    }
}
