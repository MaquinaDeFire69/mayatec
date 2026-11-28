<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Zone extends Model
{
    protected $fillable = ['name', 'kind'];

    // Las columnas geography se leen/escriben con SQL de PostGIS, no desde Eloquent.
    protected $hidden = ['centroid', 'boundary'];

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }
}
