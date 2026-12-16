<?php

namespace App\Http\Controllers;

use App\Enums\SituacaoDaEmpresa;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Registro;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;
use Inertia\Inertia;
use Inertia\Response;

/** Início: a visão geral (empresas, sistemas e quem tem cada um) e as últimas ações. */
class InicioController extends Controller
{
    public function __invoke(): Response
    {
        $porSistema = Contratacao::query()->where('ligado', true)
            ->selectRaw('sistema_id, count(distinct empresa_id) as total')->groupBy('sistema_id')->pluck('total', 'sistema_id');

        return Inertia::render('Inicio', [
            'totais' => [
                'empresasAtivas' => Empresa::query()->where('situacao', SituacaoDaEmpresa::Ativa)->count(),
                'empresasSuspensas' => Empresa::query()->where('situacao', SituacaoDaEmpresa::Suspensa)->count(),
                'sistemas' => Sistema::query()->count(),
                'tipos' => TipoDeEmpresa::query()->count(),
            ],
            'sistemas' => Sistema::query()->orderBy('nome')->get()->map(fn (Sistema $s) => [
                'id' => $s->id,
                'nome' => $s->nome,
                'papeis' => $s->papeis(),
                'empresas' => (int) ($porSistema[$s->id] ?? 0),
            ]),
            'registros' => Registro::query()->latest('id')->limit(10)->get()
                ->map(fn (Registro $r) => RegistrosController::linha($r)),
        ]);
    }
}
