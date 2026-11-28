<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class ZoneStatusController extends Controller
{
    /** Semáforo por zona (vista zone_status). */
    public function __invoke()
    {
        return response()->json(DB::table('zone_status')->orderBy('zone_name')->get());
    }
}
