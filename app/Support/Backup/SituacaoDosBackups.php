<?php

namespace App\Support\Backup;

use App\Models\BackupExecutado;
use App\Models\Sistema;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\FalhaNoSistema;
use Carbon\CarbonImmutable;

/**
 * O último backup de cada sistema, para o Início: o do próprio Ecossistema e o de cada item de
 * Sistemas marcado como sistema (os serviços rodam dentro de um sistema e não têm backup próprio),
 * sem nome fixo: um sistema novo aparece sozinho. Cada um informa o backup pelo GET backup da API
 * dele (o contrato está em docs/CONTRATO-DO-BACKUP.md): um item só, ou vários em "itens" (o
 * Encorpus: o central e cada clínica). A regra de alerta é a mesma para todos: falhou, atrasado
 * (sem um que deu certo há mais de config ecossistema.backup.atraso_em_horas), nunca rodou, não
 * configurado ou sem resposta (sem API, sem o GET backup ou fora do ar): nenhum some.
 */
final class SituacaoDosBackups
{
    /** @return list<array<string, mixed>> */
    public static function todas(): array
    {
        $sistemas = Sistema::query()->where('e_sistema', true)->orderBy('nome')->get();

        return [self::doEcossistema(), ...$sistemas->flatMap(fn (Sistema $sistema): array => self::doSistema($sistema))->values()->all()];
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
        ], 'ecossistema');
    }

    /**
     * As linhas de um sistema cadastrado: uma, ou uma por item quando ele devolve "itens".
     *
     * @return list<array<string, mixed>>
     */
    public static function doSistema(Sistema $sistema): array
    {
        try {
            $dados = ClienteDoSistema::para($sistema)->get('backup');
        } catch (FalhaNoSistema $e) {
            return [self::semResposta($sistema->nome, $sistema->codigo, $e->getMessage())];
        }

        if (! array_key_exists('itens', $dados)) {
            return [self::avaliar($sistema->nome, $dados, $sistema->codigo)];
        }

        $linhas = [];

        foreach (is_array($dados['itens']) ? $dados['itens'] : [] as $item) {
            if (! is_array($item) || ! is_string($item['chave'] ?? null) || $item['chave'] === '') {
                continue;
            }

            $nome = is_string($item['nome'] ?? null) && $item['nome'] !== '' ? $item['nome'] : $item['chave'];
            $linhas[] = self::avaliar($sistema->nome.' · '.$nome, $item, $sistema->codigo.'-'.$item['chave']);
        }

        return $linhas !== [] ? $linhas : [self::semResposta($sistema->nome, $sistema->codigo, 'ele não informou nenhum item de backup.')];
    }

    /** @return array<string, mixed> */
    private static function semResposta(string $sistema, string $chave, ?string $erro): array
    {
        return [
            'sistema' => $sistema, 'chave' => $chave, 'situacao' => 'sem_resposta', 'alerta' => true,
            'mensagem' => "Não foi possível saber do backup do {$sistema}: ".($erro ?? 'ele não respondeu.'),
            'ultimo_em' => null, 'ultimo_ok_em' => null, 'horario' => null,
        ];
    }

    /**
     * O que o sistema informou (de outro sistema, vem da API dele: cada campo é conferido aqui).
     *
     * @param  array<string, mixed>  $dados  configurado, horario, ultimo {em, ok, partes} e ultimo_ok_em
     * @return array<string, mixed>
     */
    public static function avaliar(string $sistema, array $dados, string $chave): array
    {
        $ultimo = is_array($dados['ultimo'] ?? null) ? $dados['ultimo'] : null;
        $ultimoOkEm = is_string($dados['ultimo_ok_em'] ?? null) ? CarbonImmutable::parse($dados['ultimo_ok_em']) : null;
        $partes = is_array($ultimo['partes'] ?? null) ? array_values(array_filter($ultimo['partes'], 'is_array')) : [];
        $limite = now()->subHours(max(1, (int) config('ecossistema.backup.atraso_em_horas', 26)));

        [$situacao, $mensagem] = match (true) {
            ($dados['configurado'] ?? false) !== true => ['sem_configuracao', 'O backup não está configurado (o repositório do backup, nas variáveis do sistema no Coolify): nada está sendo copiado.'],
            $ultimo === null => ['nunca', 'O backup nunca rodou.'],
            ($ultimo['ok'] ?? false) !== true => ['falhou', 'O último backup falhou: '.self::falhas($partes).'.'],
            $ultimoOkEm === null || $ultimoOkEm->lt($limite) => ['atrasado', 'O último backup que deu certo tem mais de '.(int) config('ecossistema.backup.atraso_em_horas', 26).' horas.'],
            default => ['ok', 'O último backup deu certo.'],
        };

        return [
            'sistema' => $sistema,
            'chave' => $chave,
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
