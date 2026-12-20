<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Support\ValidacaoRtc;

/** Referência docOutro do docAjusteBC. */
final class DocumentoNaoFiscal
{
    public function __construct(
        public readonly string $numero,
        public readonly string $descricao,
    ) {
        $erros = [];
        ValidacaoRtc::texto($erros, 'numero', $numero, 255, true);
        ValidacaoRtc::texto($erros, 'descricao', $descricao, 255, true);
        ValidacaoRtc::concluir($erros, 'Documento não fiscal inválido');
    }
}
