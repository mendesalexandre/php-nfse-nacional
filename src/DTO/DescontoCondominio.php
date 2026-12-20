<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Enums\TipoDescontoCondominio;
use PhpNfseNacional\Support\ValidacaoRtc;

/** gDesconto: a descrição é obrigatória e precede vDesconto no XSD 1.02. */
final class DescontoCondominio
{
    public function __construct(
        public readonly TipoDescontoCondominio $tipo,
        public readonly string $descricao,
        public readonly float $valor,
    ) {
        $erros = [];
        ValidacaoRtc::texto($erros, 'descricao', $descricao, 150, true);
        ValidacaoRtc::valor($erros, 'valor', $valor);
        ValidacaoRtc::concluir($erros, 'Desconto de condomínio inválido');
    }
}
