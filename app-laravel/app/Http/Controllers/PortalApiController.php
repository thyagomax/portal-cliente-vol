<?php

namespace App\Http\Controllers;

use App\Services\JsonDataStore;
use App\Services\SgpApiService;
use App\Services\WebPushService;
use App\Services\WasenderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use phpseclib3\Net\SSH2;

class PortalApiController extends Controller
{
    private SgpApiService $sgp;

    public function __construct(
        private JsonDataStore $store,
        private WebPushService $webPush
    )
    {
        $this->sgp = SgpApiService::fromConfig();
    }

    private function isCliente(Request $request): bool
    {
        return (string) $request->session()->get('cliente_cpf', '') !== '';
    }

    private function isAtendente(Request $request): bool
    {
        if ((bool) $request->session()->get('atendente_logado', false) === true) {
            return true;
        }

        if ((int) $request->session()->get('atendente_id', 0) > 0) {
            return true;
        }

        return (string) $request->session()->get('atendente_nome', '') !== '';
    }

    private function resolverRemetente(Request $request): array
    {
        $isAtendente = $this->isAtendente($request);
        $isCliente = $this->isCliente($request);
        $origem = strtolower(trim((string) $request->input('origem', '')));

        if ($origem === 'atendente') {
            if (!$isAtendente) {
                return [
                    'invalido' => true,
                    'erro' => 'Sessao de atendente invalida para esta acao.',
                ];
            }
            return [
                'remetente' => 'atendente',
                'remetente_nome' => (string) $request->session()->get('atendente_nome', 'Atendente'),
                'is_atendente' => true,
            ];
        }

        if ($origem === 'cliente') {
            if (!$isCliente) {
                return [
                    'invalido' => true,
                    'erro' => 'Sessao de cliente invalida para esta acao.',
                ];
            }
            return [
                'remetente' => 'cliente',
                'remetente_nome' => 'Voce',
                'is_atendente' => false,
            ];
        }

        if ($isAtendente && !$isCliente) {
            return [
                'remetente' => 'atendente',
                'remetente_nome' => (string) $request->session()->get('atendente_nome', 'Atendente'),
                'is_atendente' => true,
            ];
        }

        return [
            'remetente' => 'cliente',
            'remetente_nome' => 'Voce',
            'is_atendente' => false,
        ];
    }

    private function requireAuth(Request $request): ?JsonResponse
    {
        if (!$this->isCliente($request) && !$this->isAtendente($request)) {
            return response()->json(['success' => false, 'erro' => 'Nao autorizado'], 401);
        }
        return null;
    }

    private function requireAtendente(Request $request): ?JsonResponse
    {
        if (!$this->isAtendente($request)) {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito a atendente'], 403);
        }
        return null;
    }

    private function requireAtendenteAdmin(Request $request): ?JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        if ((string) $request->session()->get('atendente_role', 'atendente') !== 'admin') {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito a administradores'], 403);
        }

        return null;
    }

    private function readAtendentes(): array
    {
        return $this->store->readAtendentes();
    }

    private function writeAtendentes(array $atendentes): void
    {
        $this->store->writeAtendentes($atendentes);
    }

    private function formatarUptimeMikrotik(string $uptime): string
    {
        if ($uptime === '') {
            return '-';
        }

        $dias = 0;
        $horas = 0;
        $minutos = 0;
        $segundos = 0;

        if (preg_match('/(\d+)w/', $uptime, $m)) {
            $dias += ((int) $m[1]) * 7;
        }
        if (preg_match('/(\d+)d/', $uptime, $m)) {
            $dias += (int) $m[1];
        }
        if (preg_match('/(\d+)h/', $uptime, $m)) {
            $horas = (int) $m[1];
        }
        if (preg_match('/(\d+)m/', $uptime, $m)) {
            $minutos = (int) $m[1];
        }
        if (preg_match('/(\d+)s/', $uptime, $m)) {
            $segundos = (int) $m[1];
        }

        $partes = [];
        if ($dias > 0) {
            $partes[] = "{$dias}d";
        }
        if ($horas > 0) {
            $partes[] = "{$horas}h";
        }
        if ($minutos > 0) {
            $partes[] = "{$minutos}m";
        }
        if ($segundos > 0) {
            $partes[] = "{$segundos}s";
        }

        return empty($partes) ? '0s' : implode(' ', $partes);
    }

    private function extrairLoginSgpDeContratos(array $contratos): string
    {
        foreach ($contratos as $contrato) {
            foreach (['contratoCentralLogin', 'central_login', 'loginCentral', 'login'] as $campo) {
                $valor = trim((string) ($contrato[$campo] ?? ''));
                if ($valor !== '') {
                    return $valor;
                }
            }
        }

        return '';
    }

    private function extrairTelefoneContrato(array $contrato): string
    {
        if (isset($contrato['telefones']) && is_array($contrato['telefones']) && count($contrato['telefones']) > 0) {
            return trim((string) $contrato['telefones'][0]);
        }

        foreach (['telefone1', 'celular', 'telefone'] as $campo) {
            $valor = trim((string) ($contrato[$campo] ?? ''));
            if ($valor !== '') {
                return $valor;
            }
        }

        return '';
    }

    private function extrairEnderecoContrato(array $contrato): string
    {
        $logradouro = trim((string) ($contrato['endereco_logradouro'] ?? $contrato['endereco'] ?? ''));
        $numero = trim((string) ($contrato['endereco_numero'] ?? $contrato['numero'] ?? ''));
        $bairro = trim((string) ($contrato['endereco_bairro'] ?? $contrato['bairro'] ?? ''));
        $cidade = trim((string) ($contrato['endereco_cidade'] ?? $contrato['cidade'] ?? ''));
        $uf = trim((string) ($contrato['endereco_uf'] ?? $contrato['estado'] ?? ''));

        $partes = [];
        if ($logradouro !== '') {
            $partes[] = $numero !== '' ? ($logradouro . ', ' . $numero) : $logradouro;
        }
        if ($bairro !== '') {
            $partes[] = $bairro;
        }

        $cidadeUf = $cidade;
        if ($uf !== '') {
            $cidadeUf .= ($cidadeUf !== '' ? '/' : '') . $uf;
        }
        if ($cidadeUf !== '') {
            $partes[] = $cidadeUf;
        }

        return implode(' - ', $partes);
    }

    private function contratoPreferencial(array $contratos, string $contratoId): array
    {
        if ($contratoId !== '') {
            foreach ($contratos as $contrato) {
                if ($this->normalizarContratoId($contrato['contratoId'] ?? '') === $contratoId) {
                    return $contrato;
                }
            }
        }

        return $contratos[0] ?? [];
    }

    private function getChamadoOrNull(string $id): ?array
    {
        $chamados = $this->store->readChamados();
        return $chamados[$id] ?? null;
    }

    private function clientePodeAcessarChamado(Request $request, string $id): bool
    {
        if ($this->isAtendente($request)) {
            return true;
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $chamado = $this->getChamadoOrNull($id);
        return $chamado && (($chamado['cliente_cpf'] ?? '') === $cpf);
    }

    private function normalizarContratoId(mixed $contratoId): string
    {
        return trim((string) $contratoId);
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

    private function faturaPrioritaria(array $faturas, string $contratoId): ?array
    {
        $lista = $faturas;
        if ($contratoId !== '') {
            $filtradas = array_values(array_filter($faturas, function ($fatura) use ($contratoId) {
                foreach (['contratoId', 'contrato_id', 'contrato', 'idContrato', 'contratoid'] as $campo) {
                    if (isset($fatura[$campo]) && $this->normalizarContratoId($fatura[$campo]) === $contratoId) {
                        return true;
                    }
                }
                return false;
            }));
            if (!empty($filtradas)) {
                $lista = $filtradas;
            }
        }

        if (empty($lista)) {
            return null;
        }

        usort($lista, fn ($a, $b) => strtotime((string) ($a['dataVencimento'] ?? '')) <=> strtotime((string) ($b['dataVencimento'] ?? '')));

        return $lista[0] ?? null;
    }

    private function dataBr(string $data): string
    {
        $data = trim($data);
        if ($data === '') {
            return '';
        }

        $ts = strtotime($data);
        if ($ts !== false) {
            return date('d/m/Y', $ts);
        }

        return $data;
    }

    private function moedaBr(float $valor): string
    {
        return number_format($valor, 2, ',', '.');
    }

    private function validarUploadImagemOuPdf(UploadedFile $file): array
    {
        if (!$file->isValid()) {
            return ['ok' => false, 'erro' => 'Falha no upload do arquivo.'];
        }

        $maxBytes = 5 * 1024 * 1024; // 5MB
        if (($file->getSize() ?? 0) > $maxBytes) {
            return ['ok' => false, 'erro' => 'Arquivo muito grande. Limite de 5MB.'];
        }

        $path = (string) $file->getPathname();
        if ($path === '' || !is_file($path)) {
            return ['ok' => false, 'erro' => 'Arquivo temporario invalido.'];
        }

        $mime = $this->detectarMimeComAssinatura($path);
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/bmp' => 'bmp',
            'application/pdf' => 'pdf',
        ];

        if (!isset($map[$mime])) {
            return ['ok' => false, 'erro' => 'Tipo de arquivo nao permitido. Envie imagem ou PDF.'];
        }

        if (!$this->validarAssinaturaArquivo($path, $mime)) {
            return ['ok' => false, 'erro' => 'Assinatura do arquivo invalida para o tipo informado.'];
        }

        $scan = $this->executarScanAntivirus($path);
        if (!$scan['ok']) {
            return ['ok' => false, 'erro' => $scan['erro'] ?? 'Falha na validacao de seguranca do arquivo.'];
        }

        return [
            'ok' => true,
            'ext' => $map[$mime],
        ];
    }

    private function detectarMimeComAssinatura(string $path): string
    {
        $mime = '';
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detected = finfo_file($finfo, $path);
            if (is_string($detected)) {
                $mime = trim($detected);
            }
            finfo_close($finfo);
        }

        return strtolower($mime);
    }

    private function validarAssinaturaArquivo(string $path, string $mime): bool
    {
        if ($mime === 'application/pdf') {
            $h = fopen($path, 'rb');
            if ($h === false) {
                return false;
            }
            $head = fread($h, 5);
            fclose($h);
            return $head === '%PDF-';
        }

        if (str_starts_with($mime, 'image/')) {
            $type = @exif_imagetype($path);
            if ($type === false) {
                return false;
            }
            return in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_BMP], true);
        }

        return false;
    }

    private function executarScanAntivirus(string $path): array
    {
        $enabled = (bool) env('UPLOAD_AV_ENABLED', false);
        if (!$enabled) {
            return ['ok' => true];
        }

        $binary = (string) env('UPLOAD_AV_BINARY', '/usr/bin/clamscan');
        if (!preg_match('/^[a-zA-Z0-9_\\/\\.-]+$/', $binary)) {
            return ['ok' => false, 'erro' => 'Config de antivirus invalida.'];
        }
        if (!is_file($binary) || !is_executable($binary)) {
            return ['ok' => false, 'erro' => 'Antivirus nao disponivel no servidor.'];
        }

        $output = [];
        $exitCode = 2;
        exec(escapeshellarg($binary) . ' --no-summary --infected ' . escapeshellarg($path) . ' 2>&1', $output, $exitCode);

        if ($exitCode === 0) {
            return ['ok' => true];
        }
        if ($exitCode === 1) {
            Log::warning('Upload bloqueado por AV', ['output' => implode("\n", $output)]);
            return ['ok' => false, 'erro' => 'Arquivo bloqueado por seguranca.'];
        }

        Log::error('Falha no scan AV de upload', ['exit_code' => $exitCode, 'output' => implode("\n", $output)]);
        return ['ok' => false, 'erro' => 'Nao foi possivel validar o arquivo no antivirus.'];
    }

    private function extrairUploadRelativo(?string $url): ?string
    {
        $raw = trim((string) $url);
        if ($raw === '') {
            return null;
        }

        $path = parse_url($raw, PHP_URL_PATH);
        $candidate = trim((string) ($path ?? $raw));
        $candidate = str_replace('\\', '/', $candidate);
        $candidate = preg_replace('#^/+#', '', $candidate);
        if ($candidate === null || $candidate === '') {
            return null;
        }

        $pos = stripos($candidate, 'data/uploads/');
        if ($pos === false) {
            return null;
        }

        $relative = substr($candidate, $pos);
        if (!is_string($relative) || $relative === '') {
            return null;
        }

        $file = basename($relative);
        if ($file === '' || $file === '.' || $file === '..') {
            return null;
        }

        return 'data/uploads/' . $file;
    }

    private function normalizarListaUploadsCandidatos(array $paths): array
    {
        $out = [];
        foreach ($paths as $p) {
            $rel = $this->extrairUploadRelativo(is_string($p) ? $p : null);
            if ($rel !== null) {
                $out[$rel] = true;
            }
        }
        return array_keys($out);
    }

    private function coletarUploadsDeAtendimentos(array $atendimentos): array
    {
        $paths = [];
        foreach ($atendimentos as $atendimento) {
            if (!is_array($atendimento)) {
                continue;
            }
            foreach ((array) ($atendimento['mensagens'] ?? []) as $msg) {
                if (!is_array($msg)) {
                    continue;
                }
                if (!empty($msg['arquivo_url'])) {
                    $paths[] = (string) $msg['arquivo_url'];
                }
            }
        }
        return $this->normalizarListaUploadsCandidatos($paths);
    }

    private function limparUploadsOrfaos(array $candidatePaths): void
    {
        $candidates = $this->normalizarListaUploadsCandidatos($candidatePaths);
        if (empty($candidates)) {
            return;
        }

        $referenced = [];
        foreach ($this->store->readMensagens() as $msg) {
            if (!is_array($msg)) {
                continue;
            }
            $rel = $this->extrairUploadRelativo((string) ($msg['arquivo_url'] ?? ''));
            if ($rel !== null) {
                $referenced[$rel] = true;
            }
        }

        foreach ($this->store->readHistorico() as $cliente) {
            if (!is_array($cliente)) {
                continue;
            }
            foreach ((array) ($cliente['atendimentos'] ?? []) as $atendimento) {
                if (!is_array($atendimento)) {
                    continue;
                }
                foreach ((array) ($atendimento['mensagens'] ?? []) as $msg) {
                    if (!is_array($msg)) {
                        continue;
                    }
                    $rel = $this->extrairUploadRelativo((string) ($msg['arquivo_url'] ?? ''));
                    if ($rel !== null) {
                        $referenced[$rel] = true;
                    }
                }
            }
        }

        foreach ($this->store->readNotificacoes() as $n) {
            if (!is_array($n)) {
                continue;
            }
            $rel = $this->extrairUploadRelativo((string) ($n['arquivo_url'] ?? ''));
            if ($rel !== null) {
                $referenced[$rel] = true;
            }
        }

        foreach ($candidates as $rel) {
            if (isset($referenced[$rel])) {
                continue;
            }

            $file = basename($rel);
            if ($file === '' || $file === '.' || $file === '..') {
                continue;
            }

            $full = rtrim($this->store->uploadDir(), '/') . '/' . $file;
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    public function abrirChamado(Request $request): JsonResponse
    {
        if ($resp = $this->requireAuth($request)) {
            return $resp;
        }

        $tipo = trim((string) $request->input('tipo', 'Outros'));
        $descricao = trim((string) $request->input('descricao', ''));
        if ($descricao === '') {
            return response()->json(['success' => false, 'erro' => 'Descricao obrigatoria'], 422);
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $nome = (string) $request->session()->get('cliente_nome', 'Cliente VOLFIBRA');
        $chamados = $this->store->readChamados();

        foreach ($chamados as $ch) {
            if (($ch['cliente_cpf'] ?? '') === $cpf && ($ch['status'] ?? 'aberto') !== 'fechado') {
                return response()->json([
                    'success' => true,
                    'ja_existia' => true,
                    'chamado_id' => $ch['id'],
                ]);
            }
        }

        $contratoId = $this->normalizarContratoId($request->input('contrato_id', $request->session()->get('cliente_contrato_ativo', '')));
        $contratos = $request->session()->get('cliente_contratos', []);
        if (!is_array($contratos)) {
            $contratos = [];
        }
        if (empty($contratos) && $cpf !== '') {
            $contratos = $this->sgp->buscarContratosCliente($cpf);
            if (!empty($contratos)) {
                $request->session()->put('cliente_contratos', $contratos);
            }
        }
        $contrato = $this->contratoPreferencial($contratos, $contratoId);
        if ($contratoId === '') {
            $contratoId = $this->normalizarContratoId($contrato['contratoId'] ?? '');
        }

        $telefone = trim((string) $request->input('cliente_telefone', ''));
        if ($telefone === '' || mb_strtolower($telefone) === 'nao informado') {
            $telefone = $this->extrairTelefoneContrato($contrato);
        }
        if ($telefone === '') {
            $telefone = 'Nao informado';
        }

        $endereco = trim((string) $request->input('cliente_endereco', ''));
        if ($endereco === '' || mb_strtolower($endereco) === 'nao informado') {
            $endereco = $this->extrairEnderecoContrato($contrato);
        }
        if ($endereco === '') {
            $endereco = 'Nao informado';
        }

        $id = 'CH' . time() . random_int(1000, 9999);
        $novo = [
            'id' => $id,
            'tipo' => $tipo,
            'descricao' => $descricao,
            'cliente_nome' => $nome,
            'cliente_cpf' => $cpf,
            'contrato_id' => (int) ($contratoId !== '' ? $contratoId : 0),
            'data_criacao' => now()->format('Y-m-d H:i:s'),
            'status' => 'aberto',
            'cliente_telefone' => $telefone,
            'cliente_endereco' => $endereco,
        ];

        $chamados[$id] = $novo;
        $this->store->writeChamados($chamados);

        $mensagens = $this->store->readMensagens();
        $mensagens[] = [
            'id' => uniqid(),
            'chamado_id' => $id,
            'remetente' => 'cliente',
            'remetente_nome' => 'Voce',
            'tipo' => 'texto',
            'data_envio' => now()->format('Y-m-d H:i:s'),
            'lida' => false,
            'mensagem' => $descricao,
        ];
        $this->store->writeMensagens($mensagens);

        return response()->json(['success' => true, 'chamado_id' => $id]);
    }

    public function chamadoAbertoCliente(Request $request): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'erro' => 'Nao autorizado'], 401);
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');
        if ($cpf === '') {
            return response()->json(['success' => true, 'chamado_id' => null]);
        }

        $chamados = array_values(array_filter(
            $this->store->readChamados(),
            fn ($ch) => (string) ($ch['cliente_cpf'] ?? '') === $cpf && (string) ($ch['status'] ?? 'aberto') !== 'fechado'
        ));
        usort($chamados, fn ($a, $b) => strcmp((string) ($b['data_criacao'] ?? ''), (string) ($a['data_criacao'] ?? '')));

        return response()->json([
            'success' => true,
            'chamado_id' => isset($chamados[0]['id']) ? (string) $chamados[0]['id'] : null,
        ]);
    }

    public function listarChamados(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $chamados = array_values(array_filter(
            $this->store->readChamados(),
            fn ($ch) => ($ch['status'] ?? 'aberto') !== 'fechado'
        ));

        usort($chamados, fn ($a, $b) => strcmp(($b['data_criacao'] ?? ''), ($a['data_criacao'] ?? '')));

        return response()
            ->json(['success' => true, 'chamados' => $chamados])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function listarMensagens(Request $request, string $chamadoId): JsonResponse
    {
        if ($resp = $this->requireAuth($request)) {
            return $resp;
        }

        if (!$this->clientePodeAcessarChamado($request, $chamadoId)) {
            return response()->json(['success' => false, 'erro' => 'Acesso negado'], 403);
        }

        $mensagens = array_values(array_filter(
            $this->store->readMensagens(),
            fn ($m) => ($m['chamado_id'] ?? '') === $chamadoId
        ));

        usort($mensagens, fn ($a, $b) => strcmp(($a['data_envio'] ?? ''), ($b['data_envio'] ?? '')));

        return response()
            ->json(['success' => true, 'mensagens' => $mensagens])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function listarMensagensAtendente(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $mensagens = $this->store->readMensagens();
        usort($mensagens, fn ($a, $b) => strcmp((string) ($a['data_envio'] ?? ''), (string) ($b['data_envio'] ?? '')));

        return response()
            ->json(['success' => true, 'mensagens' => array_values($mensagens)])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    private function cacheKeyDigitando(string $chamadoId, string $lado): string
    {
        return 'digitando:' . $chamadoId . ':' . $lado;
    }

    public function atualizarDigitando(Request $request, string $chamadoId): JsonResponse
    {
        if ($resp = $this->requireAuth($request)) {
            return $resp;
        }

        if (!$this->clientePodeAcessarChamado($request, $chamadoId)) {
            return response()->json(['success' => false, 'erro' => 'Acesso negado'], 403);
        }

        $origemMensagem = $this->resolverRemetente($request);
        if ((bool) ($origemMensagem['invalido'] ?? false)) {
            return response()->json(['success' => false, 'erro' => (string) ($origemMensagem['erro'] ?? 'Sessao invalida')], 401);
        }
        $isAtendente = (bool) ($origemMensagem['is_atendente'] ?? false);
        $lado = $isAtendente ? 'atendente' : 'cliente';
        $nome = $isAtendente
            ? (string) $request->session()->get('atendente_nome', 'Atendente')
            : 'Cliente';
        $digitando = $request->boolean('digitando', true);

        $key = $this->cacheKeyDigitando($chamadoId, $lado);
        if ($digitando) {
            Cache::put($key, [
                'nome' => $nome,
                'ts' => now()->timestamp,
            ], now()->addSeconds(8));
        } else {
            Cache::forget($key);
        }

        return response()->json(['success' => true]);
    }

    public function statusDigitando(Request $request, string $chamadoId): JsonResponse
    {
        if ($resp = $this->requireAuth($request)) {
            return $resp;
        }

        if (!$this->clientePodeAcessarChamado($request, $chamadoId)) {
            return response()->json(['success' => false, 'erro' => 'Acesso negado'], 403);
        }

        $origemMensagem = $this->resolverRemetente($request);
        if ((bool) ($origemMensagem['invalido'] ?? false)) {
            return response()->json(['success' => false, 'erro' => (string) ($origemMensagem['erro'] ?? 'Sessao invalida')], 401);
        }
        $isAtendente = (bool) ($origemMensagem['is_atendente'] ?? false);
        $outroLado = $isAtendente ? 'cliente' : 'atendente';

        $payload = Cache::get($this->cacheKeyDigitando($chamadoId, $outroLado));
        if (!is_array($payload)) {
            return response()->json(['success' => true, 'digitando' => false]);
        }

        $ts = (int) ($payload['ts'] ?? 0);
        if ($ts <= 0 || (now()->timestamp - $ts) > 8) {
            return response()->json(['success' => true, 'digitando' => false]);
        }

        return response()->json([
            'success' => true,
            'digitando' => true,
            'nome' => (string) ($payload['nome'] ?? ($outroLado === 'atendente' ? 'Atendente' : 'Cliente')),
        ]);
    }

    public function listarDigitandoAtendente(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $agora = now()->timestamp;
        $digitando = [];

        foreach ($this->store->readChamados() as $chamado) {
            if ((string) ($chamado['status'] ?? 'aberto') === 'fechado') {
                continue;
            }

            $chamadoId = (string) ($chamado['id'] ?? '');
            if ($chamadoId === '') {
                continue;
            }

            $payload = Cache::get($this->cacheKeyDigitando($chamadoId, 'cliente'));
            if (!is_array($payload)) {
                continue;
            }

            $ts = (int) ($payload['ts'] ?? 0);
            if ($ts <= 0 || ($agora - $ts) > 8) {
                continue;
            }

            $digitando[$chamadoId] = [
                'nome' => (string) ($payload['nome'] ?? 'Cliente'),
            ];
        }

        return response()->json([
            'success' => true,
            'digitando' => $digitando,
        ]);
    }

    public function marcarMensagensLidasAtendente(Request $request, string $chamadoId): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $mensagens = $this->store->readMensagens();
        $alteradas = 0;

        foreach ($mensagens as $i => $msg) {
            if ((string) ($msg['chamado_id'] ?? '') !== $chamadoId) {
                continue;
            }
            if ((string) ($msg['remetente'] ?? '') !== 'cliente') {
                continue;
            }
            if ((bool) ($msg['lida'] ?? false)) {
                continue;
            }

            $mensagens[$i]['lida'] = true;
            $alteradas++;
        }

        if ($alteradas > 0) {
            $this->store->writeMensagens($mensagens);
        }

        return response()->json([
            'success' => true,
            'alteradas' => $alteradas,
        ]);
    }

    public function enviarMensagem(Request $request, string $chamadoId): JsonResponse
    {
        if ($resp = $this->requireAuth($request)) {
            return $resp;
        }

        if (!$this->clientePodeAcessarChamado($request, $chamadoId)) {
            return response()->json(['success' => false, 'erro' => 'Acesso negado'], 403);
        }

        $texto = trim((string) $request->input('mensagem', ''));
        $comando = strtolower(trim((string) $request->input('comando', '')));
        if ($texto === '' && !$request->hasFile('arquivo') && $comando === '') {
            return response()->json(['success' => false, 'erro' => 'Mensagem vazia'], 422);
        }

        $mensagens = $this->store->readMensagens();

        $origemMensagem = $this->resolverRemetente($request);
        if ((bool) ($origemMensagem['invalido'] ?? false)) {
            return response()->json(['success' => false, 'erro' => (string) ($origemMensagem['erro'] ?? 'Sessao invalida')], 401);
        }
        $isAtendente = (bool) ($origemMensagem['is_atendente'] ?? false);
        $remetente = (string) ($origemMensagem['remetente'] ?? 'cliente');
        $remetenteNome = (string) ($origemMensagem['remetente_nome'] ?? 'Voce');

        $msg = [
            'id' => uniqid(),
            'chamado_id' => $chamadoId,
            'remetente' => $remetente,
            'remetente_nome' => $remetenteNome,
            'tipo' => 'texto',
            'data_envio' => now()->format('Y-m-d H:i:s'),
            'lida' => false,
            'mensagem' => $texto,
        ];

        if ($request->hasFile('arquivo')) {
            $file = $request->file('arquivo');
            if (!$file instanceof UploadedFile) {
                return response()->json(['success' => false, 'erro' => 'Arquivo invalido.'], 422);
            }

            $validacao = $this->validarUploadImagemOuPdf($file);
            if (!(bool) ($validacao['ok'] ?? false)) {
                return response()->json(['success' => false, 'erro' => (string) ($validacao['erro'] ?? 'Arquivo invalido.')], 422);
            }
            $ext = (string) ($validacao['ext'] ?? '');
            $name = uniqid('msg_') . ($ext ? ('.' . $ext) : '');
            $file->move($this->store->uploadDir(), $name);

            $msg['tipo'] = 'arquivo';
            $msg['arquivo_nome'] = (string) $file->getClientOriginalName();
            $msg['arquivo_url'] = 'data/uploads/' . $name;
            $msg['arquivo_tipo'] = $ext;
            $msg['mensagem'] = $texto !== '' ? $texto : 'Arquivo enviado';
        }

        if ($isAtendente && in_array($comando, ['boleto', 'pix', 'liberar'], true)) {
            $msg['tipo'] = 'botao';
            $msg['comando_tipo'] = $comando;
            $chamado = $this->getChamadoOrNull($chamadoId);
            if (!is_array($chamado)) {
                $msg['mensagem'] = 'Chamado nao encontrado para executar comando.';
                $msg['comando_texto'] = 'Comando indisponivel';
                $mensagens[] = $msg;
                $this->store->writeMensagens($mensagens);
                return response()->json(['success' => true, 'mensagem' => $msg]);
            }
            $cpfChamado = preg_replace('/\D+/', '', (string) ($chamado['cliente_cpf'] ?? ''));
            $contratoChamado = $this->normalizarContratoId($chamado['contrato_id'] ?? '');
            $faturas = $cpfChamado !== '' ? $this->sgp->listarFaturasAbertas($cpfChamado) : [];
            $fatura = $this->faturaPrioritaria($faturas, $contratoChamado);

            if ($comando === 'boleto') {
                if (is_array($fatura) && !empty($fatura['link'])) {
                    $venc = $this->dataBr((string) ($fatura['dataVencimento'] ?? ''));
                    $valor = (float) ($fatura['valorCorrigido'] ?? $fatura['valor'] ?? 0);
                    $msg['mensagem'] = "Fatura em aberto\nVencimento: {$venc}\nValor: R$ " . $this->moedaBr($valor);
                    $msg['comando_texto'] = 'Visualizar Boleto';
                    $msg['comando_url'] = (string) $fatura['link'];
                } else {
                    $msg['mensagem'] = 'Nao foi possivel gerar boleto no momento.';
                    $codigo = is_array($fatura) ? $this->extrairCodigoBarras($fatura) : '';
                    if ($codigo !== '') {
                        $msg['comando_texto'] = 'Copiar Codigo de Barras';
                        $msg['comando_url'] = $codigo;
                    } else {
                        $msg['comando_texto'] = 'Boleto indisponivel';
                    }
                }
            }

            if ($comando === 'pix') {
                $codigoPix = is_array($fatura) ? trim((string) ($fatura['codigoPix'] ?? '')) : '';
                if ($codigoPix !== '') {
                    $venc = $this->dataBr((string) ($fatura['dataVencimento'] ?? ''));
                    $valor = (float) ($fatura['valorCorrigido'] ?? $fatura['valor'] ?? 0);
                    $msg['mensagem'] = "Codigo PIX da fatura\nVencimento: {$venc}\nValor: R$ " . $this->moedaBr($valor);
                    $msg['comando_texto'] = 'Copiar Codigo PIX';
                    $msg['comando_url'] = $codigoPix;
                } else {
                    $msg['mensagem'] = 'PIX indisponivel para este contrato no momento.';
                    $msg['comando_texto'] = 'PIX indisponivel';
                }
            }

            if ($comando === 'liberar') {
                $cpf = $chamado['cliente_cpf'] ?? '';
                $contrato = (string) ($chamado['contrato_id'] ?? 0);

                $liberacoes = $this->store->readLiberacoes();
                $chave = $cpf . '_' . $contrato;
                $jaNoMes = false;
                foreach (($liberacoes[$chave] ?? []) as $lib) {
                    if (str_starts_with((string) ($lib['data'] ?? ''), now()->format('Y-m'))) {
                        $jaNoMes = true;
                        break;
                    }
                }

                if ($jaNoMes) {
                    $msg['mensagem'] = 'Cliente ja utilizou liberacao neste mes.';
                } else {
                    $protocolo = now()->format('ymdHis') . random_int(10, 99);
                    $liberacoes[$chave][] = [
                        'data' => now()->format('Y-m-d H:i:s'),
                        'protocolo' => $protocolo,
                    ];
                    $this->store->writeLiberacoes($liberacoes);
                    $msg['mensagem'] = 'Liberacao executada com sucesso.';
                    $msg['comando_texto'] = 'Protocolo: ' . $protocolo;
                }
            }
        }

        $mensagens[] = $msg;
        $this->store->writeMensagens($mensagens);

        return response()->json(['success' => true, 'mensagem' => $msg]);
    }

    public function excluirMensagem(Request $request, string $mensagemId): JsonResponse
    {
        if ($resp = $this->requireAuth($request)) {
            return $resp;
        }

        $mensagens = $this->store->readMensagens();
        $index = null;
        $msg = null;
        foreach ($mensagens as $i => $m) {
            if (($m['id'] ?? '') === $mensagemId) {
                $index = $i;
                $msg = $m;
                break;
            }
        }

        if ($index === null || !$msg) {
            return response()->json(['success' => false, 'erro' => 'Mensagem nao encontrada'], 404);
        }

        if (!$this->clientePodeAcessarChamado($request, (string) ($msg['chamado_id'] ?? ''))) {
            return response()->json(['success' => false, 'erro' => 'Acesso negado'], 403);
        }

        $origemMensagem = $this->resolverRemetente($request);
        if ((bool) ($origemMensagem['invalido'] ?? false)) {
            return response()->json(['success' => false, 'erro' => (string) ($origemMensagem['erro'] ?? 'Sessao invalida')], 401);
        }
        $isAtendente = (bool) ($origemMensagem['is_atendente'] ?? false);
        $pode = $isAtendente
            ? (($msg['remetente'] ?? '') !== 'cliente')
            : (($msg['remetente'] ?? '') === 'cliente');

        if (!$pode) {
            return response()->json(['success' => false, 'erro' => 'Sem permissao para apagar'], 403);
        }

        $mensagens[$index]['apagada'] = true;
        $mensagens[$index]['mensagem'] = null;
        $mensagens[$index]['arquivo_nome'] = null;
        $mensagens[$index]['arquivo_url'] = null;
        $mensagens[$index]['arquivo_tipo'] = null;
        $mensagens[$index]['comando_tipo'] = null;
        $mensagens[$index]['comando_url'] = null;
        $mensagens[$index]['comando_texto'] = null;
        $mensagens[$index]['tipo'] = 'texto';

        $this->store->writeMensagens($mensagens);

        return response()->json(['success' => true]);
    }

    public function encerrarChamado(Request $request, string $chamadoId): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $chamados = $this->store->readChamados();
        $chamado = $chamados[$chamadoId] ?? null;
        if (!$chamado) {
            return response()->json(['success' => false, 'erro' => 'Chamado nao encontrado'], 404);
        }

        $mensagens = $this->store->readMensagens();
        $mensagensChamado = array_values(array_filter(
            $mensagens,
            fn ($m) => ($m['chamado_id'] ?? '') === $chamadoId
        ));

        $cpf = (string) ($chamado['cliente_cpf'] ?? '');
        $historico = $this->store->readHistorico();
        $clienteHist = $historico[$cpf] ?? [
            'cliente_cpf' => $cpf,
            'cliente_nome' => (string) ($chamado['cliente_nome'] ?? 'Cliente'),
            'cliente_telefone' => (string) ($chamado['cliente_telefone'] ?? ''),
            'cliente_endereco' => (string) ($chamado['cliente_endereco'] ?? ''),
            'atendimentos' => [],
            'total_atendimentos' => 0,
            'ultimo_contato' => null,
        ];

        array_unshift($clienteHist['atendimentos'], [
            'id' => 'HIS_' . uniqid(),
            'chamado_id' => $chamadoId,
            'tipo' => (string) ($chamado['tipo'] ?? 'Outros'),
            'descricao_inicial' => (string) ($chamado['descricao'] ?? ''),
            'data_criacao' => (string) ($chamado['data_criacao'] ?? now()->format('Y-m-d H:i:s')),
            'data_encerramento' => now()->format('Y-m-d H:i:s'),
            'mensagens' => $mensagensChamado,
            'total_mensagens' => count($mensagensChamado),
        ]);

        $clienteHist['total_atendimentos'] = count($clienteHist['atendimentos']);
        $clienteHist['ultimo_contato'] = now()->format('Y-m-d H:i:s');
        $historico[$cpf] = $clienteHist;

        unset($chamados[$chamadoId]);
        $mensagens = array_values(array_filter(
            $mensagens,
            fn ($m) => ($m['chamado_id'] ?? '') !== $chamadoId
        ));

        $this->store->writeHistorico($historico);
        $this->store->writeChamados($chamados);
        $this->store->writeMensagens($mensagens);

        return response()->json(['success' => true]);
    }

    public function enviarCampanha(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $texto = trim((string) $request->input('mensagem', ''));
        if ($texto === '') {
            return response()->json(['success' => false, 'erro' => 'Mensagem obrigatoria'], 422);
        }

        $arquivoUrl = null;
        if ($request->hasFile('arquivo')) {
            $file = $request->file('arquivo');
            if (!$file instanceof UploadedFile) {
                return response()->json(['success' => false, 'erro' => 'Arquivo invalido.'], 422);
            }

            $validacao = $this->validarUploadImagemOuPdf($file);
            if (!(bool) ($validacao['ok'] ?? false)) {
                return response()->json(['success' => false, 'erro' => (string) ($validacao['erro'] ?? 'Arquivo invalido.')], 422);
            }
            $ext = (string) ($validacao['ext'] ?? '');
            $name = uniqid('campanha_') . ($ext ? ('.' . $ext) : '');
            $file->move($this->store->uploadDir(), $name);
            $arquivoUrl = 'data/uploads/' . $name;
        }

        $notificacoes = $this->store->readNotificacoes();
        $id = 'notif_' . uniqid();

        $cpfs = [];
        foreach ($this->store->readChamados() as $ch) {
            $cpf = (string) ($ch['cliente_cpf'] ?? '');
            if ($cpf !== '') {
                $cpfs[$cpf] = ['lida' => false, 'data_leitura' => null];
            }
        }
        foreach ($this->store->readHistorico() as $cpf => $hist) {
            $clean = preg_replace('/\D+/', '', (string) $cpf);
            if ($clean !== '' && !isset($cpfs[$clean])) {
                $cpfs[$clean] = ['lida' => false, 'data_leitura' => null];
            }
        }

        array_unshift($notificacoes, [
            'id' => $id,
            'titulo' => 'Nova mensagem da VOLFIBRA',
            'mensagem' => $texto,
            'arquivo_url' => $arquivoUrl,
            'remetente' => 'atendente',
            'remetente_nome' => (string) $request->session()->get('atendente_nome', 'Atendente'),
            'data_envio' => now()->format('Y-m-d H:i:s'),
            'global' => true,
            'leituras' => $cpfs,
            'excluidas' => new \stdClass(),
        ]);

        $this->store->writeNotificacoes($notificacoes);

        $cpfAlvos = array_keys($cpfs);
        if (!empty($cpfAlvos)) {
            $subscriptions = DB::table('push_subscriptions')
                ->whereIn('cliente_cpf', $cpfAlvos)
                ->where('is_active', true)
                ->get()
                ->all();

            $pushResultado = $this->webPush->sendToRows($subscriptions, [
                'title' => 'Nova mensagem da VoLFibra',
                'body' => substr($texto, 0, 160),
                'url' => '/portal-cliente/painel-modern.php',
                'tag' => 'portal-cliente-campanha',
                'source' => 'campanha',
            ]);

            if (!(bool) ($pushResultado['success'] ?? false)) {
                Log::warning('Falha no envio de push para campanha', $pushResultado);
            }
        }

        return response()->json(['success' => true, 'campanha_id' => $id]);
    }

    public function listarCampanhas(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $cacheNomes = $this->catalogoClientesPorCpf();
        $campanhas = [];
        foreach ($this->store->readNotificacoes() as $n) {
            $leituras = is_array($n['leituras'] ?? null) ? $n['leituras'] : [];
            $visualizadas = count(array_filter($leituras, fn ($l) => (bool) ($l['lida'] ?? false)));
            $campanhas[] = [
                'id' => $n['id'],
                'titulo' => $n['titulo'] ?? '',
                'mensagem' => $n['mensagem'] ?? '',
                'arquivo_url' => $n['arquivo_url'] ?? null,
                'data_envio' => $n['data_envio'] ?? null,
                'visualizadas' => $visualizadas,
                'total' => count($leituras),
                'destinatarios' => $this->montarDestinatariosCampanha($leituras, $cacheNomes),
                'remetente' => $n['remetente'] ?? 'atendente',
                'remetente_nome' => $n['remetente_nome'] ?? 'Atendente',
            ];
        }

        return response()->json(['success' => true, 'campanhas' => $campanhas]);
    }

    public function obterCampanha(Request $request, string $campanhaId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        foreach ($this->store->readNotificacoes() as $n) {
            if ((string) ($n['id'] ?? '') === $campanhaId) {
                return response()->json([
                    'success' => true,
                    'campanha' => [
                        'id' => $n['id'],
                        'titulo' => $n['titulo'] ?? '',
                        'mensagem' => $n['mensagem'] ?? '',
                        'arquivo_url' => $n['arquivo_url'] ?? null,
                        'data_envio' => $n['data_envio'] ?? null,
                    ],
                ]);
            }
        }

        return response()->json(['success' => false, 'erro' => 'Campanha nao encontrada'], 404);
    }

    public function editarCampanha(Request $request, string $campanhaId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $texto = trim((string) $request->input('mensagem', ''));
        if ($texto === '') {
            return response()->json(['success' => false, 'erro' => 'Mensagem obrigatoria'], 422);
        }

        $notificacoes = $this->store->readNotificacoes();
        $atualizada = false;
        foreach ($notificacoes as &$n) {
            if ((string) ($n['id'] ?? '') === $campanhaId) {
                $n['mensagem'] = $texto;
                $atualizada = true;
                break;
            }
        }
        unset($n);

        if (!$atualizada) {
            return response()->json(['success' => false, 'erro' => 'Campanha nao encontrada'], 404);
        }

        $this->store->writeNotificacoes($notificacoes);

        return response()->json(['success' => true]);
    }

    public function excluirCampanha(Request $request, string $campanhaId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $existente = null;
        $notificacoes = array_values(array_filter(
            $this->store->readNotificacoes(),
            function ($n) use ($campanhaId, &$existente) {
                $isMatch = (string) ($n['id'] ?? '') === $campanhaId;
                if ($isMatch && is_array($n)) {
                    $existente = $n;
                }
                return !$isMatch;
            }
        ));

        if ($existente === null) {
            return response()->json(['success' => false, 'erro' => 'Campanha nao encontrada'], 404);
        }

        $this->store->writeNotificacoes($notificacoes);
        $this->limparUploadsOrfaos([(string) ($existente['arquivo_url'] ?? '')]);

        return response()->json(['success' => true]);
    }

    public function excluirCampanhasAutomaticas(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $arquivosParaLimpar = [];
        $notificacoes = array_values(array_filter(
            $this->store->readNotificacoes(),
            function ($n) use (&$arquivosParaLimpar) {
                $remetente = (string) ($n['remetente'] ?? 'atendente');
                if ($remetente === 'sistema') {
                    $arquivosParaLimpar[] = (string) ($n['arquivo_url'] ?? '');
                    return false;
                }
                return true;
            }
        ));

        $this->store->writeNotificacoes($notificacoes);
        $this->limparUploadsOrfaos($arquivosParaLimpar);

        return response()->json(['success' => true]);
    }

    public function excluirAtendimentoHistorico(Request $request, string $atendimentoId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $historico = $this->store->readHistorico();
        $removido = false;
        $uploadsCandidatos = [];

        foreach ($historico as $cpf => $cliente) {
            $atendimentos = is_array($cliente['atendimentos'] ?? null) ? $cliente['atendimentos'] : [];
            $removidoNoCliente = false;
            $novo = array_values(array_filter($atendimentos, function ($atendimento) use ($atendimentoId, &$removido, &$uploadsCandidatos) {
                $id = (string) ($atendimento['id'] ?? '');
                $chamadoId = (string) ($atendimento['chamado_id'] ?? '');
                $deveRemover = $id === $atendimentoId || $chamadoId === $atendimentoId;
                if ($deveRemover) {
                    $removido = true;
                    if (is_array($atendimento)) {
                        $uploadsCandidatos = array_merge($uploadsCandidatos, $this->coletarUploadsDeAtendimentos([$atendimento]));
                    }
                    return false;
                }
                return true;
            }));

            if (count($novo) !== count($atendimentos)) {
                $removidoNoCliente = true;
            }

            if (!$removidoNoCliente) {
                continue;
            }

            if (empty($novo)) {
                unset($historico[$cpf]);
                continue;
            }

            $historico[$cpf]['atendimentos'] = $novo;
            $historico[$cpf]['total_atendimentos'] = count($novo);
            $historico[$cpf]['ultimo_contato'] = (string) ($novo[0]['data_encerramento'] ?? $novo[0]['data_criacao'] ?? now()->format('Y-m-d H:i:s'));
        }

        if (!$removido) {
            return response()->json(['success' => false, 'erro' => 'Atendimento nao encontrado'], 404);
        }

        $this->store->writeHistorico($historico);
        $this->limparUploadsOrfaos($uploadsCandidatos);
        return response()->json(['success' => true]);
    }

    public function excluirHistoricoCliente(Request $request, string $cpf): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $cpfLimpo = preg_replace('/\D+/', '', (string) $cpf);
        if ($cpfLimpo === '') {
            return response()->json(['success' => false, 'erro' => 'CPF invalido'], 422);
        }

        $historico = $this->store->readHistorico();
        $chaveEncontrada = null;
        $cliente = null;
        foreach ($historico as $chave => $item) {
            $normalizado = preg_replace('/\D+/', '', (string) ($item['cliente_cpf'] ?? $chave));
            if ($normalizado === $cpfLimpo) {
                $chaveEncontrada = $chave;
                $cliente = is_array($item) ? $item : null;
                break;
            }
        }

        if ($chaveEncontrada === null || $cliente === null) {
            return response()->json(['success' => false, 'erro' => 'Historico do cliente nao encontrado'], 404);
        }

        $uploadsCandidatos = $this->coletarUploadsDeAtendimentos((array) ($cliente['atendimentos'] ?? []));

        unset($historico[$chaveEncontrada]);
        $this->store->writeHistorico($historico);
        $this->limparUploadsOrfaos($uploadsCandidatos);

        return response()->json(['success' => true]);
    }

    public function buscarLoginSgp(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->query('cpf', ''));
        $contratoId = $this->normalizarContratoId($request->query('contrato_id', ''));
        if ($cpf === '') {
            return response()->json(['success' => true, 'login' => '', 'telefone' => '', 'endereco' => '']);
        }

        $contratos = $this->sgp->buscarContratosCliente($cpf);
        $login = $this->extrairLoginSgpDeContratos($contratos);
        $contrato = $this->contratoPreferencial($contratos, $contratoId);
        $telefone = $this->extrairTelefoneContrato($contrato);
        $endereco = $this->extrairEnderecoContrato($contrato);

        return response()->json([
            'success' => true,
            'login' => $login,
            'telefone' => $telefone,
            'endereco' => $endereco,
        ]);
    }

    private function montarDestinatariosCampanha(array $leituras, array &$cacheNomes): array
    {
        $destinatarios = [];

        foreach ($leituras as $cpf => $leitura) {
            $cpfLimpo = preg_replace('/\D+/', '', (string) $cpf) ?? '';
            if ($cpfLimpo === '') {
                continue;
            }

            $destinatarios[] = [
                'cpf' => $cpfLimpo,
                'nome' => $this->resolverNomeClientePorCpf($cpfLimpo, $cacheNomes),
                'lida' => (bool) ((is_array($leitura) ? ($leitura['lida'] ?? false) : false)),
                'data_leitura' => is_array($leitura) ? ($leitura['data_leitura'] ?? null) : null,
            ];
        }

        usort($destinatarios, fn ($a, $b) => strcasecmp((string) ($a['nome'] ?? ''), (string) ($b['nome'] ?? '')));

        return $destinatarios;
    }

    private function catalogoClientesPorCpf(): array
    {
        $cache = [];

        foreach ($this->store->readChamados() as $chamado) {
            $cpf = preg_replace('/\D+/', '', (string) ($chamado['cliente_cpf'] ?? '')) ?? '';
            $nome = trim((string) ($chamado['cliente_nome'] ?? ''));
            if ($cpf !== '' && $nome !== '' && !isset($cache[$cpf])) {
                $cache[$cpf] = $nome;
            }
        }

        foreach ($this->store->readHistorico() as $cpfKey => $cliente) {
            $cpf = preg_replace('/\D+/', '', (string) ($cliente['cliente_cpf'] ?? $cpfKey)) ?? '';
            $nome = trim((string) ($cliente['cliente_nome'] ?? ''));
            if ($cpf !== '' && $nome !== '' && !isset($cache[$cpf])) {
                $cache[$cpf] = $nome;
            }
        }

        return $cache;
    }

    private function resolverNomeClientePorCpf(string $cpf, array &$cacheNomes): string
    {
        if (isset($cacheNomes[$cpf]) && trim((string) $cacheNomes[$cpf]) !== '') {
            return (string) $cacheNomes[$cpf];
        }

        $nome = '';
        try {
            $contratos = $this->sgp->buscarContratosCliente($cpf);
            $nome = trim((string) ($contratos[0]['razaoSocial'] ?? ''));
        } catch (\Throwable $e) {
            Log::warning('Falha ao resolver nome do destinatario da campanha', [
                'cpf' => $cpf,
                'erro' => $e->getMessage(),
            ]);
        }

        if ($nome === '') {
            $nome = 'Cliente';
        }

        $cacheNomes[$cpf] = $nome;

        return $nome;
    }

    public function buscarStatusMikrotik(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $login = trim((string) $request->query('login', ''));
        if ($login === '') {
            return response()->json(['success' => false, 'erro' => 'Login nao informado'], 422);
        }

        $servers = array_values(array_filter(
            $this->store->readMikrotikServers(),
            fn ($srv) => (bool) ($srv['ativo'] ?? true)
        ));

        if (empty($servers)) {
            return response()->json([
                'success' => true,
                'login' => $login,
                'status' => 'sem_servidores',
                'mensagem' => 'Nenhum servidor MikroTik configurado',
            ]);
        }

        foreach ($servers as $srv) {
            $ip = trim((string) ($srv['ip'] ?? ''));
            $porta = (int) ($srv['port'] ?? 22);
            $usuario = (string) ($srv['usuario'] ?? '');
            $senha = (string) ($srv['senha'] ?? '');

            if ($ip === '' || $usuario === '' || $senha === '') {
                continue;
            }

            try {
                $ssh = new SSH2($ip, $porta > 0 ? $porta : 22);
                $ssh->setTimeout(4);
                if (!$ssh->login($usuario, $senha)) {
                    continue;
                }

                $output = (string) $ssh->exec('/ppp active print terse');
                $linhas = preg_split('/\r\n|\r|\n/', $output) ?: [];
                foreach ($linhas as $linha) {
                    if (stripos($linha, $login) === false) {
                        continue;
                    }

                    preg_match('/name=([^\s]+)/', $linha, $nameMatch);
                    $foundName = (string) ($nameMatch[1] ?? '');
                    if ($foundName === '' || strcasecmp($foundName, $login) !== 0) {
                        continue;
                    }

                    preg_match('/uptime=([^\s]+)/', $linha, $uptimeMatch);
                    preg_match('/address=([^\s]+)/', $linha, $ipMatch);
                    preg_match('/caller-id=([^\s]+)/', $linha, $callerMatch);

                    $uptimeRaw = (string) ($uptimeMatch[1] ?? '');

                    return response()->json([
                        'success' => true,
                        'login' => $foundName,
                        'status' => 'conectado',
                        'servidor' => (string) ($srv['nome'] ?? 'Servidor'),
                        'ip' => (string) ($ipMatch[1] ?? ''),
                        'uptime_raw' => $uptimeRaw,
                        'uptime_formatado' => $this->formatarUptimeMikrotik($uptimeRaw),
                        'caller_id' => (string) ($callerMatch[1] ?? ''),
                    ]);
                }
            } catch (\Throwable $e) {
                report($e);
                continue;
            }
        }

        return response()->json([
            'success' => true,
            'login' => $login,
            'status' => 'desconectado',
            'mensagem' => 'Cliente nao encontrado em nenhum servidor',
        ]);
    }

    public function alterarSenhaAtendente(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendente($request)) {
            return $resp;
        }

        $senhaAtual = (string) $request->input('senha_atual', '');
        $novaSenha = (string) $request->input('nova_senha', '');
        $confirmar = (string) $request->input('confirmar_senha', '');
        if ($senhaAtual === '' || $novaSenha === '' || $confirmar === '') {
            return response()->json(['success' => false, 'erro' => 'Preencha todos os campos.'], 422);
        }

        if ($novaSenha !== $confirmar) {
            return response()->json(['success' => false, 'erro' => 'As senhas nao coincidem.'], 422);
        }

        if (strlen($novaSenha) < 6) {
            return response()->json(['success' => false, 'erro' => 'A nova senha deve ter pelo menos 6 caracteres.'], 422);
        }

        $idLogado = (int) $request->session()->get('atendente_id', 0);
        $atendentes = $this->readAtendentes();
        $atualizou = false;

        foreach ($atendentes as &$at) {
            if ((int) ($at['id'] ?? 0) !== $idLogado) {
                continue;
            }

            $hash = (string) ($at['senha_hash'] ?? '');
            if ($hash === '' || !password_verify($senhaAtual, $hash)) {
                return response()->json(['success' => false, 'erro' => 'Senha atual incorreta.'], 422);
            }

            $at['senha_hash'] = password_hash($novaSenha, PASSWORD_BCRYPT);
            $atualizou = true;
            break;
        }
        unset($at);

        if (!$atualizou) {
            return response()->json(['success' => false, 'erro' => 'Usuario nao encontrado.'], 404);
        }

        $this->writeAtendentes($atendentes);
        return response()->json(['success' => true]);
    }

    private function normalizarTelefoneWhatsapp(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (!is_string($digits) || $digits === '') {
            return '';
        }

        if (strlen($digits) === 11) {
            return '55' . $digits;
        }

        if ((strlen($digits) === 12 || strlen($digits) === 13) && str_starts_with($digits, '55')) {
            return $digits;
        }

        return '';
    }

    public function obterConfiguracoesSeguranca(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        return response()->json([
            'success' => true,
            'security_whatsapp_phone' => (string) $this->store->getSetting('security_whatsapp_phone', ''),
        ]);
    }

    public function salvarConfiguracoesSeguranca(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $phoneRaw = trim((string) $request->input('security_whatsapp_phone', ''));
        if ($phoneRaw === '') {
            $this->store->setSetting('security_whatsapp_phone', '');
            return response()->json(['success' => true, 'security_whatsapp_phone' => '']);
        }

        $normalized = $this->normalizarTelefoneWhatsapp($phoneRaw);
        if ($normalized === '') {
            return response()->json([
                'success' => false,
                'erro' => 'Numero invalido. Use formato brasileiro com DDD (ex.: 73999998888).',
            ], 422);
        }

        $this->store->setSetting('security_whatsapp_phone', $normalized);
        return response()->json(['success' => true, 'security_whatsapp_phone' => $normalized]);
    }

    public function testarAlertaSegurancaWhatsapp(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $phone = trim((string) $this->store->getSetting('security_whatsapp_phone', ''));
        if ($phone === '') {
            return response()->json([
                'success' => false,
                'erro' => 'Configure primeiro um telefone para alertas de seguranca.',
            ], 422);
        }

        $mensagem = implode("\n", [
            'TESTE DE ALERTA - PORTAL CLIENTE',
            'Este e um teste manual de notificacao de seguranca.',
            'Data/Hora: ' . now()->format('d/m/Y H:i:s'),
            'Usuario: ' . (string) $request->session()->get('atendente_nome', 'Administrador'),
        ]);

        $send = WasenderService::sendMessage($phone, $mensagem);
        Log::channel('security')->info('Teste manual de alerta WhatsApp', [
            'phone_masked' => substr(preg_replace('/\d(?=\d{3})/', '*', $phone), 0, 20),
            'send_ok' => (bool) ($send['ok'] ?? false),
            'send_error' => (string) ($send['error'] ?? ''),
            'http_status' => $send['http_status'] ?? null,
        ]);

        if (!(bool) ($send['ok'] ?? false)) {
            return response()->json([
                'success' => false,
                'erro' => (string) ($send['error'] ?? 'Falha ao enviar teste de alerta pelo WhatsApp.'),
            ], 500);
        }

        return response()->json(['success' => true]);
    }

    public function listarUsuariosAtendente(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $atendentes = array_map(function ($at) {
            return [
                'id' => (int) ($at['id'] ?? 0),
                'nome' => (string) ($at['nome'] ?? ''),
                'login' => (string) ($at['login'] ?? ''),
                'role' => (string) ($at['role'] ?? 'atendente'),
                'ativo' => (int) ($at['ativo'] ?? 1) === 1,
                'criado_em' => (string) ($at['criado_em'] ?? now()->format('Y-m-d H:i:s')),
            ];
        }, $this->readAtendentes());

        usort($atendentes, fn ($a, $b) => ($a['id'] <=> $b['id']));

        return response()->json(['success' => true, 'usuarios' => $atendentes]);
    }

    public function criarUsuarioAtendente(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $nome = trim((string) $request->input('nome', ''));
        $login = trim((string) $request->input('login', ''));
        $senha = (string) $request->input('senha', '');
        $role = trim((string) $request->input('role', 'atendente'));

        if ($nome === '' || $login === '' || $senha === '') {
            return response()->json(['success' => false, 'erro' => 'Preencha todos os campos.'], 422);
        }

        if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $login)) {
            return response()->json(['success' => false, 'erro' => 'Login invalido. Use apenas letras, numeros e _.'], 422);
        }

        $atendentes = $this->readAtendentes();
        foreach ($atendentes as $at) {
            if (strcasecmp((string) ($at['login'] ?? ''), $login) === 0) {
                return response()->json(['success' => false, 'erro' => 'Este login ja esta em uso.'], 422);
            }
        }

        $novoId = empty($atendentes) ? 1 : (max(array_map(fn ($at) => (int) ($at['id'] ?? 0), $atendentes)) + 1);
        $atendentes[] = [
            'id' => $novoId,
            'nome' => $nome,
            'login' => $login,
            'senha_hash' => password_hash($senha, PASSWORD_BCRYPT),
            'role' => in_array($role, ['admin', 'atendente'], true) ? $role : 'atendente',
            'ativo' => 1,
            'criado_em' => now()->format('Y-m-d H:i:s'),
        ];

        $this->writeAtendentes($atendentes);
        return response()->json(['success' => true]);
    }

    public function editarUsuarioAtendente(Request $request, string $userId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $id = (int) $userId;
        $nome = trim((string) $request->input('nome', ''));
        $login = trim((string) $request->input('login', ''));
        $senha = (string) $request->input('senha', '');
        $role = trim((string) $request->input('role', 'atendente'));

        if ($id <= 0 || $nome === '' || $login === '') {
            return response()->json(['success' => false, 'erro' => 'Dados invalidos.'], 422);
        }

        $atendentes = $this->readAtendentes();
        foreach ($atendentes as $at) {
            if ((int) ($at['id'] ?? 0) !== $id && strcasecmp((string) ($at['login'] ?? ''), $login) === 0) {
                return response()->json(['success' => false, 'erro' => 'Este login ja esta em uso.'], 422);
            }
        }

        $ok = false;
        foreach ($atendentes as &$at) {
            if ((int) ($at['id'] ?? 0) !== $id) {
                continue;
            }
            $at['nome'] = $nome;
            $at['login'] = $login;
            $at['role'] = in_array($role, ['admin', 'atendente'], true) ? $role : 'atendente';
            if ($senha !== '') {
                $at['senha_hash'] = password_hash($senha, PASSWORD_BCRYPT);
            }
            $ok = true;
            break;
        }
        unset($at);

        if (!$ok) {
            return response()->json(['success' => false, 'erro' => 'Usuario nao encontrado.'], 404);
        }

        $this->writeAtendentes($atendentes);
        return response()->json(['success' => true]);
    }

    public function alternarUsuarioAtendente(Request $request, string $userId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $id = (int) $userId;
        $idLogado = (int) $request->session()->get('atendente_id', 0);
        if ($id === $idLogado) {
            return response()->json(['success' => false, 'erro' => 'Voce nao pode alterar o proprio status.'], 422);
        }

        $atendentes = $this->readAtendentes();
        $ok = false;
        foreach ($atendentes as &$at) {
            if ((int) ($at['id'] ?? 0) !== $id) {
                continue;
            }
            $at['ativo'] = ((int) ($at['ativo'] ?? 1) === 1) ? 0 : 1;
            $ok = true;
            break;
        }
        unset($at);

        if (!$ok) {
            return response()->json(['success' => false, 'erro' => 'Usuario nao encontrado.'], 404);
        }

        $this->writeAtendentes($atendentes);
        return response()->json(['success' => true]);
    }

    public function excluirUsuarioAtendente(Request $request, string $userId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $id = (int) $userId;
        $idLogado = (int) $request->session()->get('atendente_id', 0);
        if ($id === $idLogado) {
            return response()->json(['success' => false, 'erro' => 'Voce nao pode excluir a propria conta.'], 422);
        }

        $atendentes = $this->readAtendentes();
        $antes = count($atendentes);
        $atendentes = array_values(array_filter($atendentes, fn ($at) => (int) ($at['id'] ?? 0) !== $id));
        if (count($atendentes) === $antes) {
            return response()->json(['success' => false, 'erro' => 'Usuario nao encontrado.'], 404);
        }

        $this->writeAtendentes($atendentes);
        return response()->json(['success' => true]);
    }

    public function listarServidoresMikrotik(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $servers = array_map(function ($s) {
            return [
                'id' => (int) ($s['id'] ?? 0),
                'nome' => (string) ($s['nome'] ?? ''),
                'ip' => (string) ($s['ip'] ?? ''),
                'port' => (int) ($s['port'] ?? 22),
                'usuario' => (string) ($s['usuario'] ?? ''),
                'ativo' => (bool) ($s['ativo'] ?? true),
            ];
        }, $this->store->readMikrotikServers());

        usort($servers, fn ($a, $b) => ($a['id'] <=> $b['id']));

        return response()->json(['success' => true, 'servers' => $servers]);
    }

    public function criarServidorMikrotik(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $nome = trim((string) $request->input('nome', ''));
        $ip = trim((string) $request->input('ip', ''));
        $port = (int) $request->input('port', 22);
        $usuario = trim((string) $request->input('usuario', ''));
        $senha = (string) $request->input('senha', '');

        if ($nome === '' || $ip === '' || $usuario === '' || $senha === '') {
            return response()->json(['success' => false, 'erro' => 'Preencha todos os campos do servidor.'], 422);
        }

        $servers = $this->store->readMikrotikServers();
        $novoId = empty($servers) ? 1 : (max(array_map(fn ($s) => (int) ($s['id'] ?? 0), $servers)) + 1);
        $servers[] = [
            'id' => $novoId,
            'nome' => $nome,
            'ip' => $ip,
            'port' => $port > 0 ? $port : 22,
            'usuario' => $usuario,
            'senha' => $senha,
            'ativo' => true,
        ];

        $this->store->writeMikrotikServers($servers);
        return response()->json(['success' => true]);
    }

    public function editarServidorMikrotik(Request $request, string $serverId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $id = (int) $serverId;
        $nome = trim((string) $request->input('nome', ''));
        $ip = trim((string) $request->input('ip', ''));
        $port = (int) $request->input('port', 22);
        $usuario = trim((string) $request->input('usuario', ''));
        $senha = (string) $request->input('senha', '');

        if ($id <= 0 || $nome === '' || $ip === '' || $usuario === '') {
            return response()->json(['success' => false, 'erro' => 'Dados do servidor invalidos.'], 422);
        }

        $servers = $this->store->readMikrotikServers();
        $ok = false;
        foreach ($servers as &$srv) {
            if ((int) ($srv['id'] ?? 0) !== $id) {
                continue;
            }
            $srv['nome'] = $nome;
            $srv['ip'] = $ip;
            $srv['port'] = $port > 0 ? $port : 22;
            $srv['usuario'] = $usuario;
            if ($senha !== '') {
                $srv['senha'] = $senha;
            }
            $ok = true;
            break;
        }
        unset($srv);

        if (!$ok) {
            return response()->json(['success' => false, 'erro' => 'Servidor nao encontrado.'], 404);
        }

        $this->store->writeMikrotikServers($servers);
        return response()->json(['success' => true]);
    }

    public function alternarServidorMikrotik(Request $request, string $serverId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $id = (int) $serverId;
        $servers = $this->store->readMikrotikServers();
        $ok = false;
        foreach ($servers as &$srv) {
            if ((int) ($srv['id'] ?? 0) !== $id) {
                continue;
            }
            $srv['ativo'] = !((bool) ($srv['ativo'] ?? true));
            $ok = true;
            break;
        }
        unset($srv);

        if (!$ok) {
            return response()->json(['success' => false, 'erro' => 'Servidor nao encontrado.'], 404);
        }

        $this->store->writeMikrotikServers($servers);
        return response()->json(['success' => true]);
    }

    public function excluirServidorMikrotik(Request $request, string $serverId): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $id = (int) $serverId;
        $servers = $this->store->readMikrotikServers();
        $antes = count($servers);
        $servers = array_values(array_filter($servers, fn ($srv) => (int) ($srv['id'] ?? 0) !== $id));
        if (count($servers) === $antes) {
            return response()->json(['success' => false, 'erro' => 'Servidor nao encontrado.'], 404);
        }

        $this->store->writeMikrotikServers($servers);
        return response()->json(['success' => true]);
    }

    public function listarNotificacoesCliente(Request $request): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito ao cliente'], 403);
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $lista = [];
        foreach ($this->store->readNotificacoes() as $n) {
            $excluidas = is_array($n['excluidas'] ?? null) ? $n['excluidas'] : [];
            if (($excluidas[$cpf] ?? false) === true) {
                continue;
            }

            $leituras = is_array($n['leituras'] ?? null) ? $n['leituras'] : [];
            $global = (bool) ($n['global'] ?? true);

            // Notificacao segmentada: se existir mapa de leituras e este CPF
            // nao estiver nele, nao deve aparecer no sininho deste cliente.
            if (!empty($leituras) && !array_key_exists($cpf, $leituras)) {
                continue;
            }

            // Notificacao explicitamente nao-global sem destinacao para o CPF.
            if (!$global && empty($leituras)) {
                continue;
            }

            $leitura = $leituras[$cpf] ?? ['lida' => false, 'data_leitura' => null];
            $n['lida'] = (bool) ($leitura['lida'] ?? false);
            $n['data_leitura'] = $leitura['data_leitura'] ?? null;
            $lista[] = $n;
        }

        return response()->json(['success' => true, 'notificacoes' => $lista]);
    }

    public function marcarNotificacaoLida(Request $request, string $notificacaoId): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito ao cliente'], 403);
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');
        $notificacoes = $this->store->readNotificacoes();

        foreach ($notificacoes as &$n) {
            if ((string) ($n['id'] ?? '') === $notificacaoId) {
                if (!is_array($n['leituras'] ?? null)) {
                    $n['leituras'] = [];
                }
                $n['leituras'][$cpf] = [
                    'lida' => true,
                    'data_leitura' => now()->format('Y-m-d H:i:s'),
                ];
            }
        }

        $this->store->writeNotificacoes($notificacoes);

        return response()->json(['success' => true]);
    }

    public function excluirNotificacaoCliente(Request $request, string $notificacaoId): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito ao cliente'], 403);
        }

        $cpf = (string) $request->session()->get('cliente_cpf', '');

        $notif = DB::table('notificacoes')->where('id', $notificacaoId)->first();
        if (!$notif) {
            return response()->json(['success' => true]);
        }

        $global = (bool) ($notif->global_flag ?? true);
        $destinado = DB::table('notificacoes_leituras')
            ->where('notificacao_id', $notificacaoId)
            ->where('cliente_cpf', $cpf)
            ->exists();

        // Segmentada e nao destinada a este CPF: nao permite exclusao.
        if (!$global && !$destinado) {
            return response()->json(['success' => false, 'erro' => 'Notificacao nao pertence a este cliente.'], 403);
        }

        DB::table('notificacoes_excluidas')->updateOrInsert(
            ['notificacao_id' => $notificacaoId, 'cliente_cpf' => $cpf],
            ['data_exclusao' => now()]
        );

        return response()->json(['success' => true]);
    }

    public function registrarPushSubscription(Request $request): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito ao cliente'], 403);
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->session()->get('cliente_cpf', '')) ?? '';
        if ($cpf === '') {
            return response()->json(['success' => false, 'erro' => 'Cliente nao identificado.'], 422);
        }

        $endpoint = trim((string) $request->input('endpoint', ''));
        $keys = $request->input('keys', []);
        $p256dh = trim((string) (is_array($keys) ? ($keys['p256dh'] ?? '') : ''));
        $authToken = trim((string) (is_array($keys) ? ($keys['auth'] ?? '') : ''));
        $contentEncoding = trim((string) $request->input('contentEncoding', 'aes128gcm'));

        if ($endpoint === '' || $p256dh === '' || $authToken === '') {
            return response()->json(['success' => false, 'erro' => 'Subscription invalida.'], 422);
        }
        if (strlen($endpoint) > 512 || strlen($p256dh) > 255 || strlen($authToken) > 255) {
            return response()->json(['success' => false, 'erro' => 'Subscription fora do limite suportado.'], 422);
        }

        if (!in_array($contentEncoding, ['aes128gcm', 'aesgcm'], true)) {
            $contentEncoding = 'aes128gcm';
        }

        DB::table('push_subscriptions')->updateOrInsert(
            ['endpoint' => $endpoint],
            [
                'cliente_cpf' => $cpf,
                'p256dh' => $p256dh,
                'auth_token' => $authToken,
                'content_encoding' => $contentEncoding,
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
                'is_active' => true,
                'last_seen_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json(['success' => true]);
    }

    public function removerPushSubscription(Request $request): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito ao cliente'], 403);
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->session()->get('cliente_cpf', '')) ?? '';
        if ($cpf === '') {
            return response()->json(['success' => false, 'erro' => 'Cliente nao identificado.'], 422);
        }

        $endpoint = trim((string) $request->input('endpoint', ''));
        if ($endpoint === '') {
            DB::table('push_subscriptions')
                ->where('cliente_cpf', $cpf)
                ->update([
                    'is_active' => false,
                    'updated_at' => now(),
                ]);

            return response()->json(['success' => true]);
        }

        DB::table('push_subscriptions')
            ->where('cliente_cpf', $cpf)
            ->where('endpoint', $endpoint)
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);

        return response()->json(['success' => true]);
    }

    public function listarPushSubscriptions(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->query('cpf', '')) ?? '';
        $query = DB::table('push_subscriptions')
            ->select('id', 'cliente_cpf', 'endpoint', 'content_encoding', 'is_active', 'last_seen_at', 'updated_at')
            ->orderByDesc('updated_at');

        if ($cpf !== '') {
            $query->where('cliente_cpf', $cpf);
        }

        $limite = (int) $request->query('limit', 100);
        $limite = max(1, min($limite, 500));

        return response()->json([
            'success' => true,
            'subscriptions' => $query->limit($limite)->get(),
        ]);
    }

    public function testarPushSubscription(Request $request): JsonResponse
    {
        if ($resp = $this->requireAtendenteAdmin($request)) {
            return $resp;
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->input('cpf', '')) ?? '';
        if ($cpf === '') {
            return response()->json(['success' => false, 'erro' => 'CPF obrigatorio.'], 422);
        }

        $titulo = trim((string) $request->input('titulo', 'Teste de notificacao'));
        $mensagem = trim((string) $request->input('mensagem', 'Notificacao de teste do Portal Cliente.'));
        $url = trim((string) $request->input('url', '/portal-cliente/painel-modern.php'));

        $resultado = $this->webPush->sendToCpf($cpf, [
            'title' => $titulo,
            'body' => $mensagem,
            'url' => $url,
            'tag' => 'portal-cliente-teste',
            'source' => 'admin-test',
        ]);

        if (!(bool) ($resultado['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'erro' => (string) ($resultado['error'] ?? 'Falha ao enviar Web Push.'),
                'stats' => $resultado,
            ], 422);
        }

        return response()->json(['success' => true, 'stats' => $resultado]);
    }

    public function liberarSinalCliente(Request $request): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'tipo' => 'erro_sessao', 'mensagem' => 'Sessao expirada.'], 401);
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->session()->get('cliente_cpf', ''));
        $dadosCliente = $request->session()->get('cliente_dados', []);
        $contratoId = (string) ($request->session()->get('cliente_contrato_ativo') ?: ($dadosCliente['contratoId'] ?? ''));

        if ($cpf === '' || $contratoId === '') {
            return response()->json([
                'success' => false,
                'tipo' => 'erro_contrato',
                'mensagem' => 'Contrato nao identificado. Faca login novamente.',
            ], 422);
        }

        $liberacoes = $this->store->readLiberacoes();
        $chave = $cpf . '_' . $contratoId;
        foreach (($liberacoes[$chave] ?? []) as $lib) {
            if (str_starts_with((string) ($lib['data'] ?? ''), now()->format('Y-m'))) {
                return response()->json([
                    'success' => false,
                    'tipo' => 'limite_mensal',
                    'mensagem' => 'Voce ja utilizou sua liberacao de confianca este mes.',
                ], 422);
            }
        }

        $faturas = $this->sgp->listarFaturasAbertas($cpf);
        $hoje = strtotime(now()->format('Y-m-d 00:00:00'));
        $vencidas = 0;
        foreach ($faturas as $fatura) {
            $vencimento = strtotime((string) ($fatura['dataVencimento'] ?? ''));
            if ($vencimento !== false && $vencimento < $hoje) {
                $vencidas++;
            }
        }
        if ($vencidas > 2) {
            return response()->json([
                'success' => false,
                'tipo' => 'excesso_faturas',
                'mensagem' => "Nao foi possivel liberar: voce possui {$vencidas} faturas vencidas.",
            ], 422);
        }

        $senhaSessao = (string) $request->session()->get('cliente_senha_central', '');
        $senhaPadrao = (string) config('services.sgp.senha_central_padrao', '');
        $senhaCentralContrato = (string) ($dadosCliente['contratoCentralSenha'] ?? '');
        $senha = $senhaSessao !== '' ? $senhaSessao : ($senhaPadrao !== '' ? $senhaPadrao : $senhaCentralContrato);
        if ($senha === '') {
            return response()->json([
                'success' => false,
                'tipo' => 'configuracao',
                'mensagem' => 'Sistema sem senha da central para liberar automaticamente.',
            ], 422);
        }

        $resultado = $this->sgp->liberarSinal($cpf, $senha, $contratoId);
        if (($resultado['liberado'] ?? false) === true) {
            $protocolo = (string) ($resultado['protocolo'] ?? now()->format('YmdHis'));
            $liberacoes[$chave][] = [
                'data' => now()->format('Y-m-d H:i:s'),
                'protocolo' => $protocolo,
            ];
            $this->store->writeLiberacoes($liberacoes);

            return response()->json([
                'success' => true,
                'tipo' => 'sucesso',
                'protocolo' => $protocolo,
                'validade' => now()->addDays(2)->format('d/m/Y'),
                'mensagem' => "Sinal liberado com sucesso!\nProtocolo: {$protocolo}",
            ]);
        }

        $erro = (string) ($resultado['msg'] ?? $resultado['error'] ?? 'Erro ao comunicar com SGP');
        return response()->json([
            'success' => false,
            'tipo' => 'erro_api',
            'mensagem' => 'Nao foi possivel liberar seu sinal: ' . $erro,
        ], 422);
    }

    public function alterarSenhaCentralCliente(Request $request): JsonResponse
    {
        if (!$this->isCliente($request)) {
            return response()->json(['success' => false, 'mensagem' => 'Sessao expirada.'], 401);
        }

        $senhaAtual = trim((string) $request->input('senha_atual', ''));
        $novaSenha = trim((string) $request->input('nova_senha', ''));
        $confirmarSenha = trim((string) $request->input('confirmar_senha', ''));

        if ($senhaAtual === '' || $novaSenha === '' || $confirmarSenha === '') {
            return response()->json(['success' => false, 'mensagem' => 'Preencha todos os campos.'], 422);
        }
        if ($novaSenha !== $confirmarSenha) {
            return response()->json(['success' => false, 'mensagem' => 'A nova senha e a confirmacao nao coincidem.'], 422);
        }
        if (strlen($novaSenha) < 6) {
            return response()->json(['success' => false, 'mensagem' => 'A nova senha deve ter pelo menos 6 caracteres.'], 422);
        }
        if ($senhaAtual === $novaSenha) {
            return response()->json(['success' => false, 'mensagem' => 'A nova senha deve ser diferente da atual.'], 422);
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->session()->get('cliente_cpf', ''));
        if ($cpf === '') {
            return response()->json(['success' => false, 'mensagem' => 'CPF nao encontrado na sessao.'], 422);
        }

        $resultado = $this->sgp->alterarSenhaCentral($cpf, $senhaAtual, $novaSenha);
        if (!(bool) ($resultado['sucesso'] ?? false)) {
            return response()->json([
                'success' => false,
                'mensagem' => (string) ($resultado['mensagem'] ?? 'Nao foi possivel alterar a senha.'),
            ], 422);
        }

        $request->session()->put('cliente_senha_central', $novaSenha);

        $clienteDados = $request->session()->get('cliente_dados', []);
        if (is_array($clienteDados)) {
            $clienteDados['contratoCentralSenha'] = $novaSenha;
            $request->session()->put('cliente_dados', $clienteDados);
        }

        $contratos = $request->session()->get('cliente_contratos', []);
        if (is_array($contratos)) {
            $contratoAtivo = (string) $request->session()->get('cliente_contrato_ativo', '');
            foreach ($contratos as &$contrato) {
                if ((string) ($contrato['contratoId'] ?? '') === $contratoAtivo) {
                    $contrato['contratoCentralSenha'] = $novaSenha;
                }
            }
            unset($contrato);
            $request->session()->put('cliente_contratos', $contratos);
        }

        return response()->json(['success' => true, 'mensagem' => 'Senha alterada com sucesso!']);
    }
}
