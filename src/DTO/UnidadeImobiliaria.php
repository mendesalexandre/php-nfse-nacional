<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Support\ValidacaoRtc;

/** gUnidImob: identificação por CIB OU endereço e até 10 parcelas de ajuste. */
final class UnidadeImobiliaria
{
    public readonly ?string $codigoCib;

    /** @param array<int, AjusteLocacaoImovel> $ajustes */
    public function __construct(
        ?string $codigoCib = null,
        public readonly ?EnderecoImovel $endereco = null,
        public readonly ?string $inscricaoImobiliaria = null,
        public readonly array $ajustes = [],
    ) {
        $this->codigoCib = $codigoCib === null ? null : strtoupper(trim($codigoCib));
        $erros = [];
        if (($codigoCib !== null) === ($endereco !== null)) {
            $erros[] = 'Informe codigoCib OU endereco da unidade imobiliária';
        }
        if ($this->codigoCib !== null && !preg_match('/^[0-9A-Z]{8}$/', $this->codigoCib)) {
            $erros[] = 'codigoCib deve conter 8 caracteres alfanuméricos';
        }
        ValidacaoRtc::texto($erros, 'inscricaoImobiliaria', $inscricaoImobiliaria, 30);
        ValidacaoRtc::lista($erros, 'ajustes', $ajustes, AjusteLocacaoImovel::class, 0, 10);
        ValidacaoRtc::concluir($erros, 'Unidade imobiliária inválida');
    }
}
