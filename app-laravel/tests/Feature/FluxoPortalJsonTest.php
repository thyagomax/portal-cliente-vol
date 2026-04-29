<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Tests\TestCase;

class FluxoPortalJsonTest extends TestCase
{
    private array $backup = [];

    private function path(string $file): string
    {
        return base_path('../data/' . $file);
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['chamados.json', 'mensagens.json', 'historico.json', 'liberacoes.json', 'notificacoes.json'] as $file) {
            $path = $this->path($file);
            $this->backup[$file] = file_exists($path) ? file_get_contents($path) : null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->backup as $file => $content) {
            $path = $this->path($file);
            if ($content === null) {
                @unlink($path);
            } else {
                file_put_contents($path, $content, LOCK_EX);
            }
        }

        parent::tearDown();
    }

    public function test_fluxo_completo_de_chamado_chat_e_encerramento(): void
    {
        $this->withoutMiddleware([VerifyCsrfToken::class]);

        // Cliente abre chamado
        $respAbertura = $this
            ->withSession(['cliente_cpf' => '12345678901', 'cliente_nome' => 'Cliente Teste'])
            ->postJson('/portal-cliente/api/cliente/chamados', [
                'tipo' => 'Outros',
                'descricao' => 'Chamado de teste E2E',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $chamadoId = $respAbertura->json('chamado_id');
        $this->assertNotEmpty($chamadoId);

        // Cliente envia mensagem
        $this
            ->withSession(['cliente_cpf' => '12345678901', 'cliente_nome' => 'Cliente Teste'])
            ->postJson('/portal-cliente/api/chamados/' . $chamadoId . '/mensagens', [
                'mensagem' => 'Mensagem do cliente',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Atendente envia mensagem
        $this
            ->withSession(['atendente_nome' => 'Operador'])
            ->postJson('/portal-cliente/api/chamados/' . $chamadoId . '/mensagens', [
                'mensagem' => 'Resposta do atendente',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Atendente executa comando liberar
        $this
            ->withSession(['atendente_nome' => 'Operador'])
            ->postJson('/portal-cliente/api/chamados/' . $chamadoId . '/mensagens', [
                'comando' => 'liberar',
                'mensagem' => 'Executando comando',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Lista mensagens do chamado
        $this
            ->withSession(['atendente_nome' => 'Operador'])
            ->getJson('/portal-cliente/api/chamados/' . $chamadoId . '/mensagens')
            ->assertOk()
            ->assertJson(['success' => true]);

        // Atendente encerra chamado
        $this
            ->withSession(['atendente_nome' => 'Operador'])
            ->postJson('/portal-cliente/api/chamados/' . $chamadoId . '/encerrar')
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_fluxo_de_campanha_e_notificacoes_cliente(): void
    {
        $this->withoutMiddleware([VerifyCsrfToken::class]);

        // Garante um cliente na base para leitura de campanha
        $this
            ->withSession(['cliente_cpf' => '99999999999', 'cliente_nome' => 'Cliente Campanha'])
            ->postJson('/api/cliente/chamados', [
                'tipo' => 'Outros',
                'descricao' => 'Base para campanha',
            ])
            ->assertOk();

        // Atendente envia campanha
        $respCampanha = $this
            ->withSession(['atendente_nome' => 'Operador'])
            ->postJson('/api/atendente/campanhas', [
                'mensagem' => 'Campanha de teste',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $campanhaId = $respCampanha->json('campanha_id');
        $this->assertNotEmpty($campanhaId);

        // Cliente lista notificacoes
        $this
            ->withSession(['cliente_cpf' => '99999999999', 'cliente_nome' => 'Cliente Campanha'])
            ->getJson('/api/cliente/notificacoes')
            ->assertOk()
            ->assertJson(['success' => true]);

        // Cliente marca como lida e exclui
        $this
            ->withSession(['cliente_cpf' => '99999999999', 'cliente_nome' => 'Cliente Campanha'])
            ->putJson('/api/cliente/notificacoes/' . $campanhaId . '/lida')
            ->assertOk()
            ->assertJson(['success' => true]);

        $this
            ->withSession(['cliente_cpf' => '99999999999', 'cliente_nome' => 'Cliente Campanha'])
            ->deleteJson('/api/cliente/notificacoes/' . $campanhaId)
            ->assertOk()
            ->assertJson(['success' => true]);

        // Atendente exclui campanha
        $this
            ->withSession(['atendente_nome' => 'Operador'])
            ->deleteJson('/api/atendente/campanhas/' . $campanhaId)
            ->assertOk()
            ->assertJson(['success' => true]);
    }
}
