<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Enums\TipoCobrancaCondominio;
use PhpNfseNacional\Support\ValidacaoRtc;

/** gCobranca: tipo, valor e até 20 detalhamentos. */
final class CobrancaCondominio
{
    /** @param array<int, DetalheCobrancaCondominio> $detalhes */
    public function __construct(
        public readonly TipoCobrancaCondominio $tipo,
        public readonly float $valor,
        public readonly ?string $descricaoOutro = null,
        public readonly array $detalhes = [],
    ) {
        $erros = [];
        ValidacaoRtc::valor($erros, 'valor', $valor);
        ValidacaoRtc::descricaoOutro($erros, 'descricaoOutro', $descricaoOutro, $tipo === TipoCobrancaCondominio::Outra);
        ValidacaoRtc::lista($erros, 'detalhes', $detalhes, DetalheCobrancaCondominio::class, 0, 20);
        ValidacaoRtc::concluir($erros, 'Cobrança de condomínio inválida');
    }
}
