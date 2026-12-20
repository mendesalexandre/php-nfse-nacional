<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Support\ValidacaoRtc;

/** Endereço da unidade imobiliária (TCEnderImovel); município fica em Imovel. */
final class EnderecoImovel
{
    public readonly string $cep;

    public function __construct(
        string $cep,
        public readonly string $logradouro,
        public readonly string $numero,
        public readonly ?string $complemento = null,
        public readonly ?string $bairro = null,
    ) {
        $this->cep = preg_replace('/\D/', '', $cep) ?? '';
        $erros = [];
        if (!preg_match('/^[0-9]{8}$/', $this->cep)) {
            $erros[] = 'cep deve conter 8 dígitos';
        }
        ValidacaoRtc::texto($erros, 'logradouro', $logradouro, 255, true);
        ValidacaoRtc::texto($erros, 'numero', $numero, 60, true);
        ValidacaoRtc::texto($erros, 'complemento', $complemento, 156);
        ValidacaoRtc::texto($erros, 'bairro', $bairro, 60);
        ValidacaoRtc::concluir($erros, 'Endereço do imóvel inválido');
    }
}
