<?php

declare(strict_types=1);

namespace PhpNfseNacional\Danfse;

use DOMDocument;
use DOMXPath;
use PhpNfseNacional\Config;
use PhpNfseNacional\Exceptions\NfseException;

/**
 * Parser do XML autorizado da NFS-e (retorno do Portal Nacional SEFIN) pra
 * estrutura achatada do {@see DanfseDados}, organizada por bloco do Anexo I
 * da NT 008/2026.
 *
 * Estrutura esperada:
 *   <NFSe versao="1.01" xmlns="http://www.sped.fazenda.gov.br/nfse">
 *     <infNFSe Id="NFS{chave:50}">
 *       <xLocEmi/> <xLocPrestacao/> <nNFSe/> <cLocIncid/> <xLocIncid/>
 *       <xTribNac/> <xNBS/> <verAplic/> <ambGer/> <tpEmis/> <procEmi/>
 *       <cStat/> <dhProc/> <nDFSe/>
 *       <emit>...</emit>
 *       <valores>... (vBC, pAliqAplic, vISSQN, vLiq, vCalcDR — apurados pelo SEFIN)</valores>
 *       <IBSCBS>... (Reforma Tributária — totais IBS/CBS apurados)</IBSCBS>
 *       <DPS>
 *         <infDPS>... (DPS enviado: prest, toma, serv, valores, IBSCBS)</infDPS>
 *       </DPS>
 *     </infNFSe>
 *   </NFSe>
 *
 * Em caso de evento de cancelamento aplicado, o XML pode trazer também o
 * grupo <eventos> — não usado pelo gerador (a tarja "CANCELADA" é controlada
 * por cStat=101/102 ou pelo flag manual).
 *
 * @phpstan-import-type ImovelDanfse from DanfseDados
 * @phpstan-import-type BemDanfse from DanfseDados
 * @phpstan-import-type CondominioDanfse from DanfseDados
 */
final class DanfseXmlParser
{
    public function parse(string $xml): DanfseDados
    {
        // Hardening (mesma regra do gerador oficial da RFB, ADR-006): XML de
        // NFS-e nunca tem DTD/entidades — rejeita antes de parsear (billion
        // laughs / XXE).
        if (preg_match('/<!\\s*(DOCTYPE|ENTITY)/i', $xml) === 1) {
            throw new NfseException('XML da NFS-e inválido: declaração DOCTYPE/ENTITY não é permitida');
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        if (!@$dom->loadXML($xml)) {
            throw new NfseException('XML da NFS-e inválido');
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', Config::NFSE_NAMESPACE);

        $identificacao = $this->extrairIdentificacao($xpath);
        $prestador = $this->extrairPrestador($xpath);
        $tomador = $this->extrairTomador($xpath);
        $destinatario = $this->extrairDestinatario($xpath, $tomador);
        $intermediario = $this->extrairIntermediario($xpath);
        $servico = $this->extrairServico($xpath);
        $tributacaoMunicipal = $this->extrairTributacaoMunicipal($xpath);
        $tributacaoFederal = $this->extrairTributacaoFederal($xpath);
        $tributacaoIbsCbs = $this->extrairTributacaoIbsCbs($xpath);
        $valorTotal = $this->extrairValorTotal($xpath);
        $informacoesComplementares = $this->extrairInformacoesComplementares($xpath);

        $cStat = (int) ($identificacao['cStat'] ?? 0);
        $cancelada = in_array($cStat, [101, 102], true);

        // Ambiente: tpAmb=2 → homologação ("produção restrita"). Anexo IV
        // V1.00.02 linha 50. NÃO confundir com ambGer (linha 14), que
        // identifica o SISTEMA gerador (1=município, 2=Sefin Nacional) e
        // não tem relação com produção/homologação.
        $tpAmb = (int) ($identificacao['tpAmb_dps'] ?? 0);
        $homologacao = $tpAmb === 2;

        return new DanfseDados(
            identificacao: $identificacao,
            prestador: $prestador,
            tomador: $tomador,
            destinatario: $destinatario,
            intermediario: $intermediario,
            servico: $servico,
            tributacaoMunicipal: $tributacaoMunicipal,
            tributacaoFederal: $tributacaoFederal,
            tributacaoIbsCbs: $tributacaoIbsCbs,
            valorTotal: $valorTotal,
            informacoesComplementares: $informacoesComplementares,
            qrCodeUrl: $this->urlConsultaPortal($identificacao['chave'] ?? null),
            cancelada: $cancelada,
            substituida: false, // determinado externamente via consulta de eventos
            homologacao: $homologacao,
            imovel: $this->extrairImovel($xpath),
            bensMoveis: $this->extrairBensMoveis($xpath),
            condominio: $this->extrairCondominio($xpath),
            simplesNacional: $this->extrairSimplesNacional($xpath),
        );
    }

    /**
     * @return array<string, string|null>
     */
    private function extrairIdentificacao(DOMXPath $xpath): array
    {
        $chave = null;
        $infNfseList = $xpath->query('//n:infNFSe');
        $infNFSe = $infNfseList !== false ? $infNfseList->item(0) : null;
        if ($infNFSe !== null && $infNFSe->attributes !== null) {
            $idAttr = $infNFSe->attributes->getNamedItem('Id');
            if ($idAttr !== null) {
                $chave = preg_replace('/^NFS/', '', $idAttr->nodeValue ?? '');
            }
        }

        return [
            'chave' => $chave,
            'numero' => $this->texto($xpath, '//n:infNFSe/n:nNFSe'),
            'serie' => $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:serie'),
            'numero_dps' => $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:nDPS'),
            'data_emissao_nfse' => $this->texto($xpath, '//n:infNFSe/n:dhProc'),
            'data_emissao_dps' => $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:dhEmi'),
            'data_processamento' => $this->texto($xpath, '//n:infNFSe/n:dhProc'),
            'data_competencia' => $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:dCompet'),
            'codigo_verificacao' => $this->texto($xpath, '//n:infNFSe/n:cVerif'),
            'cStat' => $this->texto($xpath, '//n:infNFSe/n:cStat'),
            'protocolo' => $this->texto($xpath, '//n:infNFSe/n:nDFSe')
                ?? $this->texto($xpath, '//n:infNFSe/n:nProt'),
            'ambiente_gerador' => $this->texto($xpath, '//n:infNFSe/n:ambGer'),
            'tpAmb_dps' => $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:tpAmb'),
            'tipo_emissao' => $this->texto($xpath, '//n:infNFSe/n:tpEmis'),
            'procedimento_emissao' => $this->texto($xpath, '//n:infNFSe/n:procEmi'),
            'versao_aplicativo' => $this->texto($xpath, '//n:infNFSe/n:verAplic'),
            'local_emissao' => $this->texto($xpath, '//n:infNFSe/n:xLocEmi'),
            'local_prestacao' => $this->texto($xpath, '//n:infNFSe/n:xLocPrestacao'),
            'local_incidencia' => $this->texto($xpath, '//n:infNFSe/n:xLocIncid'),
            'cod_municipio_incidencia' => $this->texto($xpath, '//n:infNFSe/n:cLocIncid'),
            'tipo_emitente' => $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:tpEmit'),
            // Leiaute 1.01-prodrest-20261020: finNFSe em infDPS (obrigatório).
            // Leiaute 1.01 de produção: dentro de <IBSCBS>.
            'finalidade' => $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:finNFSe')
                ?? $this->texto($xpath, '//n:infNFSe/n:DPS/n:infDPS/n:IBSCBS/n:finNFSe'),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function extrairPrestador(DOMXPath $xpath): array
    {
        $opSimpNac = $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:regTrib/n:opSimpNac');
        $regEspTrib = $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:regTrib/n:regEspTrib');

        return [
            'documento' => $this->texto($xpath, '//n:infNFSe/n:emit/n:CNPJ')
                ?? $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:CNPJ')
                ?? $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:CPF'),
            'tipo_documento' => $this->texto($xpath, '//n:infNFSe/n:emit/n:CNPJ') !== null
                || $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:CNPJ') !== null
                ? 'CNPJ' : 'CPF',
            'inscricao_municipal' => $this->texto($xpath, '//n:infNFSe/n:emit/n:IM')
                ?? $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:IM'),
            'nome' => $this->texto($xpath, '//n:infNFSe/n:emit/n:xNome'),
            'telefone' => $this->texto($xpath, '//n:infNFSe/n:emit/n:fone'),
            'email' => $this->texto($xpath, '//n:infNFSe/n:emit/n:email'),
            'logradouro' => $this->texto($xpath, '//n:infNFSe/n:emit/n:enderNac/n:xLgr'),
            'numero' => $this->texto($xpath, '//n:infNFSe/n:emit/n:enderNac/n:nro'),
            'complemento' => $this->texto($xpath, '//n:infNFSe/n:emit/n:enderNac/n:xCpl'),
            'bairro' => $this->texto($xpath, '//n:infNFSe/n:emit/n:enderNac/n:xBairro'),
            'codigo_municipio' => $this->texto($xpath, '//n:infNFSe/n:emit/n:enderNac/n:cMun'),
            'municipio' => $this->texto($xpath, '//n:infNFSe/n:xLocEmi'),
            'uf' => $this->texto($xpath, '//n:infNFSe/n:emit/n:enderNac/n:UF'),
            'cep' => $this->texto($xpath, '//n:infNFSe/n:emit/n:enderNac/n:CEP'),
            'opta_simples' => $opSimpNac,
            'regime_especial' => $regEspTrib,
            'regime_apuracao_sn' => $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:regTrib/n:regApTribSN'),
            'regime_apuracao_ibscbs_sn' => $this->texto($xpath, '//n:DPS/n:infDPS/n:prest/n:regTrib/n:regApIBSCBSSN'),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function extrairTomador(DOMXPath $xpath): array
    {
        $tomaPath = '//n:DPS/n:infDPS/n:toma';
        $cnpj = $this->texto($xpath, $tomaPath . '/n:CNPJ');
        $cpf = $this->texto($xpath, $tomaPath . '/n:CPF');

        return [
            'documento' => $cnpj ?? $cpf,
            'tipo_documento' => $cnpj !== null ? 'CNPJ' : 'CPF',
            'inscricao_municipal' => $this->texto($xpath, $tomaPath . '/n:IM'),
            'nome' => $this->texto($xpath, $tomaPath . '/n:xNome'),
            'telefone' => $this->texto($xpath, $tomaPath . '/n:fone'),
            'email' => $this->texto($xpath, $tomaPath . '/n:email'),
            'logradouro' => $this->texto($xpath, $tomaPath . '/n:end/n:xLgr'),
            'numero' => $this->texto($xpath, $tomaPath . '/n:end/n:nro'),
            'complemento' => $this->texto($xpath, $tomaPath . '/n:end/n:xCpl'),
            'bairro' => $this->texto($xpath, $tomaPath . '/n:end/n:xBairro'),
            'codigo_municipio' => $this->texto($xpath, $tomaPath . '/n:end/n:endNac/n:cMun'),
            'municipio' => $this->texto($xpath, $tomaPath . '/n:end/n:xMun'),
            'uf' => $this->texto($xpath, $tomaPath . '/n:end/n:endNac/n:UF'),
            'cep' => $this->texto($xpath, $tomaPath . '/n:end/n:endNac/n:CEP'),
        ];
    }

    /**
     * Destinatário em infDPS/dest na 1.02 e IBSCBS/dest no leiaute anterior.
     * indDest=0 indica o próprio tomador; sem indicador nem identificação,
     * o bloco é apresentado como não identificado.
     *
     * @param array<string, string|null> $tomador
     * @return array<string, string|null>
     */
    private function extrairDestinatario(DOMXPath $xpath, array $tomador): array
    {
        $indDest = $this->texto($xpath, '//n:DPS/n:infDPS/n:indDest');
        if ($indDest === '0') {
            return $tomador;
        }
        $destPath = $xpath->evaluate('boolean(//n:DPS/n:infDPS/n:dest)') === true
            ? '//n:DPS/n:infDPS/n:dest' : '//n:DPS/n:infDPS/n:IBSCBS/n:dest';
        $cnpj = $this->texto($xpath, $destPath . '/n:CNPJ');
        $cpf = $this->texto($xpath, $destPath . '/n:CPF');

        if ($cnpj === null && $cpf === null) {
            // DPS sem <dest>: o bloco sai como "DESTINATÁRIO DA OPERAÇÃO NÃO
            // IDENTIFICADO NA NFS-e" (NT 008 tabela 2.4.5 nota 2). "É O PRÓPRIO
            // TOMADOR" (nota 3) só quando o <dest> traz o mesmo documento do
            // tomador — comparação feita em DanfseDados::destinatarioIgualTomador().
            return [];
        }

        return [
            'documento' => $cnpj ?? $cpf,
            'tipo_documento' => $cnpj !== null ? 'CNPJ' : 'CPF',
            'inscricao_municipal' => null,
            'nome' => $this->texto($xpath, $destPath . '/n:xNome'),
            'telefone' => $this->texto($xpath, $destPath . '/n:fone'),
            'email' => $this->texto($xpath, $destPath . '/n:email'),
            'logradouro' => $this->texto($xpath, $destPath . '/n:end/n:xLgr'),
            'numero' => $this->texto($xpath, $destPath . '/n:end/n:nro'),
            'complemento' => $this->texto($xpath, $destPath . '/n:end/n:xCpl'),
            'bairro' => $this->texto($xpath, $destPath . '/n:end/n:xBairro'),
            'codigo_municipio' => $this->texto($xpath, $destPath . '/n:end/n:endNac/n:cMun'),
            'municipio' => null,
            'uf' => $this->texto($xpath, $destPath . '/n:end/n:endNac/n:UF'),
            'cep' => $this->texto($xpath, $destPath . '/n:end/n:endNac/n:CEP'),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function extrairIntermediario(DOMXPath $xpath): array
    {
        $intermPath = '//n:DPS/n:infDPS/n:interm';
        $cnpj = $this->texto($xpath, $intermPath . '/n:CNPJ');
        $cpf = $this->texto($xpath, $intermPath . '/n:CPF');

        return [
            'documento' => $cnpj ?? $cpf,
            'tipo_documento' => $cnpj !== null ? 'CNPJ' : 'CPF',
            'inscricao_municipal' => $this->texto($xpath, $intermPath . '/n:IM'),
            'nome' => $this->texto($xpath, $intermPath . '/n:xNome'),
            'telefone' => $this->texto($xpath, $intermPath . '/n:fone'),
            'email' => $this->texto($xpath, $intermPath . '/n:email'),
            'logradouro' => $this->texto($xpath, $intermPath . '/n:end/n:xLgr'),
            'numero' => $this->texto($xpath, $intermPath . '/n:end/n:nro'),
            'bairro' => $this->texto($xpath, $intermPath . '/n:end/n:xBairro'),
            'codigo_municipio' => $this->texto($xpath, $intermPath . '/n:end/n:endNac/n:cMun'),
            'uf' => $this->texto($xpath, $intermPath . '/n:end/n:endNac/n:UF'),
            'cep' => $this->texto($xpath, $intermPath . '/n:end/n:endNac/n:CEP'),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function extrairServico(DOMXPath $xpath): array
    {
        $servPath = '//n:DPS/n:infDPS/n:serv';
        return [
            'codigo_tributacao_nacional' => $this->texto($xpath, $servPath . '/n:cServ/n:cTribNac'),
            'descricao_tributacao_nacional' => $this->texto($xpath, '//n:infNFSe/n:xTribNac'),
            'codigo_tributacao_municipal' => $this->texto($xpath, $servPath . '/n:cServ/n:cTribMun'),
            'descricao_tributacao_municipal' => $this->texto($xpath, '//n:infNFSe/n:xTribMun'),
            'codigo_atividade_simples' => $this->texto($xpath, '//n:DPS/n:infDPS/n:serv/n:cServ/n:cAtvSN'),
            'codigo_nbs' => $this->texto($xpath, $servPath . '/n:cServ/n:cNBS'),
            'descricao_nbs' => $this->texto($xpath, '//n:infNFSe/n:xNBS'),
            'descricao_servico' => $this->texto($xpath, $servPath . '/n:cServ/n:xDescServ'),
            'codigo_municipio_prestacao' => $this->texto($xpath, $servPath . '/n:locPrest/n:cLocPrestacao'),
            'municipio_prestacao' => $this->texto($xpath, '//n:infNFSe/n:xLocPrestacao'),
            'pais_prestacao' => $this->texto($xpath, $servPath . '/n:locPrest/n:cPaisPrestacao'),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    private function extrairTributacaoMunicipal(DOMXPath $xpath): array
    {
        $tribPath = '//n:DPS/n:infDPS/n:valores/n:trib/n:tribMun';
        $valPath = '//n:DPS/n:infDPS/n:valores';
        return [
            'tipo_tributacao_codigo' => $this->texto($xpath, $tribPath . '/n:tribISSQN'),
            'tipo_imunidade' => $this->texto($xpath, $tribPath . '/n:tpImunidade'),
            'tipo_suspensao' => $this->texto($xpath, $valPath . '/n:tribMun/n:exigSusp/n:tpSusp'),
            'numero_processo_suspensao' => $this->texto($xpath, $valPath . '/n:tribMun/n:exigSusp/n:nProcesso'),
            'beneficio_municipal' => $this->texto($xpath, $valPath . '/n:tpBM'),
            'calculo_bm' => $this->float($xpath, $valPath . '/n:vCalcBM'),
            // vDedRed/vDR (leiaute de produção) → vAjusteBC/vAjusteBCISSQN (NT 009, 20/10/2026)
            'total_deducoes_reducoes' => $this->somarAjustesIssqn($xpath),
            'desconto_incondicionado' => $this->float($xpath, $valPath . '/n:vDescCondIncond/n:vDescIncond'),
            'base_calculo_issqn' => $this->float($xpath, '//n:infNFSe/n:valores/n:vBC'),
            'aliquota_aplicada' => $this->float($xpath, '//n:infNFSe/n:valores/n:pAliqAplic'),
            'tipo_retencao_issqn' => $this->texto($xpath, $tribPath . '/n:tpRetISSQN'),
            'issqn_apurado' => $this->float($xpath, '//n:infNFSe/n:valores/n:vISSQN'),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    private function extrairTributacaoFederal(DOMXPath $xpath): array
    {
        $fedPath = '//n:DPS/n:infDPS/n:valores/n:trib/n:tribFed';
        return [
            'irrf' => $this->float($xpath, $fedPath . '/n:vRetIRRF'),
            'contribuicao_previdenciaria' => $this->float($xpath, $fedPath . '/n:vRetCP'),
            'contribuicoes_sociais_retidas' => $this->float($xpath, $fedPath . '/n:vRetCSLL'),
            'pis_debito' => $this->float($xpath, $fedPath . '/n:piscofins/n:vPis'),
            'cofins_debito' => $this->float($xpath, $fedPath . '/n:piscofins/n:vCofins'),
            'descricao_contrib_sociais' => $this->texto($xpath, $fedPath . '/n:piscofins/n:tpRetPisCofins'),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    private function extrairTributacaoIbsCbs(DOMXPath $xpath): array
    {
        $ibsPath = '//n:infNFSe/n:IBSCBS';
        $totPath = $ibsPath . '/n:totCIBS';
        $dpsIbsPath = '//n:DPS/n:infDPS/n:IBSCBS';
        return [
            // Leiaute de produção (V1_01): CST/cClassTrib dentro de trib/gIBSCBS.
            // Leiaute novo (20/10/2026, homologação): direto em trib/ — gIBSCBS
            // só envolve cCredPres/gTribRegular/gDif.
            'cst' => $this->texto($xpath, $dpsIbsPath . '/n:valores/n:trib/n:gIBSCBS/n:CST')
                ?? $this->texto($xpath, $dpsIbsPath . '/n:valores/n:trib/n:CST'),
            'cclass_trib' => $this->texto($xpath, $dpsIbsPath . '/n:valores/n:trib/n:gIBSCBS/n:cClassTrib')
                ?? $this->texto($xpath, $dpsIbsPath . '/n:valores/n:trib/n:cClassTrib'),
            'cod_indicador_operacao' => $this->texto($xpath, $dpsIbsPath . '/n:cIndOp'),
            'cod_localidade_incidencia' => $this->texto($xpath, $ibsPath . '/n:cLocalidadeIncid'),
            'localidade_incidencia' => $this->texto($xpath, $ibsPath . '/n:xLocalidadeIncid'),
            'vbc_apos_exclusoes' => $this->float($xpath, $ibsPath . '/n:valores/n:vBC'),
            'p_ibs_uf' => $this->float($xpath, $ibsPath . '/n:valores/n:uf/n:pIBSUF'),
            'p_red_aliq_uf' => $this->float($xpath, $ibsPath . '/n:valores/n:uf/n:pRedAliqUF'),
            'p_aliq_efet_uf' => $this->float($xpath, $ibsPath . '/n:valores/n:uf/n:pAliqEfetUF'),
            'p_ibs_mun' => $this->float($xpath, $ibsPath . '/n:valores/n:mun/n:pIBSMun'),
            'p_red_aliq_mun' => $this->float($xpath, $ibsPath . '/n:valores/n:mun/n:pRedAliqMun'),
            'p_aliq_efet_mun' => $this->float($xpath, $ibsPath . '/n:valores/n:mun/n:pAliqEfetMun'),
            'p_cbs' => $this->float($xpath, $ibsPath . '/n:valores/n:fed/n:pCBS'),
            'p_red_aliq_cbs' => $this->float($xpath, $ibsPath . '/n:valores/n:fed/n:pRedAliqCBS'),
            'p_aliq_efet_cbs' => $this->float($xpath, $ibsPath . '/n:valores/n:fed/n:pAliqEfetCBS'),
            'v_ibs_uf' => $this->float($xpath, $totPath . '/n:gIBS/n:gIBSUFTot/n:vIBSUF'),
            'v_ibs_mun' => $this->float($xpath, $totPath . '/n:gIBS/n:gIBSMunTot/n:vIBSMun'),
            'v_ibs_total' => $this->float($xpath, $totPath . '/n:gIBS/n:vIBSTot'),
            'v_cbs' => $this->float($xpath, $totPath . '/n:gCBS/n:vCBS'),
            'v_tot_nf_ibscbs' => $this->float($xpath, $totPath . '/n:vTotNF'),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    private function extrairValorTotal(DOMXPath $xpath): array
    {
        $dpsValPath = '//n:DPS/n:infDPS/n:valores';
        $totPath = '//n:infNFSe/n:IBSCBS/n:totCIBS';
        $vLiq = $this->float($xpath, '//n:infNFSe/n:valores/n:vLiq');

        // Total do IBS/CBS = vIBSTot (soma IBS UF + Mun) + vCBS.
        // Atenção: NÃO usar `totCIBS/vTotNF` aqui — esse campo é o "Valor Total
        // da Nota" (igual ao vLiq, conforme leiaute), não o total dos tributos
        // IBS/CBS. Confundir gera "Total IBS/CBS = R$ 100" e "Líquido + IBS/CBS
        // = R$ 200" no DANFSe pra uma nota de R$ 100.
        $vIbsTotal = $this->float($xpath, $totPath . '/n:gIBS/n:vIBSTot');
        $vCbs = $this->float($xpath, $totPath . '/n:gCBS/n:vCBS');
        $vTotIbsCbs = ($vIbsTotal !== null || $vCbs !== null)
            ? (float) (($vIbsTotal ?? 0.0) + ($vCbs ?? 0.0))
            : null;

        $pTotTribPath = $dpsValPath . '/n:trib/n:totTrib/n:pTotTrib';
        $vTotTribPath = $dpsValPath . '/n:trib/n:totTrib/n:vTotTrib';
        return [
            'valor_servicos' => $this->float($xpath, $dpsValPath . '/n:vServPrest/n:vServ'),
            'desconto_incondicionado' => $this->float($xpath, $dpsValPath . '/n:vDescCondIncond/n:vDescIncond'),
            'desconto_condicionado' => $this->float($xpath, $dpsValPath . '/n:vDescCondIncond/n:vDescCond'),
            // <vTotalRet> é computado pelo SEFIN e vive na NFS-e autorizada
            // (TCValoresNFSe), entre vISSQN e vLiq — NÃO no DPS. Sem fallback:
            // se o SEFIN não devolver, fica null (campo "-" na DANFSe).
            'total_retencoes' => $this->float($xpath, '//n:infNFSe/n:valores/n:vTotalRet'),
            'valor_liquido' => $vLiq,
            'total_ibscbs' => $vTotIbsCbs,
            // "VALOR LÍQUIDO + IBS/CBS" = `infNFSe/IBSCBS/totCIBS/vTotNF`
            // (NT 008 tabela 2.4.5; XSD: "vTotNF = vLiq em 2026, vLiq + vCBS +
            // vIBSTot a partir de 2027"). Lido direto do XML, NUNCA recalculado
            // (somar vLiq + IBS/CBS em 2026 dava um valor a mais que o SEFIN).
            // NT 008 v1.03.01: sem IBSCBS no DPS, o total reflete vLiq.
            'valor_liquido_mais_ibscbs' => $this->float($xpath, $totPath . '/n:vTotNF')
                ?? ($xpath->evaluate('boolean(//n:DPS/n:infDPS/n:IBSCBS)') === false ? $vLiq : null),
            'issqn_apurado' => $this->float($xpath, '//n:infNFSe/n:valores/n:vISSQN'),
            // Insumos de "Exclusões e Reduções da BC" (fórmula do gerador oficial
            // da RFB): vCalcDR (leiaute novo: vCalcAjusteBCISSQN) e vCalcReeRepRes.
            'v_calc_dr' => $this->float($xpath, '//n:infNFSe/n:valores/n:vCalcDR')
                ?? $this->float($xpath, '//n:infNFSe/n:valores/n:vCalcAjusteBCISSQN'),
            // Ajuste de locação já proporcionalizado pela SEFIN; não somar as parcelas brutas do DPS.
            'v_calc_ajuste_bc_loc_imoveis' => $this->float($xpath, '//n:infNFSe/n:IBSCBS/n:valores/n:vCalcAjusteBCLocImoveis'),
            'v_calc_ajuste_bc_ibscbs' => $this->float($xpath, '//n:infNFSe/n:IBSCBS/n:valores/n:vCalcAjusteBCIBSCBS'),
            'v_calc_ree_rep_res' => $this->float($xpath, '//n:infNFSe/n:IBSCBS/n:valores/n:vCalcReeRepRes')
                ?? $this->float($xpath, '//n:infNFSe/n:IBSCBS/n:valores/n:vCalcAjusteBCIBSCBS'),
            'ajuste_bc_com_ext' => $this->float($xpath, $dpsValPath . '/n:vAjusteBC/n:vAjusteBCIBSCBSComExt'),
            // Totais aproximados Lei 12.741/2012 (Transparência Fiscal).
            // Declaratórios — vêm do DPS <pTotTrib>.
            'valor_total_tributos_federais' => $this->float($xpath, $vTotTribPath . '/n:vTotTribFed'),
            'valor_total_tributos_estaduais' => $this->float($xpath, $vTotTribPath . '/n:vTotTribEst'),
            'valor_total_tributos_municipais' => $this->float($xpath, $vTotTribPath . '/n:vTotTribMun'),
            'percentual_total_tributos_federais' => $this->float($xpath, $pTotTribPath . '/n:pTotTribFed'),
            'percentual_total_tributos_estaduais' => $this->float($xpath, $pTotTribPath . '/n:pTotTribEst'),
            'percentual_total_tributos_municipais' => $this->float($xpath, $pTotTribPath . '/n:pTotTribMun'),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function extrairInformacoesComplementares(DOMXPath $xpath): array
    {
        $infoPath = '//n:DPS/n:infDPS/n:serv/n:infoCompl';
        return [
            'informacoes_complementares' => $this->texto($xpath, $infoPath . '/n:xInfComp'),
            'chave_substituida' => $this->texto($xpath, '//n:DPS/n:infDPS/n:subst/n:chSubstda'),
            'codigo_obra' => $this->texto($xpath, '//n:DPS/n:infDPS/n:serv/n:obra/n:cObra'),
            'inscricao_imobiliaria' => $this->texto($xpath, '//n:DPS/n:infDPS/n:serv/n:obra/n:inscImobFisc'),
            'id_atividade_evento' => $this->texto($xpath, '//n:DPS/n:infDPS/n:serv/n:atvEvento/n:idAtvEvt'),
            'item_pedido' => $this->texto($xpath, '//n:DPS/n:infDPS/n:serv/n:infoCompl/n:gItemPed/n:xItemPed'),
            'numero_pedido' => $this->texto($xpath, '//n:DPS/n:infDPS/n:serv/n:infoCompl/n:xPed'),
            'documento_referencia' => $this->texto($xpath, $infoPath . '/n:docRef'),
            'documento_tecnico' => $this->texto($xpath, $infoPath . '/n:idDocTec'),
            'outras_informacoes_atm' => $this->texto($xpath, '//n:DPS/n:infDPS/n:serv/n:infoCompl/n:xOutInf'),
        ];
    }

    private function somarAjustesIssqn(DOMXPath $xpath): ?float
    {
        $declarado = $this->float($xpath, '//n:DPS/n:infDPS/n:valores/n:vAjusteBC/n:vAjusteBCISSQN');
        $calculado = $this->float($xpath, '//n:infNFSe/n:valores/n:vCalcAjusteBCISSQN');
        if ($declarado !== null || $calculado !== null) {
            return ($declarado ?? 0.0) + ($calculado ?? 0.0);
        }
        return $this->float($xpath, '//n:DPS/n:infDPS/n:valores/n:vDedRed/n:vDR')
            ?? $this->float($xpath, '//n:infNFSe/n:valores/n:vCalcDR');
    }

    /** @return ImovelDanfse */
    private function extrairImovel(DOMXPath $xpath): array
    {
        $path = '//n:DPS/n:infDPS/n:IBSCBS/n:imovel';
        if ($xpath->evaluate('boolean(' . $path . ')') !== true) {
            return [];
        }
        $unidades = [];
        foreach ($xpath->query($path . '/n:gUnidImob') ?: [] as $node) {
            $endereco = [];
            foreach (['xLgr', 'nro', 'xCpl', 'xBairro', 'CEP'] as $campo) {
                $valor = $this->texto($xpath, 'n:end/n:' . $campo, $node);
                if ($valor !== null) {
                    $endereco[] = $valor;
                }
            }
            $unidades[] = ['cib' => $this->texto($xpath, 'n:cCIB', $node),
                'endereco' => $endereco === [] ? null : implode(', ', $endereco),
                'inscricao' => $this->texto($xpath, 'n:inscImobFisc', $node)];
        }
        return ['codigo_municipio' => $this->texto($xpath, $path . '/n:cMun'),
            'vencimento' => $this->texto($xpath, $path . '/n:gLocacao/n:dVencOrig'),
            'percentual' => $this->float($xpath, $path . '/n:gLocacao/n:pCopropriedade'),
            'total' => $this->float($xpath, $path . '/n:gLocacao/n:vTotOper'),
            'desconto_incondicionado' => $this->float($xpath, $path . '/n:gLocacao/n:vDescIncondTot'),
            'desconto_condicionado' => $this->float($xpath, $path . '/n:gLocacao/n:vDescCondTot'),
            'unidades' => $unidades];
    }

    /** @return list<BemDanfse> */
    private function extrairBensMoveis(DOMXPath $xpath): array
    {
        $bens = [];
        foreach ($xpath->query('//n:DPS/n:infDPS/n:IBSCBS/n:bensMoveis') ?: [] as $node) {
            $bens[] = ['ncm' => $this->texto($xpath, 'n:cNCMBemMovel', $node),
                'descricao' => $this->texto($xpath, 'n:xNCMBemMovel', $node),
                'quantidade' => $this->texto($xpath, 'n:qtdNCMBemMovel', $node)];
        }
        return $bens;
    }

    /** @return CondominioDanfse */
    private function extrairCondominio(DOMXPath $xpath): array
    {
        $path = '//n:DPS/n:infDPS/n:IBSCBS/n:condominios';
        if ($xpath->evaluate('boolean(' . $path . ')') !== true) {
            return [];
        }
        $grupos = [];
        foreach (['cobrancas' => ['gCobranca', 'tpCobranca', 'xTpCobranca', 'vCobranca'],
            'descontos' => ['gDesconto', 'tpDesconto', 'xTpDesconto', 'vDesconto']] as $grupo => [$tag, $tipo, $descricao, $valor]) {
            $itens = [];
            foreach ($xpath->query($path . '/n:' . $tag) ?: [] as $node) {
                $itens[] = ['tipo' => $this->texto($xpath, 'n:' . $tipo, $node),
                    'descricao' => $this->texto($xpath, 'n:' . $descricao, $node),
                    'valor' => $this->float($xpath, 'n:' . $valor, $node)];
            }
            $grupos[$grupo] = $itens;
        }
        return ['vencimento' => $this->texto($xpath, $path . '/n:dVencOrig'),
            'cobrancas' => $grupos['cobrancas'], 'descontos' => $grupos['descontos']];
    }

    /** @return array<string, scalar|null> */
    private function extrairSimplesNacional(DOMXPath $xpath): array
    {
        $base = '//n:infNFSe/n:IBSCBS';
        return ['receita_bruta' => $this->float($xpath, $base . '/n:valores/n:vReceitaBrutaSN'),
            'p_ibs' => $this->float($xpath, $base . '/n:totCIBS/n:gTribSN/n:pIBSSN'),
            'v_ibs' => $this->float($xpath, $base . '/n:totCIBS/n:gTribSN/n:vIBSSN'),
            'p_cbs' => $this->float($xpath, $base . '/n:totCIBS/n:gTribSN/n:pCBSSN'),
            'v_cbs' => $this->float($xpath, $base . '/n:totCIBS/n:gTribSN/n:vCBSSN')];
    }

    private function texto(DOMXPath $xpath, string $expr, ?\DOMNode $contexto = null): ?string
    {
        $list = $xpath->query($expr, $contexto);
        $node = $list !== false ? $list->item(0) : null;
        if ($node === null) {
            return null;
        }
        $valor = trim($node->textContent);
        return $valor !== '' ? $valor : null;
    }

    private function float(DOMXPath $xpath, string $expr, ?\DOMNode $contexto = null): ?float
    {
        $v = $this->texto($xpath, $expr, $contexto);
        return $v !== null ? (float) $v : null;
    }

    /**
     * URL pública pra consulta da NFS-e no Portal Nacional (codificada no QR Code).
     * Conforme item 2.4.3 da NT 008.
     */
    private function urlConsultaPortal(?string $chave): ?string
    {
        if ($chave === null || strlen($chave) !== 50) {
            return null;
        }
        return DanfseLayout::URL_CONSULTA_PUBLICA . $chave;
    }
}
