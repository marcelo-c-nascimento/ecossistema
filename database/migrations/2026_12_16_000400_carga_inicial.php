<?php

use Illuminate\Database\Migrations\Migration;

/**
 * A carga inicial da Etapa 1 (sistemas, itens configuráveis, tipos de empresa e áreas). Na Etapa 2
 * os tipos, as áreas e os itens saíram: a carga passou para a migration
 * 2026_12_17_000500_carga_da_etapa_2 (só os sistemas e os módulos), que roda depois de as tabelas
 * novas existirem. Onde esta já rodou (a demonstração), nada muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A carga roda em 2026_12_17_000500_carga_da_etapa_2.
    }

    public function down(): void
    {
        //
    }
};
