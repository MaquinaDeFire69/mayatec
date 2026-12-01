<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RouteException;
use App\Services\RouteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RouteController extends Controller
{
    /** POST /api/routes/safe  { o_lat, o_lng, d_lat, d_lng } */
    public function safe(Request $request, RouteService $routes)
    {
        $d = $request->validate([
            'o_lat' => ['required', 'numeric', 'between:-90,90'],
            'o_lng' => ['required', 'numeric', 'between:-180,180'],
            'd_lat' => ['required', 'numeric', 'between:-90,90'],
            'd_lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        [$oLat, $oLng, $dLat, $dLng] = [(float) $d['o_lat'], (float) $d['o_lng'], (float) $d['d_lat'], (float) $d['d_lng']];

        if ($this->km($oLat, $oLng, $dLat, $dLng) > (float) config('routing.max_distance_km', 25)) {
            return response()->json(['message' => 'El origen y el destino están muy lejos entre sí (máximo ' . config('routing.max_distance_km', 25) . ' km).'], 422);
        }

        try {
            $result = $routes->safeRoute($oLat, $oLng, $dLat, $dLng);
        } catch (RouteException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }

        // Registro para el panel de cliente ("rutas desviadas").
        DB::table('route_requests')->insert([
            'user_id' => $request->user('sanctum')?->id,
            'origin' => DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography', $oLng, $oLat)),
            'destination' => DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography', $dLng, $dLat)),
            'avoided_reports' => count($result['hazards_avoided']),
            'created_at' => now(),
        ]);

        return response()->json($result);
    }

    private function km(float $a, float $b, float $c, float $d): float
    {
        $r = 6371;
        $dLat = deg2rad($c - $a);
        $dLng = deg2rad($d - $b);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a)) * cos(deg2rad($c)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($h)));
    }
}
