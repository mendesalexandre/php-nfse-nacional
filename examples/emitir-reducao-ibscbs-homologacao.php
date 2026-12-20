<?php

declare(strict_types=1);

/**
 * Emite em homologação com IBS/CBS e redução da base do ISSQN.
 * Requer as variáveis PFX_* e PRESTADOR_* documentadas em emitir-homologacao.php.
 * Use NDPS para definir um número de DPS ainda não utilizado.
 */

use PhpNfseNacional\DTO\Endereco;
use PhpNfseNacional\DTO\Identificacao;
use PhpNfseNacional\DTO\Servico;
use PhpNfseNacional\DTO\Tomador;
use PhpNfseNacional\DTO\Valores;

/** @var \PhpNfseNacional\NFSe $nfse */
$nfse = require __DIR__ . '/_bootstrap.php';

$valores = new Valores(
    valorServicos: 77.11,
    deducoesReducoes: 23.15,
    aliquotaIssqnPercentual: 4.00,
);

$tomador = new Tomador(
    documento: envOrDie('TOMADOR_DOC'),
    nome: envOrDie('TOMADOR_NOME'),
    endereco: new Endereco(
        logradouro: envOrDie('TOMADOR_LOGRADOURO'),
        numero: envOrDie('TOMADOR_NUMERO'),
        bairro: envOrDie('TOMADOR_BAIRRO'),
        cep: envOrDie('TOMADOR_CEP'),
        codigoMunicipioIbge: envOrDie('TOMADOR_CMUN'),
        uf: envOrDie('TOMADOR_UF'),
    ),
);

$identificacao = new Identificacao(
    numeroDps: (int) (getenv('NDPS') ?: time() % 1_000_000),
    serie: '1',
);

printf("Serviço: R$ %.2f | Redução: R$ %.2f | Base ISSQN: R$ %.2f | ISSQN estimado: R$ %.2f\n",
    $valores->valorServicos,
    $valores->deducoesReducoes,
    $valores->baseCalculo(),
    $valores->valorIssqn(),
);

$resposta = $nfse->emitir(
    identificacao: $identificacao,
    tomador: $tomador,
    servico: new Servico(
        discriminacao: 'TESTE REDUCAO DE BASE COM IBS/CBS ' . date('Y-m-d H:i:s'),
        codigoMunicipioPrestacao: envOrDie('PRESTADOR_CMUN'),
    ),
    valores: $valores,
);

printf("cStat=%s | NFS-e=%s | Chave=%s\n",
    $resposta->cStat,
    $resposta->numeroNfse ?? '-',
    $resposta->chaveAcesso ?? '-',
);

if (!$resposta->emitida() || $resposta->chaveAcesso === null) {
    throw new RuntimeException('Emissão não autorizada; PDF não gerado');
}

$xmlAutorizado = $resposta->xmlRetorno ?? $nfse->baixarXml($resposta->chaveAcesso);
$pdf = $nfse->danfseLocal($xmlAutorizado);
$pdfPath = sys_get_temp_dir() . '/nfse-homologacao-' . $resposta->chaveAcesso . '.pdf';
$umaskAnterior = umask(0077);
try {
    if (file_put_contents($pdfPath, $pdf) === false) {
        throw new RuntimeException("Falha ao salvar PDF em {$pdfPath}");
    }
} finally {
    umask($umaskAnterior);
}
echo "PDF salvo em {$pdfPath}\n";
