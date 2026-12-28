<?php

declare(strict_types=1);

/**
 * Exemplo local, com dados fictícios, sem certificado nem chamadas HTTP.
 * Uso: php examples/gerar-dps-ibs-cbs.php [--ativar]
 */
require __DIR__ . '/../vendor/autoload.php';

use PhpNfseNacional\Config;
use PhpNfseNacional\Dps\DpsBuilder;
use PhpNfseNacional\DTO\Endereco;
use PhpNfseNacional\DTO\Identificacao;
use PhpNfseNacional\DTO\Prestador;
use PhpNfseNacional\DTO\Servico;
use PhpNfseNacional\DTO\Tomador;
use PhpNfseNacional\DTO\Valores;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;

if (count($argv) > 2 || (isset($argv[1]) && $argv[1] !== '--ativar')) {
    fwrite(STDERR, "Uso: php examples/gerar-dps-ibs-cbs.php [--ativar]\n");
    exit(1);
}

$endereco = new Endereco('Rua Exemplo', '100', 'Centro', '01310100', '3550308', 'SP');
$prestador = new Prestador('12345678000195', '12345', 'EMPRESA EXEMPLO', $endereco);
$config = new Config(
    prestador: $prestador,
    ambiente: Ambiente::Homologacao,
    incluirIbsCbs: isset($argv[1]),
    leiaute: LeiauteDps::V1_02,
);

// Códigos ilustrativos para serviços notariais; adapte à operação real.
echo (new DpsBuilder($config))->build(
    new Identificacao(numeroDps: 1),
    new Tomador('12345678909', 'TOMADOR EXEMPLO', $endereco),
    new Servico('EXEMPLO LOCAL DE ATIVAÇÃO IBS/CBS', '3550308',
        cTribNac: '210101', cNBS: '113040000', cIndOp: '100301'),
    new Valores(100.00, 0.00, 0.00, cstIbsCbs: '000', cClassTrib: '000001'),
);
