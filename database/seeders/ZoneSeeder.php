<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ZoneSeeder extends Seeder
{
    public function run(): void
    {
        // COORDENADAS APROXIMADAS: verifícalas en un mapa y ajústalas antes de usar datos reales.
        $zones = [
            ['Centro',        18.5033, -88.3057],
            ['Barrio Bravo',  18.5075, -88.2970],
            ['Proterritorio', 18.5230, -88.3100],
            ['Solidaridad',   18.5330, -88.2890],
        ];

        foreach ($zones as [$name, $lat, $lng]) {
            DB::statement(
                "INSERT INTO zones (name, kind, centroid)
                 VALUES (?, 'colonia', ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography)
                 ON CONFLICT (name, kind) DO NOTHING",
                [$name, $lng, $lat]
            );
        }
    }
}
