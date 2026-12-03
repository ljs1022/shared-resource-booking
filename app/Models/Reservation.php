<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['resource_id', 'user_id', 'starts_at', 'ends_at'])]
class Reservation extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    public function canBeCancelled(CarbonInterface $now): bool
    {
        return $this->status === self::STATUS_CONFIRMED && $this->starts_at > $now;
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
