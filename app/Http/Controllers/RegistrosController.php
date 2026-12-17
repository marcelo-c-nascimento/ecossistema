<?php

namespace App\Http\Controllers;

use App\Models\Registro;
use App\Support\Listas\ListaDaTela;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Registros: toda ação no Ecossistema (quem, quando, o quê). Somente leitura. */
class RegistrosController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $ordem = ListaDaTela::doPedido($request, [
            'quando' => 'registros.id',
            'quem' => 'lower(registros.quem)',
            'acao' => 'registros.acao',
            'ip' => 'registros.ip',
        ], porPagina: 50);

        $busca = trim((string) $request->query('busca', ''));

        $consulta = Registro::query()
            ->when($busca !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereRaw('lower(descricao) like ?', ['%'.mb_strtolower($busca).'%'])
                ->orWhereRaw('lower(quem) like ?', ['%'.mb_strtolower($busca).'%'])
                ->orWhere('acao', 'like', '%'.mb_strtolower($busca).'%')))
            ->latest('id');

        return Inertia::render('Registros', [
            'registros' => $ordem->paginar($consulta)->withQueryString()->through(fn (Registro $r) => self::linha($r)),
            'lista' => $ordem->paraATela(),
            'busca' => $busca,
            // As abas dos sistemas que mostram os registros deles (Etapa 3).
            'sistemas' => PlataformaDoSistemaController::comRegistros(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function linha(Registro $r): array
    {
        return [
            'id' => $r->id,
            'quando' => $r->created_at->toIso8601String(),
            'autor' => $r->quem,
            'acao' => $r->acao,
            'descricao' => $r->descricao,
            'alvo' => $r->alvo_tipo !== null ? "{$r->alvo_tipo} #{$r->alvo_id}" : null,
            'ip' => $r->ip,
        ];
    }
}
