<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Support\ValidacaoRtc;

/** Um item IBSCBS/bensMoveis (NCM, descrição e quantidade). */
final class BemMovel
{
    public function __construct(
        public readonly string $ncm,
        public readonly string $descricao,
        public readonly int $quantidade,
    ) {
        $erros = [];
        if (!preg_match('/^[0-9]{8}$/', $ncm)) {
            $erros[] = 'ncm deve conter 8 dígitos';
        }
        ValidacaoRtc::texto($erros, 'descricao', $descricao, 150, true);
        if ($quantidade < 1 || $quantidade > 999) {
            $erros[] = 'quantidade deve estar entre 1 e 999';
        }
        ValidacaoRtc::concluir($erros, 'Bem móvel inválido');
    }
}
