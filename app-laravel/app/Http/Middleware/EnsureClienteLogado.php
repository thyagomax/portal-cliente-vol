<?php

namespace App\Http\Middleware;

use App\Services\ClienteRememberDeviceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureClienteLogado
{
    public function __construct(
        private ClienteRememberDeviceService $rememberDevice,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->rememberDevice->restoreSessionFromCookie($request);

        if ((string) $request->session()->get('cliente_cpf', '') === '') {
            return redirect('/portal-cliente/login')->with('error', 'Faça login para acessar o portal.');
        }

        return $next($request);
    }
}
