<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada execução do ecossistema:backup, com o resultado de cada parte (banco, arquivos, retenção): o
 * Ecossistema mostra no Início o último backup e avisa quando ele falhou ou atrasou.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups_executados', function (Blueprint $table) {
            $table->id();
            $table->timestamp('iniciado_em');
            $table->timestamp('terminado_em')->index();
            $table->boolean('ok');
            $table->json('partes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups_executados');
    }
};
