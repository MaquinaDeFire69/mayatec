<?php

namespace App\Jobs;

use App\Models\Report;
use App\Services\ReverseGeocoder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class GeocodeReport implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reportId) {}

    public function handle(ReverseGeocoder $geocoder): void
    {
        $row = DB::selectOne(
            'SELECT ST_Y(location::geometry) AS lat, ST_X(location::geometry) AS lng FROM reports WHERE id = ?',
            [$this->reportId]
        );
        $report = Report::find($this->reportId);

        if (! $row || ! $report) {
            return;
        }

        $g = $geocoder->lookup((float) $row->lat, (float) $row->lng);

        $report->forceFill([
            'road' => $g['road'],
            'neighborhood' => $g['neighborhood'],
            'city' => $g['city'],
            'postcode' => $g['postcode'],
            'address_text' => $report->address_text ?: ($g['label'] ?: null),
            'zone_id' => $g['zone']['id'] ?? $report->zone_id,
            'geocoded_at' => now(),
        ])->save();
    }
}
