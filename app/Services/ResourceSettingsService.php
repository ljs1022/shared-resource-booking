<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\ResourceOpeningHour;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class ResourceSettingsService
{
    public function create(array $attributes, array $hours): Resource
    {
        return DB::transaction(function () use ($attributes, $hours): Resource {
            $resource = Resource::create($attributes);
            $resource->openingHours()->createMany($hours);

            return $resource;
        });
    }

    /** @return array{affected: int, confirmation: string}|null */
    public function update(Resource $resource, array $attributes, array $hours, ?string $confirmation): ?array
    {
        return DB::transaction(function () use ($resource, $attributes, $hours, $confirmation): ?array {
            $resource = Resource::lockForUpdate()->findOrFail($resource->id);
            $resource->load(['openingHours' => fn ($query) => $query->orderBy('weekday')->orderBy('opens_at')]);
            $currentHours = $resource->openingHours->map->only(['weekday', 'opens_at', 'closes_at'])->all();
            $affected = $currentHours === $hours ? [] : $this->affectedReservations($resource, $hours);

            $digest = hash('sha256', json_encode([
                $resource->id,
                $resource->only(['name', 'type', 'max_duration_minutes']),
                $currentHours,
                $attributes,
                $hours,
                $affected,
            ], JSON_THROW_ON_ERROR));

            if (! $this->matchesConfirmation($confirmation, $digest)) {
                return ['affected' => count($affected), 'confirmation' => Crypt::encryptString($digest)];
            }

            $resource->update($attributes);
            if ($currentHours !== $hours) {
                $resource->openingHours()->delete();
                $resource->openingHours()->createMany($hours);
            }

            return null;
        }, 3);
    }

    private function matchesConfirmation(?string $confirmation, string $digest): bool
    {
        if ($confirmation === null) {
            return false;
        }

        try {
            return hash_equals($digest, Crypt::decryptString($confirmation));
        } catch (DecryptException) {
            return false;
        }
    }

    /** @return list<int> */
    private function affectedReservations(Resource $resource, array $hours): array
    {
        $proposed = clone $resource;
        $proposed->setRelation('openingHours', collect($hours)->map(fn (array $period) => new ResourceOpeningHour($period)));
        $now = Date::now()->toImmutable()->utc();
        $affected = [];
        $reservations = $resource->reservations()->where('status', Reservation::STATUS_CONFIRMED)
            ->where('ends_at', '>', $now->toDateTimeString())->lazyById();

        foreach ($reservations as $reservation) {
            for ($slot = $reservation->starts_at; $slot < $reservation->ends_at; $slot = $slot->addMinutes(Resource::SLOT_MINUTES)) {
                if ($slot->addMinutes(Resource::SLOT_MINUTES) > $now
                    && $resource->isOpenForSlot($slot)
                    && ! $proposed->isOpenForSlot($slot)
                ) {
                    $affected[] = $reservation->id;
                    break;
                }
            }
        }

        return $affected;
    }
}
