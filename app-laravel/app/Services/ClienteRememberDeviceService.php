<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ClienteRememberDeviceService
{
    public const COOKIE_NAME = 'portal_cliente_remember';

    public function cookieMinutes(): int
    {
        return max(1, (int) config('session.remember_device_days', 365)) * 24 * 60;
    }

    public function issue(string $cpf, ?string $contratoId, Request $request): string
    {
        $selector = Str::random(24);
        $token = Str::random(64);

        DB::table('cliente_remember_devices')->insert([
            'cliente_cpf' => preg_replace('/\D+/', '', $cpf),
            'selector' => $selector,
            'token_hash' => Hash::make($token),
            'contrato_id' => $contratoId !== null ? trim($contratoId) : null,
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            'last_used_at' => now(),
            'expires_at' => now()->addDays((int) config('session.remember_device_days', 365)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $selector . ':' . $token;
    }

    public function clearExpired(): void
    {
        DB::table('cliente_remember_devices')
            ->where('expires_at', '<', now())
            ->delete();
    }

    public function consumeCookie(?string $rawToken): ?object
    {
        $this->clearExpired();

        $parts = explode(':', (string) $rawToken, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$selector, $token] = $parts;

        $record = DB::table('cliente_remember_devices')
            ->where('selector', $selector)
            ->where('expires_at', '>', now())
            ->first();

        if (!$record || !Hash::check($token, (string) $record->token_hash)) {
            return null;
        }

        DB::table('cliente_remember_devices')
            ->where('id', $record->id)
            ->update([
                'last_used_at' => now(),
                'updated_at' => now(),
            ]);

        return $record;
    }

    public function revokeByCookie(?string $rawToken): void
    {
        $parts = explode(':', (string) $rawToken, 2);
        if (count($parts) !== 2 || $parts[0] === '') {
            return;
        }

        DB::table('cliente_remember_devices')
            ->where('selector', $parts[0])
            ->delete();
    }

    public function restoreSessionFromCookie(Request $request): bool
    {
        if ((string) $request->session()->get('cliente_cpf', '') !== '') {
            return true;
        }

        $record = $this->consumeCookie($request->cookie(self::COOKIE_NAME));
        if (!$record) {
            return false;
        }

        $sgp = SgpApiService::fromConfig();
        $contratos = $sgp->buscarContratosCliente((string) $record->cliente_cpf);
        if (empty($contratos)) {
            $this->revokeByCookie($request->cookie(self::COOKIE_NAME));
            return false;
        }

        $contratoAtivo = $contratos[0];
        $contratoIdLembrado = trim((string) ($record->contrato_id ?? ''));

        foreach ($contratos as $contrato) {
            if (trim((string) ($contrato['contratoId'] ?? '')) === $contratoIdLembrado) {
                $contratoAtivo = $contrato;
                break;
            }
        }

        $request->session()->regenerate();
        $request->session()->put('cliente_cpf', (string) $record->cliente_cpf);
        $request->session()->put('cliente_nome', (string) ($contratoAtivo['razaoSocial'] ?? 'Cliente VOLFIBRA'));
        $request->session()->put('cliente_dados', $contratoAtivo);
        $request->session()->put('cliente_contratos', $contratos);
        $request->session()->put('cliente_contrato_ativo', $contratoAtivo['contratoId'] ?? null);

        return true;
    }
}
