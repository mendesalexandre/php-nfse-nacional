<?php

declare(strict_types=1);

/**
 * Gera XML de exemplo com dados fictícios, sem certificado nem chamadas HTTP.
 * Uso: php examples/gerar-dps-rtc.php ajuste|990201|990301|990302|990303|990304|990305|990401|990501
 */
require __DIR__ . '/../vendor/autoload.php';

use PhpNfseNacional\Config;
use PhpNfseNacional\Dps\DpsBuilder;
use PhpNfseNacional\DTO as DTO;
use PhpNfseNacional\Enums as Enums;

$caso = $argv[1] ?? '990301';
if (!in_array($caso, ['ajuste', '990201', '990301', '990302', '990303', '990304', '990305', '990401', '990501'], true)) {
    fwrite(STDERR, "Informe ajuste ou um dos códigos 99.02 a 99.05 documentados no cabeçalho.\n");
    exit(1);
}
$endereco = new DTO\Endereco('Rua Exemplo', '100', 'Centro', '01310100', '3550308', 'SP');
$prestador = new DTO\Prestador('12345678000195', '12345', 'EMPRESA EXEMPLO', $endereco);
$config = new Config($prestador, Enums\Ambiente::Homologacao, incluirIbsCbs: $caso !== 'ajuste', leiaute: Enums\LeiauteDps::V1_02);
$tomador = new DTO\Tomador('12345678909', 'TOMADOR EXEMPLO', $endereco);

$imovel = null;
$condominio = null;
$documentos = [];
$descontoIncondicionado = 0.0;
$descontoCondicionado = 0.0;
$valor = 1000.0;
$locacao = str_starts_with($caso, '9903') ? new DTO\LocacaoImovel(50.0, 2000.0, 20.0, 10.0) : null;
if ($locacao !== null || $caso === '990501') {
    $imovel = new DTO\Imovel('3550308', $locacao, [
        new DTO\UnidadeImobiliaria(endereco: new DTO\EnderecoImovel('01310100', 'Rua Exemplo', '100', bairro: 'Centro')),
    ]);
}
if ($locacao !== null) {
    $valor = $locacao->valorProporcional();
    $descontoIncondicionado = $locacao->descontoIncondicionadoProporcional();
    $descontoCondicionado = $locacao->descontoCondicionadoProporcional();
}
if ($caso === '990501') {
    $condominio = new DTO\Condominio(new DateTimeImmutable('2026-12-20'), [
        new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::CondominioOrdinario, 1000.0),
    ], [
        new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Incondicionado, 'Desconto comercial', 10.0),
        new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Condicionado, 'Pagamento pontual', 5.0),
    ]);
    $valor = $condominio->valorTotal();
    $descontoIncondicionado = $condominio->descontoIncondicionado();
    $descontoCondicionado = $condominio->descontoCondicionado();
}
if ($caso === 'ajuste') {
    $documentos[] = new DTO\DocumentoAjusteBc(
        Enums\TipoAjusteBc::Materiais,
        100.0,
        50.0,
        new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Nfe, str_repeat('1', 44)),
        fornecedor: new DTO\Fornecedor('12345678000195', 'FORNECEDOR EXEMPLO'),
    );
}
$servico = new DTO\Servico(
    'EXEMPLO LOCAL DE DTO DA NT 009',
    '3550308',
    cTribNac: $caso === 'ajuste' ? '070201' : Enums\ListaServicosNacional::from($caso),
    cNBS: '110021000',
    cIndOp: '020101',
    imovel: $imovel,
    bensMoveis: $caso === '990401' ? [new DTO\BemMovel('84713012', 'Computador portátil', 1)] : [],
    condominio: $condominio,
);
$valores = new DTO\Valores($valor, 0.0, 0.0,
    descontoIncondicionado: $descontoIncondicionado,
    tributacaoIssqn: $caso === 'ajuste' ? Enums\TipoTributacaoIssqn::OperacaoTributavel : Enums\TipoTributacaoIssqn::NaoIncidencia,
    documentosAjusteBc: $documentos,
    descontoCondicionado: $descontoCondicionado,
);
echo (new DpsBuilder($config))->build(new DTO\Identificacao(1), $tomador, $servico, $valores), PHP_EOL;
