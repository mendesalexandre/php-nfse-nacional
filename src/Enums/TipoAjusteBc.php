<?php

declare(strict_types=1);

namespace PhpNfseNacional\Enums;

/** Domínio do XSD 1.02 (NT 009). */
enum TipoAjusteBc: int
{
    case Materiais = 2;
    case RepasseConsorciado = 5;
    case RepassePlanoSaude = 6;
    case Servicos = 7;
    case SubempreitadaMaoObra = 8;
    case ProfissionalParceiro = 9;
    case OutrasDeducoesIssqn = 99;
    case RepasseCorretorImoveis = 101;
    case RepasseFornecedorTurismo = 102;
    case ReembolsoProducaoExterna = 103;
    case ReembolsoMidia = 104;
    case GlosaSaude = 105;
    case OutrosReembolsos = 199;
}
