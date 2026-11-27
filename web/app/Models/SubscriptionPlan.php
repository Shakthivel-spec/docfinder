<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    protected $fillable = ['name', 'slug', 'price_monthly', 'max_doctors', 'features', 'status'];

    protected function casts(): array
    {
        return ['features' => 'array'];
    }

    public function hospitals(): HasMany
    {
        return $this->hasMany(Hospital::class);
    }
}
