<?php

namespace App\Support\Cadastros;

use App\Models\Contratacao;
use Illuminate\Support\Str;

/**
 * O identificador da empresa num sistema (o slug que o sistema usa no endereço e no banco):
 * letras minúsculas sem acento, números e hífen, começando por letra, até 40 caracteres, único
 * em cada sistema. A sugestão vem do nome da empresa.
 */
class Identificador
{
    public static function valido(string $identificador): bool
    {
        return (bool) preg_match(Contratacao::FORMATO_DO_IDENTIFICADOR, $identificador);
    }

    /** O nome como identificador: "Clínica São José" vira "clinica-sao-jose". */
    public static function doNome(string $nome): string
    {
        $base = Str::slug(Str::ascii($nome), '-');
        $base = trim(Str::limit($base, 40, ''), '-');

        if ($base === '' || ! ctype_alpha($base[0])) {
            $base = trim(Str::limit('empresa-'.$base, 40, ''), '-');
        }

        return strlen($base) < 2 ? 'empresa' : $base;
    }

    /** A sugestão livre no sistema (com -2, -3... quando o nome já está em uso). */
    public static function sugerir(string $nome, int $sistemaId, ?int $ignorarContratacao = null): string
    {
        $base = self::doNome($nome);
        $candidato = $base;
        $n = 2;

        while (self::emUso($candidato, $sistemaId, $ignorarContratacao)) {
            $sufixo = '-'.$n++;
            $candidato = rtrim(substr($base, 0, 40 - strlen($sufixo)), '-').$sufixo;
        }

        return $candidato;
    }

    public static function emUso(string $identificador, int $sistemaId, ?int $ignorarContratacao = null): bool
    {
        return Contratacao::query()->where('sistema_id', $sistemaId)->where('identificador', $identificador)
            ->when($ignorarContratacao, fn ($q) => $q->whereKeyNot($ignorarContratacao))->exists();
    }
}
