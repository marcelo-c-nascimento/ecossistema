<?php

use App\Http\Controllers\PlataformaDoSistemaController;
use Illuminate\Support\Facades\Route;

/*
| O que os sistemas deixam ver e mudar pelo Ecossistema além da ativação (Etapa 3: o que era da
| Plataforma do Encorpus), conforme `estado.caracteristicas` de cada um. Carregado por
| routes/web.php dentro do login com a verificação em duas etapas. Consulta: os dois papéis;
| gravações: só o papel Administrador.
*/

Route::controller(PlataformaDoSistemaController::class)->group(function (): void {
    Route::get('empresas/{empresa}/sistemas/{contratacao}/plataforma', 'painel')->name('plataforma.painel');
    Route::get('sistemas/{sistema}/coolify', 'coolify')->name('plataforma.coolify');
    Route::get('sistemas/{sistema}/assistente', 'assistente')->name('plataforma.assistente');
    Route::get('registros/sistemas/{sistema}', 'registros')->name('plataforma.registros');

    Route::middleware('can:administrar')->group(function (): void {
        Route::post('empresas/{empresa}/sistemas/{contratacao}/dominios', 'adicionarDominio')->name('plataforma.dominios.store');
        Route::delete('empresas/{empresa}/sistemas/{contratacao}/dominios/{dominio}', 'removerDominio')->whereNumber('dominio')->name('plataforma.dominios.destroy');
        Route::post('empresas/{empresa}/sistemas/{contratacao}/dominios/{dominio}/principal', 'tornarPrincipal')->whereNumber('dominio')->name('plataforma.dominios.principal');
        Route::post('empresas/{empresa}/sistemas/{contratacao}/dominios/{dominio}/conferir', 'conferirDominio')->whereNumber('dominio')->middleware('throttle:20,1')->name('plataforma.dominios.conferir');
        Route::put('empresas/{empresa}/sistemas/{contratacao}/grupo', 'levarGrupo')->name('plataforma.grupo.levar');
        Route::post('empresas/{empresa}/sistemas/{contratacao}/grupo/trazer', 'trazerGrupo')->name('plataforma.grupo.trazer');
        Route::post('empresas/{empresa}/sistemas/{contratacao}/conexoes/{dentro}/testar', 'testarConexao')->middleware('throttle:10,1')->name('plataforma.conexao.testar');
        Route::post('empresas/{empresa}/sistemas/{contratacao}/conexoes/{dentro}/sincronizar', 'sincronizarConexao')->middleware('throttle:5,1')->name('plataforma.conexao.sincronizar');
        Route::post('sistemas/{sistema}/coolify/aplicar', 'aplicarNoCoolify')->name('plataforma.coolify.aplicar');
    });
});
