<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = ['name', 'price_monthly', 'features', 'active'];

    protected function casts(): array
    {
        return ['features' => 'array', 'active' => 'boolean', 'price_monthly' => 'decimal:2'];
    }
}
