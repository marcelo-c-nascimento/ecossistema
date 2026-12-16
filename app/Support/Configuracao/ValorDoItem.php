<?php

namespace App\Support\Configuracao;

use App\Enums\EspecieDoItem;
use Illuminate\Validation\ValidationException;

/**
 * Confere e arruma o valor de um item conforme a espécie dele:
 * termo = {singular, plural}; texto = string; lista = lista de textos; liga_desliga = bool.
 */
class ValorDoItem
{
    public const MAXIMO_DO_TEXTO = 5000;

    public const MAXIMO_DA_LISTA = 100;

    public static function normalizar(EspecieDoItem $especie, mixed $valor, string $campo = 'valor'): mixed
    {
        return match ($especie) {
            EspecieDoItem::Termo => self::termo($valor, $campo),
            EspecieDoItem::Texto => self::texto($valor, $campo),
            EspecieDoItem::Lista => self::lista($valor, $campo),
            EspecieDoItem::LigaDesliga => self::ligaDesliga($valor, $campo),
        };
    }

    /** Um valor vazio para a espécie (o padrão de um item novo sem padrão informado). */
    public static function vazio(EspecieDoItem $especie): mixed
    {
        return match ($especie) {
            EspecieDoItem::Termo => ['singular' => '', 'plural' => ''],
            EspecieDoItem::Texto => '',
            EspecieDoItem::Lista => [],
            EspecieDoItem::LigaDesliga => false,
        };
    }

    /** @return array{singular: string, plural: string} */
    private static function termo(mixed $valor, string $campo): array
    {
        $singular = is_array($valor) && is_string($valor['singular'] ?? null) ? trim($valor['singular']) : '';
        $plural = is_array($valor) && is_string($valor['plural'] ?? null) ? trim($valor['plural']) : '';

        if ($singular === '' || $plural === '') {
            throw ValidationException::withMessages([$campo => 'Informe o singular e o plural.']);
        }

        if (mb_strlen($singular) > 80 || mb_strlen($plural) > 80) {
            throw ValidationException::withMessages([$campo => 'O singular e o plural podem ter até 80 caracteres.']);
        }

        return ['singular' => $singular, 'plural' => $plural];
    }

    private static function texto(mixed $valor, string $campo): string
    {
        if ($valor !== null && ! is_string($valor)) {
            throw ValidationException::withMessages([$campo => 'Informe um texto.']);
        }

        $texto = trim((string) $valor);

        if (mb_strlen($texto) > self::MAXIMO_DO_TEXTO) {
            throw ValidationException::withMessages([$campo => 'O texto pode ter até '.self::MAXIMO_DO_TEXTO.' caracteres.']);
        }

        return $texto;
    }

    /** @return list<string> */
    private static function lista(mixed $valor, string $campo): array
    {
        $linhas = match (true) {
            is_string($valor) => preg_split('/\R/u', $valor) ?: [],
            is_array($valor) => $valor,
            $valor === null => [],
            default => throw ValidationException::withMessages([$campo => 'Informe uma lista, um item por linha.']),
        };

        $itens = [];

        foreach ($linhas as $linha) {
            if (! is_string($linha)) {
                throw ValidationException::withMessages([$campo => 'Cada item da lista tem de ser um texto.']);
            }

            $linha = trim($linha);

            if ($linha === '') {
                continue;
            }

            if (mb_strlen($linha) > 300) {
                throw ValidationException::withMessages([$campo => 'Cada item da lista pode ter até 300 caracteres.']);
            }

            $itens[] = $linha;
        }

        if (count($itens) > self::MAXIMO_DA_LISTA) {
            throw ValidationException::withMessages([$campo => 'A lista pode ter até '.self::MAXIMO_DA_LISTA.' itens.']);
        }

        return $itens;
    }

    private static function ligaDesliga(mixed $valor, string $campo): bool
    {
        $booleano = filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($booleano === null) {
            throw ValidationException::withMessages([$campo => 'Escolha ligado ou desligado.']);
        }

        return $booleano;
    }
}
