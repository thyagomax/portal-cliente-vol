<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WasenderService
{
    public static function formatPhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (!is_string($digits) || $digits === '') {
            return null;
        }

        if (strlen($digits) === 11) {
            return '55' . $digits;
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '55')) {
            return $digits;
        }

        if (strlen($digits) === 13 && str_starts_with($digits, '55')) {
            return $digits;
        }

        return null;
    }

    public static function apiKey(): string
    {
        $fromEnv = (string) env('PORTAL_WASENDER_APIKEY', '');
        return trim($fromEnv);
    }

    public static function sendMessage(string $phone, string $message): array
    {
        $apiKey = self::apiKey();
        if ($apiKey === '') {
            return ['ok' => false, 'error' => 'API key da Wasender nao configurada.', 'recipient' => null];
        }

        $recipient = self::formatPhone($phone);
        if ($recipient === null) {
            return ['ok' => false, 'error' => 'Telefone invalido para envio WhatsApp.', 'recipient' => null];
        }

        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->withToken($apiKey)
                ->post('https://www.wasenderapi.com/api/send-message', [
                    'to' => $recipient,
                    'text' => $message,
                ]);

            return [
                'ok' => $response->successful(),
                'recipient' => $recipient,
                'http_status' => $response->status(),
                'response' => $response->body(),
                'json' => $response->json(),
                'error' => $response->successful() ? null : 'Falha no envio pela Wasender.',
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'recipient' => $recipient,
                'error' => 'Erro na comunicacao com Wasender: ' . $e->getMessage(),
            ];
        }
    }
}
