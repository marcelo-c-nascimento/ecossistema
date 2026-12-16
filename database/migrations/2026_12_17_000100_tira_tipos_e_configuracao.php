<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 2: saem os tipos de empresa, as áreas de atuação (e a área principal), os itens
 * configuráveis com a conta em três níveis e o tipo da empresa. Nenhuma empresa, sistema,
 * contratação, grupo, usuário ou registro é apagado: só as tabelas e a coluna disso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('valores_configurados');
        Schema::dropIfExists('areas_da_empresa');
        Schema::dropIfExists('itens_configuraveis');

        if (Schema::hasColumn('empresas', 'tipo_de_empresa_id')) {
            Schema::table('empresas', function (Blueprint $table) {
                $table->dropConstrainedForeignId('tipo_de_empresa_id');
            });
        }

        Schema::dropIfExists('areas_de_atuacao');
        Schema::dropIfExists('tipos_de_empresa');
    }

    /** Volta a estrutura da Etapa 1 (vazia: os tipos, as áreas e os valores não voltam). */
    public function down(): void
    {
        Schema::create('tipos_de_empresa', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('nome', 80)->unique();
            $table->text('descricao')->nullable();
            $table->timestamps();
        });

        Schema::create('areas_de_atuacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tipo_de_empresa_id')->constrained('tipos_de_empresa')->cascadeOnDelete();
            $table->string('nome', 80);
            $table->text('descricao')->nullable();
            $table->timestamps();
            $table->unique(['tipo_de_empresa_id', 'nome']);
        });

        Schema::table('empresas', function (Blueprint $table) {
            $table->foreignId('tipo_de_empresa_id')->nullable()->after('observacoes')->constrained('tipos_de_empresa')->restrictOnDelete();
        });

        Schema::create('areas_da_empresa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('area_de_atuacao_id')->constrained('areas_de_atuacao')->restrictOnDelete();
            $table->boolean('principal')->default(false);
            $table->unique(['empresa_id', 'area_de_atuacao_id']);
        });

        Schema::create('itens_configuraveis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sistema_id')->constrained('sistemas')->cascadeOnDelete();
            $table->string('chave', 80);
            $table->string('rotulo', 160);
            $table->string('grupo', 80)->nullable();
            $table->string('especie', 20);
            $table->jsonb('padrao')->nullable();
            $table->text('ajuda')->nullable();
            $table->boolean('empresa_ajusta')->default(false);
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();
            $table->unique(['sistema_id', 'chave']);
        });

        Schema::create('valores_configurados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_configuravel_id')->constrained('itens_configuraveis')->cascadeOnDelete();
            $table->foreignId('tipo_de_empresa_id')->nullable()->constrained('tipos_de_empresa')->cascadeOnDelete();
            $table->foreignId('area_de_atuacao_id')->nullable()->constrained('areas_de_atuacao')->cascadeOnDelete();
            $table->foreignId('empresa_id')->nullable()->constrained('empresas')->cascadeOnDelete();
            $table->jsonb('valor')->nullable();
            $table->timestamps();
            $table->unique(['item_configuravel_id', 'tipo_de_empresa_id', 'area_de_atuacao_id', 'empresa_id'])->nullsNotDistinct();
        });
    }
};
