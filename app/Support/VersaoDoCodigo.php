<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * A versão do código que está rodando, sempre só o número (X.Y.Z), sem código de commit:
 *
 * 1. o arquivo VERSAO na raiz, quando traz um X.Y.Z (a 0.0.0 do build sem tag não vale). No
 *    Ecossistema ele fica no repositório e é a fonte do número (muda a cada lançamento); no
 *    Encorpus e no Conectus, o deploy o grava na imagem (que não leva o .git), com o número da tag;
 * 2. senão, com o `.git` na pasta (pasta ou arquivo, numa worktree), a última tag vX.Y.Z
 *    alcançável (`git describe --tags --abbrev=0 --match v[0-9]*`, a mesma conta do deploy), sem o
 *    "v" e sem o sufixo -N-gHASH dos commits depois dela;
 * 3. por último, "desconhecida".
 *
 * Guardada em cache curto, para não rodar o git a cada pedido.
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
        $doArquivo = $this->doArquivo($pasta);

        if ($doArquivo !== null) {
            return $doArquivo;
        }

        if (file_exists($pasta.DIRECTORY_SEPARATOR.'.git')) {
            return $this->doGit($pasta) ?? self::DESCONHECIDA;
        }

        return self::DESCONHECIDA;
    }

    /**
     * Só o número X.Y.Z de um texto de versão ("v0.47.0-55-g44dfd83-dirty" → "0.47.0"); sem um
     * X.Y.Z no começo (um código de commit sozinho, por exemplo), null.
     */
    public static function numerica(mixed $texto): ?string
    {
        if (! is_string($texto)) {
            return null;
        }

        return preg_match('/^\s*v?(\d{1,4}\.\d{1,4}\.\d{1,4})(?![\d.])/i', $texto, $partes) === 1 ? $partes[1] : null;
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
                ->run(['git', '-c', 'safe.directory='.$pasta, 'describe', '--tags', '--abbrev=0', '--match', 'v[0-9]*']);
        } catch (Throwable) {
            return null;
        }

        return $resultado->successful() ? self::numerica($resultado->output()) : null;
    }

    private function doArquivo(string $pasta): ?string
    {
        $arquivo = $pasta.DIRECTORY_SEPARATOR.self::ARQUIVO;

        if (! is_file($arquivo) || ! is_readable($arquivo)) {
            return null;
        }

        $numero = self::numerica((string) file_get_contents($arquivo, length: 200));

        return $numero === '0.0.0' ? null : $numero;
    }
}
