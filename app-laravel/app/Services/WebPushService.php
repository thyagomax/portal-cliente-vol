<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushService
{
    private const DEFAULT_TTL = 43200;
    private const DEFAULT_URGENCY = 'high';

    public function isConfigured(): bool
    {
        $subject = trim((string) config('services.webpush.vapid_subject', ''));
        $publicKey = trim((string) config('services.webpush.vapid_public_key', ''));
        $privateKey = trim((string) config('services.webpush.vapid_private_key', ''));

        return $subject !== '' && $publicKey !== '' && $privateKey !== '';
    }

    public function sendToCpf(string $cpf, array $payload): array
    {
        $cpfLimpo = preg_replace('/\D+/', '', $cpf) ?? '';
        if ($cpfLimpo === '') {
            return [
                'success' => false,
                'error' => 'CPF invalido.',
                'sent' => 0,
                'failed' => 0,
                'expired' => 0,
                'total' => 0,
            ];
        }

        $subscriptions = DB::table('push_subscriptions')
            ->where('cliente_cpf', $cpfLimpo)
            ->where('is_active', true)
            ->get();

        return $this->sendToRows($subscriptions->all(), $payload);
    }

    public function sendToRows(array $rows, array $payload): array
    {
        $total = count($rows);
        if ($total === 0) {
            return [
                'success' => true,
                'sent' => 0,
                'failed' => 0,
                'expired' => 0,
                'total' => 0,
            ];
        }

        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'Web Push VAPID nao configurado.',
                'sent' => 0,
                'failed' => $total,
                'expired' => 0,
                'total' => $total,
            ];
        }

        $vapid = [
            'VAPID' => [
                'subject' => (string) config('services.webpush.vapid_subject'),
                'publicKey' => (string) config('services.webpush.vapid_public_key'),
                'privateKey' => (string) config('services.webpush.vapid_private_key'),
            ],
        ];

        try {
            set_error_handler(function (int $severity, string $message) {
                if ($severity === E_USER_NOTICE) {
                    Log::notice('WebPush notice suprimido', ['mensagem' => $message]);
                    return true;
                }

                return false;
            });

            $ttl = max(60, (int) ($payload['ttl'] ?? self::DEFAULT_TTL));
            $urgency = trim((string) ($payload['urgency'] ?? self::DEFAULT_URGENCY));
            if (!in_array($urgency, ['very-low', 'low', 'normal', 'high'], true)) {
                $urgency = self::DEFAULT_URGENCY;
            }

            $webPush = new WebPush($vapid, ['TTL' => $ttl, 'urgency' => $urgency]);
            restore_error_handler();
        } catch (Throwable $e) {
            restore_error_handler();

            return [
                'success' => false,
                'error' => 'Falha ao inicializar cliente Web Push: ' . $e->getMessage(),
                'sent' => 0,
                'failed' => $total,
                'expired' => 0,
                'total' => $total,
            ];
        }
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            return [
                'success' => false,
                'error' => 'Payload invalido para Web Push.',
                'sent' => 0,
                'failed' => $total,
                'expired' => 0,
                'total' => $total,
            ];
        }

        $sent = 0;
        $failed = 0;
        $expired = 0;
        $expiredEndpoints = [];
        $sentEndpoints = [];
        $failedEndpoints = [];

        foreach ($rows as $row) {
            try {
                $subscription = Subscription::create([
                    'endpoint' => (string) $row->endpoint,
                    'publicKey' => (string) $row->p256dh,
                    'authToken' => (string) $row->auth_token,
                    'contentEncoding' => (string) ($row->content_encoding ?: 'aes128gcm'),
                ]);
                $webPush->queueNotification($subscription, $body);
            } catch (Throwable $e) {
                $failed++;
                Log::warning('Falha ao preparar subscription Web Push', [
                    'endpoint' => (string) ($row->endpoint ?? ''),
                    'erro' => $e->getMessage(),
                ]);
            }
        }

        try {
            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    $sent++;
                    $sentEndpoints[] = (string) $report->getEndpoint();
                    continue;
                }

                if ($report->isSubscriptionExpired()) {
                    $expired++;
                    $expiredEndpoints[] = (string) $report->getEndpoint();
                } else {
                    $failed++;
                    $failedEndpoints[] = (string) $report->getEndpoint();
                    Log::warning('Falha na entrega de Web Push', [
                        'endpoint' => (string) $report->getEndpoint(),
                        'reason' => $report->getReason(),
                        'payload_source' => (string) ($payload['source'] ?? ''),
                    ]);
                }
            }
        } catch (Throwable $e) {
            $failed += max(1, $total - $sent - $expired);
            Log::warning('Falha ao executar flush de Web Push', ['erro' => $e->getMessage()]);
        }

        if (!empty($sentEndpoints)) {
            DB::table('push_subscriptions')
                ->whereIn('endpoint', $sentEndpoints)
                ->update([
                    'last_seen_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        if (!empty($expiredEndpoints)) {
            DB::table('push_subscriptions')
                ->whereIn('endpoint', $expiredEndpoints)
                ->update([
                    'is_active' => false,
                    'updated_at' => now(),
                ]);
        }

        Log::info('Resumo envio Web Push', [
            'payload_source' => (string) ($payload['source'] ?? ''),
            'tag' => (string) ($payload['tag'] ?? ''),
            'sent' => $sent,
            'failed' => $failed,
            'expired' => $expired,
            'total' => $total,
            'ttl' => $ttl ?? self::DEFAULT_TTL,
            'urgency' => $urgency ?? self::DEFAULT_URGENCY,
        ]);

        return [
            'success' => true,
            'sent' => $sent,
            'failed' => $failed,
            'expired' => $expired,
            'total' => $total,
        ];
    }
}
