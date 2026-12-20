<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Support\Documento;
use PhpNfseNacional\Support\ValidacaoRtc;

/** Pessoa referenciada em docAjusteBC/fornec (TCInfoPessoa). */
final class Fornecedor
{
    public readonly ?string $documento;
    public readonly ?string $telefone;

    public function __construct(
        ?string $documento = null,
        public readonly ?string $nome = null,
        public readonly Endereco|EnderecoExterior|null $endereco = null,
        public readonly ?string $nif = null,
        public readonly ?int $motivoAusenciaNif = null,
        public readonly ?string $caepf = null,
        public readonly ?string $inscricaoMunicipal = null,
        ?string $telefone = null,
        public readonly ?string $email = null,
    ) {
        $this->documento = $documento === null ? null : Documento::limpar($documento);
        $this->telefone = $telefone === null ? null : (preg_replace('/\D/', '', $telefone) ?? '');
        $erros = [];
        if ((int) ($documento !== null) + (int) ($nif !== null) + (int) ($motivoAusenciaNif !== null) !== 1) {
            $erros[] = 'Informe exatamente um de documento (CPF/CNPJ), nif ou motivoAusenciaNif';
        }
        if ($this->documento !== null && !Documento::isCPF($this->documento) && !Documento::isCNPJ($this->documento)) {
            $erros[] = 'documento deve ser CPF ou CNPJ válido';
        }
        if ($motivoAusenciaNif !== null && !in_array($motivoAusenciaNif, [0, 1, 2], true)) {
            $erros[] = 'motivoAusenciaNif deve ser 0, 1 ou 2';
        }
        ValidacaoRtc::texto($erros, 'nif', $nif, 40);
        ValidacaoRtc::texto($erros, 'nome', $nome, 150);
        ValidacaoRtc::texto($erros, 'inscricaoMunicipal', $inscricaoMunicipal, 15);
        if ($caepf !== null && !preg_match('/^[0-9]{14}$/', $caepf)) {
            $erros[] = 'caepf deve conter 14 dígitos';
        }
        if ($this->telefone !== null && !preg_match('/^[0-9]{6,20}$/', $this->telefone)) {
            $erros[] = 'telefone deve conter de 6 a 20 dígitos';
        }
        if ($email !== null && (strlen($email) > 80 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $erros[] = 'email inválido (máximo 80 caracteres)';
        }
        ValidacaoRtc::concluir($erros, 'Fornecedor inválido');
    }
}
