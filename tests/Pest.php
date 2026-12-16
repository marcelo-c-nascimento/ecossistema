<?php

use App\Enums\PapelDoUsuario;
use App\Models\Sistema;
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

/** O sistema da carga pelo código. */
function sistemaDaCarga(string $codigo): Sistema
{
    return Sistema::query()->where('codigo', $codigo)->firstOrFail();
}

/** Preenche o endereço e o segredo da API do Encorpus e do Conectus (endereços de teste). */
function configurarApis(): void
{
    sistemaDaCarga('encorpus')->update(['endereco_da_api' => 'http://encorpus.test/ecossistema/v1', 'segredo_da_api' => 'segredo-do-encorpus-0123456789']);
    sistemaDaCarga('conectus')->update(['endereco_da_api' => 'http://conectus.test/api/ecossistema/v1', 'segredo_da_api' => 'segredo-do-conectus-0123456789']);
}

/**
 * Uma empresa como a API devolve.
 *
 * @param  array<string, mixed>  $mais
 * @return array<string, mixed>
 */
function empresaDaApi(string $identificador, string $nome, array $mais = []): array
{
    return [
        'identificador' => $identificador, 'nome' => $nome, 'situacao' => 'ativa', 'erro' => null, 'grupo' => null,
        'documento' => null, 'email' => null, 'cidade' => null, 'uf' => null,
        'enderecos' => ['principal' => "https://{$identificador}.exemplo.test", 'avisos' => null],
        'modulos' => [], 'demonstracao' => false, 'servicos' => [], 'codigo_no_ecossistema' => null,
        'gerida_pelo_ecossistema' => false, 'subsistemas' => [], 'ligacoes' => [],
        ...$mais,
    ];
}
