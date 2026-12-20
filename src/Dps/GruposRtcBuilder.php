<?php

declare(strict_types=1);

namespace PhpNfseNacional\Dps;

use DOMDocument;
use DOMElement;
use PhpNfseNacional\DTO\BemMovel;
use PhpNfseNacional\DTO\Condominio;
use PhpNfseNacional\DTO\DocumentoAjusteBc;
use PhpNfseNacional\DTO\DocumentoFiscalNacional;
use PhpNfseNacional\DTO\DocumentoFiscalOutro;
use PhpNfseNacional\DTO\Endereco;
use PhpNfseNacional\DTO\Fornecedor;
use PhpNfseNacional\DTO\Imovel;
use PhpNfseNacional\Support\TextoSanitizador;

/** @internal Serializa os grupos da NT 009 na ordem do XSD 1.02. */
final class GruposRtcBuilder
{
    public function documento(DOMDocument $doc, DocumentoAjusteBc $ajuste): DOMElement
    {
        $node = $this->grupo($doc, 'docAjusteBC');
        $this->campo($node, 'tpAjusteBC', (string) $ajuste->tipo->value);
        $this->campo($node, 'xTpAjusteBC', $ajuste->descricaoOutro);
        $this->campo($node, 'vTotDoc', $this->moeda($ajuste->valorTotal));
        $this->campo($node, 'vAjusteAplic', $this->moeda($ajuste->valorAjuste));
        $this->campo($node, 'dtEmiDoc', $ajuste->dataEmissao?->format('Y-m-d'));
        $this->campo($node, 'dtCompDoc', $ajuste->dataCompetencia?->format('Y-m-d'));
        $ref = $ajuste->documento;
        if ($ref instanceof DocumentoFiscalNacional) {
            $grupo = $this->grupo($doc, 'dFeNacional');
            $this->campo($grupo, 'tipoChaveDFe', (string) $ref->tipo->value);
            $this->campo($grupo, 'xTipoChaveDFe', $ref->descricaoOutro);
            $this->campo($grupo, 'chaveDFe', $ref->chave);
        } elseif ($ref instanceof DocumentoFiscalOutro) {
            $grupo = $this->grupo($doc, 'docFiscalOutro');
            $this->campo($grupo, 'cMunDocFiscal', $ref->codigoMunicipioIbge);
            $this->campo($grupo, 'nDocFiscal', $ref->numero);
            $this->campo($grupo, 'xDocFiscal', $ref->descricao);
        } else {
            $grupo = $this->grupo($doc, 'docOutro');
            $this->campo($grupo, 'nDoc', $ref->numero);
            $this->campo($grupo, 'xDoc', $ref->descricao);
        }
        $node->appendChild($grupo);
        if ($ajuste->fornecedor !== null) {
            $node->appendChild($this->fornecedor($doc, $ajuste->fornecedor));
        }
        return $node;
    }

    public function imovel(DOMDocument $doc, Imovel $imovel): DOMElement
    {
        $node = $this->grupo($doc, 'imovel');
        $this->campo($node, 'cMun', $imovel->codigoMunicipioIbge);
        if ($imovel->locacao !== null) {
            $locacao = $imovel->locacao;
            $grupo = $this->grupo($doc, 'gLocacao');
            $this->campo($grupo, 'pCopropriedade', $this->moeda($locacao->percentualCopropriedade));
            $this->campo($grupo, 'vTotOper', $this->moeda($locacao->valorTotalOperacao));
            $this->campo($grupo, 'vDescIncondTot', $locacao->descontoIncondicionadoTotal === null ? null : $this->moeda($locacao->descontoIncondicionadoTotal));
            $this->campo($grupo, 'vDescCondTot', $locacao->descontoCondicionadoTotal === null ? null : $this->moeda($locacao->descontoCondicionadoTotal));
            $this->campo($grupo, 'dVencOrig', $locacao->dataVencimentoOriginal?->format('Y-m-d'));
            $node->appendChild($grupo);
        }
        foreach ($imovel->unidades as $unidade) {
            $grupo = $this->grupo($doc, 'gUnidImob');
            $this->campo($grupo, 'inscImobFisc', $unidade->inscricaoImobiliaria);
            if ($unidade->codigoCib !== null) {
                $this->campo($grupo, 'cCIB', $unidade->codigoCib);
            } elseif ($unidade->endereco !== null) {
                $endereco = $unidade->endereco;
                $end = $this->grupo($doc, 'end');
                $this->campo($end, 'CEP', $endereco->cep);
                $this->campo($end, 'xLgr', $endereco->logradouro);
                $this->campo($end, 'nro', $endereco->numero);
                $this->campo($end, 'xCpl', $endereco->complemento);
                $this->campo($end, 'xBairro', $endereco->bairro);
                $grupo->appendChild($end);
            }
            foreach ($unidade->ajustes as $ajuste) {
                $item = $this->grupo($doc, 'gAjusteBCLocImoveis');
                $this->campo($item, 'tpAjusteBCLocImoveis', $ajuste->tipo->value);
                $this->campo($item, 'xTpAjusteBCLocImoveis', $ajuste->descricaoOutro);
                $this->campo($item, 'vAjusteBCLocImoveis', $this->moeda($ajuste->valor));
                $grupo->appendChild($item);
            }
            $node->appendChild($grupo);
        }
        return $node;
    }

    public function bemMovel(DOMDocument $doc, BemMovel $bem): DOMElement
    {
        $node = $this->grupo($doc, 'bensMoveis');
        $this->campo($node, 'cNCMBemMovel', $bem->ncm);
        $this->campo($node, 'xNCMBemMovel', $bem->descricao);
        $this->campo($node, 'qtdNCMBemMovel', (string) $bem->quantidade);
        return $node;
    }

    public function condominio(DOMDocument $doc, Condominio $condominio): DOMElement
    {
        $node = $this->grupo($doc, 'condominios');
        $this->campo($node, 'dVencOrig', $condominio->dataVencimentoOriginal->format('Y-m-d'));
        foreach ($condominio->cobrancas as $cobranca) {
            $grupo = $this->grupo($doc, 'gCobranca');
            $this->campo($grupo, 'tpCobranca', $cobranca->tipo->value);
            $this->campo($grupo, 'xTpCobranca', $cobranca->descricaoOutro);
            $this->campo($grupo, 'vCobranca', $this->moeda($cobranca->valor));
            foreach ($cobranca->detalhes as $detalhe) {
                $item = $this->grupo($doc, 'gDetCobranca');
                $this->campo($item, 'tpDetCobranca', $detalhe->tipo->value);
                $this->campo($item, 'xTpDetCobranca', $detalhe->descricaoOutro);
                $this->campo($item, 'vDetCobranca', $this->moeda($detalhe->valor));
                $grupo->appendChild($item);
            }
            $node->appendChild($grupo);
        }
        foreach ($condominio->descontos as $desconto) {
            $grupo = $this->grupo($doc, 'gDesconto');
            $this->campo($grupo, 'tpDesconto', (string) $desconto->tipo->value);
            $this->campo($grupo, 'xTpDesconto', $desconto->descricao);
            $this->campo($grupo, 'vDesconto', $this->moeda($desconto->valor));
            $node->appendChild($grupo);
        }
        return $node;
    }

    private function fornecedor(DOMDocument $doc, Fornecedor $fornecedor): DOMElement
    {
        $node = $this->grupo($doc, 'fornec');
        if ($fornecedor->documento !== null) {
            $this->campo($node, strlen($fornecedor->documento) === 11 ? 'CPF' : 'CNPJ', $fornecedor->documento);
        } elseif ($fornecedor->nif !== null) {
            $this->campo($node, 'NIF', $fornecedor->nif);
        } elseif ($fornecedor->motivoAusenciaNif !== null) {
            $this->campo($node, 'cNaoNIF', (string) $fornecedor->motivoAusenciaNif);
        }
        $this->campo($node, 'CAEPF', $fornecedor->caepf);
        $this->campo($node, 'IM', $fornecedor->inscricaoMunicipal);
        $this->campo($node, 'xNome', $fornecedor->nome);
        if ($fornecedor->endereco !== null) {
            $endereco = $fornecedor->endereco;
            $end = $this->grupo($doc, 'end');
            if ($endereco instanceof Endereco) {
                $local = $this->grupo($doc, 'endNac');
                $this->campo($local, 'cMun', $endereco->codigoMunicipioIbge);
                $this->campo($local, 'CEP', preg_replace('/\D/', '', $endereco->cep) ?? '');
            } else {
                $local = $this->grupo($doc, 'endExt');
                $this->campo($local, 'cPais', $endereco->codigoPaisIso);
                $this->campo($local, 'cEndPost', $endereco->codigoEnderecamentoPostal);
                $this->campo($local, 'xCidade', $endereco->cidade);
                $this->campo($local, 'xEstProvReg', $endereco->estadoProvinciaRegiao);
            }
            $end->appendChild($local);
            $this->campo($end, 'xLgr', $endereco->logradouro);
            $this->campo($end, 'nro', $endereco->numero);
            $this->campo($end, 'xCpl', $endereco->complemento);
            $this->campo($end, 'xBairro', $endereco->bairro);
            $node->appendChild($end);
        }
        $this->campo($node, 'fone', $fornecedor->telefone);
        $this->campo($node, 'email', $fornecedor->email);
        return $node;
    }

    private function campo(DOMElement $pai, string $nome, ?string $valor): void
    {
        if ($valor === null) {
            return;
        }
        $doc = $pai->ownerDocument;
        if ($doc === null) {
            return;
        }
        $node = $this->grupo($doc, $nome);
        $node->appendChild($doc->createTextNode(TextoSanitizador::paraNFSe($valor, 255)));
        $pai->appendChild($node);
    }

    private function grupo(DOMDocument $doc, string $nome): DOMElement
    {
        $node = $doc->createElement($nome);
        if ($node === false) {
            throw new \PhpNfseNacional\Exceptions\ValidationException(["Falha ao criar elemento XML {$nome}"]);
        }
        return $node;
    }

    private function moeda(float $valor): string
    {
        return number_format($valor, 2, '.', '');
    }
}
