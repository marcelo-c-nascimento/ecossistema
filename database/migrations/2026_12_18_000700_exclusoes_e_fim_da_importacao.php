<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 3: a importação sai (a empresa que já existe num sistema é adotada pela própria ativação)
 * e entram as exclusões (apagar a empresa, ou um sistema dela, dentro de cada sistema, passo a
 * passo, com a situação de cada um). A contratação guarda o nome que a empresa tem no sistema
 * (lido na adoção), para o Ecossistema não trocar o nome lá sem querer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('divergencias_da_importacao');
        Schema::dropIfExists('importacoes');

        Schema::table('contratacoes', function (Blueprint $table) {
            $table->string('nome_no_sistema', 120)->nullable()->after('identificador');
        });

        Schema::create('exclusoes', function (Blueprint $table) {
            $table->id();
            // Ficam depois da exclusão (o histórico): a empresa e a contratação apagadas viram nulo.
            $table->foreignId('empresa_id')->nullable()->constrained('empresas')->nullOnDelete();
            $table->foreignId('contratacao_id')->nullable()->constrained('contratacoes')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            // empresa (a empresa inteira) ou contratacao (tirar um sistema da empresa).
            $table->string('alvo', 20);
            $table->string('descricao', 255);
            // em_andamento, feita, falhou.
            $table->string('situacao', 20)->default('em_andamento');
            // [{chave, tipo, contratacao_id, sistema, nome, situacao, mensagem, em}]
            $table->jsonb('passos')->default('[]');
            $table->timestamp('terminada_em')->nullable();
            $table->timestamps();
            $table->index(['empresa_id', 'situacao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exclusoes');

        Schema::table('contratacoes', function (Blueprint $table) {
            $table->dropColumn('nome_no_sistema');
        });

        Schema::create('importacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('quem', 120);
            $table->string('situacao', 20)->default('previa');
            $table->jsonb('respostas')->default('{}');
            $table->jsonb('plano')->default('{}');
            $table->jsonb('contagens')->default('{}');
            $table->timestamp('gravada_em')->nullable();
            $table->timestamps();
        });

        Schema::create('divergencias_da_importacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacao_id')->nullable()->constrained('importacoes')->nullOnDelete();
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
};
