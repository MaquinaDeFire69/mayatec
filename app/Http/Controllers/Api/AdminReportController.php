<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminReportController extends Controller
{
    /** Lista de reportes de todos los estados para validadores, administradores y autoridades. */
    public function index(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['validador', 'administrador', 'autoridad']), 403);

        $request->validate([
            'status' => ['nullable', 'in:pendiente,aprobado,rechazado,resuelto'],
            'type' => ['nullable', 'in:bache,desfonde,alcantarilla_sin_tapa,inundacion'],
            'zone_id' => ['nullable', 'integer'],
        ]);

        $q = Report::query()
            ->select('reports.*', DB::raw('ST_Y(location::geometry) AS lat'), DB::raw('ST_X(location::geometry) AS lng'))
            ->with(['media', 'zone:id,name']);

        foreach (['status', 'type', 'zone_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->input($f));
            }
        }

        return $q->latest()->limit(200)->get()->map(function (Report $r) {
            $photo = $r->getFirstMedia('photos');

            return [
                'id' => $r->id,
                'type' => $r->type,
                'status' => $r->status,
                'severity' => $r->severity,
                'ai_severity' => $r->ai_severity,
                'zone' => $r->zone?->name,
                'road' => $r->road,
                'neighborhood' => $r->neighborhood,
                'lat' => (float) $r->lat,
                'lng' => (float) $r->lng,
                'comment' => $r->comment,
                'photo_url' => $photo?->getUrl(),
                'thumb_url' => $photo && $photo->hasGeneratedConversion('thumb') ? $photo->getUrl('thumb') : $photo?->getUrl(),
                'created_at' => $r->created_at,
            ];
        });
    }
}
