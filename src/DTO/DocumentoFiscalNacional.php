<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use PhpNfseNacional\Enums\TipoDocumentoNacional;
use PhpNfseNacional\Support\ChaveNfse;
use PhpNfseNacional\Support\ValidacaoRtc;

/** Referência dFeNacional do docAjusteBC. */
final class DocumentoFiscalNacional
{
    public readonly string $chave;

    public function __construct(
        public readonly TipoDocumentoNacional $tipo,
        string $chave,
        public readonly ?string $descricaoOutro = null,
    ) {
        $this->chave = $tipo === TipoDocumentoNacional::Nfse ? ChaveNfse::normalizar($chave) : strtoupper(trim($chave));
        $erros = [];
        ValidacaoRtc::texto($erros, 'chave', $this->chave, 50, true);
        if ($tipo === TipoDocumentoNacional::Nfse && !ChaveNfse::valida($this->chave)) {
            $erros[] = 'Chave NFS-e inválida';
        }
        if (in_array($tipo, [TipoDocumentoNacional::Nfe, TipoDocumentoNacional::Cte], true)
            && !preg_match('/^[0-9A-Z]{44}$/', $this->chave)
        ) {
            $erros[] = 'Chave NF-e/CT-e deve ter 44 caracteres alfanuméricos';
        }
        ValidacaoRtc::descricaoOutro($erros, 'descricaoOutro', $descricaoOutro, $tipo === TipoDocumentoNacional::Outro, 255);
        ValidacaoRtc::concluir($erros, 'Documento fiscal nacional inválido');
    }
}
