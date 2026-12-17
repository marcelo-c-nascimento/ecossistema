<?php

namespace App\Support\Backup;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Backup do Ecossistema (o mesmo esquema do Conectus e do Encorpus), pelo `ecossistema:backup`,
 * agendado às 4h quando o repositório está configurado:
 *
 * - o banco (empresas, contratações, sistemas, usuários, registros), por `pg_dump --format=custom`
 *   direto para o restic (sem arquivo intermediário), com o host `ecossistema` e as tags
 *   `ecossistema` e `banco`;
 * - a pasta storage/app, com `ecossistema` e `arquivos`; as restaurações de teste
 *   (storage/app/restauracoes) ficam de fora;
 * - no fim, a retenção (14 diários, 8 semanais, 12 mensais), só nos snapshots dessas tags.
 *
 * A restauração fica em {@see self::restaurar()} (`ecossistema:restaurar`). Precisa do `pg_dump` 18 e
 * do `restic` 0.17 ou mais novo (a imagem de produção traz os dois).
 */
final class BackupDoEcossistema
{
    public const HOST = 'ecossistema';

    public const TAG = 'ecossistema';

    public const DUMP = 'ecossistema.dump';

    public static function configurado(): bool
    {
        return filled(config('ecossistema.backup.repositorio'));
    }

    /**
     * @return array{ok: bool, erro: string|null}
     */
    public static function doBanco(): array
    {
        return self::resultado(self::restic([
            'backup', '--stdin-from-command', '--stdin-filename', self::DUMP,
            ...self::tags('banco'),
            '--', ...self::pgDump(self::bancoPadrao()),
        ]));
    }

    /**
     * @return array{ok: bool, erro: string|null}
     */
    public static function dosArquivos(): array
    {
        $pasta = self::pastaDosArquivos();

        if (! is_dir($pasta)) {
            return ['ok' => true, 'erro' => null];
        }

        return self::resultado(self::restic([
            'backup', ...self::tags('arquivos'), '--exclude', $pasta.'/restauracoes', $pasta,
        ]));
    }

    /**
     * A retenção só nos snapshots do Ecossistema (host e tags dele): nada de outro sistema no mesmo
     * repositório entra no `forget`.
     *
     * @return array{ok: bool, erro: string|null}
     */
    public static function aplicarRetencao(): array
    {
        return self::resultado(self::restic([
            'forget', '--prune', '--host', self::HOST,
            '--tag', self::TAG.',banco', '--tag', self::TAG.',arquivos', '--group-by', 'host,tags',
            '--keep-daily', (string) config('ecossistema.backup.diarios', 14),
            '--keep-weekly', (string) config('ecossistema.backup.semanais', 8),
            '--keep-monthly', (string) config('ecossistema.backup.mensais', 12),
        ]));
    }

    /**
     * Restaura o banco do snapshot (`latest` ou um id) em `$banco` e, se pedido, os arquivos em
     * storage/app/restauracoes/{data} (nunca por cima da pasta em uso: quem confere move).
     *
     * @return list<string> O que foi feito, para o terminal.
     */
    public static function restaurar(string $snapshot, string $banco, bool $arquivos): array
    {
        self::conferirNome($banco);

        $feito = [];
        $dump = implode(' ', array_map('escapeshellarg', ['restic', 'dump', '--host', self::HOST, '--tag', self::TAG.',banco', $snapshot, '/'.self::DUMP]));
        $pgRestore = array_map(fn (string $parte): string => $parte === 'pg_dump' ? 'pg_restore' : $parte, self::pgDump($banco));
        $pgRestore = array_values(array_filter($pgRestore, fn (string $parte): bool => $parte !== '--format=custom'));
        $restore = implode(' ', array_map('escapeshellarg', [...$pgRestore, '--clean', '--if-exists', '--single-transaction']));

        $resultado = Process::timeout(6 * 3600)->env(self::ambiente())->run(['bash', '-o', 'pipefail', '-c', "{$dump} | {$restore}"]);

        if (! $resultado->successful()) {
            throw new RuntimeException('A restauração do banco falhou: '.self::motivo($resultado));
        }

        $feito[] = "Banco {$banco} restaurado do snapshot {$snapshot}.";

        if ($arquivos) {
            $destino = storage_path('app/restauracoes/'.now()->format('Ymd-His'));
            $resultado = self::restic(['restore', $snapshot, '--host', self::HOST, '--tag', self::TAG.',arquivos', '--target', $destino]);

            if (! $resultado->successful()) {
                throw new RuntimeException('A restauração dos arquivos falhou: '.self::motivo($resultado));
            }

            // O restic recria o caminho absoluto dentro do destino (o console encurta os caminhos
            // absolutos da mensagem: vai só o destino, e o resto por extenso).
            $feito[] = 'Arquivos restaurados em '.$destino.', com o caminho completo da pasta storage/app dentro dela (a pasta em uso não mudou; confira e mova o que precisar).';
        }

        return $feito;
    }

    /** O banco do teste de restauração (o pg_restore precisa dele criado). */
    public static function criarBancoSeFaltar(string $banco): void
    {
        self::conferirNome($banco);

        if (! DB::table('pg_database')->where('datname', $banco)->exists()) {
            DB::statement("CREATE DATABASE \"{$banco}\"");
        }
    }

    private static function conferirNome(string $banco): void
    {
        if (preg_match('/^[a-z0-9_]+$/', $banco) !== 1) {
            throw new RuntimeException("Nome de banco inválido: {$banco}.");
        }
    }

    public static function bancoPadrao(): string
    {
        return (string) config('database.connections.'.config('database.default').'.database');
    }

    public static function pastaDosArquivos(): string
    {
        return storage_path('app');
    }

    /**
     * @return list<string>
     */
    public static function pgDump(string $banco): array
    {
        $conexao = (array) config('database.connections.'.config('database.default'));

        return [
            'pg_dump', '--format=custom', '--no-owner', '--no-privileges',
            '--host', (string) ($conexao['host'] ?? '127.0.0.1'),
            '--port', (string) ($conexao['port'] ?? '5432'),
            '--username', (string) ($conexao['username'] ?? ''),
            '--dbname', $banco,
        ];
    }

    /**
     * @param  list<string>  $argumentos
     */
    public static function restic(array $argumentos): ProcessResult
    {
        return Process::timeout(6 * 3600)->env(self::ambiente())->run(['restic', ...$argumentos]);
    }

    /**
     * O repositório e a senha do PostgreSQL; RESTIC_PASSWORD e as chaves do Backblaze vêm do
     * ambiente do contêiner.
     *
     * @return array<string, string>
     */
    public static function ambiente(): array
    {
        return [
            'RESTIC_REPOSITORY' => (string) config('ecossistema.backup.repositorio'),
            'PGPASSWORD' => (string) config('database.connections.'.config('database.default').'.password'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function tags(string $tipo): array
    {
        return ['--host', self::HOST, '--tag', self::TAG, '--tag', $tipo];
    }

    /**
     * @return array{ok: bool, erro: string|null}
     */
    private static function resultado(ProcessResult $resultado): array
    {
        return ['ok' => $resultado->successful(), 'erro' => $resultado->successful() ? null : self::motivo($resultado)];
    }

    public static function motivo(ProcessResult $resultado): string
    {
        $saida = trim($resultado->errorOutput()) ?: trim($resultado->output());

        return Str::limit($saida === '' ? "código {$resultado->exitCode()}" : $saida, 500);
    }
}
