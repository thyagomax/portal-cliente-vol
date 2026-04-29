<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chamados', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('tipo', 80)->default('Outros');
            $table->text('descricao')->nullable();
            $table->string('cliente_nome', 255)->nullable();
            $table->string('cliente_cpf', 20)->index();
            $table->unsignedBigInteger('contrato_id')->nullable()->index();
            $table->dateTime('data_criacao')->nullable()->index();
            $table->string('status', 30)->default('aberto')->index();
            $table->string('cliente_telefone', 60)->nullable();
            $table->string('cliente_endereco', 255)->nullable();
        });

        Schema::create('mensagens', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('chamado_id', 64)->index();
            $table->string('remetente', 80)->nullable();
            $table->string('remetente_nome', 120)->nullable();
            $table->string('tipo', 30)->default('texto');
            $table->dateTime('data_envio')->nullable()->index();
            $table->boolean('lida')->default(false)->index();
            $table->boolean('apagada')->default(false)->index();
            $table->text('mensagem')->nullable();
            $table->string('arquivo_nome', 255)->nullable();
            $table->text('arquivo_url')->nullable();
            $table->string('arquivo_tipo', 40)->nullable();
            $table->string('comando_tipo', 40)->nullable();
            $table->text('comando_url')->nullable();
            $table->string('comando_texto', 255)->nullable();
        });

        Schema::create('historico_clientes', function (Blueprint $table) {
            $table->string('cliente_cpf', 20)->primary();
            $table->string('cliente_nome', 255)->nullable();
            $table->string('cliente_telefone', 60)->nullable();
            $table->string('cliente_endereco', 255)->nullable();
            $table->unsignedInteger('total_atendimentos')->default(0);
            $table->dateTime('ultimo_contato')->nullable()->index();
        });

        Schema::create('historico_atendimentos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('atendimento_id', 64)->nullable()->index();
            $table->string('cliente_cpf', 20)->index();
            $table->string('chamado_id', 64)->nullable()->index();
            $table->string('tipo', 80)->nullable();
            $table->text('descricao_inicial')->nullable();
            $table->dateTime('data_criacao')->nullable()->index();
            $table->dateTime('data_encerramento')->nullable()->index();
            $table->unsignedInteger('total_mensagens')->default(0);
        });

        Schema::create('historico_mensagens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('historico_atendimento_pk')->index();
            $table->string('mensagem_id_original', 64)->nullable();
            $table->string('chamado_id', 64)->nullable()->index();
            $table->string('remetente', 80)->nullable();
            $table->string('remetente_nome', 120)->nullable();
            $table->string('tipo', 30)->default('texto');
            $table->dateTime('data_envio')->nullable()->index();
            $table->boolean('lida')->default(false);
            $table->boolean('apagada')->default(false);
            $table->text('mensagem')->nullable();
            $table->string('arquivo_nome', 255)->nullable();
            $table->text('arquivo_url')->nullable();
            $table->string('arquivo_tipo', 40)->nullable();
            $table->string('comando_tipo', 40)->nullable();
            $table->text('comando_url')->nullable();
            $table->string('comando_texto', 255)->nullable();
        });

        Schema::create('liberacoes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('cliente_cpf', 20)->index();
            $table->string('contrato_id', 30)->index();
            $table->dateTime('data')->nullable()->index();
            $table->string('protocolo', 80)->unique();
        });

        Schema::create('notificacoes', function (Blueprint $table) {
            $table->string('id', 80)->primary();
            $table->string('titulo', 255)->nullable();
            $table->text('mensagem')->nullable();
            $table->text('arquivo_url')->nullable();
            $table->string('remetente', 80)->nullable();
            $table->string('remetente_nome', 120)->nullable();
            $table->dateTime('data_envio')->nullable()->index();
            $table->boolean('global_flag')->default(true);
        });

        Schema::create('notificacoes_leituras', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('notificacao_id', 80)->index();
            $table->string('cliente_cpf', 20)->index();
            $table->boolean('lida')->default(false);
            $table->dateTime('data_leitura')->nullable()->index();
            $table->unique(['notificacao_id', 'cliente_cpf']);
        });

        Schema::create('notificacoes_excluidas', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('notificacao_id', 80)->index();
            $table->string('cliente_cpf', 20)->index();
            $table->dateTime('data_exclusao')->nullable()->index();
            $table->unique(['notificacao_id', 'cliente_cpf']);
        });

        Schema::create('mikrotik_servers', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('nome', 120);
            $table->string('ip', 120);
            $table->unsignedInteger('port')->default(22);
            $table->string('usuario', 120);
            $table->string('senha', 255);
            $table->boolean('ativo')->default(true)->index();
        });

        Schema::create('atendentes', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('nome', 120);
            $table->string('login', 80)->unique();
            $table->string('senha_hash', 255);
            $table->string('role', 40)->default('atendente');
            $table->boolean('ativo')->default(true)->index();
            $table->dateTime('criado_em')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atendentes');
        Schema::dropIfExists('mikrotik_servers');
        Schema::dropIfExists('notificacoes_excluidas');
        Schema::dropIfExists('notificacoes_leituras');
        Schema::dropIfExists('notificacoes');
        Schema::dropIfExists('liberacoes');
        Schema::dropIfExists('historico_mensagens');
        Schema::dropIfExists('historico_atendimentos');
        Schema::dropIfExists('historico_clientes');
        Schema::dropIfExists('mensagens');
        Schema::dropIfExists('chamados');
    }
};

