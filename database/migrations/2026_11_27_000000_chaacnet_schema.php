<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Copia este archivo a database/migrations/ y ejecuta: php artisan migrate
// Requiere PostgreSQL con PostGIS y el usuario con permiso para CREATE EXTENSION.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Chaac-Net & Vial-Safe: esquema PostgreSQL + PostGIS
-- Requiere que ya exista la tabla "users" de Laravel.

CREATE EXTENSION IF NOT EXISTS postgis;

-- ---------------------------------------------------------------
-- Usuarios: columnas extra sobre la tabla de Laravel
-- (los roles van en las tablas de spatie/laravel-permission)
-- ---------------------------------------------------------------
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS phone varchar(20),
  ADD COLUMN IF NOT EXISTS whatsapp_opt_in boolean NOT NULL DEFAULT false,
  ADD COLUMN IF NOT EXISTS is_active boolean NOT NULL DEFAULT true;

-- ---------------------------------------------------------------
-- Zonas (colonias y zonas críticas)
-- ---------------------------------------------------------------
CREATE TABLE zones (
  id          bigserial PRIMARY KEY,
  name        varchar(120) NOT NULL,
  kind        varchar(20)  NOT NULL DEFAULT 'colonia'
              CHECK (kind IN ('colonia', 'zona_critica')),
  centroid    geography(Point, 4326) NOT NULL,
  boundary    geography(MultiPolygon, 4326),
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (name, kind)
);
CREATE INDEX zones_centroid_gix ON zones USING GIST (centroid);
CREATE INDEX zones_boundary_gix ON zones USING GIST (boundary);

-- ---------------------------------------------------------------
-- Reportes (baches, desfondes, alcantarillas, inundación)
-- Las fotos se guardan con spatie/laravel-medialibrary (tabla media)
-- ---------------------------------------------------------------
CREATE TABLE reports (
  id                bigserial PRIMARY KEY,
  client_uuid       uuid UNIQUE,  -- para sincronizar registros hechos sin internet
  user_id           bigint REFERENCES users(id) ON DELETE SET NULL,
  zone_id           bigint REFERENCES zones(id) ON DELETE SET NULL,
  type              varchar(30) NOT NULL
                    CHECK (type IN ('bache', 'desfonde', 'alcantarilla_sin_tapa', 'inundacion')),
  source            varchar(15) NOT NULL DEFAULT 'app'
                    CHECK (source IN ('app', 'web', 'whatsapp', 'campo')),
  status            varchar(15) NOT NULL DEFAULT 'pendiente'
                    CHECK (status IN ('pendiente', 'aprobado', 'rechazado', 'resuelto')),
  severity          varchar(10) CHECK (severity IN ('verde', 'ambar', 'roja')),
  location          geography(Point, 4326) NOT NULL,
  address_text      varchar(255),
  comment           text,
  ai_severity       varchar(10) CHECK (ai_severity IN ('verde', 'ambar', 'roja')),
  ai_confidence     numeric(4,3),
  ai_model          varchar(60),
  ai_classified_at  timestamptz,
  validated_by      bigint REFERENCES users(id) ON DELETE SET NULL,
  validated_at      timestamptz,
  rejection_reason  varchar(255),
  resolved_at       timestamptz,
  duplicate_of      bigint REFERENCES reports(id) ON DELETE SET NULL,
  created_at        timestamptz NOT NULL DEFAULT now(),
  updated_at        timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX reports_location_gix ON reports USING GIST (location);
CREATE INDEX reports_status_idx   ON reports (status);
CREATE INDEX reports_severity_idx ON reports (severity);
CREATE INDEX reports_zone_idx     ON reports (zone_id);
CREATE INDEX reports_created_idx  ON reports (created_at DESC);

-- "Yo también lo vi": confirmaciones de otros usuarios
CREATE TABLE report_confirmations (
  id          bigserial PRIMARY KEY,
  report_id   bigint NOT NULL REFERENCES reports(id) ON DELETE CASCADE,
  user_id     bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  created_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (report_id, user_id)
);

-- ---------------------------------------------------------------
-- Suscripciones a alertas: por colonia o por punto con radio
-- ---------------------------------------------------------------
CREATE TABLE alert_subscriptions (
  id               bigserial PRIMARY KEY,
  user_id          bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  mode             varchar(10) NOT NULL CHECK (mode IN ('colonia', 'punto')),
  zone_id          bigint REFERENCES zones(id) ON DELETE CASCADE,
  location         geography(Point, 4326),
  radius_m         integer CHECK (radius_m IN (300, 500, 1000)),
  notify_flooding  boolean NOT NULL DEFAULT true,
  notify_sinkholes boolean NOT NULL DEFAULT false,
  channel          varchar(10) NOT NULL DEFAULT 'whatsapp'
                   CHECK (channel IN ('whatsapp', 'push')),
  phone            varchar(20),
  active           boolean NOT NULL DEFAULT true,
  created_at       timestamptz NOT NULL DEFAULT now(),
  updated_at       timestamptz NOT NULL DEFAULT now(),
  CHECK (
    (mode = 'colonia' AND zone_id IS NOT NULL)
    OR (mode = 'punto' AND location IS NOT NULL AND radius_m IS NOT NULL)
  )
);
CREATE INDEX alert_subs_location_gix ON alert_subscriptions USING GIST (location);
CREATE INDEX alert_subs_zone_idx     ON alert_subscriptions (zone_id);
CREATE INDEX alert_subs_user_idx     ON alert_subscriptions (user_id);

-- ---------------------------------------------------------------
-- Alertas enviadas y su entrega por suscriptor
-- ---------------------------------------------------------------
CREATE TABLE alerts (
  id          bigserial PRIMARY KEY,
  report_id   bigint REFERENCES reports(id) ON DELETE SET NULL,
  zone_id     bigint REFERENCES zones(id) ON DELETE SET NULL,
  type        varchar(30) NOT NULL DEFAULT 'reporte'
              CHECK (type IN ('reporte', 'lluvia', 'manual')),
  severity    varchar(10) CHECK (severity IN ('verde', 'ambar', 'roja')),
  title       varchar(150) NOT NULL,
  message     text NOT NULL,
  created_by  bigint REFERENCES users(id) ON DELETE SET NULL,
  sent_at     timestamptz,
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE alert_deliveries (
  id                  bigserial PRIMARY KEY,
  alert_id            bigint NOT NULL REFERENCES alerts(id) ON DELETE CASCADE,
  subscription_id     bigint NOT NULL REFERENCES alert_subscriptions(id) ON DELETE CASCADE,
  channel             varchar(10) NOT NULL CHECK (channel IN ('whatsapp', 'push')),
  status              varchar(10) NOT NULL DEFAULT 'pendiente'
                      CHECK (status IN ('pendiente', 'enviado', 'fallido')),
  provider_message_id varchar(120),
  error               text,
  sent_at             timestamptz,
  created_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (alert_id, subscription_id)
);
CREATE INDEX alert_deliveries_status_idx ON alert_deliveries (status);

-- ---------------------------------------------------------------
-- Clientes B2B: organizaciones, planes y suscripciones de pago
-- ---------------------------------------------------------------
CREATE TABLE organizations (
  id            bigserial PRIMARY KEY,
  name          varchar(150) NOT NULL,
  kind          varchar(20) NOT NULL
                CHECK (kind IN ('reparto', 'flotilla', 'sindicato', 'aseguradora', 'escuela', 'comercio', 'autoridad')),
  contact_name  varchar(120),
  email         varchar(150),
  phone         varchar(20),
  active        boolean NOT NULL DEFAULT true,
  created_at    timestamptz NOT NULL DEFAULT now(),
  updated_at    timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE organization_user (
  organization_id bigint NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  user_id         bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  role            varchar(20) NOT NULL DEFAULT 'miembro'
                  CHECK (role IN ('administrador', 'miembro')),
  PRIMARY KEY (organization_id, user_id)
);

CREATE TABLE plans (
  id             bigserial PRIMARY KEY,
  name           varchar(60) NOT NULL UNIQUE,
  price_monthly  numeric(10,2) NOT NULL,
  features       jsonb NOT NULL DEFAULT '{}'::jsonb,
  active         boolean NOT NULL DEFAULT true,
  created_at     timestamptz NOT NULL DEFAULT now(),
  updated_at     timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE organization_subscriptions (
  id               bigserial PRIMARY KEY,
  organization_id  bigint NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  plan_id          bigint NOT NULL REFERENCES plans(id),
  status           varchar(12) NOT NULL DEFAULT 'activa'
                   CHECK (status IN ('activa', 'pausada', 'cancelada')),
  starts_at        date NOT NULL,
  ends_at          date,
  created_at       timestamptz NOT NULL DEFAULT now(),
  updated_at       timestamptz NOT NULL DEFAULT now()
);

-- ---------------------------------------------------------------
-- Consultas de ruta (para medir rutas desviadas)
-- ---------------------------------------------------------------
CREATE TABLE route_requests (
  id               bigserial PRIMARY KEY,
  user_id          bigint REFERENCES users(id) ON DELETE SET NULL,
  organization_id  bigint REFERENCES organizations(id) ON DELETE SET NULL,
  origin           geography(Point, 4326) NOT NULL,
  destination      geography(Point, 4326) NOT NULL,
  avoided_reports  integer NOT NULL DEFAULT 0,
  created_at       timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX route_requests_org_idx ON route_requests (organization_id, created_at DESC);

-- ---------------------------------------------------------------
-- Vista: estado de cada zona (semáforo del mapa y de los paneles)
-- ---------------------------------------------------------------
CREATE VIEW zone_status AS
SELECT
  z.id   AS zone_id,
  z.name AS zone_name,
  count(r.id) FILTER (WHERE r.severity = 'roja')  AS reportes_rojos,
  count(r.id) FILTER (WHERE r.severity = 'ambar') AS reportes_ambar,
  count(r.id) FILTER (WHERE r.severity = 'verde') AS reportes_verdes,
  count(r.id)                                      AS reportes_total,
  CASE
    WHEN count(r.id) FILTER (WHERE r.severity = 'roja')  > 0 THEN 'roja'
    WHEN count(r.id) FILTER (WHERE r.severity = 'ambar') > 0 THEN 'ambar'
    ELSE 'verde'
  END AS estado
FROM zones z
LEFT JOIN reports r
  ON r.zone_id = z.id
 AND r.status = 'aprobado'
 AND r.resolved_at IS NULL
GROUP BY z.id, z.name;

-- ---------------------------------------------------------------
-- Datos iniciales: planes de ejemplo (ajusta nombres y precios)
-- ---------------------------------------------------------------
INSERT INTO plans (name, price_monthly, features) VALUES
  ('Básico',      450.00,  '{"usuarios": 3,  "reportes_historicos": false}'),
  ('Flotilla',    800.00,  '{"usuarios": 10, "reportes_historicos": true}'),
  ('Empresarial', 1200.00, '{"usuarios": 30, "reportes_historicos": true}');

SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP VIEW IF EXISTS zone_status;
DROP TABLE IF EXISTS route_requests;
DROP TABLE IF EXISTS organization_subscriptions;
DROP TABLE IF EXISTS plans;
DROP TABLE IF EXISTS organization_user;
DROP TABLE IF EXISTS organizations;
DROP TABLE IF EXISTS alert_deliveries;
DROP TABLE IF EXISTS alerts;
DROP TABLE IF EXISTS alert_subscriptions;
DROP TABLE IF EXISTS report_confirmations;
DROP TABLE IF EXISTS reports;
DROP TABLE IF EXISTS zones;
ALTER TABLE users DROP COLUMN IF EXISTS phone, DROP COLUMN IF EXISTS whatsapp_opt_in, DROP COLUMN IF EXISTS is_active;
SQL);
    }
};