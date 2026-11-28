<?php

namespace App\Jobs;

use App\Models\Report;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ClassifyReportSeverity implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reportId) {}

    public function handle(): void
    {
        $report = Report::find($this->reportId);

        if (! $report) {
            return;
        }

        // SIMULADO para la demo. Aquí se conectará el modelo de visión artificial
        // (API de visión o modelo propio) que reciba la foto y devuelva severidad y confianza.
        $severity = match ($report->type) {
            'desfonde' => 'roja',
            'bache', 'inundacion', 'alcantarilla_sin_tapa' => 'ambar',
            default => 'verde',
        };

        $report->forceFill([
            'ai_severity' => $severity,
            'ai_confidence' => 0.800,
            'ai_model' => 'simulado',
            'ai_classified_at' => now(),
        ])->save();
    }
}
