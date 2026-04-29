<?php

namespace Tests\Feature;

use Tests\TestCase;

class SmokeRotasMigradasTest extends TestCase
{
    public function test_rotas_cliente_e_atendente_respondem(): void
    {
        $this->get('/')->assertRedirect('/portal-cliente/login');
        $this->get('/portal-cliente')->assertRedirect('/portal-cliente/login');

        $this->get('/login')->assertOk();
        $this->get('/login-atendente.php')->assertOk();
        $this->get('/portal-cliente/login')->assertOk();
        $this->get('/portal-cliente/login-atendente.php')->assertOk();
        $this->get('/painel-modern.php')->assertRedirect('/portal-cliente/login');
        $this->get('/portal-cliente/painel-modern.php')->assertRedirect('/portal-cliente/login');

        $clienteSession = ['cliente_cpf' => '12345678901', 'cliente_nome' => 'Cliente Teste'];
        $this->withSession($clienteSession)->get('/painel-modern.php')->assertOk();
        $this->withSession($clienteSession)->get('/minhas-faturas.php')->assertOk();
        $this->withSession($clienteSession)->get('/abrir-chamado.php')->assertOk();
        $this->withSession($clienteSession)->get('/chat-cliente.php')->assertOk();
        $this->withSession($clienteSession)->get('/meus-dados.php')->assertOk();
        $this->withSession($clienteSession)->get('/meu-historico.php')->assertOk();
        $this->withSession($clienteSession)->get('/liberar-sinal.php')->assertOk();
        $this->withSession($clienteSession)->get('/alterar-senha.php')->assertOk();
        $this->withSession($clienteSession)->get('/alterar-senha-wifi.php')->assertOk();
        $this->withSession($clienteSession)->get('/configuracoes.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/painel-modern.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/minhas-faturas.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/abrir-chamado.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/chat-cliente.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/meus-dados.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/meu-historico.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/liberar-sinal.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/alterar-senha.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/alterar-senha-wifi.php')->assertOk();
        $this->withSession($clienteSession)->get('/portal-cliente/configuracoes.php')->assertOk();

        $atendenteSession = ['atendente_nome' => 'Operador'];
        $this->withSession($atendenteSession)->get('/chat-atendente.php')->assertOk();
        $this->withSession($atendenteSession)->get('/historico-atendimentos.php')->assertOk();
        $this->withSession($atendenteSession)->get('/portal-cliente/chat-atendente.php')->assertOk();
        $this->withSession($atendenteSession)->get('/portal-cliente/historico-atendimentos.php')->assertOk();
    }
}
