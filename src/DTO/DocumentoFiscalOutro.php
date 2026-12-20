<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Support\ValidacaoRtc;

/** Documento fiscal fora do repositório nacional: docFiscalOutro. */
final class DocumentoFiscalOutro
{
    public function __construct(
        public readonly string $codigoMunicipioIbge,
        public readonly string $numero,
        public readonly string $descricao,
    ) {
        $erros = [];
        if (!preg_match('/^[0-9]{7}$/', $codigoMunicipioIbge)) {
            $erros[] = 'codigoMunicipioIbge deve conter 7 dígitos';
        }
        ValidacaoRtc::texto($erros, 'numero', $numero, 255, true);
        ValidacaoRtc::texto($erros, 'descricao', $descricao, 255, true);
        ValidacaoRtc::concluir($erros, 'Outro documento fiscal inválido');
    }
}
