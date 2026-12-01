<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ClassifyReportSeverity;
use App\Jobs\DispatchReportAlerts;
use App\Jobs\GeocodeReport;
use App\Models\Report;
use App\Services\ZoneResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /** Mapa público: reportes aprobados y no resueltos. Filtros: type, severity, zone_id, bbox. */
    public function index(Request $request)
    {
        $request->validate([
            'type' => ['nullable', 'in:bache,desfonde,alcantarilla_sin_tapa,inundacion'],
            'severity' => ['nullable', 'in:verde,ambar,roja'],
            'zone_id' => ['nullable', 'integer'],
            'bbox' => ['nullable', 'regex:/^-?\d+(\.\d+)?(,-?\d+(\.\d+)?){3}$/'], // minLng,minLat,maxLng,maxLat
        ]);

        $q = $this->baseQuery()
            ->where('status', 'aprobado')
            ->whereNull('resolved_at')
            ->with('media');

        foreach (['type', 'severity', 'zone_id'] as $field) {
            if ($request->filled($field)) {
                $q->where($field, $request->input($field));
            }
        }

        if ($request->filled('bbox')) {
            [$minLng, $minLat, $maxLng, $maxLat] = array_map('floatval', explode(',', $request->input('bbox')));
            $q->whereRaw(
                'ST_Intersects(location::geometry, ST_MakeEnvelope(?, ?, ?, ?, 4326))',
                [$minLng, $minLat, $maxLng, $maxLat]
            );
        }

        return $q->latest()->limit(500)->get()->map(fn (Report $r) => $this->present($r));
    }

    /** Crear reporte con foto y GPS (multipart/form-data). */
    public function store(Request $request, ZoneResolver $zones)
    {
        $data = $request->validate([
            'type' => ['required', 'in:bache,desfonde,alcantarilla_sin_tapa,inundacion'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'photo' => ['required', 'image', 'max:5120'],
            'comment' => ['nullable', 'string', 'max:500'],
            'address_text' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'in:app,web,campo'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);

        $lat = (float) $data['lat'];
        $lng = (float) $data['lng'];

        // Si la app reintenta un envío hecho sin internet, no se duplica.
        if (! empty($data['client_uuid'])) {
            $existing = Report::where('client_uuid', $data['client_uuid'])->first();
            if ($existing) {
                return response()->json($this->present($this->baseQuery()->with('media')->find($existing->id)), 200);
            }
        }

        $id = DB::table('reports')->insertGetId([
            'client_uuid' => $data['client_uuid'] ?? null,
            'user_id' => $request->user()->id,
            'zone_id' => $zones->resolve($lat, $lng),
            'type' => $data['type'],
            'source' => $data['source'] ?? 'app',
            'status' => 'pendiente',
            'location' => DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography', $lng, $lat)),
            'address_text' => $data['address_text'] ?? null,
            'comment' => $data['comment'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Report::find($id)->addMediaFromRequest('photo')->toMediaCollection('photos');

        ClassifyReportSeverity::dispatch($id);
        GeocodeReport::dispatch($id);

        $report = $this->baseQuery()->with('media')->find($id);

        return response()->json($this->present($report), 201);
    }

    /** Validar un reporte: aprobar (con severidad) o rechazar. Solo validador o administrador. */
    public function review(Request $request, Report $report)
    {
        abort_unless($request->user()->hasAnyRole(['validador', 'administrador']), 403);

        $data = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'severity' => ['nullable', 'in:verde,ambar,roja'],
            'rejection_reason' => ['required_if:action,reject', 'nullable', 'string', 'max:255'],
        ]);

        if ($data['action'] === 'approve') {
            $report->forceFill([
                'status' => 'aprobado',
                'severity' => $data['severity'] ?? $report->ai_severity ?? 'ambar',
                'rejection_reason' => null,
            ]);
        } else {
            $report->forceFill([
                'status' => 'rechazado',
                'rejection_reason' => $data['rejection_reason'],
            ]);
        }

        $report->forceFill([
            'validated_by' => $request->user()->id,
            'validated_at' => now(),
        ])->save();

        if ($data['action'] === 'approve') {
            DispatchReportAlerts::dispatch($report->id);
        }

        return response()->json([
            'id' => $report->id,
            'status' => $report->status,
            'severity' => $report->severity,
        ]);
    }

    private function baseQuery()
    {
        return Report::query()->select(
            'reports.*',
            DB::raw('ST_Y(location::geometry) AS lat'),
            DB::raw('ST_X(location::geometry) AS lng')
        );
    }

    private function present(Report $r): array
    {
        $photo = $r->getFirstMedia('photos');

        return [
            'id' => $r->id,
            'type' => $r->type,
            'severity' => $r->severity,
            'status' => $r->status,
            'lat' => (float) $r->lat,
            'lng' => (float) $r->lng,
            'address' => $r->address_text,
            'comment' => $r->comment,
            'zone_id' => $r->zone_id,
            'road' => $r->road,
            'neighborhood' => $r->neighborhood,
            'photo_url' => $photo?->getUrl(),
            'thumb_url' => $photo && $photo->hasGeneratedConversion('thumb') ? $photo->getUrl('thumb') : null,
            'created_at' => $r->created_at,
        ];
    }
}
