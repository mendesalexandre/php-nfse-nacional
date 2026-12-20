<?php

declare(strict_types=1);

namespace PhpNfseNacional\Enums;

/** Domínio do XSD 1.02 (NT 009). */
enum TipoDescontoCondominio: int
{
    case Incondicionado = 1;
    case Condicionado = 2;
}
