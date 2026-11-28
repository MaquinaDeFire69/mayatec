<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Report extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = [
        'client_uuid', 'user_id', 'zone_id', 'type', 'source',
        'status', 'severity', 'address_text', 'comment',
    ];

    // "location" es geography: se inserta con ST_MakePoint y se lee con ST_X / ST_Y.
    protected $hidden = ['location'];

    protected function casts(): array
    {
        return [
            'ai_confidence' => 'float',
            'ai_classified_at' => 'datetime',
            'validated_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(400)
            ->performOnCollections('photos')
            ->nonQueued();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(ReportConfirmation::class);
    }
}
