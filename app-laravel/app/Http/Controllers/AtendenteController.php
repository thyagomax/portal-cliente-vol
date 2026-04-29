<?php

namespace App\Http\Controllers;

use App\Services\JsonDataStore;
use App\Services\LoginSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AtendenteController extends Controller
{
    public function __construct(private JsonDataStore $store)
    {
    }

    private function readAtendentes(): array
    {
        return $this->store->readAtendentes();
    }

    private function writeAtendentes(array $atendentes): void
    {
        $this->store->writeAtendentes($atendentes);
    }

    private function readJson(string $file, mixed $fallback): mixed
    {
        return match ($file) {
            'chamados.json' => $this->store->readChamados(),
            'mensagens.json' => $this->store->readMensagens(),
            'historico.json' => $this->store->readHistorico(),
            'servers_mikrotik.json' => $this->store->readMikrotikServers(),
            default => $fallback,
        };
    }

    public function login(): Response
    {
        return Inertia::render('Atendente/Login');
    }

    public function doLogin(Request $request): RedirectResponse
    {
        $login = trim((string) $request->input('login', $request->input('email', '')));
        $senha = trim((string) $request->input('senha', ''));
        $scope = 'atendente';
        $ip = (string) $request->ip();
        $identifier = $login !== '' ? $login : (string) $request->input('email', '');
        if ($login === '' || $senha === '') {
            return back()->with('error', 'Informe login e senha.');
        }

        $atendentes = $this->readAtendentes();
        $atendente = null;
        foreach ($atendentes as $at) {
            if (strtolower((string) ($at['login'] ?? '')) === strtolower($login) && (int) ($at['ativo'] ?? 1) === 1) {
                $atendente = $at;
                break;
            }
        }

        if (!$atendente || !password_verify($senha, (string) ($atendente['senha_hash'] ?? ''))) {
            LoginSecurityService::applyDelayForFailure($scope, $ip, $identifier);
            return back()->with('error', 'Login ou senha incorretos.');
        }

        LoginSecurityService::clearFailures($scope, $ip, $identifier);

        if (password_needs_rehash((string) $atendente['senha_hash'], PASSWORD_BCRYPT)) {
            foreach ($atendentes as &$at) {
                if ((string) ($at['login'] ?? '') === (string) ($atendente['login'] ?? '')) {
                    $at['senha_hash'] = password_hash($senha, PASSWORD_BCRYPT);
                }
            }
            unset($at);
            $this->writeAtendentes($atendentes);
        }

        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $request->session()->forget([
            'atendente_logado',
            'atendente_id',
            'atendente_nome',
            'atendente_login',
            'atendente_role',
        ]);
        $request->session()->put('atendente_logado', true);
        $request->session()->put('atendente_id', (int) ($atendente['id'] ?? 0));
        $request->session()->put('atendente_nome', (string) ($atendente['nome'] ?? 'Atendente'));
        $request->session()->put('atendente_login', (string) ($atendente['login'] ?? $login));
        $request->session()->put('atendente_role', (string) ($atendente['role'] ?? 'atendente'));

        return redirect('/portal-cliente/chat-atendente.php');
    }

    public function chat(Request $request): Response
    {
        $chamados = array_values($this->readJson('chamados.json', []));
        $mensagens = $this->readJson('mensagens.json', []);

        return Inertia::render('Atendente/Chat', [
            'atendente' => (string) $request->session()->get('atendente_nome', 'Atendente'),
            'chamados' => $chamados,
            'mensagens' => array_slice($mensagens, -120),
        ]);
    }

    public function historico(): Response
    {
        return Inertia::render('Atendente/Historico', [
            'historico' => $this->readJson('historico.json', []),
            'isAdmin' => (string) request()->session()->get('atendente_role', 'atendente') === 'admin',
        ]);
    }

    public function configuracoes(Request $request): Response
    {
        $isAdmin = (string) $request->session()->get('atendente_role', 'atendente') === 'admin';
        $atendentes = $this->readAtendentes();
        usort($atendentes, fn ($a, $b) => ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0)));

        $usuarios = array_map(function ($at) {
            return [
                'id' => (int) ($at['id'] ?? 0),
                'nome' => (string) ($at['nome'] ?? ''),
                'login' => (string) ($at['login'] ?? ''),
                'role' => (string) ($at['role'] ?? 'atendente'),
                'ativo' => (int) ($at['ativo'] ?? 1) === 1,
                'criado_em' => (string) ($at['criado_em'] ?? now()->format('Y-m-d H:i:s')),
            ];
        }, $atendentes);

        return Inertia::render('Atendente/Configuracoes', [
            'atendente' => [
                'id' => (int) $request->session()->get('atendente_id', 0),
                'nome' => (string) $request->session()->get('atendente_nome', 'Atendente'),
                'login' => (string) $request->session()->get('atendente_login', ''),
                'role' => (string) $request->session()->get('atendente_role', 'atendente'),
            ],
            'usuarios' => $usuarios,
            'isAdmin' => $isAdmin,
            'servers' => $isAdmin ? array_map(fn ($srv) => [
                'id' => (int) ($srv['id'] ?? 0),
                'nome' => (string) ($srv['nome'] ?? ''),
                'ip' => (string) ($srv['ip'] ?? ''),
                'port' => (int) ($srv['port'] ?? 22),
                'usuario' => (string) ($srv['usuario'] ?? ''),
                'ativo' => (bool) ($srv['ativo'] ?? true),
            ], array_values($this->readJson('servers_mikrotik.json', []))) : [],
            'securityWhatsappPhone' => (string) $this->store->getSetting('security_whatsapp_phone', ''),
        ]);
    }

    public function vencimentos(Request $request): Response|RedirectResponse
    {
        $isAdmin = (string) $request->session()->get('atendente_role', 'atendente') === 'admin';
        if (!$isAdmin) {
            return redirect('/portal-cliente/chat-atendente.php')->with('error', 'Acesso restrito ao administrador.');
        }

        return Inertia::render('Atendente/Vencimentos', [
            'atendente' => [
                'id' => (int) $request->session()->get('atendente_id', 0),
                'nome' => (string) $request->session()->get('atendente_nome', 'Atendente'),
                'login' => (string) $request->session()->get('atendente_login', ''),
                'role' => (string) $request->session()->get('atendente_role', 'atendente'),
            ],
            'isAdmin' => $isAdmin,
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget([
            'atendente_logado',
            'atendente_id',
            'atendente_nome',
            'atendente_login',
            'atendente_role',
        ]);
        $request->session()->regenerateToken();

        return redirect('/portal-cliente/login-atendente.php');
    }
}
