<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use DateTimeImmutable;
use PhpNfseNacional\Enums\TipoAjusteBc;
use PhpNfseNacional\Support\ValidacaoRtc;

/** Documento de ajuste de base do ISSQN e/ou IBS/CBS: docAjusteBC, XSD 1.02. */
final class DocumentoAjusteBc
{
    public function __construct(
        public readonly TipoAjusteBc $tipo,
        public readonly float $valorTotal,
        public readonly float $valorAjuste,
        public readonly DocumentoFiscalNacional|DocumentoFiscalOutro|DocumentoNaoFiscal $documento,
        public readonly ?string $descricaoOutro = null,
        public readonly ?DateTimeImmutable $dataEmissao = null,
        public readonly ?DateTimeImmutable $dataCompetencia = null,
        public readonly ?Fornecedor $fornecedor = null,
    ) {
        $erros = [];
        ValidacaoRtc::valor($erros, 'valorTotal', $valorTotal);
        ValidacaoRtc::valor($erros, 'valorAjuste', $valorAjuste);
        if ($valorAjuste > $valorTotal) {
            $erros[] = 'valorAjuste não pode superar valorTotal';
        }
        ValidacaoRtc::descricaoOutro($erros, 'descricaoOutro', $descricaoOutro,
            in_array($tipo, [TipoAjusteBc::OutrasDeducoesIssqn, TipoAjusteBc::OutrosReembolsos], true));
        if ($dataEmissao !== null && $dataCompetencia !== null
            && $dataCompetencia->format('Y-m-d') > $dataEmissao->format('Y-m-d')
        ) {
            $erros[] = 'dataCompetencia não pode ser posterior à dataEmissao';
        }
        ValidacaoRtc::concluir($erros, 'Documento de ajuste de base inválido');
    }
}
