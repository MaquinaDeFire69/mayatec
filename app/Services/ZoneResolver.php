<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ZoneResolver
{
    /**
     * Zona de un punto. Primero busca la que lo contiene (la más pequeña si hay varias);
     * si ninguna tiene límite, la más cercana a menos de 3 km.
     * Devuelve ['id', 'name', 'by' => 'boundary'|'nearest'] o null.
     */
    public function resolveWithMethod(float $lat, float $lng): ?array
    {
        $point = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography';

        $row = DB::selectOne(
            "SELECT id, name FROM zones
             WHERE boundary IS NOT NULL AND ST_Covers(boundary, $point)
             ORDER BY ST_Area(boundary) ASC LIMIT 1",
            [$lng, $lat]
        );
        if ($row) {
            return ['id' => $row->id, 'name' => $row->name, 'by' => 'boundary'];
        }

        $row = DB::selectOne(
            "SELECT id, name FROM zones WHERE ST_DWithin(centroid, $point, 3000)
             ORDER BY ST_Distance(centroid, $point) LIMIT 1",
            [$lng, $lat]
        );

        return $row ? ['id' => $row->id, 'name' => $row->name, 'by' => 'nearest'] : null;
    }

    public function resolve(float $lat, float $lng): ?int
    {
        return $this->resolveWithMethod($lat, $lng)['id'] ?? null;
    }
}
