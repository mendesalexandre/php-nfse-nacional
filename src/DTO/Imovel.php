<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Support\ValidacaoRtc;

/** Grupo IBSCBS/imovel: município, locação opcional e até 99 unidades. */
final class Imovel
{
    /** @param array<int, UnidadeImobiliaria> $unidades */
    public function __construct(
        public readonly string $codigoMunicipioIbge,
        public readonly ?LocacaoImovel $locacao = null,
        public readonly array $unidades = [],
    ) {
        $erros = [];
        if (!preg_match('/^[0-9]{7}$/', $codigoMunicipioIbge)) {
            $erros[] = 'codigoMunicipioIbge deve conter 7 dígitos';
        }
        ValidacaoRtc::lista($erros, 'unidades', $unidades, UnidadeImobiliaria::class, 0, 99);
        ValidacaoRtc::concluir($erros, 'Imóvel inválido');
    }
}
