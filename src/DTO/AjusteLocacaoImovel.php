<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Enums\TipoAjusteLocacaoImovel;
use PhpNfseNacional\Support\ValidacaoRtc;

/** Parcela não integrante da BC IBS/CBS: gAjusteBCLocImoveis. */
final class AjusteLocacaoImovel
{
    public function __construct(
        public readonly TipoAjusteLocacaoImovel $tipo,
        public readonly float $valor,
        public readonly ?string $descricaoOutro = null,
    ) {
        $erros = [];
        ValidacaoRtc::valor($erros, 'valor', $valor);
        ValidacaoRtc::descricaoOutro($erros, 'descricaoOutro', $descricaoOutro, $tipo === TipoAjusteLocacaoImovel::OutrasParcelas);
        ValidacaoRtc::concluir($erros, 'Ajuste de locação inválido');
    }
}
