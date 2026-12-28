<?php

declare(strict_types=1);

namespace PhpNfseNacional;

use PhpNfseNacional\DTO\EndpointPersonalizado;
use PhpNfseNacional\DTO\Prestador;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;
use PhpNfseNacional\Exceptions\ValidationException;

/**
 * Configuração global do SDK.
 *
 * Imutável. Crie uma vez no bootstrap da aplicação e injete onde precisar.
 *
 * O caminho do certificado e a senha NÃO ficam aqui — são responsabilidade
 * do CertificateLoader (que pode receber path absoluto, conteúdo binário
 * ou fluxo, dependendo do uso).
 */
final class Config
{
    /**
     * Namespace XML usado em todos os documentos do leiaute SEFIN Nacional
     * (DPS, NFSe, pedRegEvento, etc.). Definido pela SE/CGNFS-e e válido
     * pra toda a versão 1.x do leiaute.
     */
    public const NFSE_NAMESPACE = 'http://www.sped.fazenda.gov.br/nfse';

    /**
     * Versão atual do leiaute SefinNacional (atributo `versao` no root dos
     * XMLs). Atualizado conforme a SE/CGNFS-e publica novas versões.
     */
    public const LEIAUTE_VERSAO = '1.01';

    /**
     * Timezone usado pra gerar dhEmi/dhEvento no DPS.
     *
     * O servidor SEFIN registra dhProc em -03:00 (Brasília). Mesmo o
     * prestador estando em UF de timezone diferente, forçamos -03:00 nos
     * timestamps do DPS pra alinhar com o portal e evitar diferença de
     * 1h na DANFSE.
     */
    public const TIMEZONE_DPS = 'America/Sao_Paulo';

    public function __construct(
        public readonly Prestador $prestador,
        public readonly Ambiente $ambiente = Ambiente::Homologacao,
        public readonly int $timeoutSegundos = 30,
        public readonly int $maxTentativas = 3,
        public readonly string $versaoAplicacao = 'php-nfse-1.0',
        public readonly bool $debugLogPayload = false,
        /**
         * Se true, inclui o bloco <IBSCBS> no DPS de envio (Reforma Tributária).
         *
         * Default false por compatibilidade. A aplicação deve ativar explicitamente
         * conforme o regime, a operação e o cronograma fiscal do contribuinte.
         * A aceitação de XML sem o grupo não representa dispensa da obrigação.
         * Não há ativação automática por data ou regime.
         *
         * Alíquotas e valores apurados são recebidos no XML autorizado da SEFIN.
         * O DANFSe usa esses dados e suas regras de apresentação, independentemente
         * desta opção de envio. Veja docs/ibs-cbs.md para ativação e homologação.
         */
        public readonly bool $incluirIbsCbs = false,
        /**
         * Override das URLs base do SEFIN Nacional pro município do
         * prestador, quando ele hospeda infraestrutura própria em vez de
         * usar `sefin.nfse.gov.br` diretamente (alguns municípios seguem
         * o leiaute nacional, mas respondem só na URL própria — ex.
         * IP/subdomínio da prefeitura). Default `null` = usa os domínios
         * nacionais padrão. Não afeta ADN (download de DANFSe,
         * sincronização de DFe) — só as chamadas SEFIN.
         */
        public readonly ?EndpointPersonalizado $endpointPersonalizado = null,
        /** Prazo para estabelecer conexão no cliente HTTP padrão (não é o tempo total). */
        public readonly int $timeoutConexaoSegundos = 30,
        /**
         * Leiaute/XSD do DPS. Default `null` = decide pelo ambiente:
         * Homologação → `V1_02`,
         * Produção → `V1_01`. Para usar o endpoint de produção v2/NT 009, passe
         * `LeiauteDps::V1_02`. O default permanece na versão 1.01 durante
         * a convivência oficial dos dois endpoints.
         */
        public readonly ?LeiauteDps $leiaute = null,
    ) {
        $errors = [];
        if ($timeoutSegundos < 5 || $timeoutSegundos > 300) {
            $errors[] = "timeoutSegundos fora de [5..300]: {$timeoutSegundos}";
        }
        if ($timeoutConexaoSegundos < 1 || $timeoutConexaoSegundos > 300) {
            $errors[] = "timeoutConexaoSegundos fora de [1..300]: {$timeoutConexaoSegundos}";
        }
        if ($maxTentativas < 1 || $maxTentativas > 10) {
            $errors[] = "maxTentativas fora de [1..10]: {$maxTentativas}";
        }
        if (mb_strlen($versaoAplicacao) > 20) {
            $errors[] = 'versaoAplicacao muito longa (máximo 20 caracteres)';
        }

        if (!empty($errors)) {
            throw new ValidationException($errors, 'Config inválida');
        }
    }

    /** Leiaute efetivo do DPS: o informado ou o padrão do ambiente. */
    public function leiauteDps(): LeiauteDps
    {
        return $this->leiaute ?? LeiauteDps::padraoDoAmbiente($this->ambiente);
    }
}
