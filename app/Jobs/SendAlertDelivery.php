<?php

namespace App\Jobs;

use App\Services\WhatsAppClient;
use App\Services\WhatsAppException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendAlertDelivery implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(WhatsAppClient $wa): void
    {
        $d = DB::table('alert_deliveries')->where('id', $this->deliveryId)->first();
        if (! $d || $d->status !== 'pendiente') {
            return;
        }

        $alert = DB::table('alerts')->where('id', $d->alert_id)->first();
        $sub = DB::table('alert_subscriptions')->where('id', $d->subscription_id)->first();

        if (! $alert || ! $sub || ! $sub->active) {
            $this->mark('fallido', 'Suscripción inactiva o alerta inexistente');

            return;
        }

        $params = json_decode($alert->params ?? '[]', true) ?: [];

        try {
            $messageId = $wa->sendTemplate($sub->phone, $params);

            DB::table('alert_deliveries')->where('id', $this->deliveryId)->update([
                'status' => 'enviado',
                'provider_message_id' => $messageId,
                'sent_at' => now(),
                'error' => null,
            ]);
            DB::table('alerts')->where('id', $alert->id)->whereNull('sent_at')->update(['sent_at' => now()]);
        } catch (WhatsAppException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                throw $e; // se reintenta con espera
            }
            $this->mark('fallido', $e->getMessage());
        }
    }

    public function failed(Throwable $e): void
    {
        $this->mark('fallido', $e->getMessage());
    }

    private function mark(string $status, ?string $error): void
    {
        DB::table('alert_deliveries')
            ->where('id', $this->deliveryId)
            ->where('status', 'pendiente')
            ->update(['status' => $status, 'error' => $error ? mb_substr($error, 0, 500) : null]);
    }
}
