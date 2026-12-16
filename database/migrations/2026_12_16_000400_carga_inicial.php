<?php

use App\Support\Cadastros\CargaInicial;
use Illuminate\Database\Migrations\Migration;

/**
 * A carga inicial (Encorpus, Conectus, Suporte e Enfeites, os itens que cada um declara, os 4
 * tipos de empresa que estavam fixos no Conectus e as áreas dos pacotes de partida do Encorpus).
 * Tudo vira registro editável; a carga só cria o que falta (rodar de novo não muda nada).
 */
return new class extends Migration
{
    public function up(): void
    {
        CargaInicial::aplicar();
    }

    public function down(): void
    {
        // Os registros ficam: depois da carga, são da equipe (podem ter sido editados).
    }
};
