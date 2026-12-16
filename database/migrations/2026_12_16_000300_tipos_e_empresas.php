<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de empresa (cadastráveis) com as áreas de atuação de cada um; as empresas clientes da
 * MarkCel, com o grupo (o mesmo dono) e as áreas escolhidas; as contratações (o sistema e, dentro
 * dele, os subsistemas e serviços ligados ou desligados); e os valores dos itens configuráveis
 * nos três níveis (tipo, área e empresa).
 */
return new class extends Migration
{
    public function up(): void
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

        Schema::create('grupos_de_empresas', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 120)->unique();
            $table->timestamps();
        });

        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            // O identificador curto, o mesmo em todos os sistemas. Não muda depois de criado.
            $table->string('codigo', 40)->unique();
            $table->string('nome', 120);
            $table->string('razao_social', 160)->nullable();
            $table->string('documento', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('cidade', 80)->nullable();
            $table->string('uf', 2)->nullable();
            $table->text('observacoes')->nullable();
            $table->foreignId('tipo_de_empresa_id')->constrained('tipos_de_empresa')->restrictOnDelete();
            $table->foreignId('grupo_id')->nullable()->constrained('grupos_de_empresas')->nullOnDelete();
            $table->string('situacao', 20)->default('ativa');
            $table->timestamp('suspensa_em')->nullable();
            $table->string('motivo_da_suspensao', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('areas_da_empresa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('area_de_atuacao_id')->constrained('areas_de_atuacao')->restrictOnDelete();
            // Quando duas áreas escolhidas mudam o mesmo item, vale a principal.
            $table->boolean('principal')->default(false);
            $table->unique(['empresa_id', 'area_de_atuacao_id']);
        });

        Schema::create('contratacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('sistema_id')->constrained('sistemas')->restrictOnDelete();
            // Vazio: o sistema contratado. Preenchido: um subsistema ou serviço dentro dele.
            $table->foreignId('dentro_de_id')->nullable()->constrained('contratacoes')->cascadeOnDelete();
            $table->boolean('ligado')->default(true);
            $table->timestamp('mudou_em')->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'sistema_id', 'dentro_de_id'])->nullsNotDistinct();
        });

        Schema::create('valores_configurados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_configuravel_id')->constrained('itens_configuraveis')->cascadeOnDelete();
            // Exatamente um dos três: o tipo, a área ou a empresa.
            $table->foreignId('tipo_de_empresa_id')->nullable()->constrained('tipos_de_empresa')->cascadeOnDelete();
            $table->foreignId('area_de_atuacao_id')->nullable()->constrained('areas_de_atuacao')->cascadeOnDelete();
            $table->foreignId('empresa_id')->nullable()->constrained('empresas')->cascadeOnDelete();
            $table->jsonb('valor')->nullable();
            $table->timestamps();
            $table->unique(['item_configuravel_id', 'tipo_de_empresa_id', 'area_de_atuacao_id', 'empresa_id'])->nullsNotDistinct();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('valores_configurados');
        Schema::dropIfExists('contratacoes');
        Schema::dropIfExists('areas_da_empresa');
        Schema::dropIfExists('empresas');
        Schema::dropIfExists('grupos_de_empresas');
        Schema::dropIfExists('areas_de_atuacao');
        Schema::dropIfExists('tipos_de_empresa');
    }
};
