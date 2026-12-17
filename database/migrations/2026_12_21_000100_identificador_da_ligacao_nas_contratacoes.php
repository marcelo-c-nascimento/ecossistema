<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Subsistema (o Conectus dentro do Encorpus): o identificador que a ligação usa de verdade no
 * subsistema (o id_externo da ligação no Conectus). É com ele que o hospedeiro grava e confere a
 * conexão; pode ser diferente do identificador da empresa no subsistema (a ligação antiga da
 * clínica de demonstração usa "demonstracao" na empresa "demonstracao-encorpus"). E o sistema
 * ligado dono dessa ligação no subsistema: na clínica de demonstração não é "encorpus", é
 * "encorpus-demonstracao".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contratacoes', function (Blueprint $table): void {
            $table->string('identificador_da_ligacao', 100)->nullable()->after('identificador');
            $table->string('sistema_da_ligacao', 100)->nullable()->after('identificador_da_ligacao');
        });
    }

    public function down(): void
    {
        Schema::table('contratacoes', function (Blueprint $table): void {
            $table->dropColumn(['identificador_da_ligacao', 'sistema_da_ligacao']);
        });
    }
};
