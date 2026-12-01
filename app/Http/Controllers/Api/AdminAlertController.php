<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAlertController extends Controller
{
    /** Últimas alertas con el resumen de entrega. */
    public function index(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['validador', 'administrador', 'autoridad']), 403);

        return response()->json(DB::select(
            "SELECT a.id, a.title, a.severity, a.created_at, z.name AS zone_name,
                    count(d.id) AS total,
                    count(d.id) FILTER (WHERE d.status IN ('enviado','entregado','leido')) AS enviados,
                    count(d.id) FILTER (WHERE d.status IN ('entregado','leido')) AS entregados,
                    count(d.id) FILTER (WHERE d.status = 'fallido') AS fallidos
             FROM alerts a
             LEFT JOIN zones z ON z.id = a.zone_id
             LEFT JOIN alert_deliveries d ON d.alert_id = a.id
             GROUP BY a.id, z.name
             ORDER BY a.id DESC LIMIT 30"
        ));
    }
}
