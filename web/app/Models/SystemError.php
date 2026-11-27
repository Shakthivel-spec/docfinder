<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A recorded server failure (developer panel only). */
class SystemError extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
