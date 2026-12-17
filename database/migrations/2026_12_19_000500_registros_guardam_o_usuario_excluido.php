<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Excluir um usuário: os registros dele ficam (somente inserção) e continuam com o nome dele, que já
 * está gravado em "quem". A chave estrangeira (ON DELETE SET NULL) só tira o número do usuário do
 * registro, e o gatilho passa a aceitar essa única mudança: o usuário_id que vira nulo porque o
 * usuário não existe mais, com todo o resto igual. Qualquer outra alteração ou exclusão segue recusada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION registros_somente_insercao() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE'
                    AND OLD.usuario_id IS NOT NULL
                    AND NEW.usuario_id IS NULL
                    AND NOT EXISTS (SELECT 1 FROM usuarios WHERE id = OLD.usuario_id)
                    AND (to_jsonb(NEW) - 'usuario_id') = (to_jsonb(OLD) - 'usuario_id') THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'Os registros do Ecossistema não podem ser alterados nem excluídos.';
            END;
            $$ LANGUAGE plpgsql;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION registros_somente_insercao() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Os registros do Ecossistema não podem ser alterados nem excluídos.';
            END;
            $$ LANGUAGE plpgsql;
            SQL);
    }
};
