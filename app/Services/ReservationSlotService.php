<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\ResourceSlotAllocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

class ReservationSlotService
{
    /** @return list<string> UTC start timestamps for the selected slots. */
    public function availableSlots(
        Resource $resource,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?Reservation $rescheduling = null,
    ): array {
        $localStart = $start->setTimezone(Resource::TIMEZONE);
        $localEnd = $end->setTimezone(Resource::TIMEZONE);

        if ($localEnd <= $localStart || $localEnd > $localStart->startOfDay()->addDay()) {
            throw ValidationException::withMessages(['selection' => '單筆預約必須在同一天內。']);
        }

        foreach ([$localStart, $localEnd] as $boundary) {
            if ($boundary->minute % Resource::SLOT_MINUTES !== 0 || $boundary != $boundary->startOfMinute()) {
                throw ValidationException::withMessages(['selection' => '預約時間必須對齊 30 分鐘。']);
            }
        }

        if ($start <= Date::now()) {
            throw ValidationException::withMessages(['selection' => '所選時段已開始。']);
        }

        $minutes = $localStart->diffInMinutes($localEnd);
        if ($resource->max_duration_minutes !== null && $minutes > $resource->max_duration_minutes) {
            throw ValidationException::withMessages([
                'selection' => "此資源單次最多可預約 {$resource->max_duration_minutes} 分鐘。",
            ]);
        }

        $resource->load('openingHours');
        $slots = [];
        for ($slot = $localStart; $slot < $localEnd; $slot = $slot->addMinutes(Resource::SLOT_MINUTES)) {
            if (! $resource->isOpenForSlot($slot)) {
                throw ValidationException::withMessages(['selection' => '所選範圍包含未開放的時段。']);
            }

            $slots[] = $slot->utc()->toDateTimeString();
        }

        $occupied = $resource->slotAllocations()->whereIn('starts_at', $slots);
        if ($rescheduling !== null) {
            $occupied->where(fn ($query) => $query->whereNull('reservation_id')
                ->orWhere('reservation_id', '<>', $rescheduling->id));
        }

        $allocations = $occupied->pluck('resource_block_id');
        if ($allocations->contains(fn ($id): bool => $id !== null)) {
            throw ValidationException::withMessages(['selection' => '所選範圍包含臨時停用的時段。']);
        }
        if ($allocations->isNotEmpty()) {
            throw ValidationException::withMessages(['selection' => '所選時段已被預約。']);
        }

        return $slots;
    }

    /** @param array<string> $slots */
    public function allocate(Reservation $reservation, array $slots): void
    {
        if ($slots === []) {
            return;
        }

        try {
            ResourceSlotAllocation::insert(array_map(fn (string $slot): array => [
                'resource_id' => $reservation->resource_id,
                'reservation_id' => $reservation->id,
                'starts_at' => $slot,
            ], $slots));
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'resource_slot_start_unique')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['selection' => '所選時段已被預約。']);
        }
    }
}
