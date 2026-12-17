<?php

use Symfony\Component\Yaml\Yaml;

/**
 * O docker-compose.producao.yml lista o ambiente de cada papel por extenso (o Coolify não aceita
 * âncoras): uma variável que a aplicação lê e que falta ali não chega ao contêiner. Os três papéis
 * da imagem (ecossistema, fila e agendador) recebem o mesmo ambiente; só o AUTORUN_ENABLED muda, e
 * só a aplicação roda as migrations e a carga inicial.
 */
function papeisDaImagem(): array
{
    $compose = Yaml::parseFile(base_path('docker-compose.producao.yml'));

    return array_filter($compose['services'], fn (array $servico): bool => str_contains($servico['image'] ?? '', '/ecossistema:'));
}

it('gives the three roles of the image the same environment', function () {
    $papeis = papeisDaImagem();

    expect(array_keys($papeis))->toEqualCanonicalizing(['ecossistema', 'fila', 'agendador']);

    $semAutorun = fn (array $servico): array => array_diff_key($servico['environment'], ['AUTORUN_ENABLED' => true]);

    foreach ($papeis as $papel => $servico) {
        expect($semAutorun($servico))->toBe($semAutorun($papeis['ecossistema']), "O papel {$papel} tem outro ambiente.");
    }
});

it('runs the migrations only in the application role', function () {
    $autorun = array_map(fn (array $servico): string => (string) $servico['environment']['AUTORUN_ENABLED'], papeisDaImagem());

    expect($autorun)->toBe(['ecossistema' => 'true', 'fila' => 'false', 'agendador' => 'false']);
});

it('keeps the queue retry above the job timeout of the fila role', function () {
    $fila = papeisDaImagem()['fila'];
    $timeout = (int) str_replace('--timeout=', '', collect($fila['command'])->first(fn (string $parte): bool => str_starts_with($parte, '--timeout=')));

    expect($fila['environment']['QUEUE_CONNECTION'])->toBe('database')
        ->and((int) $fila['environment']['DB_QUEUE_RETRY_AFTER'])->toBeGreaterThan($timeout)
        ->and(papeisDaImagem()['agendador']['command'])->toContain('schedule:work');
});

it('lists every variable the Coolify fills in the production model, with no value for the secrets', function () {
    $modelo = file_get_contents(base_path('.env.production.example'));
    $doCoolify = collect(papeisDaImagem()['ecossistema']['environment'])
        ->filter(fn ($valor): bool => is_string($valor) && str_starts_with($valor, '${'))
        ->keys();

    foreach ($doCoolify as $variavel) {
        expect($modelo)->toMatch("/^{$variavel}=/m");
    }

    foreach (['APP_KEY', 'DB_PASSWORD', 'RESTIC_PASSWORD', 'AWS_SECRET_ACCESS_KEY', 'AWS_ACCESS_KEY_ID', 'MAIL_PASSWORD'] as $segredo) {
        expect($modelo)->toMatch("/^{$segredo}=$/m");
    }
});
