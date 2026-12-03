<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CancelReservationService
{
    public function handle(User $user, Reservation $reservation): void
    {
        Gate::forUser($user)->authorize('cancel', $reservation);

        DB::transaction(function () use ($user, $reservation): void {
            $resource = Resource::lockForUpdate()->findOrFail($reservation->resource_id);
            $reservation = $user->reservations()->lockForUpdate()->findOrFail($reservation->id);
            $now = Date::now();

            if (! $reservation->canBeCancelled($now)) {
                throw ValidationException::withMessages([
                    'reservation' => '只能取消尚未開始且仍有效的預約。',
                ]);
            }

            $reservation->status = Reservation::STATUS_CANCELLED;
            $reservation->cancelled_at = $now->utc();
            $reservation->cancelled_by = $user->id;
            $reservation->cancellation_reason = 'user_cancelled';
            $reservation->save();

            $resource->slotAllocations()->where('reservation_id', $reservation->id)->delete();
        }, 3);
    }
}
