<?php

use App\Http\Controllers\AtendenteController;
use App\Http\Controllers\PortalApiController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\VencimentosAutomationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/portal-cliente/login');
Route::redirect('/portal-cliente', '/portal-cliente/login');
Route::redirect('/chat-atendente', '/portal-cliente/chat-atendente.php');
Route::redirect('/portal-cliente/chat-atendente', '/portal-cliente/chat-atendente.php');
Route::redirect('/login-atendente', '/portal-cliente/login-atendente.php');
Route::redirect('/portal-cliente/login-atendente', '/portal-cliente/login-atendente.php');

$registerWebRoutes = function (): void {
    Route::any('/tools/{path?}', fn () => abort(403))->where('path', '.*');
    Route::any('/backups/{path?}', fn () => abort(403))->where('path', '.*');
    Route::any('/data/{path?}', fn () => abort(403))->where('path', '.*');
    Route::any('/.env', fn () => abort(403));

    Route::get('/login', [PortalController::class, 'login']);
    Route::post('/login', [PortalController::class, 'doLogin'])->middleware('throttle:portal-login');
    Route::post('/logout', [PortalController::class, 'logout']);
    Route::get('/logout.php', [PortalController::class, 'logoutPage']);
    Route::get('/arquivo-upload/{arquivo}', [PortalController::class, 'arquivoUpload'])->where('arquivo', '[^/]+');

    Route::middleware('cliente.auth')->group(function () {
        Route::get('/painel-modern.php', [PortalController::class, 'dashboard']);
        Route::get('/minhas-faturas.php', [PortalController::class, 'faturas']);
        Route::get('/abrir-chamado.php', [PortalController::class, 'abrirChamado']);
        Route::get('/chat-cliente.php', [PortalController::class, 'chatCliente']);
        Route::get('/meus-dados.php', [PortalController::class, 'meusDados']);
        Route::get('/meu-historico.php', [PortalController::class, 'historico']);
        Route::get('/liberar-sinal.php', [PortalController::class, 'liberarSinal']);
        Route::get('/alterar-senha.php', [PortalController::class, 'alterarSenha']);
        Route::get('/alterar-senha-wifi.php', [PortalController::class, 'alterarSenhaWifi']);
    });

    Route::get('/configuracoes.php', function (Request $request) {
        if ((string) $request->session()->get('atendente_nome', '') !== '') {
            return app(AtendenteController::class)->configuracoes($request);
        }

        if ((string) $request->session()->get('cliente_cpf', '') !== '') {
            return app(PortalController::class)->configuracoes();
        }

        return redirect('/portal-cliente/login');
    });

    Route::get('/login-atendente.php', [AtendenteController::class, 'login']);
    Route::post('/login-atendente.php', [AtendenteController::class, 'doLogin'])->middleware('throttle:portal-login');
    Route::post('/logout-atendente.php', [AtendenteController::class, 'logout']);
    Route::middleware('atendente.auth')->group(function () {
        Route::get('/chat-atendente.php', [AtendenteController::class, 'chat']);
        Route::get('/historico-atendimentos.php', [AtendenteController::class, 'historico']);
        Route::get('/configuracoes-atendente.php', [AtendenteController::class, 'configuracoes']);
        Route::get('/vencimentos-dashboard.php', [AtendenteController::class, 'vencimentos']);
    });
};

$registerApiRoutes = function (): void {
    Route::post('/cliente/chamados', [PortalApiController::class, 'abrirChamado'])->middleware('throttle:portal-write');
    Route::get('/cliente/chamado-aberto', [PortalApiController::class, 'chamadoAbertoCliente'])->middleware('throttle:portal-read');
    Route::get('/atendente/chamados', [PortalApiController::class, 'listarChamados'])->middleware('throttle:portal-read');
    Route::get('/atendente/mensagens', [PortalApiController::class, 'listarMensagensAtendente'])->middleware('throttle:portal-read');
    Route::get('/atendente/digitando', [PortalApiController::class, 'listarDigitandoAtendente'])->middleware('throttle:portal-read');
    Route::post('/atendente/chamados/{chamadoId}/marcar-lidas', [PortalApiController::class, 'marcarMensagensLidasAtendente'])->middleware('throttle:portal-write');
    Route::post('/chamados/{chamadoId}/encerrar', [PortalApiController::class, 'encerrarChamado'])->middleware('throttle:portal-write');

    Route::get('/chamados/{chamadoId}/mensagens', [PortalApiController::class, 'listarMensagens'])->middleware('throttle:portal-read');
    Route::post('/chamados/{chamadoId}/mensagens', [PortalApiController::class, 'enviarMensagem'])->middleware('throttle:portal-write');
    Route::post('/chamados/{chamadoId}/digitando', [PortalApiController::class, 'atualizarDigitando'])->middleware('throttle:portal-write');
    Route::get('/chamados/{chamadoId}/digitando', [PortalApiController::class, 'statusDigitando'])->middleware('throttle:portal-read');
    Route::delete('/mensagens/{mensagemId}', [PortalApiController::class, 'excluirMensagem'])->middleware('throttle:portal-write');

    Route::post('/atendente/campanhas', [PortalApiController::class, 'enviarCampanha'])->middleware('throttle:portal-write');
    Route::get('/atendente/campanhas', [PortalApiController::class, 'listarCampanhas'])->middleware('throttle:portal-read');
    Route::put('/atendente/campanhas/{campanhaId}', [PortalApiController::class, 'editarCampanha'])->middleware('throttle:portal-write');
    Route::get('/atendente/campanhas/{campanhaId}', [PortalApiController::class, 'obterCampanha'])->middleware('throttle:portal-read');
    Route::delete('/atendente/campanhas/{campanhaId}', [PortalApiController::class, 'excluirCampanha'])->middleware('throttle:portal-write');
    Route::delete('/atendente/campanhas-automaticas', [PortalApiController::class, 'excluirCampanhasAutomaticas'])->middleware('throttle:portal-write');
    Route::delete('/atendente/historico/atendimentos/{atendimentoId}', [PortalApiController::class, 'excluirAtendimentoHistorico'])->middleware('throttle:portal-write');
    Route::delete('/atendente/historico/clientes/{cpf}', [PortalApiController::class, 'excluirHistoricoCliente'])->middleware('throttle:portal-write');
    Route::get('/atendente/sgp-login', [PortalApiController::class, 'buscarLoginSgp'])->middleware('throttle:portal-read');
    Route::get('/atendente/mikrotik-status', [PortalApiController::class, 'buscarStatusMikrotik'])->middleware('throttle:portal-read');
    Route::post('/atendente/alterar-senha', [PortalApiController::class, 'alterarSenhaAtendente'])->middleware('throttle:portal-write');
    Route::get('/atendente/security-settings', [PortalApiController::class, 'obterConfiguracoesSeguranca'])->middleware('throttle:portal-read');
    Route::post('/atendente/security-settings', [PortalApiController::class, 'salvarConfiguracoesSeguranca'])->middleware('throttle:portal-write');
    Route::post('/atendente/security-settings/test-alert', [PortalApiController::class, 'testarAlertaSegurancaWhatsapp'])->middleware('throttle:portal-write');
    Route::get('/atendente/vencimentos/dashboard', [VencimentosAutomationController::class, 'dashboard'])->middleware('throttle:portal-read');
    Route::post('/atendente/vencimentos/snapshot', [VencimentosAutomationController::class, 'executarSnapshot'])->middleware('throttle:portal-write');
    Route::post('/atendente/vencimentos/notificar-regua', [VencimentosAutomationController::class, 'executarRegua'])->middleware('throttle:portal-write');
    Route::post('/atendente/vencimentos/notificar-dia', [VencimentosAutomationController::class, 'enviarManualDia'])->middleware('throttle:portal-write');
    Route::post('/atendente/vencimentos/prever-cpf', [VencimentosAutomationController::class, 'preverManualCpf'])->middleware('throttle:portal-write');
    Route::post('/atendente/vencimentos/notificar-cpf', [VencimentosAutomationController::class, 'enviarManualCpf'])->middleware('throttle:portal-write');
    Route::post('/atendente/vencimentos/testar-cpf', [VencimentosAutomationController::class, 'enviarTesteCpf'])->middleware('throttle:portal-write');
    Route::get('/atendente/usuarios', [PortalApiController::class, 'listarUsuariosAtendente'])->middleware('throttle:portal-read');
    Route::post('/atendente/usuarios', [PortalApiController::class, 'criarUsuarioAtendente'])->middleware('throttle:portal-write');
    Route::put('/atendente/usuarios/{userId}', [PortalApiController::class, 'editarUsuarioAtendente'])->middleware('throttle:portal-write');
    Route::patch('/atendente/usuarios/{userId}/toggle', [PortalApiController::class, 'alternarUsuarioAtendente'])->middleware('throttle:portal-write');
    Route::delete('/atendente/usuarios/{userId}', [PortalApiController::class, 'excluirUsuarioAtendente'])->middleware('throttle:portal-write');
    Route::get('/atendente/mikrotik/servidores', [PortalApiController::class, 'listarServidoresMikrotik'])->middleware('throttle:portal-read');
    Route::post('/atendente/mikrotik/servidores', [PortalApiController::class, 'criarServidorMikrotik'])->middleware('throttle:portal-write');
    Route::put('/atendente/mikrotik/servidores/{serverId}', [PortalApiController::class, 'editarServidorMikrotik'])->middleware('throttle:portal-write');
    Route::patch('/atendente/mikrotik/servidores/{serverId}/toggle', [PortalApiController::class, 'alternarServidorMikrotik'])->middleware('throttle:portal-write');
    Route::delete('/atendente/mikrotik/servidores/{serverId}', [PortalApiController::class, 'excluirServidorMikrotik'])->middleware('throttle:portal-write');

    Route::get('/cliente/notificacoes', [PortalApiController::class, 'listarNotificacoesCliente'])->middleware('throttle:portal-read');
    Route::put('/cliente/notificacoes/{notificacaoId}/lida', [PortalApiController::class, 'marcarNotificacaoLida'])->middleware('throttle:portal-write');
    Route::delete('/cliente/notificacoes/{notificacaoId}', [PortalApiController::class, 'excluirNotificacaoCliente'])->middleware('throttle:portal-write');
    Route::post('/cliente/push-subscriptions', [PortalApiController::class, 'registrarPushSubscription'])->middleware('throttle:portal-write');
    Route::delete('/cliente/push-subscriptions', [PortalApiController::class, 'removerPushSubscription'])->middleware('throttle:portal-write');
    Route::post('/cliente/liberar-sinal', [PortalApiController::class, 'liberarSinalCliente'])->middleware('throttle:portal-write');
    Route::post('/cliente/alterar-senha-central', [PortalApiController::class, 'alterarSenhaCentralCliente'])->middleware('throttle:portal-write');
    Route::get('/atendente/push-subscriptions', [PortalApiController::class, 'listarPushSubscriptions'])->middleware('throttle:portal-read');
    Route::post('/atendente/push-subscriptions/test', [PortalApiController::class, 'testarPushSubscription'])->middleware('throttle:portal-write');
};

$registerWebRoutes();
Route::prefix('/portal-cliente')->group($registerWebRoutes);

Route::prefix('/api')->group($registerApiRoutes);
Route::prefix('/portal-cliente/api')->group($registerApiRoutes);
Route::fallback(fn () => redirect('/portal-cliente/login'));
