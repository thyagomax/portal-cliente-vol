<?php

namespace App\Http\Controllers;

use App\Services\ClienteRememberDeviceService;
use App\Services\JsonDataStore;
use App\Services\LoginSecurityService;
use App\Services\SgpApiService;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortalController extends Controller
{
    private SgpApiService $sgp;

    public function __construct(
        private JsonDataStore $store,
        private ClienteRememberDeviceService $rememberDevice,
    )
    {
        $this->sgp = SgpApiService::fromConfig();
    }

    private function mascararCpf(string $cpf): string
    {
        $doc = preg_replace('/\D+/', '', $cpf);
        if (strlen($doc) < 5) {
            return $cpf;
        }

        return substr($doc, 0, 3) . str_repeat('*', max(0, strlen($doc) - 5)) . substr($doc, -2);
    }

    private function mascararTelefone(string $telefone): string
    {
        $digits = preg_replace('/\D+/', '', $telefone);
        if ($digits === '' || strlen($digits) < 8) {
            return $telefone !== '' ? $telefone : 'Nao informado';
        }

        $ddd = '';
        $numero = $digits;

        if (strlen($digits) >= 10) {
            $ddd = substr($digits, 0, 2);
            $numero = substr($digits, 2);
        }

        $inicio = substr($numero, 0, min(3, strlen($numero)));
        $fim = substr($numero, -2);
        $qtdMascara = max(2, strlen($numero) - strlen($inicio) - strlen($fim));
        $mascara = str_repeat('*', $qtdMascara);
        $numeroMascarado = $inicio . $mascara . $fim;

        return $ddd !== '' ? "({$ddd}) {$numeroMascarado}" : $numeroMascarado;
    }

    private function normalizarContratoId(mixed $contratoId): string
    {
        return trim((string) $contratoId);
    }

    private function extrairTelefone(array $contrato): string
    {
        if (isset($contrato['telefones']) && is_array($contrato['telefones']) && count($contrato['telefones']) > 0) {
            return (string) $contrato['telefones'][0];
        }

        foreach (['telefone1', 'celular', 'telefone'] as $campo) {
            if (!empty($contrato[$campo])) {
                return (string) $contrato[$campo];
            }
        }

        return 'Nao informado';
    }

    private function extrairEndereco(array $contrato): string
    {
        if (!empty($contrato['endereco_logradouro'])) {
            $endereco = (string) $contrato['endereco_logradouro'];
            if (!empty($contrato['endereco_numero'])) {
                $endereco .= ', ' . $contrato['endereco_numero'];
            }
            if (!empty($contrato['endereco_bairro'])) {
                $endereco .= ' - ' . $contrato['endereco_bairro'];
            }
            if (!empty($contrato['endereco_cidade'])) {
                $endereco .= ' - ' . $contrato['endereco_cidade'];
            }
            if (!empty($contrato['endereco_uf'])) {
                $endereco .= '/' . $contrato['endereco_uf'];
            }
            return $endereco;
        }

        if (!empty($contrato['endereco'])) {
            $endereco = (string) $contrato['endereco'];
            if (!empty($contrato['numero'])) {
                $endereco .= ', ' . $contrato['numero'];
            }
            if (!empty($contrato['bairro'])) {
                $endereco .= ' - ' . $contrato['bairro'];
            }
            if (!empty($contrato['cidade'])) {
                $endereco .= ' - ' . $contrato['cidade'];
            }
            if (!empty($contrato['estado'])) {
                $endereco .= '/' . $contrato['estado'];
            }
            return $endereco;
        }

        return 'Endereco nao informado';
    }

    private function extrairEnderecoDetalhes(array $contrato): array
    {
        $logradouro = trim((string) ($contrato['endereco_logradouro'] ?? $contrato['endereco'] ?? ''));
        $numero = trim((string) ($contrato['endereco_numero'] ?? $contrato['numero'] ?? ''));
        $bairro = trim((string) ($contrato['endereco_bairro'] ?? $contrato['bairro'] ?? ''));
        $cidade = trim((string) ($contrato['endereco_cidade'] ?? $contrato['cidade'] ?? ''));
        $uf = trim((string) ($contrato['endereco_uf'] ?? $contrato['estado'] ?? ''));
        $cep = trim((string) ($contrato['endereco_cep'] ?? $contrato['cep'] ?? ''));

        $enderecoLinha = $logradouro;
        if ($numero !== '') {
            $enderecoLinha .= ($enderecoLinha !== '' ? ', ' : '') . $numero;
        }
        if ($enderecoLinha === '') {
            $enderecoLinha = 'Nao informado';
        }

        $cidadeLinha = $cidade;
        if ($uf !== '') {
            $cidadeLinha .= ($cidadeLinha !== '' ? '/' : '') . $uf;
        }
        if ($cidadeLinha === '') {
            $cidadeLinha = 'Nao informado';
        }

        return [
            'endereco_linha' => $enderecoLinha,
            'bairro' => $bairro !== '' ? $bairro : 'Nao informado',
            'cidade' => $cidadeLinha,
            'cep' => $cep !== '' ? $cep : '45745-000',
        ];
    }

    private function extrairCodigoBarras(array $fatura): string
    {
        foreach ([
            'linhaDigitavel',
            'linha_digitavel',
            'linhadigitavel',
            'codigoBarras',
            'codigo_barras',
            'codigobarras',
            'barcode',
        ] as $campo) {
            if (!empty($fatura[$campo])) {
                return trim((string) $fatura[$campo]);
            }
        }

        return '';
    }

    private function extrairDiaVencimentoContrato(array $contrato): string
    {
        $candidatos = [
            $contrato['vencimento'] ?? null,
            $contrato['dia_vencimento'] ?? null,
            $contrato['diaVencimento'] ?? null,
            $contrato['vencimentoDia'] ?? null,
            $contrato['dataVencimento'] ?? null,
        ];

        foreach ($candidatos as $valor) {
            $raw = trim((string) ($valor ?? ''));
            if ($raw === '') {
                continue;
            }

            if (preg_match('/^\d{1,2}$/', $raw)) {
                return str_pad((string) ((int) $raw), 2, '0', STR_PAD_LEFT);
            }

            if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
                return $m[3];
            }

            if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $raw, $m)) {
                return $m[1];
            }
        }

        return '';
    }

    private function readJson(string $file, mixed $fallback): mixed
    {
        return match ($file) {
            'mensagens.json' => $this->store->readMensagens(),
            'historico.json' => $this->store->readHistorico(),
            'liberacoes.json' => $this->store->readLiberacoes(),
            default => $fallback,
        };
    }

    private function carregarContratosSessaoOuApi(Request $request): array
    {
        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $contratos = $request->session()->get('cliente_contratos', []);
        if (!is_array($contratos)) {
            $contratos = [];
        }

        if (!empty($contratos) || $cpf === '') {
            return $contratos;
        }

        $contratos = $this->sgp->buscarContratosCliente($cpf);
        if (!empty($contratos)) {
            $request->session()->put('cliente_contratos', $contratos);
            $request->session()->put('cliente_dados', $contratos[0]);
            $request->session()->put('cliente_contrato_ativo', $contratos[0]['contratoId'] ?? null);
        }

        return $contratos;
    }

    private function contratoAtivo(Request $request, array $contratos): array
    {
        $idAtivo = $this->normalizarContratoId($request->session()->get('cliente_contrato_ativo', ''));
        if ($idAtivo === '' && !empty($contratos[0]['contratoId'])) {
            $idAtivo = $this->normalizarContratoId($contratos[0]['contratoId']);
        }

        foreach ($contratos as $contrato) {
            if ($this->normalizarContratoId($contrato['contratoId'] ?? '') === $idAtivo) {
                return $contrato;
            }
        }

        return $contratos[0] ?? [];
    }

    public function login(Request $request): Response|RedirectResponse
    {
        if ($this->rememberDevice->restoreSessionFromCookie($request)) {
            return redirect('/portal-cliente/painel-modern.php');
        }

        return Inertia::render('Auth/Login', [
            'title' => 'Portal do Cliente',
        ]);
    }

    public function doLogin(Request $request): RedirectResponse
    {
        $cpf = preg_replace('/\D+/', '', (string) $request->input('cpf', ''));
        $senha = (string) $request->input('senha', '');
        $scope = 'cliente';
        $ip = (string) $request->ip();
        $identifier = $cpf !== '' ? $cpf : (string) $request->input('cpf', '');
        if (strlen($cpf) !== 11 && strlen($cpf) !== 14) {
            return back()->with('error', 'Informe um CPF/CNPJ valido.');
        }

        if (trim($senha) === '') {
            return back()->with('error', 'Informe sua senha.');
        }

        $contratos = $this->sgp->buscarContratosCliente($cpf);
        if (empty($contratos)) {
            LoginSecurityService::applyDelayForFailure($scope, $ip, $identifier);
            return back()->with('error', 'CPF/CNPJ ou senha incorretos.');
        }

        $senhaPadrao = (string) config('services.sgp.senha_central_padrao', '');
        $senhaValida = false;
        $contratoPrincipal = $contratos[0];

        foreach ($contratos as $contrato) {
            $senhaCentral = (string) ($contrato['contratoCentralSenha'] ?? '');
            if (($senhaCentral !== '' && hash_equals($senhaCentral, $senha)) || ($senhaPadrao !== '' && hash_equals($senhaPadrao, $senha))) {
                $senhaValida = true;
                $contratoPrincipal = $contrato;
                break;
            }
        }

        if (!$senhaValida) {
            LoginSecurityService::applyDelayForFailure($scope, $ip, $identifier);
            return back()->with('error', 'CPF/CNPJ ou senha incorretos.');
        }

        LoginSecurityService::clearFailures($scope, $ip, $identifier);

        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $request->session()->forget([
            'cliente_cpf',
            'cliente_nome',
            'cliente_senha_central',
            'cliente_dados',
            'cliente_contratos',
            'cliente_contrato_ativo',
        ]);
        $request->session()->put('cliente_cpf', $cpf);
        $request->session()->put('cliente_nome', (string) ($contratoPrincipal['razaoSocial'] ?? 'Cliente VOLFIBRA'));
        $request->session()->put('cliente_senha_central', $senha);
        $request->session()->put('cliente_dados', $contratoPrincipal);
        $request->session()->put('cliente_contratos', $contratos);
        $request->session()->put('cliente_contrato_ativo', $contratoPrincipal['contratoId'] ?? null);

        $rememberToken = $this->rememberDevice->issue(
            $cpf,
            (string) ($contratoPrincipal['contratoId'] ?? ''),
            $request
        );

        Cookie::queue(cookie(
            ClienteRememberDeviceService::COOKIE_NAME,
            $rememberToken,
            $this->rememberDevice->cookieMinutes(),
            '/',
            config('session.domain'),
            (bool) config('session.secure', true),
            true,
            false,
            (string) (config('session.same_site') ?? 'lax')
        ));

        return redirect('/portal-cliente/painel-modern.php');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->rememberDevice->revokeByCookie($request->cookie(ClienteRememberDeviceService::COOKIE_NAME));

        $request->session()->forget([
            'cliente_cpf',
            'cliente_nome',
            'cliente_senha_central',
            'cliente_dados',
            'cliente_contratos',
            'cliente_contrato_ativo',
        ]);
        $request->session()->regenerateToken();
        Cookie::queue(Cookie::forget(ClienteRememberDeviceService::COOKIE_NAME, '/', config('session.domain')));

        return redirect('/portal-cliente/logout.php');
    }

    public function logoutPage(): Response
    {
        return Inertia::render('Auth/Logout');
    }

    public function dashboard(Request $request): Response
    {
        if ($request->filled('contrato_id')) {
            $request->session()->put('cliente_contrato_ativo', (string) $request->query('contrato_id'));
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $contratos = $this->carregarContratosSessaoOuApi($request);
        $contratoAtivo = $this->contratoAtivo($request, $contratos);
        $nome = (string) ($contratoAtivo['razaoSocial'] ?? $request->session()->get('cliente_nome', 'Cliente VOLFIBRA'));
        $statusTexto = 'Ativo';
        if (!empty($contratoAtivo['contratoStatusDisplay'])) {
            $statusDisplay = mb_strtolower((string) $contratoAtivo['contratoStatusDisplay']);
            if (str_contains($statusDisplay, 'susp') || str_contains($statusDisplay, 'bloq')) {
                $statusTexto = 'Bloqueado';
            }
        }

        $faturasAbertas = $this->sgp->listarFaturasAbertas($cpf);
        $contratoAtivoId = $this->normalizarContratoId($contratoAtivo['contratoId'] ?? '');

        if ($contratoAtivoId !== '' && count($contratos) > 1) {
            $faturasAbertas = array_values(array_filter($faturasAbertas, function ($fatura) use ($contratoAtivoId) {
                foreach (['contratoId', 'contrato_id', 'contrato', 'idContrato', 'contratoid'] as $campo) {
                    if (isset($fatura[$campo]) && $this->normalizarContratoId($fatura[$campo]) === $contratoAtivoId) {
                        return true;
                    }
                }
                return false;
            }));
        }

        $proximaFatura = null;
        if (!empty($faturasAbertas)) {
            usort($faturasAbertas, fn ($a, $b) => strtotime((string) ($a['dataVencimento'] ?? '')) <=> strtotime((string) ($b['dataVencimento'] ?? '')));
            $f = $faturasAbertas[0];
            $proximaFatura = [
                'descricao' => (string) ($f['demonstrativo'] ?? 'Mensalidade Internet'),
                'vencimento' => (string) ($f['dataVencimento'] ?? ''),
                'valor' => (float) ($f['valorCorrigido'] ?? $f['valor'] ?? 0),
                'link' => (string) ($f['link'] ?? ''),
                'codigoPix' => (string) ($f['codigoPix'] ?? ''),
                'codigoBarras' => $this->extrairCodigoBarras($f),
            ];
        }

        return Inertia::render('Cliente/Dashboard', [
            'cliente' => [
                'nome' => $nome,
                'cpf' => $cpf,
                'cpf_mask' => $this->mascararCpf($cpf),
            ],
            'contratos' => array_map(fn ($c) => [
                'id' => (string) ($c['contratoId'] ?? ''),
                'plano' => (string) ($c['planointernet'] ?? 'Plano'),
                'vencimento' => $this->extrairDiaVencimentoContrato($c),
                'status' => (!empty($c['contratoStatusDisplay']) && (str_contains(mb_strtolower((string) $c['contratoStatusDisplay']), 'susp') || str_contains(mb_strtolower((string) $c['contratoStatusDisplay']), 'bloq'))) ? 'bloqueado' : 'ativo',
            ], $contratos),
            'statusContrato' => $statusTexto,
            'contratoAtivoId' => $contratoAtivoId,
            'proximaFatura' => $proximaFatura,
        ]);
    }

    public function faturas(Request $request): Response
    {
        if ($request->filled('contrato_id')) {
            $request->session()->put('cliente_contrato_ativo', (string) $request->query('contrato_id'));
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $contratos = $this->carregarContratosSessaoOuApi($request);
        $contratoAtivo = $this->contratoAtivo($request, $contratos);

        $faturasAbertas = $this->sgp->listarFaturasAbertas($cpf);
        $contratoAtivoId = $this->normalizarContratoId($contratoAtivo['contratoId'] ?? '');

        if ($contratoAtivoId !== '' && count($contratos) > 1) {
            $faturasAbertas = array_values(array_filter($faturasAbertas, function ($fatura) use ($contratoAtivoId) {
                foreach (['contratoId', 'contrato_id', 'contrato', 'idContrato', 'contratoid'] as $campo) {
                    if (isset($fatura[$campo]) && $this->normalizarContratoId($fatura[$campo]) === $contratoAtivoId) {
                        return true;
                    }
                }
                return false;
            }));
        }

        usort($faturasAbertas, fn ($a, $b) => strtotime((string) ($a['dataVencimento'] ?? '')) <=> strtotime((string) ($b['dataVencimento'] ?? '')));

        return Inertia::render('Cliente/Faturas', [
            'contratos' => array_map(fn ($c) => [
                'id' => (string) ($c['contratoId'] ?? ''),
                'plano' => (string) ($c['planointernet'] ?? 'Plano'),
            ], $contratos),
            'faturas' => array_map(fn ($f) => [
                'id' => (string) ($f['titulo'] ?? $f['id'] ?? uniqid('FAT')),
                'descricao' => (string) ($f['demonstrativo'] ?? 'Mensalidade Internet'),
                'valor' => (float) ($f['valorCorrigido'] ?? $f['valor'] ?? 0),
                'vencimento' => (string) ($f['dataVencimento'] ?? ''),
                'status' => (string) ($f['status'] ?? 'a_vencer'),
                'link' => (string) ($f['link'] ?? ''),
                'codigoPix' => (string) ($f['codigoPix'] ?? ''),
                'codigoBarras' => $this->extrairCodigoBarras($f),
            ], $faturasAbertas),
        ]);
    }

    public function abrirChamado(Request $request): Response|RedirectResponse
    {
        $cpf = (string) $request->session()->get('cliente_cpf', '');
        if ($cpf !== '') {
            $chamados = array_values(array_filter(
                $this->store->readChamados(),
                fn ($ch) => (string) ($ch['cliente_cpf'] ?? '') === $cpf && (string) ($ch['status'] ?? 'aberto') !== 'fechado'
            ));

            usort($chamados, fn ($a, $b) => strcmp((string) ($b['data_criacao'] ?? ''), (string) ($a['data_criacao'] ?? '')));
            $chamadoAbertoId = isset($chamados[0]['id']) ? (string) $chamados[0]['id'] : '';
            if ($chamadoAbertoId !== '') {
                return redirect('/portal-cliente/chat-cliente.php?chamado_id=' . urlencode($chamadoAbertoId));
            }
        }

        return Inertia::render('Cliente/AbrirChamado');
    }

    public function chatCliente(Request $request): Response
    {
        $mensagens = $this->readJson('mensagens.json', []);
        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $chamadoId = trim((string) ($request->query('chamado_id') ?: $request->query('chamado', '')));
        $chamadosCliente = array_values(array_filter(
            $this->store->readChamados(),
            fn ($ch) => (string) ($ch['cliente_cpf'] ?? '') === $cpf && (string) ($ch['status'] ?? 'aberto') !== 'fechado'
        ));
        usort($chamadosCliente, fn ($a, $b) => strcmp((string) ($b['data_criacao'] ?? ''), (string) ($a['data_criacao'] ?? '')));

        $idsPermitidos = [];
        foreach ($chamadosCliente as $ch) {
            $id = trim((string) ($ch['id'] ?? ''));
            if ($id !== '') {
                $idsPermitidos[$id] = true;
            }
        }

        if ($chamadoId === '') {
            $chamadoId = isset($chamadosCliente[0]['id']) ? (string) $chamadosCliente[0]['id'] : '';
        }

        if ($chamadoId === '' || !isset($idsPermitidos[$chamadoId])) {
            $filtradas = [];
            $chamadoId = '';
        } else {
            $filtradas = array_values(array_filter(
                $mensagens,
                fn ($msg) => (string) ($msg['chamado_id'] ?? '') === $chamadoId
            ));
        }

        return Inertia::render('Cliente/Chat', [
            'mensagens' => array_slice($filtradas, -80),
            'chamadoId' => $chamadoId,
        ]);
    }

    public function arquivoUpload(Request $request, string $arquivo)
    {
        $cliente = (string) $request->session()->get('cliente_cpf', '') !== '';
        $atendente = (string) $request->session()->get('atendente_nome', '') !== '';
        if (!$cliente && !$atendente) {
            abort(403);
        }

        $nomeSeguro = basename($arquivo);
        $path = base_path('../data/uploads/' . $nomeSeguro);
        if (!is_file($path)) {
            abort(404);
        }

        if ($cliente && !$atendente) {
            $cpf = (string) $request->session()->get('cliente_cpf', '');
            $arquivoRelativo = 'data/uploads/' . $nomeSeguro;
            $permitido = false;

            $chamados = $this->store->readChamados();
            foreach ($this->store->readMensagens() as $msg) {
                if ((string) ($msg['arquivo_url'] ?? '') !== $arquivoRelativo) {
                    continue;
                }
                $chamadoId = (string) ($msg['chamado_id'] ?? '');
                if ($chamadoId === '') {
                    continue;
                }
                $chamado = $chamados[$chamadoId] ?? null;
                if (is_array($chamado) && (string) ($chamado['cliente_cpf'] ?? '') === $cpf) {
                    $permitido = true;
                    break;
                }
            }

            if (!$permitido) {
                foreach ($this->store->readNotificacoes() as $n) {
                    if ((string) ($n['arquivo_url'] ?? '') !== $arquivoRelativo) {
                        continue;
                    }
                    $excluidas = is_array($n['excluidas'] ?? null) ? $n['excluidas'] : [];
                    if (($excluidas[$cpf] ?? false) === true) {
                        continue;
                    }
                    $permitido = true;
                    break;
                }
            }

            if (!$permitido) {
                abort(403);
            }
        }

        return response()->file($path, [
            'Cache-Control' => 'private, max-age=120',
        ]);
    }

    public function meusDados(Request $request): Response
    {
        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $contratos = $this->carregarContratosSessaoOuApi($request);
        $contrato = $this->contratoAtivo($request, $contratos);
        $enderecoDetalhes = $this->extrairEnderecoDetalhes($contrato);

        return Inertia::render('Cliente/MeusDados', [
            'cliente' => [
                'nome' => (string) ($contrato['razaoSocial'] ?? $request->session()->get('cliente_nome', 'Cliente VOLFIBRA')),
                'cpf' => $cpf,
                'cpf_mask' => $this->mascararCpf($cpf),
                'telefone' => $this->mascararTelefone($this->extrairTelefone($contrato)),
                'endereco' => $this->extrairEndereco($contrato),
                'endereco_linha' => $enderecoDetalhes['endereco_linha'],
                'bairro' => $enderecoDetalhes['bairro'],
                'cidade' => $enderecoDetalhes['cidade'],
                'cep' => $enderecoDetalhes['cep'],
                'contrato_id' => (string) ($contrato['contratoId'] ?? '---'),
                'status' => 'Ativo',
            ],
        ]);
    }

    public function historico(Request $request): Response
    {
        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $historico = $this->readJson('historico.json', []);
        $historicoCliente = [];
        if ($cpf !== '' && is_array($historico) && isset($historico[$cpf]) && is_array($historico[$cpf])) {
            $historicoCliente[$cpf] = $historico[$cpf];
        }

        return Inertia::render('Cliente/Historico', [
            'historico' => $historicoCliente,
        ]);
    }

    public function liberarSinal(Request $request): Response
    {
        $cpf = preg_replace('/\D+/', '', (string) $request->session()->get('cliente_cpf', ''));
        $contratos = $this->carregarContratosSessaoOuApi($request);
        $contrato = $this->contratoAtivo($request, $contratos);
        $contratoId = $this->normalizarContratoId($contrato['contratoId'] ?? $request->session()->get('cliente_contrato_ativo', ''));

        $liberacoes = $this->readJson('liberacoes.json', []);
        $chave = $cpf . '_' . $contratoId;
        $historico = $liberacoes[$chave] ?? [];
        if (!is_array($historico)) {
            $historico = [];
        }

        $podeLiberar = true;
        $ultimaLiberacaoMes = null;
        foreach ($historico as $item) {
            $data = (string) ($item['data'] ?? '');
            if (str_starts_with($data, now()->format('Y-m'))) {
                $podeLiberar = false;
                $ultimaLiberacaoMes = $item;
                break;
            }
        }

        return Inertia::render('Cliente/LiberarSinal', [
            'historico' => $historico,
            'podeLiberar' => $podeLiberar,
            'ultimaLiberacao' => $ultimaLiberacaoMes,
        ]);
    }

    public function alterarSenha(): Response
    {
        return Inertia::render('Cliente/AlterarSenha');
    }

    public function alterarSenhaWifi(): Response
    {
        return Inertia::render('Cliente/AlterarSenhaWifi');
    }

    public function configuracoes(): Response
    {
        return Inertia::render('Configuracoes');
    }
}
