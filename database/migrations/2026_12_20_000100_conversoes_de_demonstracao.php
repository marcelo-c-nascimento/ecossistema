<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Converter e desconverter em demonstração depois da ativação: cada rodada (ligar ou desligar a
 * demonstração num sistema contratado e nos subsistemas dentro dele, com a base de demonstração
 * ou zerando a base), passo a passo, com a situação de cada um, como a exclusão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversoes_de_demonstracao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            // converter (ligar a demonstração) ou tirar (desligar).
            $table->string('sentido', 20);
            // converter: com_base ou sem_base; tirar: manter ou zerar.
            $table->string('opcao', 20);
            $table->string('descricao', 255);
            // em_andamento, feita, falhou ou substituida.
            $table->string('situacao', 20)->default('em_andamento');
            // [{chave, tipo, contratacao_id, sistema, nome, situacao, mensagem, em}]
            $table->jsonb('passos')->default('[]');
            $table->timestamp('terminada_em')->nullable();
            $table->timestamps();
            $table->index(['contratacao_id', 'situacao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversoes_de_demonstracao');
    }
};
