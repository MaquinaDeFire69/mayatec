<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE alerts ADD COLUMN IF NOT EXISTS params jsonb;

ALTER TABLE alert_deliveries DROP CONSTRAINT IF EXISTS alert_deliveries_status_check;
ALTER TABLE alert_deliveries ADD CONSTRAINT alert_deliveries_status_check
  CHECK (status IN ('pendiente', 'enviado', 'entregado', 'leido', 'fallido'));

CREATE INDEX IF NOT EXISTS alert_deliveries_provider_idx ON alert_deliveries (provider_message_id);
CREATE UNIQUE INDEX IF NOT EXISTS alerts_report_uidx ON alerts (report_id)
  WHERE type = 'reporte' AND report_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS alerts_report_uidx;
DROP INDEX IF EXISTS alert_deliveries_provider_idx;
ALTER TABLE alert_deliveries DROP CONSTRAINT IF EXISTS alert_deliveries_status_check;
ALTER TABLE alert_deliveries ADD CONSTRAINT alert_deliveries_status_check
  CHECK (status IN ('pendiente', 'enviado', 'fallido'));
ALTER TABLE alerts DROP COLUMN IF EXISTS params;
SQL);
    }
};
