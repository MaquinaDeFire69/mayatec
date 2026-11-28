<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ImportZonesFromOsm extends Command
{
    protected $signature = 'zones:import-osm
        {--bbox=18.43,-88.40,18.58,-88.20 : sur,oeste,norte,este de la zona a importar}
        {--dry-run : solo muestra lo que encontraría}';

    protected $description = 'Importa colonias de OpenStreetMap (nombre, centro y límite) a la tabla zones';

    public function handle(): int
    {
        $bbox = $this->option('bbox');
        if (! preg_match('/^-?\d+(\.\d+)?(,-?\d+(\.\d+)?){3}$/', $bbox)) {
            $this->error('bbox inválido. Formato: sur,oeste,norte,este');

            return self::FAILURE;
        }

        $query = sprintf(
            '[out:json][timeout:120][bbox:%s]; (nwr["place"~"^(suburb|neighbourhood|quarter)$"]["name"]; relation["boundary"="administrative"]["admin_level"~"^(9|10)$"]["name"];); out geom;',
            $bbox
        );

        $this->info('Consultando Overpass API (OpenStreetMap)...');

        $res = Http::asForm()
            ->withHeaders(['User-Agent' => 'ChaacNet/1.0 (' . config('mail.from.address') . ')'])
            ->timeout(150)
            ->post('https://overpass-api.de/api/interpreter', ['data' => $query]);

        if ($res->failed()) {
            $this->error('Overpass respondió con error ' . $res->status() . '. Intenta de nuevo en unos minutos.');

            return self::FAILURE;
        }

        $elements = $res->json('elements') ?? [];
        $this->info(count($elements) . ' elementos encontrados.');

        $done = 0;
        foreach ($elements as $el) {
            $name = trim($el['tags']['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $lines = [];
            if (($el['type'] ?? '') === 'way' && ! empty($el['geometry'])) {
                $lines[] = $this->wkt($el['geometry']);
            }
            if (($el['type'] ?? '') === 'relation') {
                foreach ($el['members'] ?? [] as $m) {
                    if (($m['type'] ?? '') === 'way' && ($m['role'] ?? '') === 'outer' && ! empty($m['geometry'])) {
                        $lines[] = $this->wkt($m['geometry']);
                    }
                }
            }
            $lines = array_values(array_filter($lines));

            if (isset($el['lat'], $el['lon'])) {
                [$lat, $lng] = [$el['lat'], $el['lon']];
            } elseif (isset($el['bounds'])) {
                $lat = ($el['bounds']['minlat'] + $el['bounds']['maxlat']) / 2;
                $lng = ($el['bounds']['minlon'] + $el['bounds']['maxlon']) / 2;
            } else {
                continue;
            }

            $this->line(sprintf('  %s (%s %s)%s', $name, $el['type'], $el['id'], $lines ? ' con límite' : ''));

            if ($this->option('dry-run')) {
                continue;
            }

            $sub = $lines
                ? 'SELECT ST_Multi(ST_BuildArea(ST_LineMerge(ST_Collect(ARRAY[' . implode(',', array_fill(0, count($lines), 'ST_GeomFromText(?, 4326)')) . '])))) AS g'
                : 'SELECT NULL::geometry AS g';

            $sql = "INSERT INTO zones (name, kind, centroid, boundary, osm_type, osm_id, created_at, updated_at)
                SELECT ?, 'colonia',
                       COALESCE(ST_PointOnSurface(t.g)::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography),
                       t.g::geography, ?, ?, now(), now()
                FROM ($sub) t
                ON CONFLICT (name, kind) DO UPDATE SET
                    boundary = COALESCE(EXCLUDED.boundary, zones.boundary),
                    centroid = CASE WHEN EXCLUDED.boundary IS NULL AND zones.boundary IS NOT NULL
                                    THEN zones.centroid ELSE EXCLUDED.centroid END,
                    osm_type = EXCLUDED.osm_type,
                    osm_id = EXCLUDED.osm_id,
                    updated_at = now()";

            DB::statement($sql, array_merge([$name, $lng, $lat, $el['type'], $el['id']], $lines));
            $done++;
        }

        if (! $this->option('dry-run')) {
            $withBoundary = DB::table('zones')->whereNotNull('boundary')->count();
            $this->info("Listo: $done colonias procesadas. Zonas con límite en la base: $withBoundary.");
            $this->comment('Las que no tengan límite se asignan por cercanía al centro (aproximado).');
        }

        return self::SUCCESS;
    }

    private function wkt(array $geometry): ?string
    {
        if (count($geometry) < 2) {
            return null;
        }

        $points = array_map(fn ($p) => sprintf('%F %F', $p['lon'], $p['lat']), $geometry);

        return 'LINESTRING(' . implode(',', $points) . ')';
    }
}
