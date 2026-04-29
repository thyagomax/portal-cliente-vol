<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class LoginSecurityService
{
    public static function normalizeIdentifier(string $identifier): string
    {
        return strtolower(trim($identifier)) ?: 'anon';
    }

    public static function maskIdentifier(string $identifier): string
    {
        $id = self::normalizeIdentifier($identifier);
        $digits = preg_replace('/\D+/', '', $id);

        if (is_string($digits) && ($digits !== '')) {
            $len = strlen($digits);
            if ($len <= 3) {
                return str_repeat('*', $len);
            }

            return str_repeat('*', max(0, $len - 3)) . substr($digits, -3);
        }

        if (strlen($id) <= 4) {
            return substr($id, 0, 1) . str_repeat('*', max(0, strlen($id) - 1));
        }

        return substr($id, 0, 2) . str_repeat('*', max(0, strlen($id) - 4)) . substr($id, -2);
    }

    public static function registerFailure(string $scope, string $ip, string $identifier): int
    {
        $key = self::failureKey($scope, $ip, self::normalizeIdentifier($identifier));
        $count = (int) Cache::increment($key);
        if ($count === 1) {
            Cache::put($key, 1, now()->addMinutes(5));
        }
        return $count;
    }

    public static function clearFailures(string $scope, string $ip, string $identifier): void
    {
        $key = self::failureKey($scope, $ip, self::normalizeIdentifier($identifier));
        Cache::forget($key);
    }

    public static function delayMsForFailures(int $failures): int
    {
        return max(0, min(3000, $failures * 300));
    }

    public static function applyDelayForFailure(string $scope, string $ip, string $identifier): int
    {
        $count = self::registerFailure($scope, $ip, $identifier);
        $delayMs = self::delayMsForFailures($count);
        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
        return $delayMs;
    }

    public static function onBlockedLogin(Request $request, string $identifier, int $retryAfter): void
    {
        $masked = self::maskIdentifier($identifier);
        Log::channel('security')->warning('Login bloqueado por rate limit', [
            'ip' => $request->ip(),
            'identificador' => $masked,
            'path' => $request->path(),
            'retry_after_seconds' => $retryAfter,
            'user_agent' => (string) $request->userAgent(),
        ]);

        self::processSpikeAlert($request, $masked);
    }

    private static function processSpikeAlert(Request $request, string $maskedIdentifier): void
    {
        $threshold = max(1, (int) env('PORTAL_SECURITY_LOGIN_SPIKE_THRESHOLD', 50));
        $windowSeconds = max(60, (int) env('PORTAL_SECURITY_LOGIN_SPIKE_WINDOW_SECONDS', 300));

        $counterKey = 'security:login_blocked_count';
        $count = (int) Cache::increment($counterKey);
        if ($count === 1) {
            Cache::put($counterKey, 1, now()->addSeconds($windowSeconds));
        }

        if ($count < $threshold) {
            return;
        }

        $cooldownKey = 'security:login_blocked_alert_cooldown';
        if (Cache::has($cooldownKey)) {
            return;
        }
        Cache::put($cooldownKey, 1, now()->addSeconds($windowSeconds));

        $phone = self::securityAlertPhone();
        if ($phone === '') {
            Log::channel('security')->warning('Pico de bloqueios detectado, sem telefone configurado', [
                'count' => $count,
                'window_seconds' => $windowSeconds,
            ]);
            return;
        }

        $message = implode("\n", [
            'ALERTA DE SEGURANCA - PORTAL CLIENTE',
            "Pico de bloqueios de login detectado: {$count} tentativas em {$windowSeconds}s.",
            'IP mais recente: ' . (string) $request->ip(),
            'Identificador (mascarado): ' . $maskedIdentifier,
            'Data/Hora: ' . now()->format('d/m/Y H:i:s'),
        ]);

        $send = WasenderService::sendMessage($phone, $message);
        Log::channel('security')->warning('Alerta WhatsApp de pico de login', [
            'count' => $count,
            'window_seconds' => $windowSeconds,
            'phone_masked' => self::maskIdentifier($phone),
            'send_ok' => (bool) ($send['ok'] ?? false),
            'send_error' => (string) ($send['error'] ?? ''),
        ]);
    }

    private static function securityAlertPhone(): string
    {
        try {
            if (!Schema::hasTable('app_settings')) {
                return '';
            }
            return trim((string) (DB::table('app_settings')->where('key', 'security_whatsapp_phone')->value('value') ?? ''));
        } catch (\Throwable) {
            return '';
        }
    }

    private static function failureKey(string $scope, string $ip, string $identifier): string
    {
        return 'security:login_failure:' . $scope . ':' . sha1($ip . '|' . $identifier);
    }
}
