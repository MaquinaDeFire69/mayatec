<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertSubscription extends Model
{
    protected $fillable = [
        'user_id', 'mode', 'zone_id', 'radius_m',
        'notify_flooding', 'notify_sinkholes', 'channel', 'phone', 'active',
    ];

    protected $hidden = ['location'];

    protected function casts(): array
    {
        return [
            'notify_flooding' => 'boolean',
            'notify_sinkholes' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }
}
