<?php

declare(strict_types=1);

namespace PhpNfseNacional\Enums;

/**
 * Versão do leiaute/XSD do DPS aceita pelo SEFIN Nacional.
 *
 * A produção mantém os endpoints 1.01 e 1.02 em paralelo; homologação
 * usa 1.02 por padrão. Os schemas, incluindo a produção restrita anterior
 * de 20/10/2026, ficam em `docs/schemas/` (ver `docs/README.md`).
 *
 * Diferenças que o `DpsBuilder` trata:
 *
 * | Ponto            | V1_01 (produção legada)   | V1_01_PRODREST (homologação anterior) |
 * |------------------|---------------------------|--------------------------------------|
 * | `finNFSe`        | dentro de `<IBSCBS>`      | em `infDPS`, após `tpEmit`, sempre   |
 * | `cServ`          | `xDescServ` → `cNBS`      | `cNBS` → `xDescServ`                 |
 * | dedução da BC    | `vDedRed` (`vDR`/`pDR`)   | `vAjusteBC` (`vAjusteBCISSQN`/`pAjusteBCISSQN`) |
 */
enum LeiauteDps: string
{
    /** Leiaute padrão de produção, preservado durante a convivência com a 1.02. */
    case V1_01 = '1.01';

    /** Leiaute da produção restrita publicado em 20/10/2026. */
    case V1_01_PRODREST = '1.01-prodrest-20261020';

    /** NT 009, releases 1 a 3 (endpoint v2 de produção). */
    case V1_02 = '1.02';

    /** Leiaute padrão de cada ambiente, quando o `Config` não força um. */
    public static function padraoDoAmbiente(Ambiente $ambiente): self
    {
        return match ($ambiente) {
            Ambiente::Producao => self::V1_01,
            Ambiente::Homologacao => self::V1_02,
        };
    }

    /** `vAjusteBC` no lugar de `vDedRed`, `finNFSe` em `infDPS`, `cNBS` antes do `xDescServ`. */
    public function isPosRtc20261020(): bool
    {
        return $this === self::V1_01_PRODREST || $this === self::V1_02;
    }

    public function versaoXml(): string
    {
        return $this === self::V1_02 ? '1.02' : '1.01';
    }
}
