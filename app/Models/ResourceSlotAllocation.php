<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResourceSlotAllocation extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime'];
    }
}
