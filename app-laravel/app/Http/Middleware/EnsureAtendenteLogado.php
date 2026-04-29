<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAtendenteLogado
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((string) $request->session()->get('atendente_nome', '') === '') {
            return redirect('/portal-cliente/login-atendente.php')->with('error', 'Faça login de atendente para continuar.');
        }

        return $next($request);
    }
}
