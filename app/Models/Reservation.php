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

    public const CANCELLED_BY_USER = 'user_cancelled';

    public const CANCELLED_BY_BLOCK = 'resource_blocked';

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    public function canBeChanged(CarbonInterface $now): bool
    {
        return $this->status === self::STATUS_CONFIRMED && $this->starts_at > $now;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recordCancellation(User $actor, CarbonInterface $time, string $reason): void
    {
        $this->status = self::STATUS_CANCELLED;
        $this->cancelled_at = $time->copy()->utc();
        $this->cancelled_by = $actor->id;
        $this->cancellation_reason = $reason;
        $this->save();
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
