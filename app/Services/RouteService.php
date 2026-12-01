<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class RouteService
{
    /**
     * Ruta más rápida y ruta segura (evitando reportes aprobados en ámbar y rojo).
     *
     * status: clear (la rápida ya es segura) | ok (se evitaron reportes)
     *       | unavoidable (no hay alterna) | partial (la segura aún roza reportes)
     */
    public function safeRoute(float $oLat, float $oLng, float $dLat, float $dLng): array
    {
        $key = 'route:' . md5(round($oLat, 4) . round($oLng, 4) . round($dLat, 4) . round($dLng, 4));

        return Cache::remember($key, now()->addSeconds((int) config('routing.cache_seconds', 60)), function () use ($oLat, $oLng, $dLat, $dLng) {
            return $this->compute($oLat, $oLng, $dLat, $dLng);
        });
    }

    private function compute(float $oLat, float $oLng, float $dLat, float $dLng): array
    {
        $fastest = $this->ors($oLat, $oLng, $dLat, $dLng, null);
        $onFastest = $this->hazardsNear($fastest['geometry']);

        if (! $onFastest) {
            return [
                'status' => 'clear',
                'message' => 'La ruta más rápida no pasa por zonas afectadas.',
                'safe' => $fastest,
                'fastest' => $fastest,
                'hazards_avoided' => [],
                'hazards_remaining' => [],
            ];
        }

        $avoid = $this->avoidGeometry($oLat, $oLng, $dLat, $dLng);

        if (! $avoid) {
            return $this->unavoidable($fastest, $onFastest);
        }

        try {
            $safe = $this->ors($oLat, $oLng, $dLat, $dLng, $avoid);
        } catch (RouteException $e) {
            if ($e->httpStatus === 422) {
                return $this->unavoidable($fastest, $onFastest);
            }
            throw $e;
        }

        $remaining = $this->hazardsNear($safe['geometry']);
        $remainingIds = array_column($remaining, 'id');
        $avoided = array_values(array_filter($onFastest, fn ($h) => ! in_array($h['id'], $remainingIds, true)));

        return [
            'status' => $remaining ? 'partial' : 'ok',
            'message' => $remaining
                ? 'Se evitaron ' . count($avoided) . ' reportes, pero la ruta aún pasa cerca de ' . count($remaining) . '.'
                : 'Se evitaron ' . count($avoided) . ' reporte(s) activo(s) en ámbar o rojo.',
            'safe' => $safe,
            'fastest' => $fastest,
            'hazards_avoided' => $avoided,
            'hazards_remaining' => $remaining,
        ];
    }

    private function unavoidable(array $fastest, array $onFastest): array
    {
        return [
            'status' => 'unavoidable',
            'message' => 'No se encontró una ruta alterna que evite las zonas afectadas. Se muestra la más rápida.',
            'safe' => $fastest,
            'fastest' => $fastest,
            'hazards_avoided' => [],
            'hazards_remaining' => $onFastest,
        ];
    }

    /** Reportes ámbar/rojo aprobados que quedan a menos del radio de detección de la línea. */
    private function hazardsNear(array $geometry): array
    {
        $rows = DB::select(
            "SELECT r.id, r.type, r.severity, r.road, r.neighborhood,
                    ST_Y(r.location::geometry) AS lat, ST_X(r.location::geometry) AS lng
             FROM reports r
             WHERE r.status = 'aprobado' AND r.resolved_at IS NULL AND r.severity IN ('ambar', 'roja')
               AND ST_DWithin(
                    r.location,
                    ST_SetSRID(ST_GeomFromGeoJSON(?::text), 4326)::geography,
                    CASE r.severity WHEN 'roja' THEN ?::float8 ELSE ?::float8 END
               )",
            [json_encode($geometry), config('routing.detect_radius.roja'), config('routing.detect_radius.ambar')]
        );

        return array_map(fn ($r) => [
            'id' => (int) $r->id,
            'type' => $r->type,
            'severity' => $r->severity,
            'road' => $r->road,
            'neighborhood' => $r->neighborhood,
            'lat' => (float) $r->lat,
            'lng' => (float) $r->lng,
        ], $rows);
    }

    /** Zonas a evitar (GeoJSON) alrededor de los reportes del corredor entre origen y destino. */
    private function avoidGeometry(float $oLat, float $oLng, float $dLat, float $dLng): ?array
    {
        $margin = (float) config('routing.corridor_margin_m');
        $dLatDeg = $margin / 111320;
        $dLngDeg = $margin / (111320 * max(0.2, cos(deg2rad(($oLat + $dLat) / 2))));

        $minLat = min($oLat, $dLat) - $dLatDeg;
        $maxLat = max($oLat, $dLat) + $dLatDeg;
        $minLng = min($oLng, $dLng) - $dLngDeg;
        $maxLng = max($oLng, $dLng) + $dLngDeg;
        $clear = (float) config('routing.endpoint_clearance_m');

        $row = DB::selectOne(
            "SELECT ST_AsGeoJSON(ST_Union(
                        ST_Buffer(r.location, CASE r.severity WHEN 'roja' THEN ?::float8 ELSE ?::float8 END, 4)::geometry
                    )) AS g
             FROM reports r
             WHERE r.status = 'aprobado' AND r.resolved_at IS NULL AND r.severity IN ('ambar', 'roja')
               AND ST_Intersects(r.location::geometry, ST_MakeEnvelope(?::float8, ?::float8, ?::float8, ?::float8, 4326))
               AND NOT ST_DWithin(r.location, ST_SetSRID(ST_MakePoint(?::float8, ?::float8), 4326)::geography, ?::float8)
               AND NOT ST_DWithin(r.location, ST_SetSRID(ST_MakePoint(?::float8, ?::float8), 4326)::geography, ?::float8)",
            [
                config('routing.avoid_radius.roja'), config('routing.avoid_radius.ambar'),
                $minLng, $minLat, $maxLng, $maxLat,
                $oLng, $oLat, $clear,
                $dLng, $dLat, $clear,
            ]
        );

        return $row && $row->g ? json_decode($row->g, true) : null;
    }

    /** Pide la ruta a OpenRouteService (opcionalmente evitando polígonos). */
    private function ors(float $oLat, float $oLng, float $dLat, float $dLng, ?array $avoid): array
    {
        $key = (string) config('routing.ors_key');
        if ($key === '') {
            throw new RouteException('El servicio de rutas no está configurado (falta ORS_API_KEY).', 503);
        }

        $body = [
            'coordinates' => [[$oLng, $oLat], [$dLng, $dLat]],
            'instructions' => false,
        ];
        if ($avoid) {
            $body['options'] = ['avoid_polygons' => $avoid];
        }

        try {
            // El endpoint /geojson exige un Accept que incluya application/geo+json
            // (con solo application/json responde "This response format is not supported").
            $res = Http::withHeaders([
                'Authorization' => $key,
                'Accept' => 'application/json, application/geo+json, application/gpx+xml, img/png; charset=utf-8',
            ])
                ->asJson()
                ->timeout(20)
                ->post(rtrim((string) config('routing.ors_url'), '/') . '/v2/directions/' . config('routing.profile') . '/geojson', $body);
        } catch (\Throwable $e) {
            throw new RouteException('No hay conexión con el servicio de rutas.', 502);
        }

        if ($res->failed()) {
            $code = (int) $res->json('error.code');
            $msg = (string) ($res->json('error.message') ?: $res->json('error') ?: 'Error ' . $res->status());

            // 2009 ruta no encontrada, 2010 punto lejos de una calle, 2004/2003 límites
            if (in_array($code, [2009, 2010], true) || $res->status() === 404) {
                throw new RouteException(
                    $code === 2010
                        ? 'El origen o el destino está muy lejos de una calle. Mueve el punto.'
                        : 'No se encontró una ruta entre esos puntos.',
                    422
                );
            }
            if ($res->status() === 429) {
                throw new RouteException('Se alcanzó el límite del servicio de rutas. Intenta en un minuto.', 429);
            }
            if ($res->status() === 410) {
                throw new RouteException('La dirección del servicio de rutas ya no existe. Usa ORS_URL=https://api.heigit.org/openrouteservice', 503);
            }
            if (in_array($res->status(), [401, 403], true)) {
                throw new RouteException('La clave del servicio de rutas no es válida.', 503);
            }

            throw new RouteException('El servicio de rutas respondió con error: ' . mb_substr($msg, 0, 200), 502);
        }

        $f = $res->json('features.0');
        if (! $f || empty($f['geometry'])) {
            throw new RouteException('No se encontró una ruta entre esos puntos.', 422);
        }

        return [
            'geometry' => $f['geometry'],
            'distance_m' => (int) round($f['properties']['summary']['distance'] ?? 0),
            'duration_s' => (int) round($f['properties']['summary']['duration'] ?? 0),
        ];
    }
}