<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => [
                'basePath' => '/portal-cliente',
                'webPushPublicKey' => (string) config('services.webpush.vapid_public_key', ''),
            ],
            'sessionUser' => [
                'cliente_nome' => fn () => (string) $request->session()->get('cliente_nome', ''),
                'atendente_nome' => fn () => (string) $request->session()->get('atendente_nome', ''),
                'atendente_id' => fn () => (int) $request->session()->get('atendente_id', 0),
                'atendente_login' => fn () => (string) $request->session()->get('atendente_login', ''),
                'atendente_role' => fn () => (string) $request->session()->get('atendente_role', ''),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'login_lockout_seconds' => fn () => $request->session()->get('login_lockout_seconds'),
            ],
        ];
    }
}
