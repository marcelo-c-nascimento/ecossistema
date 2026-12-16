<?php

use App\Support\Cadastros\CargaInicial;
use Illuminate\Database\Migrations\Migration;

/**
 * A carga inicial (Encorpus, Conectus, Suporte e Enfeites, e os módulos do Conectus). Só cria o
 * que falta: rodar de novo não muda nada, e o que a equipe editou fica como está.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Os sistemas que vieram da carga da Etapa 1 ganham os campos novos (pede o administrador).
        CargaInicial::aplicar(completarCamposNovos: true);
    }

    public function down(): void
    {
        // Os sistemas e módulos ficam: depois da carga, são da equipe.
    }
};
