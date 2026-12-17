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

        // As telas que eram do Painel MarkCel no Conectus (Serviços › Suporte e Enfeites; o painel
        // do Conectus em Sistemas e em cada empresa).
        require __DIR__.'/telas-do-conectus.php';

        // Consulta (os dois papéis).
        Route::get('empresas', [Controllers\EmpresasController::class, 'index'])->name('empresas.index');
        Route::get('empresas/nova', [Controllers\EmpresasController::class, 'create'])->middleware('can:administrar')->name('empresas.create');
        Route::get('empresas/{empresa}', [Controllers\EmpresasController::class, 'show'])->name('empresas.show')
            // A empresa que acabou de ser excluída volta para a lista.
            ->missing(fn () => to_route('empresas.index')->with('toast', ['type' => 'info', 'message' => 'Esta empresa não existe mais (foi excluída).']));
        Route::get('empresas/{empresa}/sistemas/{contratacao}/administradores', [Controllers\AdministradoresDaEmpresaController::class, 'index'])->middleware('throttle:60,1')->name('administradores.index');

        Route::get('sistemas', [Controllers\SistemasController::class, 'index'])->name('sistemas.index');
        Route::get('sistemas/novo', [Controllers\SistemasController::class, 'create'])->middleware('can:administrar')->name('sistemas.create');
        Route::get('sistemas/{sistema}', [Controllers\SistemasController::class, 'show'])->name('sistemas.show');

        Route::get('servicos/{sistema:codigo}', Controllers\ServicosController::class)->name('servicos.show');

        // Os passos de uma exclusão (a tela acompanha).
        Route::get('exclusoes/{exclusao}', [Controllers\ExclusoesController::class, 'show'])->name('exclusoes.show');
        // Os passos de uma conversão em demonstração (ou da volta).
        Route::get('conversoes/{conversao}', [Controllers\DemonstracoesController::class, 'show'])->name('conversoes.show');

        Route::get('registros', Controllers\RegistrosController::class)->name('registros');

        // Gravações: só o papel Administrador.
        Route::middleware('can:administrar')->group(function () {
            Route::post('empresas', [Controllers\EmpresasController::class, 'store'])->name('empresas.store');
            Route::put('empresas/{empresa}', [Controllers\EmpresasController::class, 'update'])->name('empresas.update');
            Route::put('empresas/{empresa}/suspender', [Controllers\EmpresasController::class, 'suspender'])->name('empresas.suspender');
            Route::put('empresas/{empresa}/reativar', [Controllers\EmpresasController::class, 'reativar'])->name('empresas.reativar');
            // Excluir a empresa (ou tirar um sistema ativado) em cada sistema: prévia, confirmação e passos.
            Route::get('empresas/{empresa}/exclusao', [Controllers\ExclusoesController::class, 'previa'])->middleware('throttle:20,1')->name('exclusoes.previa');
            Route::post('empresas/{empresa}/exclusao', [Controllers\ExclusoesController::class, 'store'])->middleware('throttle:10,1')->name('exclusoes.store');
            Route::post('exclusoes/{exclusao}/tentar-de-novo', [Controllers\ExclusoesController::class, 'tentarDeNovo'])->name('exclusoes.tentar');
            // Converter em demonstração e tirar da demonstração depois da ativação: prévia, confirmação e passos.
            Route::get('empresas/{empresa}/sistemas/{contratacao}/demonstracao', [Controllers\DemonstracoesController::class, 'previa'])->middleware('throttle:20,1')->name('demonstracoes.previa');
            Route::post('empresas/{empresa}/sistemas/{contratacao}/demonstracao', [Controllers\DemonstracoesController::class, 'store'])->middleware('throttle:10,1')->name('demonstracoes.store');
            Route::post('conversoes/{conversao}/tentar-de-novo', [Controllers\DemonstracoesController::class, 'tentarDeNovo'])->name('conversoes.tentar');

            Route::post('empresas/{empresa}/sistemas', [Controllers\ContratacoesController::class, 'store'])->name('contratacoes.store');
            Route::put('empresas/{empresa}/sistemas/{contratacao}', [Controllers\ContratacoesController::class, 'update'])->name('contratacoes.update');
            Route::put('empresas/{empresa}/sistemas/{contratacao}/ligado', [Controllers\ContratacoesController::class, 'ligar'])->name('contratacoes.ligar');
            Route::put('empresas/{empresa}/sistemas/{contratacao}/modulos/{chave}', [Controllers\ContratacoesController::class, 'modulo'])->name('contratacoes.modulo');
            Route::post('empresas/{empresa}/sistemas/{contratacao}/ativar', [Controllers\ContratacoesController::class, 'ativar'])->name('contratacoes.ativar');
            Route::post('empresas/{empresa}/sistemas/{contratacao}/tentar-de-novo', [Controllers\ContratacoesController::class, 'tentarDeNovo'])->name('contratacoes.tentar');
            Route::delete('empresas/{empresa}/sistemas/{contratacao}', [Controllers\ContratacoesController::class, 'destroy'])->name('contratacoes.destroy');
            Route::put('empresas/{empresa}/sistemas/{contratacao}/dentro/{sistema}', [Controllers\ContratacoesController::class, 'ligarDentro'])->name('contratacoes.dentro');
            Route::post('empresas/{empresa}/sistemas/{contratacao}/administradores', [Controllers\AdministradoresDaEmpresaController::class, 'store'])->middleware('throttle:20,1')->name('administradores.store');
            Route::put('empresas/{empresa}/sistemas/{contratacao}/administradores/{administrador}', [Controllers\AdministradoresDaEmpresaController::class, 'update'])->whereNumber('administrador')->middleware('throttle:20,1')->name('administradores.update');

            Route::post('sistemas', [Controllers\SistemasController::class, 'store'])->name('sistemas.store');
            Route::put('sistemas/{sistema}', [Controllers\SistemasController::class, 'update'])->name('sistemas.update');
            Route::delete('sistemas/{sistema}', [Controllers\SistemasController::class, 'destroy'])->name('sistemas.destroy');
            Route::put('sistemas/{sistema}/conexao', [Controllers\SistemasController::class, 'salvarConexao'])->name('sistemas.conexao');
            Route::post('sistemas/{sistema}/conexao/testar', [Controllers\SistemasController::class, 'testarConexao'])->middleware('throttle:20,1')->name('sistemas.conexao.testar');
            Route::post('sistemas/{sistema}/modulos', [Controllers\SistemasController::class, 'salvarModulo'])->name('sistemas.modulos.store');
            Route::post('sistemas/{sistema}/modulos/atualizar', [Controllers\SistemasController::class, 'atualizarModulos'])->middleware('throttle:20,1')->name('sistemas.modulos.atualizar');
            Route::put('sistemas/{sistema}/modulos/{modulo}', [Controllers\SistemasController::class, 'salvarModulo'])->name('sistemas.modulos.update');
            Route::delete('sistemas/{sistema}/modulos/{modulo}', [Controllers\SistemasController::class, 'excluirModulo'])->name('sistemas.modulos.destroy');

            Route::get('usuarios', [Controllers\UsuariosController::class, 'index'])->name('usuarios.index');
            Route::get('usuarios/novo', [Controllers\UsuariosController::class, 'create'])->name('usuarios.create');
            Route::post('usuarios', [Controllers\UsuariosController::class, 'store'])->name('usuarios.store');
            Route::get('usuarios/{usuario}', [Controllers\UsuariosController::class, 'edit'])->name('usuarios.edit');
            Route::put('usuarios/{usuario}', [Controllers\UsuariosController::class, 'update'])->name('usuarios.update');
            Route::post('usuarios/{usuario}/convite', [Controllers\UsuariosController::class, 'convidar'])->middleware('throttle:6,1')->name('usuarios.convite');
            Route::delete('usuarios/{usuario}/dois-fatores', [Controllers\UsuariosController::class, 'redefinirDoisFatores'])->name('usuarios.dois_fatores');
            Route::delete('usuarios/{usuario}', [Controllers\UsuariosController::class, 'destroy'])->name('usuarios.destroy');
        });

        // O que os sistemas deixam ver e mudar além da ativação (Etapa 3).
        require __DIR__.'/plataforma-dos-sistemas.php';
    });
});
