<?php

declare(strict_types=1);

namespace PhpNfseNacional\Enums;

/** Domínio do XSD 1.02 (NT 009). */
enum TipoCobrancaCondominio: string
{
    case CondominioOrdinario = '01';
    case CondominioPrivativo = '02';
    case FundoPromocaoPropaganda = '03';
    case ImpostosTaxas = '04';
    case FundoReserva = '05';
    case Outra = '99';
}
