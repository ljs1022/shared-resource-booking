<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'max_duration_minutes'])]
class Resource extends Model
{
    public const TIMEZONE = 'Asia/Taipei';

    public const SLOT_MINUTES = 30;

    public const SLOTS_PER_DAY = 48;

    public const TYPES = ['meeting_room' => '會議室', 'equipment' => '設備', 'other' => '其他'];

    public function openingHours(): HasMany
    {
        return $this->hasMany(ResourceOpeningHour::class);
    }

    public function slotAllocations(): HasMany
    {
        return $this->hasMany(ResourceSlotAllocation::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(ResourceBlock::class);
    }

    public function isOpenForSlot(CarbonImmutable $start): bool
    {
        $local = $start->setTimezone(self::TIMEZONE);
        $end = $local->addMinutes(self::SLOT_MINUTES);
        $endTime = $end->isSameDay($local) ? $end->format('H:i:s') : '24:00:00';

        return $this->openingHours->contains(fn (ResourceOpeningHour $hours): bool => $hours->weekday === $local->dayOfWeekIso
            && $hours->opens_at <= $local->format('H:i:s')
            && $hours->closes_at >= $endTime
        );
    }
}
