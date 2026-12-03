<?php

namespace App\Http\Controllers;

use App\Models\Resource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;

class ResourceCalendarController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'resource_id' => ['sometimes', 'required', 'integer', 'exists:resources,id'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-30'],
        ]);

        $now = Date::now(Resource::TIMEZONE);
        $day = CarbonImmutable::parse($filters['date'] ?? $now->toDateString(), Resource::TIMEZONE)->startOfDay();
        $resources = Resource::orderBy('name')->get();
        $resource = isset($filters['resource_id']) ? $resources->find($filters['resource_id']) : $resources->first();
        $slots = [];

        if ($resource !== null) {
            $resource->load('openingHours');
            $occupied = $resource->slotAllocations()
                ->where('starts_at', '>=', $day->utc()->toDateTimeString())
                ->where('starts_at', '<', $day->addDay()->utc()->toDateTimeString())
                ->pluck('starts_at')->mapWithKeys(fn ($time): array => [$time->toDateTimeString() => true]);

            for ($index = 0; $index < Resource::SLOTS_PER_DAY; $index++) {
                $start = $day->addMinutes($index * Resource::SLOT_MINUTES);
                $end = $start->addMinutes(Resource::SLOT_MINUTES);
                $slots[] = [
                    'index' => $index,
                    'start' => $start->format('H:i'),
                    'end' => $end->isSameDay($day) ? $end->format('H:i') : '24:00',
                    'status' => match (true) {
                        $occupied->has($start->utc()->toDateTimeString()) => 'booked',
                        $start <= $now => 'past',
                        ! $resource->isOpenForSlot($start) => 'closed',
                        default => 'available',
                    },
                ];
            }
        }

        return view('resources.calendar', compact('resources', 'resource', 'day', 'slots'));
    }
}
