<?php

namespace App\Http\Controllers;

use App\Services\VencimentosAutomationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VencimentosAutomationController extends Controller
{
    public function __construct(private VencimentosAutomationService $service)
    {
    }

    private function requireAdmin(Request $request): ?JsonResponse
    {
        if ((string) $request->session()->get('atendente_nome', '') === '') {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito a atendente.'], 403);
        }

        if ((string) $request->session()->get('atendente_role', 'atendente') !== 'admin') {
            return response()->json(['success' => false, 'erro' => 'Acesso restrito a administrador.'], 403);
        }

        return null;
    }

    public function dashboard(Request $request): JsonResponse
    {
        if ($resp = $this->requireAdmin($request)) {
            return $resp;
        }

        $refDate = trim((string) $request->query('referencia_data', ''));
        $ref = null;
        if ($refDate !== '') {
            try {
                $ref = Carbon::parse($refDate, 'America/Bahia');
            } catch (\Throwable) {
                $ref = null;
            }
        }

        return response()->json([
            'success' => true,
            'data' => $this->service->dashboard($ref),
        ]);
    }

    public function executarSnapshot(Request $request): JsonResponse
    {
        if ($resp = $this->requireAdmin($request)) {
            return $resp;
        }

        $lote = (int) $request->input('lote', 400);
        $inicio = microtime(true);
        $resultado = $this->service->snapshotVencimentos(null, $lote);
        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

        $this->service->registrarRun(
            'snapshot',
            ($resultado['ok'] ?? false) ? 'ok' : 'erro',
            (string) ($resultado['referencia_data'] ?? ''),
            (int) ($resultado['total_cpfs'] ?? 0),
            0,
            (int) ($resultado['total_erros'] ?? 0),
            $duracaoMs,
            json_encode($resultado, JSON_UNESCAPED_UNICODE)
        );

        return response()->json([
            'success' => (bool) ($resultado['ok'] ?? false),
            'resultado' => $resultado,
        ], ($resultado['ok'] ?? false) ? 200 : 422);
    }

    public function executarRegua(Request $request): JsonResponse
    {
        if ($resp = $this->requireAdmin($request)) {
            return $resp;
        }

        $inicio = microtime(true);
        $resultado = $this->service->notificarRegua();
        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

        $this->service->registrarRun(
            'regua',
            ($resultado['ok'] ?? false) ? 'ok' : 'erro',
            (string) ($resultado['referencia_data'] ?? ''),
            (int) ($resultado['enviados'] ?? 0) + (int) ($resultado['ignoradas'] ?? 0),
            (int) ($resultado['enviados'] ?? 0),
            (int) ($resultado['erros'] ?? 0),
            $duracaoMs,
            json_encode($resultado, JSON_UNESCAPED_UNICODE)
        );

        return response()->json([
            'success' => (bool) ($resultado['ok'] ?? false),
            'resultado' => $resultado,
        ], ($resultado['ok'] ?? false) ? 200 : 422);
    }

    public function enviarManualDia(Request $request): JsonResponse
    {
        if ($resp = $this->requireAdmin($request)) {
            return $resp;
        }

        $dia = (int) $request->input('dia_vencimento', 0);
        if ($dia < 1 || $dia > 31) {
            return response()->json(['success' => false, 'erro' => 'Informe um dia de vencimento valido (1 a 31).'], 422);
        }

        $inicio = microtime(true);
        $resultado = $this->service->notificarManualDia($dia);
        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

        $this->service->registrarRun(
            'manual-dia',
            ($resultado['ok'] ?? false) ? 'ok' : 'erro',
            (string) ($resultado['referencia_data'] ?? ''),
            (int) ($resultado['enviados'] ?? 0) + (int) ($resultado['ignoradas'] ?? 0),
            (int) ($resultado['enviados'] ?? 0),
            (int) ($resultado['erros'] ?? 0),
            $duracaoMs,
            json_encode($resultado, JSON_UNESCAPED_UNICODE)
        );

        return response()->json([
            'success' => (bool) ($resultado['ok'] ?? false),
            'resultado' => $resultado,
        ], ($resultado['ok'] ?? false) ? 200 : 422);
    }

    public function preverManualCpf(Request $request): JsonResponse
    {
        if ($resp = $this->requireAdmin($request)) {
            return $resp;
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->input('cpf', ''));
        $resultado = $this->service->preverEnvioManualCpf($cpf);

        return response()->json([
            'success' => (bool) ($resultado['ok'] ?? false),
            'resultado' => $resultado,
        ], ($resultado['ok'] ?? false) ? 200 : 422);
    }

    public function enviarManualCpf(Request $request): JsonResponse
    {
        if ($resp = $this->requireAdmin($request)) {
            return $resp;
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->input('cpf', ''));
        $force = (bool) $request->boolean('force', false);

        $inicio = microtime(true);
        $resultado = $this->service->notificarManualCpf($cpf, $force);
        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

        $this->service->registrarRun(
            'manual-cpf',
            ($resultado['ok'] ?? false) ? 'ok' : 'erro',
            (string) now('America/Bahia')->toDateString(),
            1,
            (int) (($resultado['ok'] ?? false) ? 1 : 0),
            (int) (($resultado['ok'] ?? false) ? 0 : 1),
            $duracaoMs,
            json_encode($resultado, JSON_UNESCAPED_UNICODE)
        );

        return response()->json([
            'success' => (bool) ($resultado['ok'] ?? false),
            'resultado' => $resultado,
        ], ($resultado['ok'] ?? false) ? 200 : 422);
    }

    public function enviarTesteCpf(Request $request): JsonResponse
    {
        if ($resp = $this->requireAdmin($request)) {
            return $resp;
        }

        $cpf = preg_replace('/\D+/', '', (string) $request->input('cpf', ''));
        $titulo = trim((string) $request->input('titulo', 'VoLFibra'));
        $mensagem = trim((string) $request->input('mensagem', 'Teste manual de notificacao.'));
        $url = trim((string) $request->input('url', '/portal-cliente/painel-modern.php'));

        $inicio = microtime(true);
        $resultado = $this->service->enviarTesteManualCpf($cpf, $titulo, $mensagem, $url);
        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

        $this->service->registrarRun(
            'teste-cpf',
            ($resultado['ok'] ?? false) ? 'ok' : 'erro',
            (string) now('America/Bahia')->toDateString(),
            1,
            (int) (($resultado['ok'] ?? false) ? 1 : 0),
            (int) (($resultado['ok'] ?? false) ? 0 : 1),
            $duracaoMs,
            json_encode($resultado, JSON_UNESCAPED_UNICODE)
        );

        return response()->json([
            'success' => (bool) ($resultado['ok'] ?? false),
            'resultado' => $resultado,
        ], ($resultado['ok'] ?? false) ? 200 : 422);
    }
}
