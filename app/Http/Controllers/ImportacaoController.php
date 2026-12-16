<?php

namespace App\Http\Controllers;

use App\Models\DivergenciaDaImportacao;
use App\Models\Importacao;
use App\Models\Usuario;
use App\Support\Importacao\Importador;
use App\Support\Listas\ListaDaTela;
use App\Support\Registros\Registros;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Importação: as empresas que já estão nos sistemas. A tela mostra a última importação, as
 * contagens e as divergências para conferir; o Administrador pede a prévia e grava (a mesma do
 * comando ecossistema:importar). O Suporte só vê.
 */
class ImportacaoController extends Controller
{
    public function index(Request $request): Response
    {
        $ultima = Importacao::query()->where('situacao', 'gravada')->latest('id')->first();
        $previa = Importacao::query()->where('situacao', 'previa')
            ->when($ultima, fn ($q) => $q->where('id', '>', $ultima->id))->latest('id')->first();
        $filtro = $request->query('ver') === 'todas' ? 'todas' : 'abertas';

        $ordem = ListaDaTela::doPedido($request, [
            'quando' => 'divergencias_da_importacao.id',
            'tipo' => 'divergencias_da_importacao.tipo',
            'sistema' => 'divergencias_da_importacao.sistema',
            'empresa' => '(select lower(nome) from empresas where empresas.id = divergencias_da_importacao.empresa_id)',
        ]);

        $consulta = DivergenciaDaImportacao::query()->with(['empresa:id,nome,codigo', 'conferidaPor:id,nome'])
            ->when($filtro === 'abertas', fn (Builder $q) => $q->whereNull('conferida_em'))
            ->latest('id');

        return Inertia::render('Importacao', [
            'ultima' => $ultima ? $this->resumo($ultima) : null,
            'previa' => $previa ? [...$this->resumo($previa), 'plano' => $previa->plano] : null,
            'abertas' => DivergenciaDaImportacao::query()->whereNull('conferida_em')->count(),
            'filtro' => $filtro,
            'divergencias' => $ordem->paginar($consulta)->through(fn (DivergenciaDaImportacao $d) => [
                'id' => $d->id,
                'tipo' => $d->tipo,
                'tipoRotulo' => self::rotulo($d->tipo),
                'sistema' => $d->sistema,
                'identificador' => $d->identificador,
                'empresa' => $d->empresa ? ['id' => $d->empresa->id, 'nome' => $d->empresa->nome, 'codigo' => $d->empresa->codigo] : null,
                'descricao' => $d->descricao,
                'quando' => $d->created_at->toIso8601String(),
                'vistaEm' => $d->vista_em?->toIso8601String(),
                'conferidaEm' => $d->conferida_em?->toIso8601String(),
                'conferidaPor' => $d->conferidaPor?->nome,
            ]),
            'lista' => $ordem->paraATela(),
        ]);
    }

    public function previa(Importador $importador): RedirectResponse
    {
        $usuario = $this->usuario();
        $previa = $importador->previa(null, $usuario, $usuario->nome ?? 'Sistema');
        Registros::registrar('importacao.previa', 'Pediu a prévia da importação: '.$importador->resumo($previa->contagens).'.', $previa);

        return to_route('importacao')->with('toast', ['type' => 'success', 'message' => 'Prévia pronta: confira o que a importação faz antes de gravar.']);
    }

    public function gravar(Importador $importador, Importacao $importacao): RedirectResponse
    {
        $maisNova = Importacao::query()->latest('id')->value('id');

        if ($importacao->situacao !== 'previa' || $importacao->id !== $maisNova) {
            throw ValidationException::withMessages(['importacao' => 'Esta prévia não vale mais: peça uma nova.']);
        }

        $importador->gravar($importacao, $this->usuario());

        return to_route('importacao')->with('toast', ['type' => 'success', 'message' => 'Importação gravada: '.$importador->resumo($importacao->contagens).'.']);
    }

    public function conferir(DivergenciaDaImportacao $divergencia): RedirectResponse
    {
        if ($divergencia->conferida_em === null) {
            $divergencia->update(['conferida_em' => now(), 'conferida_por_id' => $this->usuario()?->id]);
            Registros::registrar('importacao.divergencia_conferida', "Marcou como conferida: {$divergencia->descricao}", $divergencia->empresa, ['divergencia' => $divergencia->id]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => 'Marcada como conferida.']);
    }

    public static function rotulo(string $tipo): string
    {
        return match ($tipo) {
            'sem_resposta' => 'Sistema não respondeu',
            'nome_diferente' => 'Nome diferente',
            'casada_pelo_nome' => 'Casada pelo nome',
            'ligacao_sem_empresa' => 'Ligação para empresa que não existe',
            'ligacao_de_um_lado' => 'Ligação de um lado só',
            'conexao_sem_empresa' => 'Conexão para empresa que não existe',
            'conexao_inativa' => 'Conexão inativa',
            'identificador_repetido' => 'Identificador repetido',
            'identificador_diferente' => 'Identificador diferente',
            'servico_desconhecido' => 'Serviço desconhecido',
            'sistema_desconhecido' => 'Sistema desconhecido',
            'sem_sistema_principal' => 'Sem sistema principal',
            default => $tipo,
        };
    }

    /** @return array<string, mixed> */
    private function resumo(Importacao $i): array
    {
        return [
            'id' => $i->id,
            'quem' => $i->quem,
            'situacao' => $i->situacao,
            'quando' => ($i->gravada_em ?? $i->created_at)->toIso8601String(),
            'contagens' => $i->contagens,
        ];
    }

    private function usuario(): ?Usuario
    {
        $usuario = Auth::user();

        return $usuario instanceof Usuario ? $usuario : null;
    }
}
