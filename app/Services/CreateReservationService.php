<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\ResourceSlotAllocation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateReservationService
{
    public function handle(
        User $user,
        Resource $resource,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): Reservation {
        try {
            return DB::transaction(function () use ($user, $resource, $start, $end): Reservation {
                $resource = Resource::lockForUpdate()->findOrFail($resource->id);
                $resource->load('openingHours');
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

                $slots = [];
                for ($slot = $localStart; $slot < $localEnd; $slot = $slot->addMinutes(Resource::SLOT_MINUTES)) {
                    if (! $resource->isOpenForSlot($slot)) {
                        throw ValidationException::withMessages(['selection' => '所選範圍包含未開放的時段。']);
                    }

                    $slots[] = $slot->utc()->toDateTimeString();
                }

                if ($resource->slotAllocations()->whereIn('starts_at', $slots)->exists()) {
                    throw ValidationException::withMessages(['selection' => '所選時段已被預約。']);
                }

                $reservation = Reservation::create([
                    'resource_id' => $resource->id,
                    'user_id' => $user->id,
                    'starts_at' => $start->utc(),
                    'ends_at' => $end->utc(),
                ]);

                ResourceSlotAllocation::insert(array_map(fn (string $slot): array => [
                    'resource_id' => $resource->id,
                    'reservation_id' => $reservation->id,
                    'starts_at' => $slot,
                ], $slots));

                return $reservation;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'resource_slot_start_unique')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['selection' => '所選時段已被預約。']);
        }
    }
}
