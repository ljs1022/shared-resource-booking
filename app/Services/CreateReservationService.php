<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CreateReservationService
{
    public function __construct(private ReservationSlotService $slots) {}

    public function handle(
        User $user,
        Resource $resource,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): Reservation {
        return DB::transaction(function () use ($user, $resource, $start, $end): Reservation {
            $resource = Resource::lockForUpdate()->findOrFail($resource->id);
            $slots = $this->slots->availableSlots($resource, $start, $end);

            $reservation = Reservation::create([
                'resource_id' => $resource->id,
                'user_id' => $user->id,
                'starts_at' => $start->utc(),
                'ends_at' => $end->utc(),
            ]);

            $this->slots->allocate($reservation, $slots);

            return $reservation;
        }, 3);
    }
}
