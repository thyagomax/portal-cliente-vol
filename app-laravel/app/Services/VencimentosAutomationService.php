<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VencimentosAutomationService
{
    private const TZ = 'America/Bahia';

    private SgpApiService $sgp;
    private WebPushService $webPush;

    public function __construct()
    {
        $this->sgp = SgpApiService::fromConfig();
        $this->webPush = app(WebPushService::class);
    }

    public function snapshotVencimentos(?CarbonInterface $referencia = null, int $lote = 400): array
    {
        $inicio = microtime(true);
        $ref = ($referencia ? Carbon::instance($referencia) : Carbon::now(self::TZ))->startOfDay();
        $refDate = $ref->toDateString();

        if (!$this->sgp->isConfigured()) {
            return [
                'ok' => false,
                'erro' => 'SGP nao configurado.',
                'referencia_data' => $refDate,
            ];
        }

        $source = (string) env('VENCIMENTOS_SOURCE', 'sgp_admin');
        $effectiveSource = $source;
        $mapCodeToDay = $this->mapaCodigosVencimento();
        $cpfsPorDia = [];
        $paginasLidas = 0;
        $sourceError = null;
        $maxPagesAtual = $this->getMaxPagesPerCodeAtual();
        $maxPagesAjustado = $maxPagesAtual;
        $targetMs = $this->targetSnapshotMs();

        if ($source === 'sgp_admin') {
            $admin = $this->sgp->listarCpfsPorVencimentoAdmin($mapCodeToDay, $maxPagesAtual);
            if (($admin['ok'] ?? false) === true) {
                $cpfsPorDia = (array) ($admin['cpfs_por_dia'] ?? []);
                $paginasLidas = (int) ($admin['paginas_lidas'] ?? 0);
            } else {
                $sourceError = (string) ($admin['erro'] ?? 'falha na busca admin');
                Log::warning('Falha no snapshot via SGP admin, aplicando fallback local', [
                    'erro' => $sourceError,
                ]);
            }
        }

        if (empty($cpfsPorDia)) {
            $effectiveSource = 'local_fallback';
            $cpfsBase = $this->coletarCpfsBase();
            $cpfsPorDia = [0 => $cpfsBase];
        }

        $totalCpfs = array_sum(array_map(fn ($arr) => is_array($arr) ? count($arr) : 0, $cpfsPorDia));
        $totalTitulos = 0;
        $erros = 0;
        $rows = [];

        foreach ($cpfsPorDia as $diaMap => $cpfsDia) {
            $diaFiltrado = (int) $diaMap;
            foreach (array_chunk((array) $cpfsDia, max(50, $lote)) as $chunk) {
                foreach ($chunk as $cpf) {
                    if (!is_string($cpf) || $cpf === '') {
                        continue;
                    }
                try {
                    $titulos = $this->sgp->listarFaturasAbertas($cpf);
                    foreach ($titulos as $titulo) {
                        if (!is_array($titulo)) {
                            continue;
                        }
                        $venc = $this->normalizarData((string) ($titulo['dataVencimento'] ?? ''));
                        if ($venc === null) {
                            continue;
                        }
                        if ($diaFiltrado > 0 && (int) $venc->day !== $diaFiltrado) {
                            continue;
                        }

                        $contratoId = $this->extrairContratoId($titulo);
                        $valor = (float) ($titulo['valorCorrigido'] ?? $titulo['valor'] ?? 0);
                        $status = (string) ($titulo['status'] ?? 'aberto');
                        $chave = implode('|', [$refDate, $cpf, $contratoId, $venc->toDateString()]);

                        $rows[$chave] = [
                            'referencia_data' => $refDate,
                            'cliente_cpf' => $cpf,
                            'contrato_id' => $contratoId,
                            'data_vencimento' => $venc->toDateString(),
                            'dia_vencimento' => (int) $venc->day,
                            'valor' => $valor,
                            'status_titulo' => $status,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                        $totalTitulos++;
                    }
                } catch (\Throwable $e) {
                    $erros++;
                    Log::warning('Falha ao consultar vencimentos no SGP', [
                        'cpf' => $cpf,
                        'erro' => $e->getMessage(),
                    ]);
                }
            }
        }
        }

        DB::transaction(function () use ($refDate, $rows): void {
            DB::table('vencimentos_snapshot')->where('referencia_data', $refDate)->delete();
            if (!empty($rows)) {
                DB::table('vencimentos_snapshot')->insert(array_values($rows));
            }
        });

        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

        if ($source === 'sgp_admin') {
            $this->setSettingInt('vencimentos_sgp_max_pages_per_code', $maxPagesAtual);
            $maxPagesAjustado = $this->calcularNovoMaxPages(
                $maxPagesAtual,
                $duracaoMs,
                $targetMs,
                $erros,
                $paginasLidas,
                count($mapCodeToDay)
            );
            if ($maxPagesAjustado !== $maxPagesAtual) {
                $this->setSettingInt('vencimentos_sgp_max_pages_per_code', $maxPagesAjustado);
            }

            $this->setSettingInt('vencimentos_sgp_last_duration_ms', $duracaoMs);
            $this->setSettingInt('vencimentos_sgp_last_paginas_lidas', $paginasLidas);
            $this->setSettingString('vencimentos_sgp_last_source', $effectiveSource);
            $this->setSettingString('vencimentos_sgp_last_run_at', now()->format('Y-m-d H:i:s'));
        }

        return [
            'ok' => true,
            'source' => $effectiveSource,
            'referencia_data' => $refDate,
            'total_cpfs' => $totalCpfs,
            'total_titulos' => $totalTitulos,
            'total_registros' => count($rows),
            'paginas_lidas' => $paginasLidas,
            'total_erros' => $erros,
            'source_erro' => $sourceError,
            'duracao_ms' => $duracaoMs,
            'max_pages_atual' => $maxPagesAtual,
            'max_pages_ajustado' => $maxPagesAjustado,
            'target_ms' => $targetMs,
        ];
    }

    public function notificarRegua(?CarbonInterface $hoje = null): array
    {
        $agora = ($hoje ? Carbon::instance($hoje) : Carbon::now(self::TZ))->startOfDay();
        $refDate = $this->referenciaSnapshotMaisRecente();
        if ($refDate === null) {
            return ['ok' => false, 'erro' => 'Nenhum snapshot de vencimentos encontrado.'];
        }

        $rows = DB::table('vencimentos_snapshot')
            ->where('referencia_data', $refDate)
            ->whereBetween('data_vencimento', [$agora->copy()->subDays(3)->toDateString(), $agora->copy()->addDays(5)->toDateString()])
            ->orderBy('data_vencimento')
            ->get();

        $enviados = 0;
        $ignoradas = 0;
        $erros = 0;
        $porMarco = [
            'D-5' => 0,
            'D-1' => 0,
            'D0' => 0,
            'D+1' => 0,
            'D+3' => 0,
        ];

        foreach ($rows as $row) {
            $marco = $this->marcoParaData($agora, (string) $row->data_vencimento);
            if ($marco === null) {
                continue;
            }

            $resultado = $this->enviarNotificacaoContrato(
                (string) $row->cliente_cpf,
                (string) $row->contrato_id,
                (string) $row->data_vencimento,
                (float) ($row->valor ?? 0),
                $marco
            );

            if ($resultado === 'enviado') {
                $enviados++;
                $porMarco[$marco] = ($porMarco[$marco] ?? 0) + 1;
            } elseif ($resultado === 'ignorado') {
                $ignoradas++;
            } else {
                $erros++;
            }
        }

        return [
            'ok' => true,
            'referencia_data' => $refDate,
            'enviados' => $enviados,
            'ignoradas' => $ignoradas,
            'erros' => $erros,
            'por_marco' => $porMarco,
        ];
    }

    public function notificarManualDia(int $dia, ?CarbonInterface $hoje = null): array
    {
        $dia = max(1, min(31, $dia));
        $agora = ($hoje ? Carbon::instance($hoje) : Carbon::now(self::TZ))->startOfDay();
        $refDate = $this->referenciaSnapshotMaisRecente();
        if ($refDate === null) {
            return ['ok' => false, 'erro' => 'Nenhum snapshot de vencimentos encontrado.'];
        }

        $rows = DB::table('vencimentos_snapshot')
            ->where('referencia_data', $refDate)
            ->where('dia_vencimento', $dia)
            ->orderBy('data_vencimento')
            ->get();

        $marcoManual = 'MANUAL_DIA_' . str_pad((string) $dia, 2, '0', STR_PAD_LEFT) . '_' . $agora->format('Ymd');
        $enviados = 0;
        $ignoradas = 0;
        $erros = 0;

        foreach ($rows as $row) {
            $resultado = $this->enviarNotificacaoContrato(
                (string) $row->cliente_cpf,
                (string) $row->contrato_id,
                (string) $row->data_vencimento,
                (float) ($row->valor ?? 0),
                $marcoManual,
                true
            );
            if ($resultado === 'enviado') {
                $enviados++;
            } elseif ($resultado === 'ignorado') {
                $ignoradas++;
            } else {
                $erros++;
            }
        }

        return [
            'ok' => true,
            'referencia_data' => $refDate,
            'dia_vencimento' => $dia,
            'enviados' => $enviados,
            'ignoradas' => $ignoradas,
            'erros' => $erros,
            'mensagem' => "Enviado com sucesso a todos os clientes do dia {$dia}.",
        ];
    }

    public function preverEnvioManualCpf(string $cpf, ?CarbonInterface $hoje = null): array
    {
        $cpf = preg_replace('/\D+/', '', $cpf);
        if ($cpf === '' || strlen($cpf) !== 11) {
            return ['ok' => false, 'erro' => 'CPF invalido. Informe 11 digitos.'];
        }

        $agora = ($hoje ? Carbon::instance($hoje) : Carbon::now(self::TZ))->startOfDay();
        $contratos = $this->sgp->buscarContratosCliente($cpf);
        if (empty($contratos)) {
            return ['ok' => false, 'erro' => 'CPF nao encontrado no SGP.'];
        }

        $faturas = $this->sgp->listarFaturasAbertas($cpf);
        if (empty($faturas)) {
            return ['ok' => false, 'erro' => 'Cliente sem faturas em aberto no SGP.'];
        }

        $candidatas = [];
        foreach ($faturas as $fatura) {
            if (!is_array($fatura)) {
                continue;
            }
            $venc = $this->normalizarData((string) ($fatura['dataVencimento'] ?? ''));
            if ($venc === null) {
                continue;
            }
            $candidatas[] = [
                'data_vencimento' => $venc->toDateString(),
                'valor' => (float) ($fatura['valorCorrigido'] ?? $fatura['valor'] ?? 0),
                'contrato_id' => $this->extrairContratoId($fatura),
            ];
        }

        if (empty($candidatas)) {
            return ['ok' => false, 'erro' => 'Nao foi possivel identificar faturas abertas validas para este CPF.'];
        }

        usort($candidatas, fn ($a, $b) => strcmp((string) $a['data_vencimento'], (string) $b['data_vencimento']));
        $selecionada = $candidatas[0];

        // Se API de titulos nao trouxe contrato, usa o primeiro contrato ativo conhecido.
        if (($selecionada['contrato_id'] ?? '0') === '0' && !empty($contratos[0]['contratoId'])) {
            $selecionada['contrato_id'] = (string) $contratos[0]['contratoId'];
        }

        $marco = 'MANUAL_CPF_' . $agora->format('Ymd');
        $jaEnviado = DB::table('vencimentos_notificacoes_enviadas')
            ->where('cliente_cpf', $cpf)
            ->where('contrato_id', (string) $selecionada['contrato_id'])
            ->where('data_vencimento', (string) $selecionada['data_vencimento'])
            ->where('marco', $marco)
            ->exists();

        return [
            'ok' => true,
            'cpf' => $cpf,
            'cliente_nome' => (string) ($contratos[0]['razaoSocial'] ?? 'Cliente'),
            'contrato_id' => (string) $selecionada['contrato_id'],
            'data_vencimento' => (string) $selecionada['data_vencimento'],
            'valor' => (float) $selecionada['valor'],
            'marco' => $marco,
            'ja_enviado_hoje' => $jaEnviado,
        ];
    }

    public function notificarManualCpf(string $cpf, bool $force = false, ?CarbonInterface $hoje = null): array
    {
        $preview = $this->preverEnvioManualCpf($cpf, $hoje);
        if (($preview['ok'] ?? false) !== true) {
            return $preview;
        }

        if (($preview['ja_enviado_hoje'] ?? false) && !$force) {
            return [
                'ok' => false,
                'erro' => 'Ja existe envio manual para este CPF hoje. Use forcar apenas se necessario.',
                'codigo' => 'ja_enviado_hoje',
                'preview' => $preview,
            ];
        }

        $resultado = $this->enviarNotificacaoContrato(
            (string) $preview['cpf'],
            (string) $preview['contrato_id'],
            (string) $preview['data_vencimento'],
            (float) $preview['valor'],
            (string) $preview['marco'],
            true
        );

        if ($resultado === 'erro') {
            return ['ok' => false, 'erro' => 'Falha ao enviar notificacao manual por CPF.'];
        }

        if ($resultado === 'ignorado' && !$force) {
            return [
                'ok' => false,
                'erro' => 'Notificacao ja havia sido enviada hoje para este CPF.',
                'codigo' => 'duplicado',
                'preview' => $preview,
            ];
        }

        return [
            'ok' => true,
            'mensagem' => 'Notificacao enviada com sucesso para o CPF informado.',
            'resultado' => $resultado,
            'preview' => $preview,
        ];
    }

    public function enviarTesteManualCpf(string $cpf, string $titulo, string $mensagem, ?string $url = null): array
    {
        $cpf = preg_replace('/\D+/', '', $cpf);
        $titulo = trim($titulo);
        $mensagem = trim($mensagem);
        $url = trim((string) $url);

        if ($cpf === '' || strlen($cpf) !== 11) {
            return ['ok' => false, 'erro' => 'CPF invalido. Informe 11 digitos.'];
        }

        if ($titulo === '') {
            return ['ok' => false, 'erro' => 'Informe um titulo para a notificacao.'];
        }

        if ($mensagem === '') {
            return ['ok' => false, 'erro' => 'Informe uma mensagem para a notificacao.'];
        }

        try {
            $contratos = $this->sgp->buscarContratosCliente($cpf);
            if (empty($contratos)) {
                return ['ok' => false, 'erro' => 'CPF nao encontrado no SGP.'];
            }

            $clienteNome = (string) ($contratos[0]['razaoSocial'] ?? 'Cliente VOLFIBRA');
            $notificacaoId = 'notif_teste_' . uniqid();
            $urlDestino = $url !== '' ? $url : '/portal-cliente/painel-modern.php';

            DB::transaction(function () use ($notificacaoId, $titulo, $mensagem, $cpf): void {
                DB::table('notificacoes')->insert([
                    'id' => $notificacaoId,
                    'titulo' => $titulo,
                    'mensagem' => $mensagem,
                    'arquivo_url' => null,
                    'remetente' => 'sistema',
                    'remetente_nome' => 'Central VOLFIBRA',
                    'data_envio' => now()->format('Y-m-d H:i:s'),
                    'global_flag' => false,
                ]);

                DB::table('notificacoes_leituras')->upsert([
                    [
                        'notificacao_id' => $notificacaoId,
                        'cliente_cpf' => $cpf,
                        'lida' => false,
                        'data_leitura' => null,
                    ],
                ], ['notificacao_id', 'cliente_cpf'], ['lida', 'data_leitura']);
            });

            $pushResultado = $this->webPush->sendToCpf($cpf, [
                'title' => $titulo,
                'body' => mb_substr($mensagem, 0, 160),
                'url' => $urlDestino,
                'tag' => 'portal-cliente-teste-manual',
                'source' => 'vencimentos-teste-manual',
                'notificacao_id' => $notificacaoId,
            ]);

            if (!(bool) ($pushResultado['success'] ?? false)) {
                Log::warning('Falha no envio de push manual de teste', [
                    'cpf' => $cpf,
                    'erro' => (string) ($pushResultado['error'] ?? 'erro_desconhecido'),
                ]);
            }

            return [
                'ok' => true,
                'mensagem' => 'Notificacao de teste enviada para o sininho e para o push deste CPF.',
                'cpf' => $cpf,
                'cliente_nome' => $clienteNome,
                'notificacao_id' => $notificacaoId,
                'push' => [
                    'success' => (bool) ($pushResultado['success'] ?? false),
                    'sent' => (int) ($pushResultado['sent'] ?? 0),
                    'failed' => (int) ($pushResultado['failed'] ?? 0),
                ],
            ];
        } catch (\Throwable $e) {
            Log::error('Falha ao enviar notificacao manual de teste', [
                'cpf' => $cpf,
                'erro' => $e->getMessage(),
            ]);

            return ['ok' => false, 'erro' => 'Falha ao enviar notificacao manual de teste para este CPF.'];
        }
    }

    public function aplicarRetencao(int $dias = 90): array
    {
        $dias = max(30, $dias);
        $limite = Carbon::now(self::TZ)->startOfDay()->subDays($dias)->toDateString();

        $apagadosSnapshot = DB::table('vencimentos_snapshot')
            ->where('referencia_data', '<', $limite)
            ->delete();

        $apagadosLog = DB::table('vencimentos_job_runs')
            ->whereDate('started_at', '<', $limite)
            ->delete();

        return [
            'ok' => true,
            'dias' => $dias,
            'limite' => $limite,
            'apagados_snapshot' => $apagadosSnapshot,
            'apagados_logs' => $apagadosLog,
        ];
    }

    public function limparNotificacoesVencimentoPagas(int $limiteCpfs = 3000): array
    {
        $limiteCpfs = max(100, min(10000, $limiteCpfs));

        $rows = DB::table('vencimentos_notificacoes_enviadas as v')
            ->join('notificacoes as n', 'n.id', '=', 'v.notificacao_id')
            ->select('v.notificacao_id', 'v.cliente_cpf', 'v.contrato_id', 'v.data_vencimento')
            ->where('n.id', 'like', 'notif_venc_%')
            ->orderByDesc('v.id')
            ->limit($limiteCpfs * 20)
            ->get();

        if ($rows->isEmpty()) {
            return [
                'ok' => true,
                'cpfs_consultados' => 0,
                'notificacoes_verificadas' => 0,
                'apagadas' => 0,
                'erros' => 0,
            ];
        }

        $porCpf = [];
        foreach ($rows as $row) {
            $cpf = preg_replace('/\D+/', '', (string) ($row->cliente_cpf ?? ''));
            if ($cpf === '') {
                continue;
            }
            $porCpf[$cpf] ??= [];
            $porCpf[$cpf][] = $row;
        }

        $cpfs = array_slice(array_keys($porCpf), 0, $limiteCpfs);
        $apagadas = 0;
        $erros = 0;
        $verificadas = 0;

        foreach ($cpfs as $cpf) {
            try {
                $abertas = $this->sgp->listarFaturasAbertas($cpf);
            } catch (\Throwable $e) {
                $erros++;
                Log::warning('Falha ao consultar faturas abertas na limpeza de notificacoes', [
                    'cpf' => $cpf,
                    'erro' => $e->getMessage(),
                ]);
                continue;
            }

            $abertasSet = [];
            foreach ($abertas as $f) {
                if (!is_array($f)) {
                    continue;
                }
                $venc = $this->normalizarData((string) ($f['dataVencimento'] ?? ''));
                if ($venc === null) {
                    continue;
                }
                $contrato = $this->extrairContratoId($f);
                if ($contrato === '') {
                    $contrato = '0';
                }
                $abertasSet[$contrato . '|' . $venc->toDateString()] = true;
            }

            foreach ($porCpf[$cpf] as $row) {
                $verificadas++;
                $contratoId = trim((string) ($row->contrato_id ?? '0'));
                if ($contratoId === '') {
                    $contratoId = '0';
                }
                $venc = trim((string) ($row->data_vencimento ?? ''));
                $chaveExata = $contratoId . '|' . $venc;
                $chaveFallback = '0|' . $venc;

                $permaneceAberta = isset($abertasSet[$chaveExata]) || isset($abertasSet[$chaveFallback]);
                if ($permaneceAberta) {
                    continue;
                }

                DB::transaction(function () use ($row): void {
                    DB::table('notificacoes_excluidas')->where('notificacao_id', (string) $row->notificacao_id)->delete();
                    DB::table('notificacoes_leituras')->where('notificacao_id', (string) $row->notificacao_id)->delete();
                    DB::table('notificacoes')->where('id', (string) $row->notificacao_id)->delete();
                    DB::table('vencimentos_notificacoes_enviadas')->where('notificacao_id', (string) $row->notificacao_id)->delete();
                });

                $apagadas++;
            }
        }

        return [
            'ok' => true,
            'cpfs_consultados' => count($cpfs),
            'notificacoes_verificadas' => $verificadas,
            'apagadas' => $apagadas,
            'erros' => $erros,
        ];
    }

    public function dashboard(?CarbonInterface $referencia = null): array
    {
        $refDate = $referencia
            ? Carbon::instance($referencia)->toDateString()
            : $this->referenciaSnapshotMaisRecente();

        $agrupado = [];
        $totais = [
            'total_registros' => 0,
            'total_clientes' => 0,
            'referencia_data' => $refDate,
        ];

        if ($refDate !== null) {
            $porDia = DB::table('vencimentos_snapshot')
                ->select('dia_vencimento', DB::raw('COUNT(*) as total_registros'), DB::raw('COUNT(DISTINCT cliente_cpf) as total_clientes'))
                ->where('referencia_data', $refDate)
                ->groupBy('dia_vencimento')
                ->orderBy('dia_vencimento')
                ->get();

            foreach ($porDia as $row) {
                $agrupado[] = [
                    'dia_vencimento' => (int) $row->dia_vencimento,
                    'total_registros' => (int) $row->total_registros,
                    'total_clientes' => (int) $row->total_clientes,
                ];
                $totais['total_registros'] += (int) $row->total_registros;
                $totais['total_clientes'] += (int) $row->total_clientes;
            }
        }

        $ultimosRuns = DB::table('vencimentos_job_runs')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'job_name' => (string) $r->job_name,
                'status' => (string) $r->status,
                'referencia_data' => $r->referencia_data,
                'started_at' => $r->started_at,
                'finished_at' => $r->finished_at,
                'duration_ms' => (int) ($r->duration_ms ?? 0),
                'total_processados' => (int) ($r->total_processados ?? 0),
                'total_enviados' => (int) ($r->total_enviados ?? 0),
                'total_erros' => (int) ($r->total_erros ?? 0),
                'resumo' => $r->resumo,
            ])
            ->all();

        return [
            'referencia_data' => $refDate,
            'totais' => $totais,
            'por_dia' => $agrupado,
            'ultimos_runs' => $ultimosRuns,
            'tuning' => [
                'max_pages_atual' => $this->getMaxPagesPerCodeAtual(),
                'target_ms' => $this->targetSnapshotMs(),
                'step' => $this->capStep(),
                'max_cap' => $this->maxCap(),
                'last_duration_ms' => $this->getSettingInt('vencimentos_sgp_last_duration_ms', 0),
                'last_paginas_lidas' => $this->getSettingInt('vencimentos_sgp_last_paginas_lidas', 0),
                'last_source' => $this->getSettingString('vencimentos_sgp_last_source', ''),
                'last_run_at' => $this->getSettingString('vencimentos_sgp_last_run_at', ''),
            ],
        ];
    }

    public function registrarRun(
        string $jobName,
        string $status,
        ?string $referenciaData,
        int $totalProcessados,
        int $totalEnviados,
        int $totalErros,
        ?int $durationMs,
        ?string $resumo
    ): void {
        DB::table('vencimentos_job_runs')->insert([
            'job_name' => $jobName,
            'status' => $status,
            'referencia_data' => $referenciaData,
            'started_at' => now(),
            'finished_at' => now(),
            'duration_ms' => $durationMs,
            'total_processados' => $totalProcessados,
            'total_enviados' => $totalEnviados,
            'total_erros' => $totalErros,
            'resumo' => $resumo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function enviarNotificacaoContrato(
        string $cpf,
        string $contratoId,
        string $dataVencimento,
        float $valor,
        string $marco,
        bool $manual = false
    ): string {
        $cpf = preg_replace('/\D+/', '', $cpf);
        if ($cpf === '') {
            return 'erro';
        }

        try {
            $notificacaoId = 'notif_venc_' . uniqid();
            $conteudo = $this->conteudoNotificacao($dataVencimento, $valor, $marco, $manual);

            DB::transaction(function () use (
                $cpf,
                $contratoId,
                $dataVencimento,
                $valor,
                $marco,
                $manual,
                $notificacaoId,
                $conteudo
            ): void {
                DB::table('vencimentos_notificacoes_enviadas')->insert([
                    'cliente_cpf' => $cpf,
                    'contrato_id' => $contratoId,
                    'data_vencimento' => $dataVencimento,
                    'marco' => $marco,
                    'notificacao_id' => $notificacaoId,
                    'enviado_em' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('notificacoes')->insert([
                    'id' => $notificacaoId,
                    'titulo' => $conteudo['titulo'],
                    'mensagem' => $conteudo['mensagem'],
                    'arquivo_url' => null,
                    'remetente' => 'sistema',
                    'remetente_nome' => 'Central VOLFIBRA',
                    'data_envio' => now()->format('Y-m-d H:i:s'),
                    'global_flag' => false,
                ]);

                DB::table('notificacoes_leituras')->upsert([
                    [
                        'notificacao_id' => $notificacaoId,
                        'cliente_cpf' => $cpf,
                        'lida' => false,
                        'data_leitura' => null,
                    ],
                ], ['notificacao_id', 'cliente_cpf'], ['lida', 'data_leitura']);
            });

            $pushResultado = $this->webPush->sendToCpf($cpf, [
                'title' => (string) ($conteudo['titulo'] ?? 'Lembrete de vencimento'),
                'body' => substr((string) ($conteudo['mensagem'] ?? ''), 0, 160),
                'url' => '/portal-cliente/minhas-faturas.php',
                'tag' => 'portal-cliente-vencimentos',
                'source' => $manual ? 'vencimentos-manual' : 'vencimentos-regua',
                'notificacao_id' => $notificacaoId,
            ]);

            if (!(bool) ($pushResultado['success'] ?? false)) {
                Log::warning('Falha no envio de push de vencimentos', [
                    'cpf' => $cpf,
                    'marco' => $marco,
                    'erro' => (string) ($pushResultado['error'] ?? 'erro_desconhecido'),
                ]);
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // Chave unica indica envio ja registrado para marco/contrato.
            if (str_contains(strtolower($e->getMessage()), 'duplicate')) {
                return 'ignorado';
            }
            Log::error('Falha ao enviar notificacao de vencimento', ['erro' => $e->getMessage()]);
            return 'erro';
        } catch (\Throwable $e) {
            Log::error('Falha ao enviar notificacao de vencimento', ['erro' => $e->getMessage()]);
            return 'erro';
        }

        return 'enviado';
    }

    private function conteudoNotificacao(string $dataVencimento, float $valor, string $marco, bool $manual): array
    {
        $vencBr = Carbon::parse($dataVencimento)->format('d/m/Y');
        $valorBr = 'R$ ' . number_format($valor, 2, ',', '.');

        if ($manual) {
            return [
                'titulo' => 'Lembrete manual de vencimento',
                'mensagem' => "Sua fatura vence em {$vencBr}. Valor: {$valorBr}.",
            ];
        }

        return match ($marco) {
            'D-5' => ['titulo' => 'Fatura vence em 5 dias', 'mensagem' => "Sua fatura vence em {$vencBr}. Valor: {$valorBr}."],
            'D-1' => ['titulo' => 'Fatura vence amanha', 'mensagem' => "Sua fatura vence em {$vencBr}. Valor: {$valorBr}."],
            'D0' => ['titulo' => 'Fatura vence hoje', 'mensagem' => "Sua fatura vence hoje ({$vencBr}). Valor: {$valorBr}."],
            'D+1' => ['titulo' => 'Fatura vencida ha 1 dia', 'mensagem' => "Sua fatura venceu em {$vencBr}. Valor: {$valorBr}."],
            'D+3' => ['titulo' => 'Fatura vencida ha 3 dias', 'mensagem' => "Sua fatura venceu em {$vencBr}. Valor: {$valorBr}."],
            default => ['titulo' => 'Lembrete de vencimento', 'mensagem' => "Sua fatura vence em {$vencBr}. Valor: {$valorBr}."],
        };
    }

    private function marcoParaData(CarbonInterface $hoje, string $dataVencimento): ?string
    {
        $v = Carbon::parse($dataVencimento, self::TZ)->startOfDay();
        // Carbon pode retornar float (ex.: 0.0). Normalizamos para inteiro
        // para casar corretamente no match estrito.
        $diff = (int) round($hoje->diffInDays($v, false));
        return match ($diff) {
            5, 4 => 'D-5',
            1 => 'D-1',
            0 => 'D0',
            -1 => 'D+1',
            -3 => 'D+3',
            default => null,
        };
    }

    private function referenciaSnapshotMaisRecente(): ?string
    {
        $ref = DB::table('vencimentos_snapshot')
            ->max('referencia_data');

        return is_string($ref) ? $ref : null;
    }

    private function coletarCpfsBase(): array
    {
        $cpfs = [];

        $sources = [
            DB::table('historico_clientes')->select('cliente_cpf')->get(),
            DB::table('chamados')->select('cliente_cpf')->get(),
            DB::table('notificacoes_leituras')->select('cliente_cpf')->get(),
            DB::table('notificacoes_excluidas')->select('cliente_cpf')->get(),
        ];

        foreach ($sources as $rows) {
            foreach ($rows as $row) {
                $cpf = preg_replace('/\D+/', '', (string) ($row->cliente_cpf ?? ''));
                if ($cpf !== '') {
                    $cpfs[$cpf] = true;
                }
            }
        }

        return array_keys($cpfs);
    }

    private function normalizarData(string $data): ?Carbon
    {
        $raw = trim($data);
        if ($raw === '') {
            return null;
        }

        $formatos = ['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y'];
        foreach ($formatos as $f) {
            try {
                return Carbon::createFromFormat($f, $raw, self::TZ)->startOfDay();
            } catch (\Throwable) {
                // tenta proximo formato
            }
        }

        try {
            return Carbon::parse($raw, self::TZ)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function extrairContratoId(array $titulo): string
    {
        foreach (['contratoId', 'contrato_id', 'contrato', 'idContrato', 'contratoid'] as $campo) {
            $valor = trim((string) ($titulo[$campo] ?? ''));
            if ($valor !== '') {
                return $valor;
            }
        }

        return '0';
    }

    private function mapaCodigosVencimento(): array
    {
        $default = [
            1 => 30,
            2 => 5,
            3 => 10,
            4 => 20,
            5 => 15,
            6 => 1,
            7 => 25,
        ];

        $raw = trim((string) env('SGP_VENCIMENTO_CODES_MAP', ''));
        if ($raw === '') {
            return $default;
        }

        $map = [];
        foreach (explode(',', $raw) as $pair) {
            $item = trim($pair);
            if ($item === '' || !str_contains($item, ':')) {
                continue;
            }
            [$code, $day] = array_map('trim', explode(':', $item, 2));
            $c = (int) $code;
            $d = (int) $day;
            if ($c > 0 && $d >= 1 && $d <= 31) {
                $map[$c] = $d;
            }
        }

        return !empty($map) ? $map : $default;
    }

    private function getMaxPagesPerCodeAtual(): int
    {
        $fallback = max(1, (int) env('SGP_ADMIN_MAX_PAGES_PER_CODE', 250));
        $value = $this->getSettingInt('vencimentos_sgp_max_pages_per_code', $fallback);
        return max(1, min($this->maxCap(), $value));
    }

    private function targetSnapshotMs(): int
    {
        return max(120000, (int) env('SGP_SNAPSHOT_TARGET_MS', 900000));
    }

    private function capStep(): int
    {
        return max(1, (int) env('SGP_SNAPSHOT_CAP_STEP', 3));
    }

    private function maxCap(): int
    {
        return max(5, (int) env('SGP_ADMIN_MAX_PAGES_CAP', 120));
    }

    private function calcularNovoMaxPages(
        int $atual,
        int $duracaoMs,
        int $targetMs,
        int $erros,
        int $paginasLidas,
        int $qtdCodigos
    ): int {
        $step = $this->capStep();
        $maxCap = $this->maxCap();
        $atual = max(1, min($maxCap, $atual));
        $limiteEstimado = max(1, $atual * max(1, $qtdCodigos));
        $usoRelativo = $paginasLidas / $limiteEstimado;

        if ($erros > 0 || $duracaoMs > $targetMs) {
            return max(1, $atual - $step);
        }

        if ($duracaoMs < (int) floor($targetMs * 0.60) && $usoRelativo >= 0.70) {
            return min($maxCap, $atual + $step);
        }

        return $atual;
    }

    private function getSettingString(string $key, string $default = ''): string
    {
        if (!DB::getSchemaBuilder()->hasTable('app_settings')) {
            return $default;
        }
        $value = DB::table('app_settings')->where('key', $key)->value('value');
        return is_string($value) ? $value : $default;
    }

    private function getSettingInt(string $key, int $default = 0): int
    {
        $raw = $this->getSettingString($key, (string) $default);
        return is_numeric($raw) ? (int) $raw : $default;
    }

    private function setSettingString(string $key, string $value): void
    {
        if (!DB::getSchemaBuilder()->hasTable('app_settings')) {
            return;
        }

        DB::table('app_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now()]
        );
    }

    private function setSettingInt(string $key, int $value): void
    {
        $this->setSettingString($key, (string) $value);
    }
}
