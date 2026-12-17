<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * A versão do código que está rodando (nunca um número fixo nem o da última publicação):
 *
 * 1. com `.git` na pasta (pasta ou arquivo, numa worktree): `git describe --tags --always --dirty`;
 * 2. senão (ou se o git falhar), o conteúdo do arquivo VERSAO, gerado no build/deploy;
 * 3. por último, "desconhecida".
 *
 * Guardada em cache curto, para não rodar o git a cada pedido. O mesmo nome de arquivo (VERSAO)
 * vale no Encorpus e no Ecossistema.
 */
class VersaoDoCodigo
{
    public const DESCONHECIDA = 'desconhecida';

    public const ARQUIVO = 'VERSAO';

    public const SEGUNDOS_NO_CACHE = 60;

    public const SEGUNDOS_DO_GIT = 3;

    public function __construct(private readonly ?string $pasta = null) {}

    /** A versão, do cache curto. */
    public function atual(): string
    {
        return Cache::remember(self::chaveDoCache($this->pasta()), self::SEGUNDOS_NO_CACHE, fn (): string => $this->descobrir());
    }

    /** A versão, calculada agora (sem cache). */
    public function descobrir(): string
    {
        $pasta = $this->pasta();

        if (file_exists($pasta.DIRECTORY_SEPARATOR.'.git')) {
            $doGit = $this->doGit($pasta);

            if ($doGit !== null) {
                return $doGit;
            }
        }

        return $this->doArquivo($pasta) ?? self::DESCONHECIDA;
    }

    public static function chaveDoCache(string $pasta): string
    {
        return 'versao-do-codigo:'.md5($pasta);
    }

    private function pasta(): string
    {
        return rtrim($this->pasta ?? base_path(), DIRECTORY_SEPARATOR);
    }

    private function doGit(string $pasta): ?string
    {
        try {
            // Sem shell; safe.directory porque o dono da pasta pode ser outro usuário (contêiner).
            $resultado = Process::path($pasta)->timeout(self::SEGUNDOS_DO_GIT)
                ->run(['git', '-c', 'safe.directory='.$pasta, 'describe', '--tags', '--always', '--dirty']);
        } catch (Throwable) {
            return null;
        }

        return $resultado->successful() ? self::limpar($resultado->output()) : null;
    }

    private function doArquivo(string $pasta): ?string
    {
        $arquivo = $pasta.DIRECTORY_SEPARATOR.self::ARQUIVO;

        if (! is_file($arquivo) || ! is_readable($arquivo)) {
            return null;
        }

        return self::limpar((string) file_get_contents($arquivo, length: 200));
    }

    /** A primeira linha, sem espaços nem caracteres de controle; vazia vira nula. */
    private static function limpar(string $texto): ?string
    {
        $linha = trim((string) strtok(trim($texto), "\r\n"));
        $linha = (string) preg_replace('/[^\x20-\x7E]/', '', $linha);

        return $linha === '' ? null : mb_substr($linha, 0, 100);
    }
}
