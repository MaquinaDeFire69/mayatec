<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PanelController extends Controller
{
    public function summary(Request $request)
    {
        $uid = $request->user()->id;
        $orgIds = DB::table('organization_user')->where('user_id', $uid)->pluck('organization_id');

        $routes = DB::table('route_requests')
            ->where('avoided_reports', '>', 0)
            ->where(function ($q) use ($uid, $orgIds) {
                $q->where('user_id', $uid);
                if ($orgIds->isNotEmpty()) {
                    $q->orWhereIn('organization_id', $orgIds);
                }
            })
            ->count();

        return response()->json([
            'reports_total' => DB::table('reports')->where('status', 'aprobado')->whereNull('resolved_at')->count(),
            'zones_in_alert' => DB::table('zone_status')->whereIn('estado', ['roja', 'ambar'])->count(),
            'routes_diverted' => $routes,
            'zones' => DB::table('zone_status')->orderBy('zone_name')->get(),
        ]);
    }
}
