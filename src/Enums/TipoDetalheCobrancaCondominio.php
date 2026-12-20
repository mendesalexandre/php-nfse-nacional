<?php

declare(strict_types=1);

namespace PhpNfseNacional\Enums;

/** Domínio do XSD 1.02 (NT 009). */
enum TipoDetalheCobrancaCondominio: string
{
    case CondominioComumCrd = '001';
    case CondominioComumMetroQuadrado = '002';
    case CondominioComumFixo = '003';
    case CondominioComumFracao = '004';
    case CondominioComumPercentual = '005';
    case CondominioCmm = '006';
    case EnergiaEletrica = '007';
    case Agua = '008';
    case ArCondicionado = '009';
    case Telefone = '010';
    case Internet = '011';
    case ControlePragas = '012';
    case Exaustao = '013';
    case Gas = '014';
    case Iptu = '015';
    case TaxaArea = '016';
    case Manutencao = '017';
    case Multa = '018';
    case Seguro = '019';
    case TaxaBombeiro = '020';
    case TaxaAdministracao = '021';
    case TaxaForo = '022';
    case Limpeza = '023';
    case TaxaLixo = '024';
    case Tapume = '025';
    case InstalacaoAlarme = '026';
    case Seguranca = '027';
    case FundoPromocaoPropaganda = '028';
    case AnaliseProjeto = '029';
    case FundoReserva = '030';
    case LaudosVistorias = '031';
    case DeteccaoFumaca = '032';
    case ReanaliseProjeto = '033';
    case TaxaExtra = '034';
    case AreaVaga = '035';
    case CondominioIrrecuperavel = '036';
    case Outro = '999';
}
