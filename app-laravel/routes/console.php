<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use App\Services\VencimentosAutomationService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('portal:vencimentos:snapshot {--lote=400}', function () {
    $service = app(VencimentosAutomationService::class);
    $inicio = microtime(true);
    $resultado = $service->snapshotVencimentos(null, (int) $this->option('lote'));
    $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

    $service->registrarRun(
        'snapshot',
        ($resultado['ok'] ?? false) ? 'ok' : 'erro',
        (string) ($resultado['referencia_data'] ?? ''),
        (int) ($resultado['total_cpfs'] ?? 0),
        0,
        (int) ($resultado['total_erros'] ?? 0),
        $duracaoMs,
        json_encode($resultado, JSON_UNESCAPED_UNICODE)
    );

    if (!($resultado['ok'] ?? false)) {
        $this->error((string) ($resultado['erro'] ?? 'Falha ao executar snapshot.'));
        return self::FAILURE;
    }

    $this->info('Snapshot concluido.');
    return self::SUCCESS;
})->purpose('Executa snapshot diario de vencimentos do SGP');

Artisan::command('portal:vencimentos:notificar', function () {
    $service = app(VencimentosAutomationService::class);
    $inicio = microtime(true);
    $resultado = $service->notificarRegua();
    $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

    $service->registrarRun(
        'regua',
        ($resultado['ok'] ?? false) ? 'ok' : 'erro',
        (string) ($resultado['referencia_data'] ?? ''),
        (int) ($resultado['enviados'] ?? 0) + (int) ($resultado['ignoradas'] ?? 0),
        (int) ($resultado['enviados'] ?? 0),
        (int) ($resultado['erros'] ?? 0),
        $duracaoMs,
        json_encode($resultado, JSON_UNESCAPED_UNICODE)
    );

    if (!($resultado['ok'] ?? false)) {
        $this->error((string) ($resultado['erro'] ?? 'Falha ao executar regua.'));
        return self::FAILURE;
    }

    $this->info('Regua executada.');
    return self::SUCCESS;
})->purpose('Dispara notificacoes da regua D-5/D-1/D0/D+1/D+3');

Artisan::command('portal:vencimentos:retencao {--dias=90}', function () {
    $service = app(VencimentosAutomationService::class);
    $dias = (int) $this->option('dias');
    $resultado = $service->aplicarRetencao($dias);
    $this->info('Retencao executada.');
    return self::SUCCESS;
})->purpose('Aplica retencao de snapshots e logs de vencimento');

Artisan::command('portal:vencimentos:limpar-pagas {--limite-cpfs=3000}', function () {
    $service = app(VencimentosAutomationService::class);
    $inicio = microtime(true);
    $resultado = $service->limparNotificacoesVencimentoPagas((int) $this->option('limite-cpfs'));
    $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);

    $service->registrarRun(
        'limpar-pagas',
        ($resultado['ok'] ?? false) ? 'ok' : 'erro',
        now('America/Bahia')->toDateString(),
        (int) ($resultado['notificacoes_verificadas'] ?? 0),
        (int) ($resultado['apagadas'] ?? 0),
        (int) ($resultado['erros'] ?? 0),
        $duracaoMs,
        json_encode($resultado, JSON_UNESCAPED_UNICODE)
    );

    if (!($resultado['ok'] ?? false)) {
        $this->error((string) ($resultado['erro'] ?? 'Falha na limpeza de notificacoes pagas.'));
        return self::FAILURE;
    }

    $this->info('Limpeza de notificacoes pagas concluida.');
    return self::SUCCESS;
})->purpose('Remove notificacoes de vencimento quando titulo nao estiver mais em aberto no SGP');

Schedule::command('portal:vencimentos:snapshot --lote=400')
    ->dailyAt('02:10')
    ->timezone('America/Bahia')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falha na rotina agendada de snapshot de vencimentos.');
    });

Schedule::command('portal:vencimentos:notificar')
    ->dailyAt('03:00')
    ->timezone('America/Bahia')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falha na rotina agendada de notificacao de vencimentos.');
    });

Schedule::command('portal:vencimentos:retencao --dias=90')
    ->dailyAt('04:00')
    ->timezone('America/Bahia')
    ->withoutOverlapping();

Schedule::command('portal:vencimentos:limpar-pagas --limite-cpfs=3000')
    ->dailyAt('00:20')
    ->timezone('America/Bahia')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Falha na rotina agendada de limpeza de notificacoes pagas.');
    });
