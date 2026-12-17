<?php

use Symfony\Component\Finder\Finder;

/*
 * A ativação, a conversão e a exclusão rodam na fila (banco) com até $timeout segundos. Se o
 * retry_after da conexão for menor, a fila dá o job em andamento como perdido e o entrega de novo
 * (a outro worker, ou depois de uma reinicialização), e os passos de um sistema rodariam duas vezes.
 */
it('keeps the queue retry_after above the longest job timeout', function () {
    $maior = 0;

    foreach (Finder::create()->files()->in(app_path('Jobs'))->name('*.php') as $arquivo) {
        $classe = 'App\\Jobs\\'.$arquivo->getBasename('.php');
        $padrao = (new ReflectionClass($classe))->getDefaultProperties()['timeout'] ?? 0;
        $maior = max($maior, (int) $padrao);
    }

    expect($maior)->toBeGreaterThan(0)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan($maior);
});
