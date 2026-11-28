<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE reports
  ADD COLUMN IF NOT EXISTS road varchar(150),
  ADD COLUMN IF NOT EXISTS neighborhood varchar(150),
  ADD COLUMN IF NOT EXISTS city varchar(100),
  ADD COLUMN IF NOT EXISTS postcode varchar(10),
  ADD COLUMN IF NOT EXISTS geocoded_at timestamptz;

ALTER TABLE zones
  ADD COLUMN IF NOT EXISTS osm_type varchar(10),
  ADD COLUMN IF NOT EXISTS osm_id bigint;

CREATE INDEX IF NOT EXISTS reports_neighborhood_idx ON reports (neighborhood);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS reports_neighborhood_idx;
ALTER TABLE zones DROP COLUMN IF EXISTS osm_type, DROP COLUMN IF EXISTS osm_id;
ALTER TABLE reports
  DROP COLUMN IF EXISTS road, DROP COLUMN IF EXISTS neighborhood, DROP COLUMN IF EXISTS city,
  DROP COLUMN IF EXISTS postcode, DROP COLUMN IF EXISTS geocoded_at;
SQL);
    }
};
