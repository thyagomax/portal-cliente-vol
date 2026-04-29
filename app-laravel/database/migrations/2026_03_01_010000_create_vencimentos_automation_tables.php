<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vencimentos_snapshot', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->date('referencia_data')->index();
            $table->string('cliente_cpf', 20)->index();
            $table->string('contrato_id', 40)->index();
            $table->date('data_vencimento')->index();
            $table->unsignedTinyInteger('dia_vencimento')->index();
            $table->decimal('valor', 10, 2)->nullable();
            $table->string('status_titulo', 40)->nullable();
            $table->timestamps();

            $table->unique(
                ['referencia_data', 'cliente_cpf', 'contrato_id', 'data_vencimento'],
                'uk_ref_contrato_venc'
            );
        });

        Schema::create('vencimentos_notificacoes_enviadas', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('cliente_cpf', 20)->index();
            $table->string('contrato_id', 40)->index();
            $table->date('data_vencimento')->index();
            $table->string('marco', 50)->index();
            $table->string('notificacao_id', 80)->nullable()->index();
            $table->dateTime('enviado_em')->index();
            $table->timestamps();

            $table->unique(
                ['cliente_cpf', 'contrato_id', 'data_vencimento', 'marco'],
                'uk_unico_envio_venc'
            );
        });

        Schema::create('vencimentos_job_runs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('job_name', 60)->index();
            $table->string('status', 20)->index();
            $table->date('referencia_data')->nullable()->index();
            $table->dateTime('started_at')->nullable()->index();
            $table->dateTime('finished_at')->nullable()->index();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('total_processados')->default(0);
            $table->unsignedInteger('total_enviados')->default(0);
            $table->unsignedInteger('total_erros')->default(0);
            $table->text('resumo')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vencimentos_job_runs');
        Schema::dropIfExists('vencimentos_notificacoes_enviadas');
        Schema::dropIfExists('vencimentos_snapshot');
    }
};

