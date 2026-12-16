<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 2: as ativações (os passos de ligar um sistema, subsistema ou serviço numa empresa, com a
 * situação e a mensagem de cada um) e as importações dos sistemas (a prévia, o que foi gravado e
 * as divergências para conferir).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ativacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            // em_andamento, feita, falhou.
            $table->string('situacao', 20)->default('em_andamento');
            // [{chave, nome, situacao, mensagem, em}]
            $table->jsonb('passos')->default('[]');
            // O que a ativação leva (o primeiro administrador). Sem segredos.
            $table->jsonb('dados')->default('{}');
            $table->timestamp('terminada_em')->nullable();
            $table->timestamps();
            $table->index(['contratacao_id', 'id']);
        });

        Schema::create('importacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('quem', 120);
            // previa (só mostrou) ou gravada.
            $table->string('situacao', 20)->default('previa');
            // O que cada sistema respondeu (GET empresas), para gravar exatamente o que foi mostrado.
            $table->jsonb('respostas')->default('{}');
            $table->jsonb('plano')->default('{}');
            $table->jsonb('contagens')->default('{}');
            $table->timestamp('gravada_em')->nullable();
            $table->timestamps();
        });

        Schema::create('divergencias_da_importacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacao_id')->nullable()->constrained('importacoes')->nullOnDelete();
            // A mesma divergência em outra importação não repete: atualiza a que está aberta.
            $table->string('chave', 191);
            $table->string('tipo', 40);
            $table->string('sistema', 40)->nullable();
            $table->string('identificador', 120)->nullable();
            $table->foreignId('empresa_id')->nullable()->constrained('empresas')->nullOnDelete();
            $table->text('descricao');
            $table->timestamp('vista_em')->nullable();
            $table->timestamp('conferida_em')->nullable();
            $table->foreignId('conferida_por_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
            $table->index(['chave', 'conferida_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('divergencias_da_importacao');
        Schema::dropIfExists('importacoes');
        Schema::dropIfExists('ativacoes');
    }
};
