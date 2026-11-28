<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class ZoneController extends Controller
{
    public function index()
    {
        return response()->json(DB::select(
            'SELECT id, name, ST_Y(centroid::geometry) AS lat, ST_X(centroid::geometry) AS lng FROM zones ORDER BY name'
        ));
    }
}
