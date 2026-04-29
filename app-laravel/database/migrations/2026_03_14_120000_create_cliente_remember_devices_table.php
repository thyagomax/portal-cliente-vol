<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_remember_devices', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('cliente_cpf', 20)->index();
            $table->string('selector', 32)->unique();
            $table->string('token_hash', 255);
            $table->string('contrato_id', 40)->nullable()->index();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_used_at')->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_remember_devices');
    }
};
