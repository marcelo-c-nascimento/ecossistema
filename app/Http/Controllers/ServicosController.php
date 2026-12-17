<?php

namespace App\Http\Controllers;

use App\Models\Contratacao;
use App\Models\Sistema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A entrada de um Serviço no grupo "Serviços" do menu que ainda não tem tela de operação no
 * Ecossistema. Suporte e Enfeites têm as telas próprias (routes/telas-do-conectus.php, antes desta).
 */
class ServicosController extends Controller
{
    public function __invoke(Sistema $sistema): Response
    {
        abort_unless($sistema->e_servico, 404);

        return Inertia::render('servicos/Show', [
            'servico' => [
                ...$sistema->only(['id', 'nome', 'codigo', 'descricao']),
                'ligaEm' => $sistema->soServico() ? ['qualquer sistema'] : $sistema->ligaEm()->pluck('nome')->all(),
                'empresas' => Contratacao::query()->where('sistema_id', $sistema->id)->where('ligado', true)->distinct()->count('empresa_id'),
            ],
        ]);
    }
}
