<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlertSubscriptionController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(DB::select(
            'SELECT s.id, s.mode, s.zone_id, z.name AS zone_name, s.radius_m, s.notify_flooding,
                    s.notify_sinkholes, s.channel, s.phone, s.active,
                    ST_Y(s.location::geometry) AS lat, ST_X(s.location::geometry) AS lng
             FROM alert_subscriptions s
             LEFT JOIN zones z ON z.id = s.zone_id
             WHERE s.user_id = ? ORDER BY s.id DESC',
            [$request->user()->id]
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'mode' => ['required', 'in:colonia,punto'],
            'zone_id' => ['required_if:mode,colonia', 'nullable', 'exists:zones,id'],
            'lat' => ['required_if:mode,punto', 'nullable', 'numeric', 'between:-90,90'],
            'lng' => ['required_if:mode,punto', 'nullable', 'numeric', 'between:-180,180'],
            'radius_m' => ['required_if:mode,punto', 'nullable', 'in:300,500,1000'],
            'notify_flooding' => ['nullable', 'boolean'],
            'notify_sinkholes' => ['nullable', 'boolean'],
            'channel' => ['nullable', 'in:whatsapp,push'],
            'phone' => ['required', 'string', 'max:20'],
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => 'Debes aceptar recibir alertas por WhatsApp.',
        ]);

        $isPoint = $data['mode'] === 'punto';

        $id = DB::table('alert_subscriptions')->insertGetId([
            'user_id' => $request->user()->id,
            'mode' => $data['mode'],
            'zone_id' => $isPoint ? null : $data['zone_id'],
            'location' => $isPoint
                ? DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography', (float) $data['lng'], (float) $data['lat']))
                : null,
            'radius_m' => $isPoint ? (int) $data['radius_m'] : null,
            'notify_flooding' => $request->boolean('notify_flooding', true),
            'notify_sinkholes' => $request->boolean('notify_sinkholes', false),
            'channel' => $data['channel'] ?? 'whatsapp',
            'phone' => $data['phone'],
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Guarda el consentimiento y el número del usuario.
        DB::table('users')->where('id', $request->user()->id)->update([
            'phone' => $data['phone'],
            'whatsapp_opt_in' => true,
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function destroy(Request $request, int $id)
    {
        DB::table('alert_subscriptions')
            ->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->noContent();
    }
}
