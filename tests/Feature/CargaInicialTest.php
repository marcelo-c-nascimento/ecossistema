<?php

use App\Models\ModuloDoSistema;
use App\Models\Sistema;
use App\Support\Cadastros\CargaInicial;

it('starts with Encorpus, Conectus, Suporte and Enfeites as editable records', function () {
    $sistemas = Sistema::query()->with('ligaEm')->get()->keyBy('codigo');

    expect($sistemas->keys()->sort()->values()->all())->toBe(['conectus', 'encorpus', 'enfeites', 'suporte'])
        ->and($sistemas['encorpus']->papeis())->toBe(['Sistema'])
        ->and($sistemas['encorpus']->pede_administrador)->toBeTrue()
        ->and($sistemas['conectus']->papeis())->toBe(['Sistema', 'Subsistema'])
        ->and($sistemas['conectus']->pede_administrador)->toBeFalse()
        ->and($sistemas['suporte']->papeis())->toBe(['Serviço'])
        ->and($sistemas['enfeites']->papeis())->toBe(['Serviço'])
        ->and($sistemas['conectus']->ligaEm->pluck('codigo')->all())->toBe(['encorpus'])
        // Serviço pode ser ligado em qualquer Sistema: não guarda "onde pode ligar".
        ->and($sistemas['suporte']->ligaEm)->toHaveCount(0)
        ->and($sistemas['suporte']->podeLigarDentroDe($sistemas['conectus']))->toBeTrue()
        ->and($sistemas['enfeites']->podeLigarDentroDe($sistemas['conectus']))->toBeTrue()
        ->and($sistemas['conectus']->podeLigarDentroDe($sistemas['encorpus']))->toBeTrue()
        ->and($sistemas['encorpus']->podeLigarDentroDe($sistemas['conectus']))->toBeFalse();
});

it('loads the five Conectus modules of the contract and no other module', function () {
    expect(sistemaDaCarga('conectus')->modulos()->pluck('chave')->all())->toBe([
        'catalogo', 'vendas_do_erp', 'clientes_vip', 'metas_e_comissao', 'cupons',
    ])->and(ModuloDoSistema::query()->count())->toBe(5);
});

it('does not duplicate or overwrite anything when the load runs again', function () {
    $conectus = sistemaDaCarga('conectus');
    $conectus->update(['nome' => 'Conectus Novo']);
    $conectus->modulos()->where('chave', 'cupons')->update(['nome' => 'Cupons de desconto']);
    $antes = [Sistema::query()->count(), ModuloDoSistema::query()->count()];

    CargaInicial::aplicar();

    expect([Sistema::query()->count(), ModuloDoSistema::query()->count()])->toBe($antes)
        ->and($conectus->fresh()->nome)->toBe('Conectus Novo')
        ->and($conectus->modulos()->where('chave', 'cupons')->value('nome'))->toBe('Cupons de desconto');
});

it('migration: the closing questions module leaves the catalog and the module map of every contract', function () {
    $conectus = Sistema::query()->where('codigo', 'conectus')->sole();
    ModuloDoSistema::query()->create(['sistema_id' => $conectus->id, 'chave' => 'perguntas_de_fechamento', 'nome' => 'Perguntas de fechamento do aniversário', 'ordem' => 6]);

    (require database_path('migrations/2027_03_22_000100_sem_o_modulo_perguntas_de_fechamento.php'))->up();

    expect(ModuloDoSistema::query()->where('chave', 'perguntas_de_fechamento')->exists())->toBeFalse()
        ->and(ModuloDoSistema::query()->where('sistema_id', $conectus->id)->count())->toBe(5);
});
