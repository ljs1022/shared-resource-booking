<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RescheduleReservationService
{
    public function __construct(private ReservationSlotService $slots) {}

    public function handle(
        User $user,
        Reservation $reservation,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): void {
        Gate::forUser($user)->authorize('manage', $reservation);

        DB::transaction(function () use ($user, $reservation, $start, $end): void {
            $resource = Resource::lockForUpdate()->findOrFail($reservation->resource_id);
            $reservation = $user->reservations()->lockForUpdate()->findOrFail($reservation->id);

            if (! $reservation->canBeChanged(Date::now())) {
                throw ValidationException::withMessages([
                    'reservation' => '只能改期尚未開始且仍有效的預約。',
                ]);
            }

            $desired = $this->slots->availableSlots($resource, $start, $end, $reservation);
            $current = $resource->slotAllocations()->where('reservation_id', $reservation->id);
            $currentStarts = $current->pluck('starts_at')->map->toDateTimeString()->all();

            $this->slots->allocate($reservation, array_diff($desired, $currentStarts));
            $current->whereNotIn('starts_at', $desired)->delete();

            $reservation->update(['starts_at' => $start->utc(), 'ends_at' => $end->utc()]);
        }, 3);
    }
}
