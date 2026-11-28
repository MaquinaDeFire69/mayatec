<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // Usuarios de demostración (contraseña: "password"). No usar en producción.
        $users = [
            ['Administrador Demo', 'admin@chaacnet.test', 'administrador'],
            ['Validador Demo',     'validador@chaacnet.test', 'validador'],
            ['Ciudadano Demo',     'ciudadano@chaacnet.test', 'ciudadano'],
        ];

        $ids = [];
        foreach ($users as [$name, $email, $role]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => Hash::make('password')]
            );
            $user->syncRoles([$role]);
            $ids[$role] = $user->id;
        }

        // Reportes de ejemplo alrededor de cada zona
        mt_srand(42);
        $zoneRows = DB::select('SELECT id, name, ST_Y(centroid::geometry) AS lat, ST_X(centroid::geometry) AS lng FROM zones');
        $zones = [];
        foreach ($zoneRows as $z) {
            $zones[$z->name] = $z;
        }

        // [zona, tipo, severidad, estado]
        $defs = [
            ['Proterritorio', 'inundacion', 'roja', 'aprobado'],
            ['Proterritorio', 'inundacion', 'roja', 'aprobado'],
            ['Proterritorio', 'desfonde', 'ambar', 'aprobado'],
            ['Proterritorio', 'bache', 'ambar', 'aprobado'],
            ['Solidaridad', 'inundacion', 'ambar', 'aprobado'],
            ['Solidaridad', 'bache', 'ambar', 'aprobado'],
            ['Solidaridad', 'alcantarilla_sin_tapa', 'ambar', 'aprobado'],
            ['Barrio Bravo', 'desfonde', 'roja', 'aprobado'],
            ['Barrio Bravo', 'desfonde', 'roja', 'aprobado'],
            ['Barrio Bravo', 'bache', 'verde', 'aprobado'],
            ['Centro', 'bache', 'verde', 'aprobado'],
            ['Centro', 'bache', 'verde', 'aprobado'],
            ['Centro', 'bache', null, 'pendiente'],
            ['Solidaridad', 'desfonde', null, 'pendiente'],
            ['Proterritorio', 'inundacion', null, 'pendiente'],
        ];

        foreach ($defs as [$zoneName, $type, $severity, $status]) {
            $z = $zones[$zoneName] ?? null;
            if (! $z) {
                continue;
            }

            $lat = (float) $z->lat + (mt_rand(-30, 30) / 10000);
            $lng = (float) $z->lng + (mt_rand(-30, 30) / 10000);

            DB::table('reports')->insert([
                'user_id' => $ids['ciudadano'],
                'zone_id' => $z->id,
                'type' => $type,
                'source' => 'app',
                'status' => $status,
                'severity' => $severity,
                'location' => DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography', $lng, $lat)),
                'comment' => 'Reporte de ejemplo',
                'validated_by' => $status === 'aprobado' ? $ids['validador'] : null,
                'validated_at' => $status === 'aprobado' ? now() : null,
                'created_at' => now()->subMinutes(mt_rand(5, 600)),
                'updated_at' => now(),
            ]);
        }

        // Cliente B2B de ejemplo con el plan Básico
        $orgId = DB::table('organizations')->insertGetId([
            'name' => 'Reparto Demo',
            'kind' => 'reparto',
            'contact_name' => 'Contacto Demo',
            'email' => 'cliente@chaacnet.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $planId = DB::table('plans')->where('name', 'Básico')->value('id');
        if ($planId) {
            DB::table('organization_subscriptions')->insert([
                'organization_id' => $orgId,
                'plan_id' => $planId,
                'status' => 'activa',
                'starts_at' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
