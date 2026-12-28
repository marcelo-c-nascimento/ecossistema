<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * O módulo "Perguntas de fechamento do aniversário" do Conectus deixou de existir: sai do catálogo
 * de módulos do sistema e do mapa de módulos de todas as contratações.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('modulos_do_sistema')->where('chave', 'perguntas_de_fechamento')->delete();
        DB::statement("update contratacoes set modulos = modulos - 'perguntas_de_fechamento' where jsonb_exists(modulos, 'perguntas_de_fechamento')");
    }

    public function down(): void
    {
        // Nada a refazer: o módulo não existe mais.
    }
};
