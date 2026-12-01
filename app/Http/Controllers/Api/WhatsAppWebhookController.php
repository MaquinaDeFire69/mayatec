<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WhatsAppWebhookController extends Controller
{
    /** Verificación que hace Meta al registrar el webhook (GET). */
    public function verify(Request $request)
    {
        $token = (string) config('whatsapp.verify_token');

        if ($token !== ''
            && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    /** Estados de entrega y mensajes entrantes (POST). */
    public function handle(Request $request)
    {
        $secret = (string) config('whatsapp.app_secret');
        if ($secret !== '') {
            $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);
            if (! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
                return response('Firma inválida', 403);
            }
        }

        $rank = ['pendiente' => 0, 'enviado' => 1, 'entregado' => 2, 'leido' => 3];
        $map = ['sent' => 'enviado', 'delivered' => 'entregado', 'read' => 'leido', 'failed' => 'fallido'];

        foreach ($request->input('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];

                // Estados de los mensajes enviados
                foreach ($value['statuses'] ?? [] as $st) {
                    $new = $map[$st['status'] ?? ''] ?? null;
                    $row = $new ? DB::table('alert_deliveries')->where('provider_message_id', $st['id'] ?? '')->first() : null;
                    if (! $row) {
                        continue;
                    }

                    if ($new === 'fallido') {
                        DB::table('alert_deliveries')->where('id', $row->id)->update([
                            'status' => 'fallido',
                            'error' => mb_substr($st['errors'][0]['title'] ?? 'Falló la entrega', 0, 500),
                        ]);
                    } elseif (($rank[$new] ?? 0) > ($rank[$row->status] ?? 0)) {
                        DB::table('alert_deliveries')->where('id', $row->id)->update(['status' => $new]);
                    }
                }

                // Mensajes entrantes: BAJA, STOP o CANCELAR desactivan las alertas de ese número
                foreach ($value['messages'] ?? [] as $msg) {
                    $text = mb_strtoupper(trim($msg['text']['body'] ?? ''));
                    if (in_array($text, ['BAJA', 'STOP', 'CANCELAR'], true)) {
                        $last10 = substr(preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')), -10);
                        if (strlen($last10) === 10) {
                            DB::update(
                                "UPDATE alert_subscriptions SET active = false, updated_at = now()
                                 WHERE RIGHT(regexp_replace(phone, '\D', '', 'g'), 10) = ?",
                                [$last10]
                            );
                        }
                    }
                }
            }
        }

        return response('ok', 200);
    }
}
