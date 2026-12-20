<?php

declare(strict_types=1);

namespace PhpNfseNacional\Support;

use PhpNfseNacional\Exceptions\ValidationException;

/** @internal Validações de formato dos DTOs da NT 009. */
final class ValidacaoRtc
{
    /** @param list<string> $erros */
    public static function texto(array &$erros, string $campo, ?string $valor, int $maximo, bool $obrigatorio = false): void
    {
        if ($valor === null && !$obrigatorio) {
            return;
        }
        if ($valor === null || trim($valor) === '' || mb_strlen($valor) > $maximo) {
            $erros[] = "{$campo} deve conter de 1 a {$maximo} caracteres";
        }
    }

    /** @param list<string> $erros */
    public static function valor(array &$erros, string $campo, ?float $valor): void
    {
        if ($valor !== null && (!is_finite($valor) || $valor < 0 || $valor >= 1_000_000_000_000_000)) {
            $erros[] = "{$campo} deve ser finito, não negativo e ter até 15 dígitos inteiros";
        }
    }

    /**
     * @param list<string> $erros
     * @param array<mixed> $itens
     * @param class-string $classe
     */
    public static function lista(array &$erros, string $campo, array $itens, string $classe, int $minimo, int $maximo): void
    {
        if (count($itens) < $minimo || count($itens) > $maximo) {
            $erros[] = "{$campo} deve conter entre {$minimo} e {$maximo} itens";
        }
        foreach ($itens as $i => $item) {
            if (!$item instanceof $classe) {
                $erros[] = "{$campo}[{$i}] deve ser {$classe}";
            }
        }
    }

    /** @param list<string> $erros */
    public static function descricaoOutro(array &$erros, string $campo, ?string $descricao, bool $outro, int $maximo = 150): void
    {
        self::texto($erros, $campo, $descricao, $maximo, $outro);
        if (!$outro && $descricao !== null) {
            $erros[] = "{$campo} só deve ser informado para o tipo Outro";
        }
    }

    /** @param list<string> $erros */
    public static function concluir(array $erros, string $contexto): void
    {
        if ($erros !== []) {
            throw new ValidationException($erros, $contexto);
        }
    }
}
