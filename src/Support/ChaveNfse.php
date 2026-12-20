<?php

declare(strict_types=1);

namespace PhpNfseNacional\Support;

use PhpNfseNacional\Enums\LeiauteDps;

/** Chaves de acesso dos leiautes 1.01 e 1.02 da NFS-e Nacional. */
final class ChaveNfse
{
    public static function normalizar(string $chave): string
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper($chave)) ?? '';
    }

    public static function valida(string $chave, ?LeiauteDps $leiaute = null): bool
    {
        $padrao = match ($leiaute) {
            LeiauteDps::V1_01 => '/^[0-9]{50}$/',
            LeiauteDps::V1_01_PRODREST => '/^[0-9]{6}[0-9A-Z]{14}[0-9]{30}$/',
            LeiauteDps::V1_02 => '/^[0-9]{9}[0-9A-Z]{14}[0-9]{22}[0-9A-Z]{4}[0-9]$/',
            null => '/^(?:[0-9]{6}[0-9A-Z]{14}[0-9]{30}|[0-9]{9}[0-9A-Z]{14}[0-9]{22}[0-9A-Z]{4}[0-9])$/',
        };
        return preg_match($padrao, $chave) === 1;
    }
}
