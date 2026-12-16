<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registros de toda ação no Ecossistema (quem, quando, o quê). Somente inserção: o model recusa
 * alterar e excluir, e no PostgreSQL um gatilho recusa também quem for direto ao banco.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('quem', 160);
            $table->string('origem', 20)->default('tela');
            $table->string('acao', 80)->index();
            $table->text('descricao');
            $table->string('alvo_tipo', 60)->nullable();
            $table->unsignedBigInteger('alvo_id')->nullable();
            $table->jsonb('detalhes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['alvo_tipo', 'alvo_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION registros_somente_insercao() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'Os registros do Ecossistema não podem ser alterados nem excluídos.';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER registros_somente_insercao
                    BEFORE UPDATE OR DELETE ON registros
                    FOR EACH ROW EXECUTE FUNCTION registros_somente_insercao();
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS registros_somente_insercao ON registros; DROP FUNCTION IF EXISTS registros_somente_insercao();');
        }

        Schema::dropIfExists('registros');
    }
};
