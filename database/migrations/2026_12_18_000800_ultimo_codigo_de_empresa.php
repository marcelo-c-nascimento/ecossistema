<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O último código de empresa já dado. Com a exclusão de verdade, o maior código entre as empresas
 * que existem pode diminuir; o código de uma empresa excluída nunca volta a ser usado (os registros
 * dela continuam citando-o).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ultimo_codigo_de_empresa', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('ultimo');
        });

        $maior = (int) DB::table('empresas')->whereRaw("codigo ~ '^[0-9]{4}\$'")->max('codigo');
        DB::table('ultimo_codigo_de_empresa')->insert(['id' => 1, 'ultimo' => $maior]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ultimo_codigo_de_empresa');
    }
};
