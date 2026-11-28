<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReverseGeocoder;
use Illuminate\Http\Request;

class ReverseGeocodeController extends Controller
{
    /** GET /api/geocode/reverse?lat=..&lng=.. -> calle, colonia y zona del punto. */
    public function __invoke(Request $request, ReverseGeocoder $geocoder)
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json($geocoder->lookup((float) $data['lat'], (float) $data['lng']));
    }
}
