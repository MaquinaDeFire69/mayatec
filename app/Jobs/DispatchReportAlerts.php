<?php

namespace App\Jobs;

use App\Models\Report;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class DispatchReportAlerts implements ShouldQueue
{
    use Queueable;

    private const TYPES = [
        'bache' => 'Bache',
        'desfonde' => 'Desfonde',
        'alcantarilla_sin_tapa' => 'Alcantarilla sin tapa',
        'inundacion' => 'Inundación',
    ];

    public function __construct(public int $reportId) {}

    public function handle(): void
    {
        $report = Report::find($this->reportId);

        // Solo reportes aprobados con severidad ámbar o roja.
        if (! $report || $report->status !== 'aprobado' || ! in_array($report->severity, ['ambar', 'roja'], true)) {
            return;
        }

        // Qué preferencia de la suscripción corresponde a este tipo de reporte.
        $flag = match ($report->type) {
            'inundacion' => 'notify_flooding',
            'desfonde', 'alcantarilla_sin_tapa' => 'notify_sinkholes',
            default => null,
        };
        if (! $flag) {
            return;
        }

        // Un reporte genera una sola alerta (aunque se apruebe dos veces).
        if (DB::table('alerts')->where('report_id', $report->id)->where('type', 'reporte')->exists()) {
            return;
        }

        $cooldown = max(0, (int) config('whatsapp.cooldown_minutes', 15));

        // Suscripciones activas por WhatsApp: misma colonia o dentro del radio del punto.
        // Un solo mensaje por número, y sin repetir si ya recibió otro hace poco.
        $subs = DB::select(
            "SELECT DISTINCT ON (s.phone) s.id
             FROM alert_subscriptions s
             JOIN reports r ON r.id = ?
             WHERE s.active AND s.channel = 'whatsapp' AND s.phone IS NOT NULL AND s.$flag
               AND (
                    (s.mode = 'punto' AND ST_DWithin(s.location, r.location, s.radius_m))
                 OR (s.mode = 'colonia' AND s.zone_id = r.zone_id)
               )
               AND NOT EXISTS (
                    SELECT 1 FROM alert_deliveries d
                    WHERE d.subscription_id = s.id AND d.status <> 'fallido'
                      AND d.created_at > now() - make_interval(mins => ?::integer)
               )
             ORDER BY s.phone, s.id",
            [$report->id, $cooldown]
        );

        if (! $subs) {
            return;
        }

        $tipo = self::TYPES[$report->type] ?? $report->type;
        $sev = $report->severity === 'roja' ? 'Roja' : 'Ámbar';
        $where = implode(', ', array_filter([$report->road, $report->neighborhood]))
            ?: ($report->address_text ?: 'tu zona');
        $url = rtrim((string) (config('whatsapp.map_url') ?: config('app.url')), '/');

        // Las variables de la plantilla no pueden llevar saltos de línea ni espacios repetidos.
        $clean = fn (string $s) => mb_substr(trim(preg_replace('/\s+/', ' ', $s)), 0, 120);
        $params = [$clean($tipo), $clean($sev), $clean($where), $url];

        $alertId = DB::table('alerts')->insertGetId([
            'report_id' => $report->id,
            'zone_id' => $report->zone_id,
            'type' => 'reporte',
            'severity' => $report->severity,
            'title' => "$tipo ($sev) en $where",
            'message' => "$tipo de severidad $sev cerca de $where",
            'params' => json_encode($params, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($subs as $s) {
            $deliveryId = DB::table('alert_deliveries')->insertGetId([
                'alert_id' => $alertId,
                'subscription_id' => $s->id,
                'channel' => 'whatsapp',
                'status' => 'pendiente',
                'created_at' => now(),
            ]);

            SendAlertDelivery::dispatch($deliveryId);
        }
    }
}
