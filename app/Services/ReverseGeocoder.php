<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ReverseGeocoder
{
    public function __construct(private ZoneResolver $zones) {}

    /** Calle, colonia y zona de un punto. */
    public function lookup(float $lat, float $lng): array
    {
        $zone = $this->zones->resolveWithMethod($lat, $lng);

        // Resultados guardados 30 días por celda de ~11 m (política de uso de Nominatim).
        $osm = Cache::remember(
            'geo:' . round($lat, 4) . ':' . round($lng, 4),
            now()->addDays(30),
            fn () => $this->nominatim($lat, $lng)
        ) ?: [];

        $neighborhood = $osm['neighborhood'] ?? null;

        if ($zone && $zone['by'] === 'boundary') {
            $neighborhood = $zone['name'];
        } elseif ($neighborhood) {
            $byName = DB::selectOne('SELECT id, name FROM zones WHERE lower(name) = lower(?) LIMIT 1', [$neighborhood]);
            if ($byName) {
                $zone = ['id' => $byName->id, 'name' => $byName->name, 'by' => 'name'];
            }
        } elseif ($zone) {
            $neighborhood = $zone['name']; // solo cercanía: aproximado
        }

        $road = $osm['road'] ?? null;
        if ($road && ! empty($osm['house_number'])) {
            $road .= ' ' . $osm['house_number'];
        }

        return [
            'road' => $osm['road'] ?? null,
            'house_number' => $osm['house_number'] ?? null,
            'neighborhood' => $neighborhood,
            'city' => $osm['city'] ?? null,
            'state' => $osm['state'] ?? null,
            'postcode' => $osm['postcode'] ?? null,
            'zone' => $zone,
            'label' => implode(', ', array_filter([$road, $neighborhood, $osm['city'] ?? null])),
            'source' => 'OpenStreetMap',
        ];
    }

    /** Nominatim público: máximo 1 petición por segundo para toda la aplicación. */
    private function nominatim(float $lat, float $lng): ?array
    {
        try {
            if (! Cache::lock('nominatim-throttle', 1)->get()) {
                return null;
            }
        } catch (\Throwable $e) {
            // Sin soporte de bloqueos en el caché: continuar.
        }

        try {
            $res = Http::withHeaders([
                'User-Agent' => 'ChaacNet/1.0 (' . config('mail.from.address') . ')',
                'Accept-Language' => 'es',
            ])->timeout(6)->get('https://nominatim.openstreetmap.org/reverse', [
                'format' => 'jsonv2',
                'lat' => $lat,
                'lon' => $lng,
                'zoom' => 18,
                'addressdetails' => 1,
            ]);
        } catch (\Throwable $e) {
            return null;
        }

        if ($res->failed()) {
            return null;
        }

        $a = $res->json('address') ?? [];

        return [
            'road' => $a['road'] ?? $a['pedestrian'] ?? $a['residential'] ?? $a['footway'] ?? null,
            'house_number' => $a['house_number'] ?? null,
            'neighborhood' => $a['neighbourhood'] ?? $a['suburb'] ?? $a['quarter'] ?? $a['city_district'] ?? null,
            'city' => $a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? null,
            'state' => $a['state'] ?? null,
            'postcode' => $a['postcode'] ?? null,
        ];
    }
}
