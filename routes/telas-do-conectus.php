<?php

use App\Http\Controllers\Conectus\EmpresaNoConectusController;
use App\Http\Controllers\Conectus\PainelDoConectusController;
use App\Http\Controllers\Servicos\EnfeitesController;
use App\Http\Controllers\Servicos\SuporteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| As telas que eram do Painel MarkCel no Conectus (incluído por routes/web.php, já com o login e a
| verificação em duas etapas; antes de "servicos/{codigo}"). Os dados ficam no Conectus: as telas
| leem e mandam gravar pela API assinada. Consulta: os dois papéis. Gravação: Administrador; a
| resposta a um chamado, também o papel Suporte.
|--------------------------------------------------------------------------
*/

// Serviços › Suporte
Route::prefix('servicos/suporte')->name('servicos.suporte.')->controller(SuporteController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('configuracoes', 'configuracoes')->name('configuracoes');
    Route::put('configuracoes', 'salvarConfiguracoes')->middleware('can:administrar')->name('configuracoes.update');
    Route::get('arquivos/{arquivo}', 'arquivo')->whereNumber('arquivo')->name('arquivo');
    Route::get('{chamado}', 'show')->whereNumber('chamado')->name('show');
    Route::post('{chamado}/mensagens', 'responder')->whereNumber('chamado')->middleware('throttle:30,1')->name('responder');
});

// Serviços › Enfeites
Route::prefix('servicos/enfeites')->name('servicos.enfeites.')->controller(EnfeitesController::class)->group(function () {
    Route::get('/', 'index')->name('index');

    Route::middleware('can:administrar')->group(function () {
        Route::put('efeito-do-mouse', 'efeitoDoMouse')->name('efeito_do_mouse');
        Route::put('transparencia', 'transparencia')->name('transparencia');
        Route::post('datas', 'store')->name('datas.store');
        Route::put('datas/{data}', 'update')->whereNumber('data')->name('datas.update');
        Route::delete('datas/{data}', 'destroy')->whereNumber('data')->name('datas.destroy');
        Route::put('datas/{data}/padrao', 'padrao')->whereNumber('data')->name('datas.padrao');
        Route::put('datas/{data}/camadas', 'camadas')->whereNumber('data')->name('camadas');
        Route::put('datas/{data}/pecas/{peca}/zoom', 'zoomDaPeca')->whereNumber('data')->where('peca', '[a-z_]+')->name('peca.zoom');
        Route::post('datas/{data}/pecas/{peca}', 'enviarPeca')->whereNumber('data')->where('peca', '[a-z_]+')->name('peca');
        Route::delete('datas/{data}/pecas/{peca}', 'removerPeca')->whereNumber('data')->where('peca', '[a-z_]+')->name('peca.remover');
    });
});

// Sistemas › Conectus › Painel do Conectus
Route::prefix('sistemas/{sistema}/painel')->name('conectus.painel.')->controller(PainelDoConectusController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('sistemas-ligados/{ligado}', 'sistemaLigado')->whereNumber('ligado')->name('sistema_ligado');

    Route::middleware('can:administrar')->group(function () {
        Route::put('provedor', 'salvarProvedor')->name('provedor');
        Route::put('sistemas-ligados/{ligado}', 'salvarSistemaLigado')->whereNumber('ligado')->name('sistema_ligado.update');
        Route::post('sistemas-ligados/{ligado}/token', 'gerarToken')->whereNumber('ligado')->name('sistema_ligado.token');
        Route::delete('sistemas-ligados/{ligado}/token', 'revogarToken')->whereNumber('ligado')->name('sistema_ligado.token.revogar');
        Route::post('sistemas-ligados/{ligado}/segredo', 'gerarSegredo')->whereNumber('ligado')->name('sistema_ligado.segredo');
    });
});

// Empresas › a empresa › Sistemas › Conectus › Painel do Conectus
Route::prefix('empresas/{empresa}/sistemas/{contratacao}/painel')->name('conectus.empresa.')->controller(EmpresaNoConectusController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('numeros/{numero}', 'numero')->whereNumber('numero')->name('numero');

    Route::middleware('can:administrar')->group(function () {
        // POST: o logo vai no envio (multipart).
        Route::post('dados', 'salvarDados')->name('dados');
        Route::post('unidades', 'criarUnidade')->name('unidades.store');
        Route::put('unidades/{unidade}', 'salvarUnidade')->whereNumber('unidade')->name('unidades.update');
        Route::put('ligacoes/{ligacao}', 'salvarLigacao')->whereNumber('ligacao')->name('ligacoes.update');
        Route::put('integracoes/{tipo}', 'salvarIntegracao')->name('integracoes.update');
        Route::delete('integracoes/{tipo}', 'removerIntegracao')->name('integracoes.destroy');
        Route::post('integracoes/{tipo}/testar', 'testarIntegracao')->middleware('throttle:20,1')->name('integracoes.testar');
    });
});
