<?php

declare(strict_types=1);

namespace PhpNfseNacional\Enums;

/** Domínio do XSD 1.02 (NT 009). */
enum TipoAjusteLocacaoImovel: string
{
    case Tributos = '01';
    case Emolumentos = '02';
    case Condominio = '03';
    case RedutorSocial = '04';
    case OutrasParcelas = '99';
}
