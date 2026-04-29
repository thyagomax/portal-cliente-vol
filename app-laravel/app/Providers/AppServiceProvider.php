<?php

namespace App\Providers;

use App\Services\LoginSecurityService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('portal-login', function (Request $request) {
            $identificador = strtolower(trim((string) (
                $request->input('cpf')
                ?: $request->input('login')
                ?: $request->input('email')
                ?: 'anon'
            )));

            $onBlocked = function (Request $request, array $headers) use ($identificador) {
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);
                LoginSecurityService::onBlockedLogin($request, $identificador, $retryAfter);

                return back()
                    ->withInput($request->except('senha'))
                    ->with('error', "Muitas tentativas de login. Tente novamente em {$retryAfter} segundos.")
                    ->with('login_lockout_seconds', $retryAfter);
            };

            return [
                Limit::perMinute(10)
                    ->by($request->ip() . '|' . $identificador)
                    ->response($onBlocked),
                Limit::perMinute(30)
                    ->by($request->ip())
                    ->response($onBlocked),
            ];
        });

        RateLimiter::for('portal-write', function (Request $request) {
            $chave = strtolower(trim((string) (
                $request->session()->get('cliente_cpf')
                ?: $request->session()->get('atendente_login')
                ?: $request->input('chamado_id')
                ?: 'anon'
            )));

            return [
                Limit::perMinute(120)->by($request->ip() . '|' . $chave),
                Limit::perMinute(300)->by($request->ip()),
            ];
        });

        RateLimiter::for('portal-read', function (Request $request) {
            $chave = strtolower(trim((string) (
                $request->session()->get('cliente_cpf')
                ?: $request->session()->get('atendente_login')
                ?: $request->query('chamado_id')
                ?: $request->route('chamadoId')
                ?: 'anon'
            )));

            return [
                // Polling friendly, but enough to prevent abusive scraping.
                Limit::perMinute(360)->by($request->ip() . '|' . $chave),
                Limit::perMinute(1200)->by($request->ip()),
            ];
        });
    }
}
