<?php

declare(strict_types=1);

namespace PhpNfseNacional\Sefin;

use PhpNfseNacional\DTO\EndpointPersonalizado;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;

/**
 * Endpoints REST do Portal Nacional SEFIN.
 *
 * URLs oficiais publicadas pela SE/CGNFS-e. Caso o portal mude as URLs,
 * basta atualizar essas constantes (não precisa mexer em SefinClient).
 *
 * Atenção: o path do ambiente difere (`/SefinNacional` em homologação,
 * `/sefinnacional` minúsculo em produção).
 */
final class SefinEndpoints
{
    private const URL_PRODUCAO = 'https://sefin.nfse.gov.br/sefinnacional';
    private const URL_PRODUCAO_V2 = 'https://sefin.nfse.gov.br/v2';
    private const URL_HOMOLOGACAO = 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional';

    // ADN (Ambiente Digital Nacional) — usado pra download de DANFSE.
    // Sempre nacional, mesmo com $endpointPersonalizado — infraestrutura
    // compartilhada que municípios não replicam.
    private const URL_ADN_PRODUCAO = 'https://adn.nfse.gov.br';
    private const URL_ADN_HOMOLOGACAO = 'https://adn.producaorestrita.nfse.gov.br';

    public function __construct(
        public readonly Ambiente $ambiente,
        private readonly ?EndpointPersonalizado $endpointPersonalizado = null,
        private readonly ?LeiauteDps $leiaute = null,
    ) {}

    public function baseUrl(): string
    {
        if ($this->endpointPersonalizado !== null) {
            return match ($this->ambiente) {
                Ambiente::Producao => $this->endpointPersonalizado->producao,
                Ambiente::Homologacao => $this->endpointPersonalizado->homologacao,
            };
        }
        return match ($this->ambiente) {
            Ambiente::Producao => $this->leiaute === LeiauteDps::V1_02 ? self::URL_PRODUCAO_V2 : self::URL_PRODUCAO,
            Ambiente::Homologacao => self::URL_HOMOLOGACAO,
        };
    }

    public function adnBaseUrl(): string
    {
        return match ($this->ambiente) {
            Ambiente::Producao => self::URL_ADN_PRODUCAO,
            Ambiente::Homologacao => self::URL_ADN_HOMOLOGACAO,
        };
    }

    public function enviarDps(): string
    {
        return $this->baseUrl() . '/nfse';
    }

    public function consultarNfsePorChave(string $chave): string
    {
        return $this->baseUrl() . '/nfse/' . $chave;
    }

    public function consultarDpsPorChave(string $chave): string
    {
        return $this->baseUrl() . '/dps/' . $chave;
    }

    public function consultarEventos(string $chave, ?string $tipoEvento = null, ?int $nSequencial = null): string
    {
        $url = $this->baseUrl() . '/nfse/' . $chave . '/eventos';
        if ($tipoEvento !== null) {
            $url .= '/' . $tipoEvento;
            if ($nSequencial !== null) {
                $url .= '/' . $nSequencial;
            }
        }
        return $url;
    }

    public function cancelarNfse(string $chave): string
    {
        return $this->baseUrl() . '/nfse/' . $chave . '/eventos';
    }

    public function downloadDanfse(string $chave): string
    {
        return $this->adnBaseUrl() . '/danfse/' . $chave;
    }

    /**
     * Sincronização de DFe (caixa postal de eventos). Itera por NSU pra
     * pegar todos os DFes vinculados ao CNPJ. Wire format:
     *   GET /contribuintes/DFe/{NSU}?cnpjConsulta={CNPJ}&lote=true
     *
     * Retorna lote com até 50 itens por página (NSU=NúmeroSequencialÚnico).
     * O cliente itera incrementando o NSU até receber lote vazio ou status
     * "Nenhum documento localizado".
     */
    public function sincronizarDfe(int $nsu, string $cnpj, bool $lote = true): string
    {
        $loteParam = $lote ? 'true' : 'false';
        return $this->adnBaseUrl()
            . '/contribuintes/DFe/' . $nsu
            . '?cnpjConsulta=' . $cnpj
            . '&lote=' . $loteParam;
    }

    /**
     * Lista todos os eventos vinculados a uma NFS-e (cancelamento,
     * substituição, manifestações). Útil pra auditoria. Wire format:
     *   GET /contribuintes/NFSe/{chave}/Eventos
     */
    public function listarEventosNfse(string $chave): string
    {
        return $this->adnBaseUrl() . '/contribuintes/NFSe/' . $chave . '/Eventos';
    }

    /**
     * Convênio do município com o Sistema Nacional (API de Parâmetros
     * Municipais do ADN). Wire format:
     *   GET /parametrizacao/{codigoMunicipioIbge}/convenio
     */
    public function parametrosConvenio(string $codigoMunicipio): string
    {
        return $this->adnBaseUrl() . '/parametrizacao/' . $codigoMunicipio . '/convenio';
    }

    /**
     * Alíquota do ISS de um serviço no município, vigente na competência.
     * `$codigoServico` no formato `NN.NN.NN.NNN` e `$competencia` em
     * `MM-DD-AAAA` (formato exigido pela API). Wire format:
     *   GET /parametrizacao/{municipio}/{servico}/{competencia}/aliquota
     */
    public function parametrosAliquota(string $codigoMunicipio, string $codigoServico, string $competencia): string
    {
        return $this->adnBaseUrl() . '/parametrizacao/' . $codigoMunicipio
            . '/' . $codigoServico . '/' . $competencia . '/aliquota';
    }
}
