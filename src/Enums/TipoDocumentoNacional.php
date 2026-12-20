<?php

declare(strict_types=1);

namespace PhpNfseNacional\Enums;

/** Domínio do XSD 1.02 (NT 009). */
enum TipoDocumentoNacional: int
{
    case Nfse = 1;
    case Nfe = 2;
    case Cte = 3;
    case Outro = 9;
}
