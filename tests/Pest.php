<?php

use App\Enums\PapelDoUsuario;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

// Nenhum teste chama a internet.
pest()->beforeEach(fn () => Http::preventStrayRequests())->in('Feature');

/** Um usuário do Ecossistema com a verificação em duas etapas já ativa. */
function administrador(array $atributos = []): Usuario
{
    return Usuario::factory()->comDoisFatores()->create(['papel' => PapelDoUsuario::Administrador, ...$atributos]);
}

function suporte(array $atributos = []): Usuario
{
    return Usuario::factory()->comDoisFatores()->create(['papel' => PapelDoUsuario::Suporte, ...$atributos]);
}
