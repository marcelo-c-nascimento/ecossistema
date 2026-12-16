<?php

use App\Enums\EspecieDoItem;
use App\Models\AreaDeAtuacao;
use App\Models\ItemConfiguravel;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;
use App\Models\ValorConfigurado;
use App\Support\Cadastros\CargaInicial;

it('starts with Encorpus, Conectus, Suporte and Enfeites as editable records', function () {
    $sistemas = Sistema::query()->with('ligaEm')->get()->keyBy('codigo');

    expect($sistemas->keys()->sort()->values()->all())->toBe(['conectus', 'encorpus', 'enfeites', 'suporte'])
        ->and($sistemas['encorpus']->papeis())->toBe(['Sistema'])
        ->and($sistemas['conectus']->papeis())->toBe(['Sistema', 'Subsistema'])
        ->and($sistemas['suporte']->papeis())->toBe(['Serviço'])
        ->and($sistemas['enfeites']->papeis())->toBe(['Serviço'])
        ->and($sistemas['conectus']->ligaEm->pluck('codigo')->all())->toBe(['encorpus'])
        ->and($sistemas['suporte']->ligaEm->pluck('codigo')->sort()->values()->all())->toBe(['conectus', 'encorpus']);
});

it('turns the four fixed Conectus types into records and the starter areas into areas of the clinic type', function () {
    expect(TipoDeEmpresa::query()->orderBy('codigo')->pluck('nome', 'codigo')->all())->toBe([
        'autonomo' => 'Profissional autônomo',
        'clinica' => 'Clínica',
        'ilpi' => 'ILPI',
        'loja' => 'Loja',
    ]);

    $clinica = TipoDeEmpresa::query()->where('codigo', 'clinica')->firstOrFail();
    expect($clinica->areas()->count())->toBe(4)
        ->and(AreaDeAtuacao::query()->where('tipo_de_empresa_id', '!=', $clinica->id)->count())->toBe(0);
});

it('declares items for Encorpus and Conectus and fills every type with values of the right kind', function () {
    expect(ItemConfiguravel::query()->whereHas('sistema', fn ($q) => $q->where('codigo', 'conectus'))->count())->toBeGreaterThan(30)
        ->and(ItemConfiguravel::query()->whereHas('sistema', fn ($q) => $q->where('codigo', 'encorpus'))->count())->toBeGreaterThan(10);

    foreach (TipoDeEmpresa::query()->get() as $tipo) {
        expect(ValorConfigurado::query()->where('tipo_de_empresa_id', $tipo->id)->count())->toBeGreaterThan(0);
    }

    foreach (ValorConfigurado::query()->with('item')->get() as $valor) {
        $ok = match ($valor->item->especie) {
            EspecieDoItem::Termo => is_array($valor->valor) && isset($valor->valor['singular'], $valor->valor['plural']),
            EspecieDoItem::Texto => is_string($valor->valor),
            EspecieDoItem::Lista => is_array($valor->valor) && array_is_list($valor->valor),
            EspecieDoItem::LigaDesliga => is_bool($valor->valor),
        };
        expect($ok)->toBeTrue("Valor fora da espécie: {$valor->item->chave}");
    }
});

it('keeps the default of the vocabulary items neutral', function () {
    $termos = ItemConfiguravel::query()->where('especie', EspecieDoItem::Termo)->get();

    foreach ($termos as $item) {
        $texto = mb_strtolower(json_encode($item->padrao, JSON_UNESCAPED_UNICODE));
        expect($texto)->not->toContain('paciente')->not->toContain('loja')->not->toContain('clínica')->not->toContain('aluno');
    }
});

it('does not duplicate or overwrite anything when the load runs again', function () {
    $tipo = TipoDeEmpresa::query()->where('codigo', 'loja')->firstOrFail();
    $tipo->update(['nome' => 'Comércio']);
    $antes = [Sistema::query()->count(), ItemConfiguravel::query()->count(), ValorConfigurado::query()->count(), AreaDeAtuacao::query()->count()];

    CargaInicial::aplicar();

    expect([Sistema::query()->count(), ItemConfiguravel::query()->count(), ValorConfigurado::query()->count(), AreaDeAtuacao::query()->count()])->toBe($antes)
        ->and($tipo->fresh()->nome)->toBe('Comércio');
});
