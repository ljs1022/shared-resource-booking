<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['weekday', 'opens_at', 'closes_at'])]
class ResourceOpeningHour extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}
