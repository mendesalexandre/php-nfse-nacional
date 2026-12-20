<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use DateTimeImmutable;
use PhpNfseNacional\Support\ValidacaoRtc;

/** gLocacao: valores TOTAIS da operação; o percentual pertence ao coproprietário. */
final class LocacaoImovel
{
    public function __construct(
        public readonly float $percentualCopropriedade,
        public readonly float $valorTotalOperacao,
        public readonly ?float $descontoIncondicionadoTotal = null,
        public readonly ?float $descontoCondicionadoTotal = null,
        public readonly ?DateTimeImmutable $dataVencimentoOriginal = null,
    ) {
        $erros = [];
        if (!is_finite($percentualCopropriedade) || $percentualCopropriedade < 0 || $percentualCopropriedade > 100) {
            $erros[] = 'percentualCopropriedade deve estar entre 0 e 100';
        }
        ValidacaoRtc::valor($erros, 'valorTotalOperacao', $valorTotalOperacao);
        ValidacaoRtc::valor($erros, 'descontoIncondicionadoTotal', $descontoIncondicionadoTotal);
        ValidacaoRtc::valor($erros, 'descontoCondicionadoTotal', $descontoCondicionadoTotal);
        ValidacaoRtc::concluir($erros, 'Locação de imóvel inválida');
    }

    public function valorProporcional(): float
    {
        return round(round($this->valorTotalOperacao, 2) * round($this->percentualCopropriedade, 2) / 100, 2);
    }

    public function descontoIncondicionadoProporcional(): float
    {
        return round(round($this->descontoIncondicionadoTotal ?? 0.0, 2) * round($this->percentualCopropriedade, 2) / 100, 2);
    }

    public function descontoCondicionadoProporcional(): float
    {
        return round(round($this->descontoCondicionadoTotal ?? 0.0, 2) * round($this->percentualCopropriedade, 2) / 100, 2);
    }
}
