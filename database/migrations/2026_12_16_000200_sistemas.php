<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O cadastro único de Sistemas: cada item pode ser Sistema (a empresa usa sozinho),
 * Subsistema (roda dentro de outro sistema) e Serviço (aparece dentro dos sistemas, mas é
 * operado pela MarkCel por fora), em qualquer combinação. Cada item diz em quais sistemas pode
 * ser ligado, e declara os itens configuráveis dele.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sistemas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('nome', 80)->unique();
            $table->text('descricao')->nullable();
            $table->boolean('e_sistema')->default(false);
            $table->boolean('e_subsistema')->default(false);
            $table->boolean('e_servico')->default(false);
            $table->timestamps();
        });

        // Em quais sistemas o item pode ser ligado (subsistema ou serviço dentro de um sistema).
        Schema::create('onde_pode_ligar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sistema_id')->constrained('sistemas')->cascadeOnDelete();
            $table->foreignId('dentro_de_id')->constrained('sistemas')->cascadeOnDelete();
            $table->unique(['sistema_id', 'dentro_de_id']);
        });

        Schema::create('itens_configuraveis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sistema_id')->constrained('sistemas')->cascadeOnDelete();
            $table->string('chave', 80);
            $table->string('rotulo', 160);
            $table->string('grupo', 80)->nullable();
            // termo (singular e plural), texto, lista ou liga_desliga.
            $table->string('especie', 20);
            $table->jsonb('padrao')->nullable();
            $table->text('ajuda')->nullable();
            // A empresa pode ajustar este item só para ela (o terceiro nível).
            $table->boolean('empresa_ajusta')->default(false);
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();
            $table->unique(['sistema_id', 'chave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itens_configuraveis');
        Schema::dropIfExists('onde_pode_ligar');
        Schema::dropIfExists('sistemas');
    }
};
