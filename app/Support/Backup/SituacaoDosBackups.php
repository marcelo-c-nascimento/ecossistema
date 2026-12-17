<?php

namespace App\Support\Backup;

use App\Models\BackupExecutado;
use App\Support\Integracao\TelasDoConectus;
use Carbon\CarbonImmutable;

/**
 * O último backup do Ecossistema e do Conectus, para o Início: a data, o resultado e o alerta
 * quando falhou, atrasou (sem um que deu certo há mais de config ecossistema.backup.atraso_em_horas),
 * nunca rodou ou não está configurado. O do Conectus vem da API dele (GET backup); sem resposta,
 * também é alerta.
 */
final class SituacaoDosBackups
{
    /** @return list<array<string, mixed>> */
    public static function todas(): array
    {
        return [self::doEcossistema(), self::doConectus()];
    }

    /** @return array<string, mixed> */
    public static function doEcossistema(): array
    {
        $ultimo = BackupExecutado::query()->latest('terminado_em')->latest('id')->first();

        return self::avaliar('Ecossistema', [
            'configurado' => BackupDoEcossistema::configurado(),
            'horario' => (string) config('ecossistema.backup.horario', '04:00'),
            'ultimo' => $ultimo === null ? null : ['em' => $ultimo->terminado_em->toIso8601String(), 'ok' => $ultimo->ok, 'partes' => $ultimo->partes],
            'ultimo_ok_em' => BackupExecutado::query()->where('ok', true)->latest('terminado_em')->value('terminado_em')?->toIso8601String(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function doConectus(): array
    {
        [$dados, $erro] = TelasDoConectus::ler('backup');

        if ($dados === null) {
            return [
                'sistema' => 'Conectus', 'situacao' => 'sem_resposta', 'alerta' => true,
                'mensagem' => 'Não foi possível saber do backup do Conectus: '.($erro ?? 'ele não respondeu.'),
                'ultimo_em' => null, 'ultimo_ok_em' => null, 'horario' => null,
            ];
        }

        return self::avaliar('Conectus', $dados);
    }

    /**
     * O que o sistema informou (o do Conectus vem da API dele: cada campo é conferido aqui).
     *
     * @param  array<string, mixed>  $dados  configurado, horario, ultimo {em, ok, partes} e ultimo_ok_em
     * @return array<string, mixed>
     */
    public static function avaliar(string $sistema, array $dados): array
    {
        $ultimo = is_array($dados['ultimo'] ?? null) ? $dados['ultimo'] : null;
        $ultimoOkEm = is_string($dados['ultimo_ok_em'] ?? null) ? CarbonImmutable::parse($dados['ultimo_ok_em']) : null;
        $partes = is_array($ultimo['partes'] ?? null) ? array_values(array_filter($ultimo['partes'], 'is_array')) : [];
        $limite = now()->subHours(max(1, (int) config('ecossistema.backup.atraso_em_horas', 26)));

        [$situacao, $mensagem] = match (true) {
            ($dados['configurado'] ?? false) !== true => ['sem_configuracao', 'O backup não está configurado (falta RESTIC_REPOSITORY no Coolify): nada está sendo copiado.'],
            $ultimo === null => ['nunca', 'O backup nunca rodou.'],
            ($ultimo['ok'] ?? false) !== true => ['falhou', 'O último backup falhou: '.self::falhas($partes).'.'],
            $ultimoOkEm === null || $ultimoOkEm->lt($limite) => ['atrasado', 'O último backup que deu certo tem mais de '.(int) config('ecossistema.backup.atraso_em_horas', 26).' horas.'],
            default => ['ok', 'O último backup deu certo.'],
        };

        return [
            'sistema' => $sistema,
            'situacao' => $situacao,
            'alerta' => $situacao !== 'ok',
            'mensagem' => $mensagem,
            'ultimo_em' => is_string($ultimo['em'] ?? null) ? $ultimo['em'] : null,
            'ultimo_ok_em' => $ultimoOkEm?->toIso8601String(),
            'horario' => is_string($dados['horario'] ?? null) ? $dados['horario'] : null,
        ];
    }

    /** @param  list<array<mixed>>  $partes  cada uma {parte, ok, erro} */
    private static function falhas(array $partes): string
    {
        $falhas = array_values(array_filter($partes, fn (array $p): bool => ($p['ok'] ?? false) !== true));
        $texto = fn (mixed $valor, string $padrao): string => is_string($valor) && $valor !== '' ? mb_substr($valor, 0, 200) : $padrao;

        return $falhas === [] ? 'sem detalhe'
            : implode('; ', array_map(fn (array $p): string => $texto($p['parte'] ?? null, 'parte').' ('.$texto($p['erro'] ?? null, 'sem detalhe').')', $falhas));
    }
}
