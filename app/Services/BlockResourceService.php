<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\ResourceBlock;
use App\Models\ResourceSlotAllocation;
use App\Models\User;
use App\Notifications\ReservationCancelledByBlock;
use App\Support\PreviewConfirmation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BlockResourceService
{
    /** @return array{reservations: Collection<int, Reservation>, confirmation: string}|null */
    public function handle(
        User $actor,
        Resource $resource,
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $reason,
        ?string $confirmation,
    ): ?array {
        Gate::forUser($actor)->authorize('manage-resources');
        $start = $start->utc();
        $end = $end->utc();

        return DB::transaction(function () use ($actor, $resource, $start, $end, $reason, $confirmation): ?array {
            $resource = Resource::lockForUpdate()->findOrFail($resource->id);
            $now = Date::now()->toImmutable()->utc();
            foreach ([$start, $end] as $boundary) {
                if ($boundary->minute % Resource::SLOT_MINUTES !== 0 || $boundary != $boundary->startOfMinute()) {
                    throw ValidationException::withMessages(['block' => '停用時間必須對齊 30 分鐘。']);
                }
            }
            if ($end <= $start || $start < $now->floorMinutes(Resource::SLOT_MINUTES) || $end <= $now) {
                throw ValidationException::withMessages(['block' => '停用範圍必須從目前或未來的時段開始，且結束須晚於開始。']);
            }

            if ($resource->blocks()->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['block' => '所選範圍與既有臨時停用時段重疊。']);
            }

            $reservations = $resource->reservations()
                ->where('status', Reservation::STATUS_CONFIRMED)
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->with('user')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $preview = [
                'resource-block',
                $resource->id,
                $start->toIso8601String(),
                $end->toIso8601String(),
                $reason,
                $reservations->map(fn (Reservation $reservation): array => [
                    $reservation->id,
                    $reservation->user_id,
                    $reservation->starts_at->toIso8601String(),
                    $reservation->ends_at->toIso8601String(),
                ])->all(),
            ];

            if (! PreviewConfirmation::matches($confirmation, $preview)) {
                return ['reservations' => $reservations, 'confirmation' => PreviewConfirmation::issue($preview)];
            }

            $block = $resource->blocks()->create([
                'created_by' => $actor->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'reason' => $reason,
            ]);
            foreach ($reservations as $reservation) {
                $reservation->recordCancellation($actor, $now, Reservation::CANCELLED_BY_BLOCK);
            }
            $resource->slotAllocations()->whereIn('reservation_id', $reservations->modelKeys())->delete();
            $this->allocate($block, $start, $end);

            foreach ($reservations as $reservation) {
                $reservation->user->notify(new ReservationCancelledByBlock(
                    $resource->name,
                    $reservation->starts_at->setTimezone(Resource::TIMEZONE)->format('Y-m-d H:i'),
                    $reservation->ends_at->setTimezone(Resource::TIMEZONE)->format('Y-m-d H:i'),
                    $reason,
                ));
            }

            return null;
        }, 3);
    }

    private function allocate(ResourceBlock $block, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $slots = [];
        for ($slot = $start; $slot < $end; $slot = $slot->addMinutes(Resource::SLOT_MINUTES)) {
            $slots[] = [
                'resource_id' => $block->resource_id,
                'resource_block_id' => $block->id,
                'starts_at' => $slot->toDateTimeString(),
            ];
            if (count($slots) === 192) {
                ResourceSlotAllocation::insert($slots);
                $slots = [];
            }
        }

        if ($slots !== []) {
            ResourceSlotAllocation::insert($slots);
        }
    }
}
