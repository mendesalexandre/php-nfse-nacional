<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Enums\TipoDetalheCobrancaCondominio;
use PhpNfseNacional\Support\ValidacaoRtc;

/** gDetCobranca: detalhamento opcional de uma cobrança condominial. */
final class DetalheCobrancaCondominio
{
    public function __construct(
        public readonly TipoDetalheCobrancaCondominio $tipo,
        public readonly float $valor,
        public readonly ?string $descricaoOutro = null,
    ) {
        $erros = [];
        ValidacaoRtc::valor($erros, 'valor', $valor);
        ValidacaoRtc::descricaoOutro($erros, 'descricaoOutro', $descricaoOutro, $tipo === TipoDetalheCobrancaCondominio::Outro);
        ValidacaoRtc::concluir($erros, 'Detalhamento de cobrança inválido');
    }
}
