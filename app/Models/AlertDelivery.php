<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertDelivery extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['alert_id', 'subscription_id', 'channel', 'status', 'provider_message_id', 'error', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
