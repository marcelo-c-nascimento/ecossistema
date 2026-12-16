<?php

use App\Http\Controllers;
use App\Http\Middleware\ExigirDoisFatores;
use App\Http\Middleware\UsuarioAtivo;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Ecossistema da MarkCel: só a equipe da MarkCel entra (login do Fortify, verificação em duas
| etapas obrigatória). Papel Administrador: tudo. Papel Suporte: consulta (as gravações pedem
| o portão "administrar").
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', UsuarioAtivo::class])->group(function () {
    // Minha conta: aberta mesmo sem a verificação em duas etapas (é onde se ativa).
    Route::get('conta/perfil', [Controllers\ContaController::class, 'perfil'])->name('conta.perfil');
    Route::put('conta/perfil', [Controllers\ContaController::class, 'salvarPerfil'])->name('conta.perfil.update');
    Route::get('conta/seguranca', [Controllers\ContaController::class, 'seguranca'])->name('conta.seguranca');
    Route::put('conta/senha', [Controllers\ContaController::class, 'salvarSenha'])->middleware('throttle:6,1')->name('conta.senha');

    Route::middleware(ExigirDoisFatores::class)->group(function () {
        Route::get('/', Controllers\InicioController::class)->name('inicio');

        // Consulta (os dois papéis).
        Route::get('empresas', [Controllers\EmpresasController::class, 'index'])->name('empresas.index');
        Route::get('empresas/nova', [Controllers\EmpresasController::class, 'create'])->middleware('can:administrar')->name('empresas.create');
        Route::get('empresas/{empresa}', [Controllers\EmpresasController::class, 'show'])->name('empresas.show');

        Route::get('sistemas', [Controllers\SistemasController::class, 'index'])->name('sistemas.index');
        Route::get('sistemas/novo', [Controllers\SistemasController::class, 'create'])->middleware('can:administrar')->name('sistemas.create');
        Route::get('sistemas/{sistema}', [Controllers\SistemasController::class, 'show'])->name('sistemas.show');

        Route::get('tipos-de-empresa', [Controllers\TiposDeEmpresaController::class, 'index'])->name('tipos.index');
        Route::get('tipos-de-empresa/novo', [Controllers\TiposDeEmpresaController::class, 'create'])->middleware('can:administrar')->name('tipos.create');
        Route::get('tipos-de-empresa/{tipo}', [Controllers\TiposDeEmpresaController::class, 'show'])->name('tipos.show');
        Route::get('tipos-de-empresa/{tipo}/areas/{area}', [Controllers\AreasDeAtuacaoController::class, 'show'])->name('areas.show');

        Route::get('servicos/{sistema:codigo}', Controllers\ServicosController::class)->name('servicos.show');

        Route::get('registros', Controllers\RegistrosController::class)->name('registros');

        // Gravações: só o papel Administrador.
        Route::middleware('can:administrar')->group(function () {
            Route::post('empresas', [Controllers\EmpresasController::class, 'store'])->name('empresas.store');
            Route::put('empresas/{empresa}', [Controllers\EmpresasController::class, 'update'])->name('empresas.update');
            Route::put('empresas/{empresa}/suspender', [Controllers\EmpresasController::class, 'suspender'])->name('empresas.suspender');
            Route::put('empresas/{empresa}/reativar', [Controllers\EmpresasController::class, 'reativar'])->name('empresas.reativar');
            Route::delete('empresas/{empresa}', [Controllers\EmpresasController::class, 'destroy'])->name('empresas.destroy');

            Route::post('empresas/{empresa}/sistemas', [Controllers\ContratacoesController::class, 'store'])->name('contratacoes.store');
            Route::put('empresas/{empresa}/sistemas/{contratacao}', [Controllers\ContratacoesController::class, 'update'])->name('contratacoes.update');
            Route::delete('empresas/{empresa}/sistemas/{contratacao}', [Controllers\ContratacoesController::class, 'destroy'])->name('contratacoes.destroy');
            Route::put('empresas/{empresa}/sistemas/{contratacao}/dentro/{sistema}', [Controllers\ContratacoesController::class, 'ligarDentro'])->name('contratacoes.dentro');

            Route::put('empresas/{empresa}/configuracao/{item}', [Controllers\ConfiguracaoController::class, 'salvarDaEmpresa'])->name('configuracao.empresa');
            Route::delete('empresas/{empresa}/configuracao/{item}', [Controllers\ConfiguracaoController::class, 'limparDaEmpresa'])->name('configuracao.empresa.limpar');

            Route::post('sistemas', [Controllers\SistemasController::class, 'store'])->name('sistemas.store');
            Route::put('sistemas/{sistema}', [Controllers\SistemasController::class, 'update'])->name('sistemas.update');
            Route::delete('sistemas/{sistema}', [Controllers\SistemasController::class, 'destroy'])->name('sistemas.destroy');
            Route::post('sistemas/{sistema}/itens', [Controllers\ItensConfiguraveisController::class, 'store'])->name('itens.store');
            Route::put('sistemas/{sistema}/itens/{item}', [Controllers\ItensConfiguraveisController::class, 'update'])->name('itens.update');
            Route::delete('sistemas/{sistema}/itens/{item}', [Controllers\ItensConfiguraveisController::class, 'destroy'])->name('itens.destroy');

            Route::post('tipos-de-empresa', [Controllers\TiposDeEmpresaController::class, 'store'])->name('tipos.store');
            Route::put('tipos-de-empresa/{tipo}', [Controllers\TiposDeEmpresaController::class, 'update'])->name('tipos.update');
            Route::delete('tipos-de-empresa/{tipo}', [Controllers\TiposDeEmpresaController::class, 'destroy'])->name('tipos.destroy');
            Route::put('tipos-de-empresa/{tipo}/configuracao/{item}', [Controllers\ConfiguracaoController::class, 'salvarDoTipo'])->name('configuracao.tipo');
            Route::delete('tipos-de-empresa/{tipo}/configuracao/{item}', [Controllers\ConfiguracaoController::class, 'limparDoTipo'])->name('configuracao.tipo.limpar');

            Route::post('tipos-de-empresa/{tipo}/areas', [Controllers\AreasDeAtuacaoController::class, 'store'])->name('areas.store');
            Route::put('tipos-de-empresa/{tipo}/areas/{area}', [Controllers\AreasDeAtuacaoController::class, 'update'])->name('areas.update');
            Route::delete('tipos-de-empresa/{tipo}/areas/{area}', [Controllers\AreasDeAtuacaoController::class, 'destroy'])->name('areas.destroy');
            Route::put('tipos-de-empresa/{tipo}/areas/{area}/configuracao/{item}', [Controllers\ConfiguracaoController::class, 'salvarDaArea'])->name('configuracao.area');
            Route::delete('tipos-de-empresa/{tipo}/areas/{area}/configuracao/{item}', [Controllers\ConfiguracaoController::class, 'limparDaArea'])->name('configuracao.area.limpar');

            Route::get('usuarios', [Controllers\UsuariosController::class, 'index'])->name('usuarios.index');
            Route::get('usuarios/novo', [Controllers\UsuariosController::class, 'create'])->name('usuarios.create');
            Route::post('usuarios', [Controllers\UsuariosController::class, 'store'])->name('usuarios.store');
            Route::get('usuarios/{usuario}', [Controllers\UsuariosController::class, 'edit'])->name('usuarios.edit');
            Route::put('usuarios/{usuario}', [Controllers\UsuariosController::class, 'update'])->name('usuarios.update');
            Route::post('usuarios/{usuario}/convite', [Controllers\UsuariosController::class, 'convidar'])->middleware('throttle:6,1')->name('usuarios.convite');
            Route::delete('usuarios/{usuario}/dois-fatores', [Controllers\UsuariosController::class, 'redefinirDoisFatores'])->name('usuarios.dois_fatores');
        });
    });
});
