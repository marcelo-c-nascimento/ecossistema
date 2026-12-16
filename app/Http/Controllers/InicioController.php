<?php

namespace App\Http\Controllers;

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDaEmpresa;
use App\Models\Contratacao;
use App\Models\DivergenciaDaImportacao;
use App\Models\Empresa;
use App\Models\Importacao;
use App\Models\Registro;
use App\Models\Sistema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Início: a visão geral (empresas, sistemas, em que pé está a ativação de cada um, a última
 * importação e as divergências abertas) e as últimas ações.
 */
class InicioController extends Controller
{
    public function __invoke(): Response
    {
        $porSistema = Contratacao::query()->where('ligado', true)
            ->selectRaw('sistema_id, situacao_da_ativacao, count(distinct empresa_id) as total')
            ->groupBy('sistema_id', 'situacao_da_ativacao')->get();
        $ultima = Importacao::query()->where('situacao', 'gravada')->latest('id')->first();

        return Inertia::render('Inicio', [
            'totais' => [
                'empresasAtivas' => Empresa::query()->where('situacao', SituacaoDaEmpresa::Ativa)->count(),
                'empresasSuspensas' => Empresa::query()->where('situacao', SituacaoDaEmpresa::Suspensa)->count(),
                'sistemas' => Sistema::query()->count(),
                'ativadas' => Contratacao::query()->where('ligado', true)->where('situacao_da_ativacao', SituacaoDaAtivacao::Ativada)->count(),
                'antigas' => Contratacao::query()->where('ligado', true)->where('situacao_da_ativacao', SituacaoDaAtivacao::Antiga)->count(),
                'pendentes' => Contratacao::query()->where('ligado', true)->whereIn('situacao_da_ativacao', [SituacaoDaAtivacao::NaoAtivada, SituacaoDaAtivacao::Falhou, SituacaoDaAtivacao::EmAndamento])->count(),
                'divergencias' => DivergenciaDaImportacao::query()->whereNull('conferida_em')->count(),
                'ultimaImportacao' => $ultima?->gravada_em?->toIso8601String(),
            ],
            'sistemas' => Sistema::query()->withCount('modulos')->orderBy('nome')->get()->map(function (Sistema $s) use ($porSistema) {
                $linhas = $porSistema->where('sistema_id', $s->id);
                $conta = fn (array $situacoes) => (int) $linhas->filter(fn ($l) => in_array($l->getAttribute('situacao_da_ativacao') instanceof SituacaoDaAtivacao ? $l->getAttribute('situacao_da_ativacao')->value : $l->getAttribute('situacao_da_ativacao'), $situacoes, true))->sum('total');

                return [
                    'id' => $s->id,
                    'nome' => $s->nome,
                    'papeis' => $s->papeis(),
                    'temApi' => $s->temApi(),
                    'modulos' => $s->modulos_count,
                    'empresas' => (int) $linhas->sum('total'),
                    'ativadas' => $conta(['ativada']),
                    'antigas' => $conta(['antiga']),
                    'pendentes' => $conta(['nao_ativada', 'falhou', 'em_andamento']),
                ];
            }),
            'registros' => Registro::query()->latest('id')->limit(10)->get()
                ->map(fn (Registro $r) => RegistrosController::linha($r)),
        ]);
    }
}
