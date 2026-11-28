<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ZoneResolver
{
    /** Devuelve el id de la zona que contiene el punto, o la más cercana (máx. 3 km). */
    public function resolve(float $lat, float $lng): ?int
    {
        $point = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography';

        $row = DB::selectOne(
            "SELECT id FROM zones WHERE boundary IS NOT NULL AND ST_Covers(boundary, $point) LIMIT 1",
            [$lng, $lat]
        );

        if (! $row) {
            $row = DB::selectOne(
                "SELECT id FROM zones WHERE ST_DWithin(centroid, $point, 3000)
                 ORDER BY ST_Distance(centroid, $point) LIMIT 1",
                [$lng, $lat]
            );
        }

        return $row?->id;
    }
}
