<?php

declare(strict_types=1);

namespace PhpNfseNacional\Dps;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use PhpNfseNacional\Config;
use PhpNfseNacional\DTO\AtividadeEvento;
use PhpNfseNacional\DTO\ComercioExterior;
use PhpNfseNacional\DTO\DocumentoDeducao;
use PhpNfseNacional\DTO\Endereco;
use PhpNfseNacional\DTO\EnderecoExterior;
use PhpNfseNacional\DTO\Identificacao;
use PhpNfseNacional\DTO\InformacaoObra;
use PhpNfseNacional\DTO\Intermediario;
use PhpNfseNacional\DTO\Servico;
use PhpNfseNacional\DTO\Tomador;
use PhpNfseNacional\DTO\Valores;
use PhpNfseNacional\Enums\RegimeEspecialTributacao;
use PhpNfseNacional\Exceptions\ValidationException;
use PhpNfseNacional\Support\TextoSanitizador;

/**
 * Monta o XML do DPS (Documento de Prestação de Serviço) conforme leiaute
 * SefinNacional 1.6 (XSD em vendor/.../tiposComplexos_v1.01.xsd).
 *
 * Implementa TODOS os grupos obrigatórios do leiaute — sem TODOs deixados
 * pra trás. Grupos opcionais (lsadppu, explRod, etc.) não são gerados
 * (são omitidos legalmente via minOccurs=0).
 *
 * Diferenças propositais em relação ao hadder/nfse-nacional:
 *
 *   1. Construção via DOMDocument (não SimpleXMLElement string concat)
 *   2. Tipagem forte em todos os métodos
 *   3. Grupos isolados em métodos privados (testável grupo a grupo)
 *   4. Validação E0438 (regEspTrib != 0 + vDedRed) ANTES da construção
 *      — falha rápida com mensagem clara
 *   5. dhEmi forçado em America/Sao_Paulo (-03:00) pra alinhar com dhProc
 *      registrado pelo SEFIN (evita diff de 1h na DANFSE)
 *   6. cTribNac validado pelo formato (6 dígitos do item da LC 116)
 *
 * Saída: XML cru SEM assinatura. Quem assina é o `Signer` (passa o XML
 * pelo openssl_sign rsa-sha1 e injeta <Signature>).
 */
final class DpsBuilder
{
    /**
     * Margem de segurança subtraída do dhEmi pra cobrir drift de clock
     * do servidor. SEFIN rejeita E0008 se nosso dhEmi for sequer 1s à
     * frente do dhProc do servidor deles. 60s é seguro mesmo com NTP.
     */
    private const DH_EMI_MARGEM_SEGUNDOS = 60;

    public function __construct(
        private readonly Config $config,
    ) {}

    /**
     * Monta o XML do DPS pronto pra ser assinado.
     */
    public function build(
        Identificacao $identificacao,
        Tomador $tomador,
        Servico $servico,
        Valores $valores,
        ?Intermediario $intermediario = null,
    ): string {
        $this->validarGruposRtc($servico, $valores);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = false;

        $dps = $dom->createElementNS(Config::NFSE_NAMESPACE, 'DPS');
        $dps->setAttribute('versao', $this->config->leiauteDps()->versaoXml());
        $dom->appendChild($dps);

        $infDPS = $this->el($dom, 'infDPS');
        $infDPS->setAttribute('Id', $this->gerarDpsId($identificacao));
        $dps->appendChild($infDPS);

        // Grupos obrigatórios em ordem do XSD. Ordem oficial (V1.00.02):
        //   cabecalho → prest → toma? → interm? → serv → valores → IBSCBS?
        $this->appendCabecalho($infDPS, $identificacao);
        $this->appendPrestador($infDPS, $valores);
        $this->appendTomador($infDPS, $tomador);
        if ($this->config->leiauteDps()->versaoXml() === '1.02') {
            $infDPS->appendChild($this->el($dom, 'indDest', '0'));
        }
        if ($intermediario !== null) {
            $this->appendIntermediario($infDPS, $intermediario);
        }
        $this->appendServico($infDPS, $servico);
        $this->appendValores($infDPS, $valores);
        if ($this->config->incluirIbsCbs) {
            $this->appendIBSCBS($infDPS, $servico, $valores);
        }

        $xml = $dom->saveXML();
        if ($xml === false) {
            throw new ValidationException(['Falha ao serializar XML do DPS']);
        }
        return $xml;
    }

    private function validarGruposRtc(Servico $servico, Valores $valores): void
    {
        $grupos = $servico->imovel !== null || $servico->bensMoveis !== [] || $servico->condominio !== null;
        $operacaoNova = in_array(substr($servico->cTribNac, 0, 4), ['9902', '9903', '9904', '9905'], true);
        $erros = [];
        if (($grupos || $operacaoNova || $valores->documentosAjusteBc !== []) && $this->config->leiauteDps()->versaoXml() !== '1.02') {
            $erros[] = 'Os novos DTOs e operações 99.02–99.05 requerem LeiauteDps::V1_02';
        }
        if (($grupos || $operacaoNova) && !$this->config->incluirIbsCbs) {
            $erros[] = 'Os grupos de imóveis, bens móveis e condomínios e operações 99.02–99.05 requerem incluirIbsCbs=true';
        }
        if (str_starts_with($servico->cTribNac, '9903') && $servico->imovel?->locacao === null) {
            $erros[] = 'Operações 99.03 requerem imovel com locacao';
        }
        if ($servico->cTribNac === '990401' && $servico->bensMoveis === []) {
            $erros[] = 'Operação 99.04.01 requer ao menos um BemMovel';
        }
        if ($servico->bensMoveis !== [] && $servico->cTribNac !== '990401') {
            $erros[] = 'bensMoveis só pode ser informado para 99.04.01';
        }
        if ($servico->cTribNac === '990501' && ($servico->condominio === null || $servico->imovel === null)) {
            $erros[] = 'Operação 99.05.01 requer condominio e imovel';
        }
        if ($servico->condominio !== null && $servico->cTribNac !== '990501') {
            $erros[] = 'condominio só pode ser informado para 99.05.01';
        }
        if ($servico->imovel?->locacao !== null && !str_starts_with($servico->cTribNac, '9903')) {
            $erros[] = 'locacao só pode ser informada para operações 99.03';
        }
        if ($erros !== []) {
            throw new ValidationException($erros, 'Grupos da NT 009 incompatíveis com a emissão');
        }
    }

    /**
     * Helper pra criar elemento DOM com checagem de falha.
     * DOMDocument::createElement retorna DOMElement|false; o false só ocorre
     * em condições anômalas (out-of-memory). Tratamos como NfseException.
     */
    private function el(DOMDocument $doc, string $name, ?string $value = null): DOMElement
    {
        // NÃO usar a forma de 2 argumentos createElement($name, $value): ela NÃO
        // escapa o valor, então um '&', '<' ou '>' no conteúdo (ex: razão social
        // "X & NEGOCIOS LTDA") quebra com "unterminated entity reference".
        // createTextNode escapa corretamente os caracteres especiais de XML.
        $el = $doc->createElement($name);
        if ($el === false) {
            throw new ValidationException(["Falha ao criar elemento DOM <{$name}>"]);
        }
        if ($value !== null && $value !== '') {
            $el->appendChild($doc->createTextNode($value));
        }
        return $el;
    }

    /**
     * Gera o atributo Id do DPS no padrão SEFIN (TSIdDPS, 45 chars):
     *   "DPS" + cMun(7) + TipoInscricaoFederal(1) + Inscricao(14) + serie(5) + nDPS(15)
     *
     * TipoInscricaoFederal: **2 = CNPJ, 1 = CPF** (atenção: a documentação
     * é ambígua, mas a implementação real do SEFIN usa essa convenção).
     *
     * Ex: DPS3550308212345678000195000010000000000000001 (45 chars)
     */
    private function gerarDpsId(Identificacao $id): string
    {
        $tipoInscricao = '2'; // 2 = CNPJ (suporte só pra prestador PJ por enquanto)
        return sprintf(
            'DPS%s%s%s%s%s',
            $this->config->prestador->endereco->codigoMunicipioIbge,
            $tipoInscricao,
            $this->config->prestador->cnpj,
            str_pad($id->serie, 5, '0', STR_PAD_LEFT),
            str_pad((string) $id->numeroDps, 15, '0', STR_PAD_LEFT),
        );
    }

    private function appendCabecalho(DOMElement $infDPS, Identificacao $id): void
    {
        $doc = $infDPS->ownerDocument;
        if ($doc === null) {
            return;
        }

        $dhEmiSP = $this->resolverDhEmi($id->dataEmissao);

        $infDPS->appendChild($this->el($doc, 'tpAmb', (string) $this->config->ambiente->value));
        $infDPS->appendChild($this->el($doc, 'dhEmi', $dhEmiSP->format('Y-m-d\TH:i:sP')));
        $infDPS->appendChild($this->el($doc, 'verAplic', $this->config->versaoAplicacao));
        $infDPS->appendChild($this->el($doc, 'serie', $id->serie));
        $infDPS->appendChild($this->el($doc, 'nDPS', (string) $id->numeroDps));
        // dCompet derivado do dhEmi quando não foi informado explicitamente.
        // SEFIN rejeita E0015 quando dCompet > dhEmi.date. Em horário de
        // virada do dia (00:00:00..00:00:59 SP), `now() - 60s` joga o dhEmi
        // pro dia anterior; se o dCompet usasse um `new DateTimeImmutable()`
        // independente, ficaria no dia seguinte e rejeitaria. Reaproveitar
        // o mesmo timestamp resolvido elimina a janela de bug.
        $dCompetSrc = $id->dataCompetencia ?? $dhEmiSP;
        $infDPS->appendChild($this->el(
            $doc,
            'dCompet',
            $dCompetSrc->setTimezone(new \DateTimeZone(Config::TIMEZONE_DPS))->format('Y-m-d'),
        ));
        $infDPS->appendChild($this->el($doc, 'tpEmit', (string) $id->tipoEmissao->value));
        if ($this->config->leiauteDps()->isPosRtc20261020()) {
            // cMotivoEmisTI? (só emissão por TI) → finNFSe → chNFSeRej? → cLocEmi.
            // 0 = NFS-e regular (as demais finalidades não são expostas pelo SDK).
            $infDPS->appendChild($this->el($doc, 'finNFSe', '0'));
        }
        $infDPS->appendChild($this->el($doc, 'cLocEmi', $this->config->prestador->endereco->codigoMunicipioIbge));
    }

    /**
     * Timestamp do DPS em America/Sao_Paulo (-03:00).
     *
     * Comportamento:
     *   - Sem override: pega `now()` em SP recuado 60s (margem de drift de
     *     clock — alinha com dhProc do SEFIN).
     *   - Com override (`Identificacao::$dataEmissao` preenchido): usa o
     *     valor passado, convertido pra SP, sem aplicar margem. Útil pra
     *     emissão "tipo contingência" (DPS gerada offline e enviada
     *     depois) ou pra replays/testes.
     */
    private function resolverDhEmi(?DateTimeImmutable $override = null): DateTimeImmutable
    {
        $tz = new \DateTimeZone(Config::TIMEZONE_DPS);
        if ($override !== null) {
            return $override->setTimezone($tz);
        }
        return (new DateTimeImmutable('now', $tz))
            ->modify('-' . self::DH_EMI_MARGEM_SEGUNDOS . ' seconds');
    }

    private function appendPrestador(DOMElement $infDPS, Valores $valores): void
    {
        $doc = $infDPS->ownerDocument;
        if ($doc === null) {
            return;
        }
        $prest = $this->el($doc, 'prest');

        $prestador = $this->config->prestador;
        $prest->appendChild($this->el($doc, 'CNPJ', $prestador->cnpj));
        // <IM> é opcional. Omitido quando null/vazio — caso de uso típico:
        // MEI em município que não tem dados complementares no CNC NFS-e
        // (SEFIN rejeita com cStat 120 quando IM é enviada nesse cenário).
        if ($prestador->inscricaoMunicipal !== null && $prestador->inscricaoMunicipal !== '') {
            $prest->appendChild($this->el($doc, 'IM', $prestador->inscricaoMunicipal));
        }

        // <fone> e <email> são opcionais no <prest>. Quando o DTO Prestador
        // os preenche, vão entre <IM> e <regTrib> — ordem confirmada contra
        // XML real emitido pelo emissor web do SEFIN (NFS-e MEI, abril 2026).
        // Telefone armazenado só com dígitos (preg_replace removendo
        // máscara/separadores).
        if ($prestador->telefone !== null && $prestador->telefone !== '') {
            $foneDigitos = preg_replace('/\D/', '', $prestador->telefone) ?? '';
            if ($foneDigitos !== '') {
                $prest->appendChild($this->el($doc, 'fone', $foneDigitos));
            }
        }
        if ($prestador->email !== null && $prestador->email !== '') {
            $prest->appendChild($this->el($doc, 'email', $prestador->email));
        }

        $regTrib = $this->el($doc, 'regTrib');
        $regTrib->appendChild($this->el($doc, 'opSimpNac',
            (string) $prestador->simplesNacional->value,
        ));

        // <regApTribSN> é opcional pelo leiaute. Emite somente quando o
        // caller setou explicitamente em `Prestador::$regimeApuracaoSN`.
        // Posição obrigatória: entre <opSimpNac> e <regEspTrib>. Quando o
        // município/SEFIN exigir (típico p/ ME/EPP, opSimpNac=3), o erro
        // virá do portal com código identificável — deliberadamente sem
        // emitir default mágico (gildonei força "1=Caixa" quando ausente;
        // preferimos explicitar a obrigação no caller).
        if ($prestador->regimeApuracaoSN !== null) {
            $regTrib->appendChild($this->el($doc, 'regApTribSN',
                (string) $prestador->regimeApuracaoSN->value,
            ));
        }

        // E0438: regEspTrib != 0 + vDedRed na mesma DPS é rejeitado.
        // Forçamos Nenhum=0 automaticamente quando houver dedução.
        $regimeFinal = $prestador->regimeEspecial;
        if ($valores->deducoesReducoes > 0 && $regimeFinal !== RegimeEspecialTributacao::Nenhum) {
            $regimeFinal = RegimeEspecialTributacao::Nenhum;
        }
        $regTrib->appendChild($this->el($doc, 'regEspTrib', (string) $regimeFinal->value));

        $prest->appendChild($regTrib);
        $infDPS->appendChild($prest);
    }

    private function appendTomador(DOMElement $infDPS, Tomador $tomador): void
    {
        $doc = $infDPS->ownerDocument;
        if ($doc === null) {
            return;
        }

        $toma = $this->el($doc, 'toma');

        // ORDEM EXIGIDA pelo schema TSDestinaDps (leiaute SefinNacional 1.6,
        // Anexo I B-34..B-46): CPF/CNPJ → IM → xNome → end → fone → email.
        // Trocar a ordem (ex: email antes de end) resulta em E1235 ("invalid
        // child element").

        // CPF ou CNPJ (xs:choice)
        if ($tomador->isPessoaFisica()) {
            $toma->appendChild($this->el($doc, 'CPF', $tomador->documento));
        } else {
            $toma->appendChild($this->el($doc, 'CNPJ', $tomador->documento));
        }

        // IM do tomador é opcional. Quando enviada, vai antes do <xNome>
        // conforme ordem do schema TSDestinaDps no leiaute SefinNacional 1.6.
        if ($tomador->inscricaoMunicipal !== null && $tomador->inscricaoMunicipal !== '') {
            $toma->appendChild($this->el($doc, 'IM', $tomador->inscricaoMunicipal));
        }

        $toma->appendChild($this->el($doc, 'xNome',
            TextoSanitizador::paraNFSe($tomador->nome, 300),
        ));

        // Endereço — detecta union type Endereco vs EnderecoExterior
        // e emite <endNac> ou <endExt> dentro de <end>. Opcional (0-1) pelo
        // leiaute oficial (linha 274 Anexo IV V1.00.02); quando null, omite
        // o grupo inteiro.
        if ($tomador->endereco !== null) {
            $toma->appendChild($this->montarEnderecoTcEndereco($doc, $tomador->endereco));
        }

        // fone e email vão APÓS o end (ordem TSDestinaDps B-45/B-46).
        if ($tomador->telefone !== null && $tomador->telefone !== '') {
            $foneDigitos = preg_replace('/\D/', '', $tomador->telefone) ?? '';
            if ($foneDigitos !== '') {
                $toma->appendChild($this->el($doc, 'fone', $foneDigitos));
            }
        }
        if ($tomador->email !== null && $tomador->email !== '') {
            $toma->appendChild($this->el($doc, 'email', $tomador->email));
        }

        $infDPS->appendChild($toma);
    }

    /**
     * Grupo `<interm>` (Intermediário da operação) — opcional no DPS,
     * posicionado entre `<toma>` e `<serv>` conforme leiaute SefinNacional
     * V1.00.02 (linhas 295-325).
     *
     * Ordem dos filhos espelha `<toma>`: CPF/CNPJ → IM → xNome → end? →
     * fone? → email?. Endereço também é opcional (`0-1`), diferente do
     * tomador onde costuma ser obrigatório por convenção SEFIN.
     */
    private function appendIntermediario(DOMElement $infDPS, Intermediario $intermediario): void
    {
        $doc = $infDPS->ownerDocument;
        if ($doc === null) {
            return;
        }

        $interm = $this->el($doc, 'interm');

        // CPF ou CNPJ (xs:choice)
        if ($intermediario->isPessoaFisica()) {
            $interm->appendChild($this->el($doc, 'CPF', $intermediario->documento));
        } else {
            $interm->appendChild($this->el($doc, 'CNPJ', $intermediario->documento));
        }

        if ($intermediario->inscricaoMunicipal !== null && $intermediario->inscricaoMunicipal !== '') {
            $interm->appendChild($this->el($doc, 'IM', $intermediario->inscricaoMunicipal));
        }

        $interm->appendChild($this->el($doc, 'xNome',
            TextoSanitizador::paraNFSe($intermediario->nome, 150),
        ));

        if ($intermediario->endereco !== null) {
            $interm->appendChild($this->montarEnderecoTcEndereco($doc, $intermediario->endereco));
        }

        if ($intermediario->telefone !== null && $intermediario->telefone !== '') {
            $foneDigitos = preg_replace('/\D/', '', $intermediario->telefone) ?? '';
            if ($foneDigitos !== '') {
                $interm->appendChild($this->el($doc, 'fone', $foneDigitos));
            }
        }
        if ($intermediario->email !== null && $intermediario->email !== '') {
            $interm->appendChild($this->el($doc, 'email', $intermediario->email));
        }

        $infDPS->appendChild($interm);
    }

    private function appendServico(DOMElement $infDPS, Servico $servico): void
    {
        $doc = $infDPS->ownerDocument;
        if ($doc === null) {
            return;
        }

        $serv = $this->el($doc, 'serv');

        // locPrest é xs:choice — sempre cLocPrestacao (não enviar junto
        // com cPaisPrestacao, que causa E1235). Pra serviço no exterior
        // use uma extensão futura desse SDK.
        $locPrest = $this->el($doc, 'locPrest');
        $locPrest->appendChild($this->el($doc, 'cLocPrestacao', $servico->codigoMunicipioPrestacao));
        $serv->appendChild($locPrest);

        $cServ = $this->el($doc, 'cServ');
        $cServ->appendChild($this->el($doc, 'cTribNac', $servico->cTribNac));
        if ($servico->cTribMun !== null) {
            $cServ->appendChild($this->el($doc, 'cTribMun', $servico->cTribMun));
        }
        $xDescServ = $this->el($doc, 'xDescServ',
            TextoSanitizador::paraNFSe($servico->discriminacao, 2000, preservarQuebras: true),
        );
        if ($this->config->leiauteDps()->isPosRtc20261020()) {
            // TCCServ novo: cTribNac → cTribMun? → cNBS? → cIntContrib? → xDescServ
            $cServ->appendChild($this->el($doc, 'cNBS', $servico->cNBS));
            $cServ->appendChild($xDescServ);
        } else {
            $cServ->appendChild($xDescServ);
            $cServ->appendChild($this->el($doc, 'cNBS', $servico->cNBS));
        }
        $serv->appendChild($cServ);

        // Ordem oficial em <serv> conforme TCServ (XSD V1.01 linhas 1273-1312):
        //   locPrest → cServ → comExt? → obra? → atvEvento? → infoCompl?
        if ($servico->comExt !== null) {
            $serv->appendChild($this->montarComExt($doc, $servico->comExt));
        }
        if ($servico->obra !== null) {
            $serv->appendChild($this->montarObra($doc, $servico->obra));
        }
        if ($servico->atvEvento !== null) {
            $serv->appendChild($this->montarAtvEvento($doc, $servico->atvEvento));
        }

        // <infoCompl> é o ÚLTIMO filho de <serv> conforme TCServ
        // (tiposComplexos_v1.01.xsd linhas 1304-1311). Emite apenas se
        // o DTO foi passado e tem pelo menos 1 campo preenchido.
        if ($servico->infoCompl !== null && $servico->infoCompl->temConteudo()) {
            $infoCompl = $this->el($doc, 'infoCompl');
            // Ordem dos filhos conforme TCInfoCompl: idDocTec → docRef → xInfComp.
            if ($servico->infoCompl->idDocTec !== null) {
                $infoCompl->appendChild($this->el($doc, 'idDocTec',
                    TextoSanitizador::paraNFSe($servico->infoCompl->idDocTec, 40),
                ));
            }
            if ($servico->infoCompl->docRef !== null) {
                $infoCompl->appendChild($this->el($doc, 'docRef',
                    TextoSanitizador::paraNFSe($servico->infoCompl->docRef, 255),
                ));
            }
            if ($servico->infoCompl->xInfComp !== null) {
                // NÃO usar preservarQuebras aqui — diferente de xDescServ (TSDesc2000,
                // base TSStringComQuebraDeLinha), o xInfComp é TSDescInfCompl (base
                // TSString, pattern sem \s\S) no XSD oficial (tiposSimples_v1.01.xsd).
                // \n literal nesse campo é rejeitado pelo SEFIN com cStat=1235
                // ("Falha no esquema XML do DF-e") — não é bug de sanitização.
                $infoCompl->appendChild($this->el($doc, 'xInfComp',
                    TextoSanitizador::paraNFSe($servico->infoCompl->xInfComp, 2000),
                ));
            }
            $serv->appendChild($infoCompl);
        }

        $infDPS->appendChild($serv);
    }

    private function appendValores(DOMElement $infDPS, Valores $valores): void
    {
        $doc = $infDPS->ownerDocument;
        if ($doc === null) {
            return;
        }

        $valNode = $this->el($doc, 'valores');

        // vServPrest > vServ (obrigatório)
        $vServPrest = $this->el($doc, 'vServPrest');
        $vServPrest->appendChild($this->el($doc, 'vServ',
            number_format($valores->valorServicos, 2, '.', ''),
        ));
        $valNode->appendChild($vServPrest);

        // vDescCondIncond (opcional)
        if ($valores->descontoIncondicionado > 0 || $valores->descontoCondicionado > 0) {
            $vDesc = $this->el($doc, 'vDescCondIncond');
            if ($valores->descontoIncondicionado > 0) {
                $vDesc->appendChild($this->el($doc, 'vDescIncond', number_format($valores->descontoIncondicionado, 2, '.', '')));
            }
            if ($valores->descontoCondicionado > 0) {
                $vDesc->appendChild($this->el($doc, 'vDescCond', number_format($valores->descontoCondicionado, 2, '.', '')));
            }
            $valNode->appendChild($vDesc);
        }

        // vDedRed (opcional) — choice no schema: pDR | vDR | documentos.
        // pDR (percentual) ainda não exposto; vDR e documentos sim.
        // O DTO Valores já valida que ambos não coexistem.
        $leiauteNovo = $this->config->leiauteDps()->isPosRtc20261020();
        if ($leiauteNovo && count($valores->documentosDeducao) > 0) {
            // DocumentoDeducao pertence ao leiaute legado. A estrutura nova
            // usa DocumentoAjusteBc, sem conversão implícita de tipos fiscais.
            throw new \PhpNfseNacional\Exceptions\ValidationException(
                ['documentosDeducao usa o formato legado; na 1.02 use documentosAjusteBc com DocumentoAjusteBc'],
                'Documento de dedução legado incompatível com o leiaute novo',
            );
        }
        if ($leiauteNovo && ($valores->deducoesReducoes > 0 || $valores->documentosAjusteBc !== [])) {
            // vDedRed/vDR → vAjusteBC/vAjusteBCISSQN (choice com pAjusteBCISSQN)
            $vAjusteBC = $this->el($doc, 'vAjusteBC');
            if ($valores->deducoesReducoes > 0) {
                $vAjusteBC->appendChild($this->el($doc, 'vAjusteBCISSQN', number_format($valores->deducoesReducoes, 2, '.', '')));
            }
            if ($valores->documentosAjusteBc !== []) {
                $documentos = $this->el($doc, 'documentos');
                $rtc = new GruposRtcBuilder();
                foreach ($valores->documentosAjusteBc as $ajuste) {
                    $documentos->appendChild($rtc->documento($doc, $ajuste));
                }
                $vAjusteBC->appendChild($documentos);
            }
            $valNode->appendChild($vAjusteBC);
        } elseif (count($valores->documentosDeducao) > 0) {
            $vDedRed = $this->el($doc, 'vDedRed');
            $docs = $this->el($doc, 'documentos');
            foreach ($valores->documentosDeducao as $dd) {
                $docs->appendChild($this->montarDocDedRed($doc, $dd));
            }
            $vDedRed->appendChild($docs);
            $valNode->appendChild($vDedRed);
        } elseif ($valores->deducoesReducoes > 0) {
            $vDedRed = $this->el($doc, 'vDedRed');
            $vDedRed->appendChild($this->el($doc, 'vDR',
                number_format($valores->deducoesReducoes, 2, '.', ''),
            ));
            $valNode->appendChild($vDedRed);
        }

        // trib > tribMun (obrigatório).
        //
        // Ordem dos filhos do <tribMun> conforme leiaute V1.00.02
        // (linhas 256-267):
        //   tribISSQN → cPaisResult? → BM? → exigSusp? → tpImunidade?
        //     → pAliq? → tpRetISSQN
        //
        // Trocar a ordem dá E1235 ("invalid child element").
        $trib = $this->el($doc, 'trib');
        $tribMun = $this->el($doc, 'tribMun');

        $tribIssqn = $valores->tributacaoIssqn?->value ?? 1; // 1 = Operação Tributável default
        $tribMun->appendChild($this->el($doc, 'tribISSQN', (string) $tribIssqn));

        if ($valores->codigoPaisResultado !== null) {
            $tribMun->appendChild($this->el($doc, 'cPaisResult', $valores->codigoPaisResultado));
        }

        if ($valores->beneficioMunicipal !== null) {
            $bm = $this->el($doc, 'BM');
            $bm->appendChild($this->el($doc, 'nBM', $valores->beneficioMunicipal->nBM));
            // Choice: vRedBCBM | pRedBCBM (xor validado no DTO)
            if ($valores->beneficioMunicipal->valorReducaoBc !== null) {
                $bm->appendChild($this->el($doc, 'vRedBCBM',
                    number_format($valores->beneficioMunicipal->valorReducaoBc, 2, '.', ''),
                ));
            } elseif ($valores->beneficioMunicipal->percentualReducaoBc !== null) {
                $bm->appendChild($this->el($doc, 'pRedBCBM',
                    number_format($valores->beneficioMunicipal->percentualReducaoBc, 2, '.', ''),
                ));
            }
            $tribMun->appendChild($bm);
        }

        if ($valores->exigibilidadeSuspensa !== null) {
            $es = $this->el($doc, 'exigSusp');
            $es->appendChild($this->el($doc, 'tpSusp',
                (string) $valores->exigibilidadeSuspensa->tipo->value,
            ));
            $es->appendChild($this->el($doc, 'nProcesso',
                $valores->exigibilidadeSuspensa->numeroProcesso,
            ));
            $tribMun->appendChild($es);
        }

        if ($valores->imunidade !== null) {
            $tribMun->appendChild($this->el($doc, 'tpImunidade',
                (string) $valores->imunidade->value,
            ));
        }

        if ($valores->aliquotaMunicipal !== null) {
            $tribMun->appendChild($this->el($doc, 'pAliq',
                number_format($valores->aliquotaMunicipal, 2, '.', ''),
            ));
        }

        $tribMun->appendChild($this->el($doc, 'tpRetISSQN',
            (string) $valores->tipoRetencaoIssqn->value,
        ));
        $trib->appendChild($tribMun);

        // <tribFed> (opcional) — PIS/COFINS + retenções federais
        // (CP, IRRF, CSLL). Ordem: piscofins? → vRetCP? → vRetIRRF? → vRetCSLL?
        // (CSV linhas 269-685). Emite só se algum campo está preenchido.
        $temTribFed = $valores->tributacaoPisCofins !== null
            || $valores->valorRetidoCp !== null
            || $valores->valorRetidoIrrf !== null
            || $valores->valorRetidoCsll !== null;

        if ($temTribFed) {
            $tribFed = $this->el($doc, 'tribFed');

            if ($valores->tributacaoPisCofins !== null) {
                $pc = $valores->tributacaoPisCofins;
                $piscofinsNode = $this->el($doc, 'piscofins');
                $piscofinsNode->appendChild($this->el($doc, 'CST', $pc->cst->value));
                if ($pc->valorBaseCalculo !== null) {
                    $piscofinsNode->appendChild($this->el($doc, 'vBCPisCofins',
                        number_format($pc->valorBaseCalculo, 2, '.', ''),
                    ));
                }
                if ($pc->aliquotaPis !== null) {
                    $piscofinsNode->appendChild($this->el($doc, 'pAliqPis',
                        number_format($pc->aliquotaPis, 2, '.', ''),
                    ));
                }
                if ($pc->aliquotaCofins !== null) {
                    $piscofinsNode->appendChild($this->el($doc, 'pAliqCofins',
                        number_format($pc->aliquotaCofins, 2, '.', ''),
                    ));
                }
                if ($pc->valorPis !== null) {
                    $piscofinsNode->appendChild($this->el($doc, 'vPis',
                        number_format($pc->valorPis, 2, '.', ''),
                    ));
                }
                if ($pc->valorCofins !== null) {
                    $piscofinsNode->appendChild($this->el($doc, 'vCofins',
                        number_format($pc->valorCofins, 2, '.', ''),
                    ));
                }
                if ($pc->tipoRetencao !== null) {
                    $piscofinsNode->appendChild($this->el($doc, 'tpRetPisCofins',
                        (string) $pc->tipoRetencao->value,
                    ));
                }
                $tribFed->appendChild($piscofinsNode);
            }

            if ($valores->valorRetidoCp !== null) {
                $tribFed->appendChild($this->el($doc, 'vRetCP',
                    number_format($valores->valorRetidoCp, 2, '.', ''),
                ));
            }
            if ($valores->valorRetidoIrrf !== null) {
                $tribFed->appendChild($this->el($doc, 'vRetIRRF',
                    number_format($valores->valorRetidoIrrf, 2, '.', ''),
                ));
            }
            if ($valores->valorRetidoCsll !== null) {
                $tribFed->appendChild($this->el($doc, 'vRetCSLL',
                    number_format($valores->valorRetidoCsll, 2, '.', ''),
                ));
            }

            $trib->appendChild($tribFed);
        }

        // totTrib é um *choice* no leiaute (pTotTrib | vTotTrib | indTotTrib).
        // Prestador dispensado de ISSQN (MEI, isento, imune) usa indTotTrib=0
        // ("valor total dos tributos não informado") — mesmo padrão do
        // emissor web do SEFIN para CNPJ MEI.
        //
        // Para os demais, emite pTotTrib com pTotTribMun em 2 casas decimais
        // fixas. O leiaute SefinNacional 1.6 restringe `pTotTrib*` ao tipo
        // `TSDec3V2`; enviar `4.0000` ou `3.5125` resulta em E1235 ("Pattern
        // constraint failed"). Confirmado empiricamente em homologação
        // 13/05/2026. Pra alíquotas reduzidas (ex: 3.5125%) o caller deve
        // arredondar antes (round() default HALF_UP: 3.5125 → 3.51).
        $totTrib = $this->el($doc, 'totTrib');

        if ($valores->motivoDispensaIssqn !== null) {
            $totTrib->appendChild($this->el($doc, 'indTotTrib', '0'));
        } else {
            $pTot = $this->el($doc, 'pTotTrib');
            $pTot->appendChild($this->el($doc, 'pTotTribFed', '0.00'));
            $pTot->appendChild($this->el($doc, 'pTotTribEst', '0.00'));
            $pTot->appendChild($this->el($doc, 'pTotTribMun',
                number_format($valores->aliquotaIssqnPercentual, 2, '.', ''),
            ));
            $totTrib->appendChild($pTot);
        }

        $trib->appendChild($totTrib);

        $valNode->appendChild($trib);
        $infDPS->appendChild($valNode);
    }

    /**
     * Grupo IBSCBS, emitido quando Config::incluirIbsCbs está habilitado.
     * A classificação padrão 000/000001 representa tributação regular;
     * a aplicação deve informar a classificação aplicável à operação.
     */
    private function appendIBSCBS(DOMElement $infDPS, Servico $servico, Valores $valores): void
    {
        $doc = $infDPS->ownerDocument;
        if ($doc === null) {
            return;
        }

        $ibscbs = $this->el($doc, 'IBSCBS');
        if (!$this->config->leiauteDps()->isPosRtc20261020()) {
            // No leiaute novo o finNFSe saiu de <IBSCBS> (agora em infDPS).
            $ibscbs->appendChild($this->el($doc, 'finNFSe', '0'));   // 0 = Normal
        }
        $ibscbs->appendChild($this->el($doc, 'indFinal', '1'));   // 1 = Consumidor final
        $ibscbs->appendChild($this->el($doc, 'cIndOp', $servico->cIndOp));
        if ($servico->tpOper !== null) {
            $ibscbs->appendChild($this->el($doc, 'tpOper', $servico->tpOper));
        }
        // indDest: 0 = destinatário é o próprio tomador (caso normal);
        // 1 = destinatário é outra pessoa/empresa diferente do tomador.
        if ($this->config->leiauteDps()->versaoXml() !== '1.02') {
            $ibscbs->appendChild($this->el($doc, 'indDest', '0'));
        }

        $rtc = new GruposRtcBuilder();
        if ($servico->imovel !== null) {
            $ibscbs->appendChild($rtc->imovel($doc, $servico->imovel));
        }
        foreach ($servico->bensMoveis as $bem) {
            $ibscbs->appendChild($rtc->bemMovel($doc, $bem));
        }
        if ($servico->condominio !== null) {
            $ibscbs->appendChild($rtc->condominio($doc, $servico->condominio));
        }

        // valores > trib > gIBSCBS (estrutura mínima)
        $valNode = $this->el($doc, 'valores');
        $trib = $this->el($doc, 'trib');
        // CST/cClassTrib vêm de Valores (default '000'/'000001' = Tributação
        // Regular). Pra outros cenários (imune, isento, suspenso, etc.),
        // o caller informa a combinação certa via Valores::$cstIbsCbs /
        // Valores::$cClassTrib — o SDK não valida a combinação contra a
        // tabela oficial, só o formato.
        $leiauteNovo = $this->config->leiauteDps()->isPosRtc20261020();
        $gIBSCBS = $this->el($doc, 'gIBSCBS');
        if ($leiauteNovo) {
            // TCRTCInfoTribIBSCBS novo: CST e cClassTrib direto em <trib>;
            // <gIBSCBS> só envolve cCredPres?/gTribRegular?/gDif? (opcional).
            $trib->appendChild($this->el($doc, 'CST', $valores->cstIbsCbs));
            $trib->appendChild($this->el($doc, 'cClassTrib', $valores->cClassTrib));
        } else {
            $gIBSCBS->appendChild($this->el($doc, 'CST', $valores->cstIbsCbs));
            $gIBSCBS->appendChild($this->el($doc, 'cClassTrib', $valores->cClassTrib));
        }
        // Ordem oficial (TCRTCInfoTributosSitClas): cCredPres? → gTribRegular? → gDif?
        if ($valores->cCredPres !== null) {
            $gIBSCBS->appendChild($this->el($doc, 'cCredPres', $valores->cCredPres));
        }
        if ($valores->tribRegular !== null) {
            $gTribRegular = $this->el($doc, 'gTribRegular');
            $gTribRegular->appendChild($this->el($doc, 'CSTReg', $valores->tribRegular->cstReg));
            $gTribRegular->appendChild($this->el($doc, 'cClassTribReg', $valores->tribRegular->cClassTribReg));
            $gIBSCBS->appendChild($gTribRegular);
        }
        if (!$leiauteNovo || $gIBSCBS->hasChildNodes()) {
            $trib->appendChild($gIBSCBS);
        }
        $valNode->appendChild($trib);
        $ibscbs->appendChild($valNode);

        $infDPS->appendChild($ibscbs);
    }

    /**
     * Monta um `<docDedRed>` (documento referenciado pra dedução/redução).
     *
     * Ordem dos filhos conforme TCDocDedRed (V1.00.02 linhas 522-569):
     *   choice referência (chNFSe | chNFe | nDoc) →
     *   tpDedRed →
     *   xDescOutDed? →
     *   dtEmiDoc →
     *   vDedutivelRedutivel →
     *   vDeducaoReducao →
     *   (fornec? — não exposto nesta versão)
     */
    private function montarDocDedRed(\DOMDocument $doc, DocumentoDeducao $dd): DOMElement
    {
        $node = $this->el($doc, 'docDedRed');

        // Choice de identificação (XOR validado no DTO)
        if ($dd->chaveNfse !== null) {
            if (!\PhpNfseNacional\Support\ChaveNfse::valida($dd->chaveNfse, $this->config->leiauteDps())) {
                throw new ValidationException(['Chave NFS-e do documento de dedução incompatível com o leiaute selecionado']);
            }
            $node->appendChild($this->el($doc, 'chNFSe', $dd->chaveNfse));
        } elseif ($dd->chaveNfe !== null) {
            $node->appendChild($this->el($doc, 'chNFe', $dd->chaveNfe));
        } else {
            $node->appendChild($this->el($doc, 'nDoc',
                TextoSanitizador::paraNFSe((string) $dd->numeroDocumento, 255),
            ));
        }

        $node->appendChild($this->el($doc, 'tpDedRed', $dd->tipo->value));

        if ($dd->descricaoOutraDeducao !== null) {
            $node->appendChild($this->el($doc, 'xDescOutDed',
                TextoSanitizador::paraNFSe($dd->descricaoOutraDeducao, 150),
            ));
        }

        $node->appendChild($this->el($doc, 'dtEmiDoc',
            $dd->dataEmissaoDocumento->format('Y-m-d'),
        ));
        $node->appendChild($this->el($doc, 'vDedutivelRedutivel',
            number_format($dd->valorDedutivel, 2, '.', ''),
        ));
        $node->appendChild($this->el($doc, 'vDeducaoReducao',
            number_format($dd->valorDeducao, 2, '.', ''),
        ));

        return $node;
    }

    /**
     * Monta o grupo `<comExt>` conforme TCComExterior (XSD V1.01 linhas
     * 1364-1484). Ordem obrigatória dos filhos:
     *   mdPrestacao → vincPrest → tpMoeda → vServMoeda →
     *   mecAFComexP → mecAFComexT → movTempBens →
     *   nDI? → nRE? → mdic
     */
    private function montarComExt(\DOMDocument $doc, ComercioExterior $ce): DOMElement
    {
        $v102 = $this->config->leiauteDps()->versaoXml() === '1.02';
        if ($v102 && ($ce->numeroDeclaracaoImportacao !== null || $ce->numeroRegistroExportacao !== null)) {
            throw new ValidationException(['nDI/nRE não existem na NT 009 v1.02; use numeroDuimp/numeroDue']);
        }
        if (!$v102 && ($ce->numeroFatura !== null || $ce->valorFatura !== null || $ce->numeroDuimp !== null || $ce->numeroDue !== null || $ce->numeroContratoCambio !== null)) {
            throw new ValidationException(['Campos de comércio exterior da NT 009 requerem LeiauteDps::V1_02']);
        }
        $valorServicoMoeda = $ce->valorServicoMoeda;
        if (!$v102 && $valorServicoMoeda === null) {
            throw new ValidationException(['valorServicoMoeda é obrigatório no leiaute 1.01']);
        }
        if ($v102 && $ce->valorServicoMoeda !== null) {
            throw new ValidationException(['vServMoeda não existe na NT 009 v1.02; passe null e use valorFatura quando aplicável']);
        }
        $node = $this->el($doc, 'comExt');
        $node->appendChild($this->el($doc, 'mdPrestacao', (string) $ce->modoPrestacao->value));
        $node->appendChild($this->el($doc, 'vincPrest', (string) $ce->vinculoEntrePartes->value));
        $node->appendChild($this->el($doc, 'tpMoeda', $ce->codigoMoeda));
        if ($v102) {
            if ($ce->numeroFatura !== null) {
                $node->appendChild($this->el($doc, 'nFatura', $ce->numeroFatura));
            }
            if ($ce->valorFatura !== null) {
                $node->appendChild($this->el($doc, 'vFatura', number_format($ce->valorFatura, 2, '.', '')));
            }
        } else {
            $node->appendChild($this->el($doc, 'vServMoeda', number_format($valorServicoMoeda, 2, '.', '')));
        }
        $node->appendChild($this->el($doc, 'mecAFComexP', $ce->mecanismoFomentoPrestador->value));
        $node->appendChild($this->el($doc, 'mecAFComexT', $ce->mecanismoFomentoTomador->value));
        $node->appendChild($this->el($doc, 'movTempBens',
            (string) $ce->movimentacaoTemporariaBens->value,
        ));
        if ($v102 && $ce->numeroDuimp !== null) {
            $node->appendChild($this->el($doc, 'nDUIMP', $ce->numeroDuimp));
        }
        if ($v102 && $ce->numeroDue !== null) {
            $node->appendChild($this->el($doc, 'nDUE', $ce->numeroDue));
        }
        if (!$v102 && $ce->numeroDeclaracaoImportacao !== null) {
            $node->appendChild($this->el($doc, 'nDI', $ce->numeroDeclaracaoImportacao));
        }
        if (!$v102 && $ce->numeroRegistroExportacao !== null) {
            $node->appendChild($this->el($doc, 'nRE', $ce->numeroRegistroExportacao));
        }
        $node->appendChild($this->el($doc, 'mdic', (string) $ce->envioMdic->value));
        if ($v102 && $ce->numeroContratoCambio !== null) {
            $node->appendChild($this->el($doc, 'nContCambio', $ce->numeroContratoCambio));
        }
        return $node;
    }

    /**
     * Monta o grupo `<obra>` conforme TCInfoObra (XSD V1.01 linhas
     * 1517-1549). Estrutura:
     *   inscImobFisc? → choice(cObra | cCIB | end)
     */
    private function montarObra(\DOMDocument $doc, InformacaoObra $obra): DOMElement
    {
        $node = $this->el($doc, 'obra');
        if ($obra->inscricaoImobiliariaFiscal !== null) {
            $node->appendChild($this->el($doc, 'inscImobFisc',
                $obra->inscricaoImobiliariaFiscal,
            ));
        }
        // choice (XOR validado no DTO)
        if ($obra->codigoObra !== null) {
            $node->appendChild($this->el($doc, 'cObra', $obra->codigoObra));
        } elseif ($obra->codigoCib !== null) {
            $node->appendChild($this->el($doc, 'cCIB', $obra->codigoCib));
        } elseif ($obra->endereco !== null) {
            $node->appendChild($this->montarEnderecoSimples($doc, $obra->endereco));
        }
        return $node;
    }

    /**
     * Monta o grupo `<atvEvento>` conforme TCAtvEvento (XSD V1.01 linhas
     * 1486-1516). Estrutura:
     *   xNome → dtIni → dtFim → choice(idAtvEvt | end)
     */
    private function montarAtvEvento(\DOMDocument $doc, AtividadeEvento $ev): DOMElement
    {
        $node = $this->el($doc, 'atvEvento');
        $node->appendChild($this->el($doc, 'xNome',
            TextoSanitizador::paraNFSe($ev->nome, 255),
        ));
        $node->appendChild($this->el($doc, 'dtIni', $ev->dataInicio->format('Y-m-d')));
        $node->appendChild($this->el($doc, 'dtFim', $ev->dataFim->format('Y-m-d')));
        // choice (XOR validado no DTO)
        if ($ev->idAtividadeEvento !== null) {
            $node->appendChild($this->el($doc, 'idAtvEvt', $ev->idAtividadeEvento));
        } elseif ($ev->endereco !== null) {
            $node->appendChild($this->montarEnderecoSimples($doc, $ev->endereco));
        }
        return $node;
    }

    /**
     * Monta `<end>` com choice `<endNac>` ou `<endExt>` conforme tipo do DTO
     * (TCEndereco do XSD V1.01). Usado em `<toma>`, `<interm>` e
     * `<prest>`. Estrutura:
     *
     *   <end>
     *     <choice><endNac>...</endNac> | <endExt>...</endExt></choice>
     *     <xLgr>...</xLgr>
     *     <nro>...</nro>
     *     <xCpl>...</xCpl>?
     *     <xBairro>...</xBairro>
     *   </end>
     */
    private function montarEnderecoTcEndereco(\DOMDocument $doc, Endereco|EnderecoExterior $endereco): DOMElement
    {
        $end = $this->el($doc, 'end');

        if ($endereco instanceof EnderecoExterior) {
            $endExt = $this->el($doc, 'endExt');
            $endExt->appendChild($this->el($doc, 'cPais', $endereco->codigoPaisIso));
            $endExt->appendChild($this->el($doc, 'cEndPost',
                TextoSanitizador::paraNFSe($endereco->codigoEnderecamentoPostal, 11),
            ));
            $endExt->appendChild($this->el($doc, 'xCidade',
                TextoSanitizador::paraNFSe($endereco->cidade, 60),
            ));
            $endExt->appendChild($this->el($doc, 'xEstProvReg',
                TextoSanitizador::paraNFSe($endereco->estadoProvinciaRegiao, 60),
            ));
            $end->appendChild($endExt);
        } else {
            $endNac = $this->el($doc, 'endNac');
            $endNac->appendChild($this->el($doc, 'cMun', $endereco->codigoMunicipioIbge));
            $endNac->appendChild($this->el($doc, 'CEP',
                preg_replace('/\D/', '', $endereco->cep) ?? '',
            ));
            $end->appendChild($endNac);
        }

        $end->appendChild($this->el($doc, 'xLgr',
            TextoSanitizador::paraNFSe($endereco->logradouro, 255),
        ));
        $end->appendChild($this->el($doc, 'nro',
            TextoSanitizador::paraNFSe($endereco->numero, 60) ?: 'S/N',
        ));
        if ($endereco->complemento !== null && $endereco->complemento !== '') {
            $end->appendChild($this->el($doc, 'xCpl',
                TextoSanitizador::paraNFSe($endereco->complemento, 156),
            ));
        }
        $end->appendChild($this->el($doc, 'xBairro',
            TextoSanitizador::paraNFSe($endereco->bairro, 60),
        ));

        return $end;
    }

    /**
     * Monta um endereço simples (sem nação) — usado em `<obra>/<end>` e
     * `<atvEvento>/<end>`. Estrutura mínima: xLgr → nro → xCpl? → xBairro
     * → cMun → CEP (TCEnderecoSimples/TCEnderObraEvento).
     */
    private function montarEnderecoSimples(\DOMDocument $doc, \PhpNfseNacional\DTO\Endereco $end): DOMElement
    {
        $node = $this->el($doc, 'end');
        $node->appendChild($this->el($doc, 'xLgr',
            TextoSanitizador::paraNFSe($end->logradouro, 255),
        ));
        $node->appendChild($this->el($doc, 'nro',
            TextoSanitizador::paraNFSe($end->numero, 60) ?: 'S/N',
        ));
        if ($end->complemento !== null && $end->complemento !== '') {
            $node->appendChild($this->el($doc, 'xCpl',
                TextoSanitizador::paraNFSe($end->complemento, 156),
            ));
        }
        $node->appendChild($this->el($doc, 'xBairro',
            TextoSanitizador::paraNFSe($end->bairro, 60),
        ));
        $node->appendChild($this->el($doc, 'cMun', $end->codigoMunicipioIbge));
        $node->appendChild($this->el($doc, 'CEP',
            preg_replace('/\D/', '', $end->cep) ?? '',
        ));
        return $node;
    }
}
