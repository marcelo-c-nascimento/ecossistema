<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 3: o primeiro administrador fica guardado na contratação desde o "Salvar" (antes só ia no
 * "Ativar") e o endereço de acesso da empresa no sistema (o enderecos.principal que ele informa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contratacoes', function (Blueprint $table) {
            // {nome, email}: só antes da ativação, para o convite do primeiro administrador.
            $table->jsonb('administrador')->nullable();
            $table->string('endereco', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contratacoes', function (Blueprint $table) {
            $table->dropColumn(['administrador', 'endereco']);
        });
    }
};
