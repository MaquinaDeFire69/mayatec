<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WhatsAppClient
{
    /** Envía la plantilla de alerta y devuelve el id del mensaje en WhatsApp. */
    public function sendTemplate(string $phone, array $params): string
    {
        $to = $this->normalize($phone);

        if (! config('whatsapp.enabled')) {
            Log::info('[WhatsApp simulado]', ['to' => $to, 'params' => $params]);

            return 'simulado-' . Str::uuid();
        }

        $template = [
            'name' => config('whatsapp.template'),
            'language' => ['code' => config('whatsapp.language')],
        ];

        // hello_world (plantilla de prueba de Meta) no lleva variables.
        if (config('whatsapp.template') !== 'hello_world') {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => $p], array_values($params)),
            ]];
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            config('whatsapp.api_version'),
            config('whatsapp.phone_number_id')
        );

        try {
            $res = Http::withToken((string) config('whatsapp.token'))
                ->acceptJson()
                ->timeout(15)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'template',
                    'template' => $template,
                ]);
        } catch (\Throwable $e) {
            throw new WhatsAppException('Sin conexión con WhatsApp: ' . $e->getMessage(), 0, true);
        }

        if ($res->successful()) {
            return (string) $res->json('messages.0.id');
        }

        $status = $res->status();
        $code = $res->json('error.code');
        $msg = $res->json('error.message') ?: ('HTTP ' . $status);

        throw new WhatsAppException(
            "WhatsApp rechazó el mensaje (código {$code}): {$msg}",
            $status,
            $status === 429 || $status >= 500
        );
    }

    /** Deja el número solo con dígitos y le pone el prefijo de país si trae 10 dígitos. */
    public function normalize(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone);
        $d = preg_replace('/^00/', '', $d);
        $prefix = (string) config('whatsapp.country_prefix', '52');

        if (strlen($d) === 10) {
            return $prefix . $d;
        }
        if ($prefix === '521' && strlen($d) === 12 && str_starts_with($d, '52')) {
            return '521' . substr($d, 2);
        }
        if ($prefix === '52' && strlen($d) === 13 && str_starts_with($d, '521')) {
            return '52' . substr($d, 3);
        }

        return $d;
    }
}
