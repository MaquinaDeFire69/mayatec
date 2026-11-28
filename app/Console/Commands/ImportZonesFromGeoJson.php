<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportZonesFromGeoJson extends Command
{
    protected $signature = 'zones:import-geojson
        {path : Ruta del archivo GeoJSON en EPSG:4326}
        {--name-field=nom_asen : Propiedad que contiene el nombre}
        {--kind=colonia : Tipo de zona}';

    protected $description = 'Importa colonias y sus límites geográficos desde GeoJSON';

    public function handle(): int
    {
        $path = $this->argument('path');
        $kind = $this->option('kind');
        $field = $this->option('name-field');

        if (!in_array($kind, ['colonia', 'zona_critica'], true)) {
            $this->error('--kind debe ser colonia o zona_critica');
            return self::FAILURE;
        }

        if (!is_file($path)) {
            $this->error("No existe el archivo: {$path}");
            return self::FAILURE;
        }

        $json = json_decode(file_get_contents($path), true);

        if (json_last_error() !== JSON_ERROR_NONE || !isset($json['features'])) {
            $this->error('El archivo GeoJSON no tiene un formato válido.');
            return self::FAILURE;
        }

        $features = $json['features'];
        $done = 0;
        $skipped = 0;

        DB::beginTransaction();

        try {
            foreach ($features as $f) {
                $name = trim((string) ($f['properties'][$field] ?? ''));
                $type = $f['geometry']['type'] ?? '';

                // Ignorar nombres vacíos o sin identificación.
                if (
                    $name === '' ||
                    mb_strtoupper($name) === 'NINGUNO' ||
                    !in_array($type, ['Polygon', 'MultiPolygon'], true)
                ) {
                    $skipped++;
                    continue;
                }

                DB::statement(
                    "INSERT INTO zones
                        (name, kind, centroid, boundary, created_at, updated_at)
                     SELECT
                        ?, ?,
                        ST_PointOnSurface(t.g)::geography,
                        t.g::geography,
                        now(),
                        now()
                     FROM (
                        SELECT ST_Multi(
                            ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)
                        ) AS g
                     ) t
                     ON CONFLICT (name, kind)
                     DO UPDATE SET
                        boundary = EXCLUDED.boundary,
                        centroid = EXCLUDED.centroid,
                        updated_at = now()",
                    [
                        $name,
                        $kind,
                        json_encode($f['geometry'], JSON_UNESCAPED_UNICODE)
                    ]
                );

                $done++;
            }

            DB::commit();

        } catch (\Throwable $e) {
            DB::rollBack();

            $this->error('Error durante la importación: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Importación finalizada.");
        $this->info("Zonas procesadas: {$done}");
        $this->info("Elementos ignorados: {$skipped}");

        return self::SUCCESS;
    }
}

