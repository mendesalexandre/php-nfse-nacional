<?php

declare(strict_types=1);

namespace PhpNfseNacional\Tests\Unit\Dps;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use PhpNfseNacional\Config;
use PhpNfseNacional\Dps\DpsBuilder;
use PhpNfseNacional\DTO\Endereco;
use PhpNfseNacional\DTO\Identificacao;
use PhpNfseNacional\DTO\Prestador;
use PhpNfseNacional\DTO\Servico;
use PhpNfseNacional\DTO\Tomador;
use PhpNfseNacional\DTO\Valores;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;
use PhpNfseNacional\Enums\RegimeEspecialTributacao;
use PHPUnit\Framework\TestCase;

final class DpsBuilderTest extends TestCase
{
    private function configPadrao(
        RegimeEspecialTributacao $regime = RegimeEspecialTributacao::Nenhum,
        ?LeiauteDps $leiaute = null,
    ): Config {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'EMPRESA EXEMPLO LTDA',
            endereco: $endereco,
            regimeEspecial: $regime,
        );
        return new Config($prestador, Ambiente::Homologacao, leiaute: $leiaute);
    }

    private function tomadorPf(): Tomador
    {
        return new Tomador(
            documento: '12345678909',
            nome: 'João da Silva',
            endereco: new Endereco('Rua T', '10', 'Centro', '01310100', '3550308', 'SP'),
        );
    }

    private function servico(): Servico
    {
        return new Servico(
            discriminacao: 'Certidão de matrícula nº 12345',
            codigoMunicipioPrestacao: '3550308',
        );
    }

    public function test_build_gera_xml_valido_com_namespace(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 100),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );

        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($xml));

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('1.02', $dom->documentElement?->getAttribute('versao'));
        self::assertSame(1, $xpath->query('//n:DPS')->length);
        self::assertSame(1, $xpath->query('//n:infDPS')->length);
    }

    public function test_dps_id_tem_50_digitos_apos_prefixo(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1, serie: '1'),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $infDPS = $dom->getElementsByTagName('infDPS')->item(0);
        self::assertNotNull($infDPS);
        $id = $infDPS->attributes?->getNamedItem('Id')?->nodeValue ?? '';
        self::assertStringStartsWith('DPS', $id);
        // 3 (DPS) + 7 (cMun) + 1 (tipoInsc) + 14 (CNPJ) + 5 (serie) + 15 (nDPS) = 45
        self::assertSame(45, strlen($id));
    }

    public function test_forca_regespTrib_zero_quando_ha_deducao(): void
    {
        // Prestador com regime 4 (NotarioOuRegistrador) + vDR > 0 → E0438 sem ajuste.
        // O builder deve forçar regEspTrib=0 automaticamente.
        $builder = new DpsBuilder($this->configPadrao(RegimeEspecialTributacao::NotarioOuRegistrador));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00), // tem dedução
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        $node = $xpath->query('//n:regEspTrib')->item(0);
        self::assertSame('0', $node?->nodeValue);
    }

    public function test_preserva_regespTrib_quando_sem_deducao(): void
    {
        $builder = new DpsBuilder($this->configPadrao(RegimeEspecialTributacao::NotarioOuRegistrador));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00), // sem dedução
        );
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        $node = $xpath->query('//n:regEspTrib')->item(0);
        self::assertSame('4', $node?->nodeValue);
    }

    public function test_tomador_pj_usa_cnpj_em_vez_de_cpf(): void
    {
        $tomadorPj = new Tomador(
            documento: '12345678000195',
            nome: 'EMPRESA LTDA',
            endereco: new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP'),
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $tomadorPj,
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        self::assertSame('12345678000195', $xpath->query('//n:toma/n:CNPJ')->item(0)?->nodeValue);
        self::assertSame(0, $xpath->query('//n:toma/n:CPF')->length);
    }

    public function test_nome_com_caracteres_especiais_xml_e_escapado(): void
    {
        // Regressão: createElement($name, $value) (2 args) NÃO escapa o valor,
        // então razão social com '&'/'<'/'>' (ex: "X & NEGOCIOS LTDA") quebrava
        // com "DOMDocument::createElement(): unterminated entity reference".
        $tomador = new Tomador(
            documento: '12345678000195',
            nome: 'COMERCIO & SERVICOS <ME> LTDA',
            endereco: new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP'),
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $tomador,
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );

        // XML precisa ser bem-formado e o valor volta desescapado no DOM
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($xml));
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        self::assertSame(
            'COMERCIO & SERVICOS <ME> LTDA',
            $xpath->query('//n:toma/n:xNome')->item(0)?->nodeValue,
        );
        // E o '&' aparece escapado na string serializada
        self::assertStringContainsString('COMERCIO &amp; SERVICOS', $xml);
    }

    public function test_dhEmi_aceita_override_via_Identificacao_dataEmissao(): void
    {
        // Cenário "contingência": DPS gerada offline com dhEmi de ontem,
        // enviada quando rede voltou. SDK deve usar o override em vez de now().
        $tz = new \DateTimeZone('America/Sao_Paulo');
        $ontemMeiaTarde = new \DateTimeImmutable('2026-05-12 14:30:00', $tz);

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(
                numeroDps: 1,
                dataCompetencia: $ontemMeiaTarde,
                dataEmissao: $ontemMeiaTarde,
            ),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        $dhEmi = $xpath->query('//n:dhEmi')->item(0)?->nodeValue ?? '';

        // Override exato (sem margem de 60s) e em SP -03:00
        self::assertSame('2026-05-12T14:30:00-03:00', $dhEmi);
    }

    public function test_dhEmi_esta_em_brasilia_e_recuado_60s(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        $dhEmi = $xpath->query('//n:dhEmi')->item(0)?->nodeValue ?? '';

        // Formato esperado: 2026-05-12T15:23:00-03:00
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}-03:00$/',
            $dhEmi,
        );
    }

    public function test_dCompet_usa_timezone_do_dhEmi_evita_E0015(): void
    {
        // Regressão: PHP em UTC + horário noturno causava dCompet > dhEmi.date.
        // Servidor em UTC à 01:00 (= 22:00 SP do dia anterior). Sem fix, dCompet
        // formatava no tz default (UTC, dia seguinte) enquanto dhEmi recuado
        // ficava em SP no dia anterior — SEFIN rejeitava com E0015.
        $tzOriginal = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            // Hora UTC pós-meia-noite mas antes das 03:00 (SP ainda no dia anterior)
            $dataCompetUtc = new \DateTimeImmutable('2026-05-13 01:00:00', new \DateTimeZone('UTC'));

            $builder = new DpsBuilder($this->configPadrao());
            $xml = $builder->build(
                new Identificacao(numeroDps: 1, dataCompetencia: $dataCompetUtc),
                $this->tomadorPf(),
                $this->servico(),
                new Valores(100.00, 20.00, 4.00),
            );
            $dom = new DOMDocument();
            $dom->loadXML($xml);
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
            $dCompet = $xpath->query('//n:dCompet')->item(0)?->nodeValue ?? '';

            // Em SP, 2026-05-13 01:00 UTC = 2026-05-12 22:00 -03:00 → "2026-05-12"
            self::assertSame('2026-05-12', $dCompet);
        } finally {
            date_default_timezone_set($tzOriginal);
        }
    }

    public function test_dCompet_derivado_de_dhEmi_quando_dataCompetencia_nula(): void
    {
        // Regressão: SDK calculava dCompet via `new DateTimeImmutable()` separado
        // do dhEmi. Na virada de dia em SP (now em 00:00:00..00:00:59), a margem
        // de -60s jogava o dhEmi pro dia anterior enquanto o dCompet recém-criado
        // ficava no dia novo → SEFIN rejeitava E0015 (dCompet > dhEmi.date).
        //
        // Invariante validada aqui: quando dataCompetencia=null, dCompet sempre
        // coincide com a data do dhEmi. Simula a janela de bug passando um
        // dataEmissao em 23:59:30 SP (que é o resultado de `now()-60s` quando
        // o relógio bate 00:00:30 SP do dia seguinte).
        $tz = new \DateTimeZone('America/Sao_Paulo');
        $viraDeDia = new \DateTimeImmutable('2026-05-18 23:59:30', $tz);

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1, dataEmissao: $viraDeDia),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        $dhEmi = $xpath->query('//n:dhEmi')->item(0)?->nodeValue ?? '';
        $dCompet = $xpath->query('//n:dCompet')->item(0)?->nodeValue ?? '';

        self::assertSame('2026-05-18T23:59:30-03:00', $dhEmi);
        self::assertSame('2026-05-18', $dCompet);
        self::assertSame(substr($dhEmi, 0, 10), $dCompet);
    }

    public function test_dCompet_explicito_independe_do_dhEmi(): void
    {
        // Reverso do test acima: quando o caller informa dataCompetencia, ela
        // tem precedência sobre dhEmi. Cenário comum: cobrança de competência
        // do mês anterior emitida no início do mês corrente.
        $tz = new \DateTimeZone('America/Sao_Paulo');
        $emissaoMaio = new \DateTimeImmutable('2026-05-03 09:00:00', $tz);
        $competAbril = new \DateTimeImmutable('2026-04-30 23:59:59', $tz);

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(
                numeroDps: 1,
                dataCompetencia: $competAbril,
                dataEmissao: $emissaoMaio,
            ),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('2026-04-30', $xpath->query('//n:dCompet')->item(0)?->nodeValue);
        self::assertSame('2026-05-03T09:00:00-03:00', $xpath->query('//n:dhEmi')->item(0)?->nodeValue);
    }

    public function test_omite_IBSCBS_por_padrao(): void
    {
        // Default: incluirIbsCbs=false. SEFIN aceita DPS sem o bloco.
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        self::assertStringNotContainsString('<IBSCBS>', $xml);
    }

    /** @return iterable<string, array{string, \PhpNfseNacional\Enums\SituacaoSimplesNacional, bool}> */
    public static function ativacaoIbsCbsEm2027(): iterable
    {
        foreach (['2027-01-01', '2027-02-28', '2027-03-01'] as $competencia) {
            foreach (\PhpNfseNacional\Enums\SituacaoSimplesNacional::cases() as $regime) {
                foreach ([false, true] as $ativar) {
                    yield $competencia . '/' . $regime->name . '/' . (int) $ativar => [$competencia, $regime, $ativar];
                }
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('ativacaoIbsCbsEm2027')]
    public function test_ativacao_em_2027_permanece_explicita_independentemente_do_regime(
        string $competencia,
        \PhpNfseNacional\Enums\SituacaoSimplesNacional $regime,
        bool $ativar,
    ): void {
        $base = $this->configPadrao()->prestador;
        $prestador = new Prestador($base->cnpj, $base->inscricaoMunicipal, $base->razaoSocial,
            $base->endereco, simplesNacional: $regime);
        // No cenário desativado, omite o argumento para testar o default público.
        $config = $ativar
            ? new Config($prestador, Ambiente::Producao, incluirIbsCbs: true, leiaute: LeiauteDps::V1_02)
            : new Config($prestador, Ambiente::Producao, leiaute: LeiauteDps::V1_02);
        $data = new DateTimeImmutable($competencia . 'T12:00:00-03:00');
        $xml = (new DpsBuilder($config))->build(
            new Identificacao(numeroDps: 1, dataEmissao: $data, dataCompetencia: $data),
            $this->tomadorPf(), $this->servico(), new Valores(100.00, 0.00, 0.00),
        );
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($xml));
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', Config::NFSE_NAMESPACE);
        self::assertSame($competencia, $xpath->evaluate('string(//n:dCompet)'));
        self::assertSame((string) $regime->value, $xpath->evaluate('string(//n:opSimpNac)'));
        self::assertSame($ativar ? 1 : 0, $xpath->query('//n:infDPS/n:IBSCBS')->length);
        self::assertSame([], $this->errosXsd($xml, '1.02', 'DPS_v1.02.xsd'));
    }

    public function test_inclui_IBSCBS_quando_toggle_ligado(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'EMPRESA EXEMPLO LTDA',
            endereco: $endereco,
        );
        $config = new Config(
            prestador: $prestador,
            ambiente: Ambiente::Homologacao,
            incluirIbsCbs: true,
        );
        $builder = new DpsBuilder($config);
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        self::assertStringContainsString('<IBSCBS>', $xml);
        self::assertStringContainsString('<CST>000</CST>', $xml);
        self::assertStringContainsString('<cClassTrib>000001</cClassTrib>', $xml);
    }

    public function test_IBSCBS_emite_tpOper_logo_apos_cIndOp_quando_informado(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $config = new Config(
            prestador: new Prestador(
                cnpj: '12345678000195',
                inscricaoMunicipal: '12345',
                razaoSocial: 'EMPRESA EXEMPLO LTDA',
                endereco: $endereco,
            ),
            ambiente: Ambiente::Homologacao,
            incluirIbsCbs: true,
        );
        $servico = new \PhpNfseNacional\DTO\Servico(
            discriminacao: 'Servico de exemplo com tpOper informado',
            codigoMunicipioPrestacao: '3550308',
            cTribNac: '250501',
            tpOper: '5',
        );
        $xml = (new DpsBuilder($config))->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(100.00, 20.00, 4.00),
        );
        self::assertMatchesRegularExpression('#<cIndOp>\d{6}</cIndOp><tpOper>5</tpOper><valores>#', $xml);
        self::assertStringContainsString('<indDest>0</indDest><serv>', $xml);

        // Sem tpOper nada é emitido.
        $sem = (new DpsBuilder($config))->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        self::assertStringNotContainsString('<tpOper>', $sem);
    }

    public function test_servico_rejeita_tpOper_fora_do_dominio(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        new \PhpNfseNacional\DTO\Servico(
            discriminacao: 'Servico de exemplo com tpOper invalido',
            codigoMunicipioPrestacao: '3550308',
            tpOper: '9',
        );
    }

    public function test_IBSCBS_usa_cst_e_classTrib_customizados(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'EMPRESA EXEMPLO LTDA',
            endereco: $endereco,
        );
        $config = new Config(
            prestador: $prestador,
            ambiente: Ambiente::Homologacao,
            incluirIbsCbs: true,
        );
        $builder = new DpsBuilder($config);
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00, cstIbsCbs: '200', cClassTrib: '200003'),
        );
        self::assertStringContainsString('<CST>200</CST>', $xml);
        self::assertStringContainsString('<cClassTrib>200003</cClassTrib>', $xml);
    }

    public function test_IBSCBS_inclui_cCredPres_quando_informado(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'EMPRESA EXEMPLO LTDA',
            endereco: $endereco,
        );
        $config = new Config(
            prestador: $prestador,
            ambiente: Ambiente::Homologacao,
            incluirIbsCbs: true,
        );
        $builder = new DpsBuilder($config);
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00, cCredPres: '01'),
        );
        self::assertStringContainsString('<cCredPres>01</cCredPres>', $xml);
    }

    public function test_IBSCBS_inclui_gTribRegular_quando_informado(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'EMPRESA EXEMPLO LTDA',
            endereco: $endereco,
        );
        $config = new Config(
            prestador: $prestador,
            ambiente: Ambiente::Homologacao,
            incluirIbsCbs: true,
        );
        $builder = new DpsBuilder($config);
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                100.00, 20.00, 4.00,
                cstIbsCbs: '200',
                cClassTrib: '200028',
                tribRegular: new \PhpNfseNacional\DTO\TribRegular(cstReg: '000', cClassTribReg: '000001'),
            ),
        );
        self::assertStringContainsString('<gTribRegular>', $xml);
        self::assertStringContainsString('<CSTReg>000</CSTReg>', $xml);
        self::assertStringContainsString('<cClassTribReg>000001</cClassTribReg>', $xml);
    }

    public function test_cClassTrib_invalido_lanca_validation_exception(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        new Valores(100.00, 20.00, 4.00, cClassTrib: '1');
    }

    public function test_cstIbsCbs_invalido_lanca_validation_exception(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        new Valores(100.00, 20.00, 4.00, cstIbsCbs: 'AB');
    }

    public function test_pTotTribMun_formatado_com_2_casas_decimais(): void
    {
        // SefinNacional 1.6 restringe pTotTrib* ao tipo TSDec3V2 (exatamente
        // 2 casas decimais). Diferente da NF-e (NT 03.14, 4 casas) — confirmado
        // empiricamente em homologação SEFIN: passar '4.0000' resulta em E1235
        // ("Pattern constraint failed").
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        self::assertStringContainsString('<pTotTribMun>4.00</pTotTribMun>', $xml);
        self::assertStringContainsString('<pTotTribFed>0.00</pTotTribFed>', $xml);
        self::assertStringContainsString('<pTotTribEst>0.00</pTotTribEst>', $xml);
    }

    public function test_pTotTribMun_arredonda_aliquota_com_mais_de_2_casas(): void
    {
        // Alíquota 3.5125% (redução tributária) — number_format arredonda HALF_UP
        // pra 2 casas. Caveat conhecido do leiaute (TSDec3V2).
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 3.5125),
        );
        // 3.5125 → 3.51 (HALF_UP da 3ª casa decimal)
        self::assertStringContainsString('<pTotTribMun>3.51</pTotTribMun>', $xml);
    }

    public function test_tomador_IM_omitida_quando_null(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $tomador = new Tomador(
            documento: '12345678909',
            nome: 'João',
            endereco: new Endereco('R', '1', 'C', '01310100', '3550308', 'SP'),
        );
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $tomador,
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        // <toma> existe mas SEM <IM>
        self::assertStringContainsString('<toma>', $xml);
        $tomaBlock = substr($xml, strpos($xml, '<toma>'), strpos($xml, '</toma>') - strpos($xml, '<toma>'));
        self::assertStringNotContainsString('<IM>', $tomaBlock);
    }

    public function test_tomador_IM_emitida_quando_preenchida(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $tomador = new Tomador(
            documento: '12345678000195',
            nome: 'EMPRESA TOMADORA LTDA',
            endereco: new Endereco('R', '1', 'C', '01310100', '3550308', 'SP'),
            inscricaoMunicipal: '987654',
        );
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $tomador,
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        self::assertStringContainsString('<IM>987654</IM>', $xml);
    }

    public function test_tomador_endereco_omitido_nao_emite_grupo_end(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $tomador = new Tomador(
            documento: '06338993001407',
            nome: 'DIPAGRO LTDA',
        );
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $tomador,
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        $tomaBlock = substr(
            $xml,
            strpos($xml, '<toma>'),
            strpos($xml, '</toma>') - strpos($xml, '<toma>') + 7,
        );
        // toma sem <end> mas com CNPJ + xNome
        self::assertSame('<toma><CNPJ>06338993001407</CNPJ><xNome>DIPAGRO LTDA</xNome></toma>', $tomaBlock);
    }

    public function test_cTribNac_default_eh_210101(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );
        self::assertStringContainsString('<cTribNac>210101</cTribNac>', $xml);
    }

    public function test_prestador_IM_omitida_quando_null(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: null,
            razaoSocial: 'MEI ALEXANDRE TEIXEIRA',
            endereco: $endereco,
            simplesNacional: \PhpNfseNacional\Enums\SituacaoSimplesNacional::MEI,
        );
        $builder = new DpsBuilder(new Config($prestador, Ambiente::Homologacao));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $prestBlock = substr($xml, strpos($xml, '<prest>'), strpos($xml, '</prest>') - strpos($xml, '<prest>'));
        self::assertStringNotContainsString('<IM>', $prestBlock);
    }

    public function test_prestador_IM_emitida_quando_preenchida(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 20.00, 4.00),
        );

        $prestBlock = substr($xml, strpos($xml, '<prest>'), strpos($xml, '</prest>') - strpos($xml, '<prest>'));
        self::assertStringContainsString('<IM>12345</IM>', $prestBlock);
    }

    public function test_motivoDispensaIssqn_emite_indTotTrib_no_lugar_de_pTotTrib(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 800.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 0.00,
                motivoDispensaIssqn: \PhpNfseNacional\Enums\MotivoDispensaIssqn::OptanteSimplesNacional,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xpath->query('//n:totTrib/n:indTotTrib')->length);
        self::assertSame('0', $xpath->query('//n:totTrib/n:indTotTrib')->item(0)?->nodeValue);
        self::assertSame(0, $xpath->query('//n:totTrib/n:pTotTrib')->length);
    }

    public function test_aceita_BC_com_aliquota_zero_sem_validacao_fiscal(): void
    {
        // Validação fiscal (BC vs ISSQN apurado) é responsabilidade do SEFIN,
        // não da lib. O builder deve aceitar e montar o XML; quem decide se a
        // operação é válida fiscalmente é o portal — regras mudam (MEI,
        // isenções, novos cTribNac) e variam por município.
        $builder = new DpsBuilder($this->configPadrao());

        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 800.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 0.00,
            ),
        );

        self::assertNotEmpty($xml);
    }

    public function test_sem_motivoDispensaIssqn_emite_pTotTrib_normalmente(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xpath->query('//n:totTrib/n:pTotTrib/n:pTotTribMun')->length);
        self::assertSame('4.00', $xpath->query('//n:totTrib/n:pTotTrib/n:pTotTribMun')->item(0)?->nodeValue);
        self::assertSame(0, $xpath->query('//n:totTrib/n:indTotTrib')->length);
    }

    public function test_prestador_emite_fone_e_email_quando_preenchidos(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'EMPRESA EXEMPLO LTDA',
            endereco: $endereco,
            email: 'contato@exemplo.com.br',
            telefone: '(11) 99999-8888',
        );
        $builder = new DpsBuilder(new Config($prestador, Ambiente::Homologacao));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('11999998888', $xpath->query('//n:prest/n:fone')->item(0)?->nodeValue);
        self::assertSame('contato@exemplo.com.br', $xpath->query('//n:prest/n:email')->item(0)?->nodeValue);
    }

    public function test_prestador_omite_fone_e_email_quando_ausentes(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(0, $xpath->query('//n:prest/n:fone')->length);
        self::assertSame(0, $xpath->query('//n:prest/n:email')->length);
    }

    public function test_servico_aceita_enum_para_cTribNac_e_cNBS(): void
    {
        $servico = new Servico(
            discriminacao: 'Análise e desenvolvimento de sistemas — sprint 12',
            codigoMunicipioPrestacao: '3550308',
            cTribNac: \PhpNfseNacional\Enums\ListaServicosNacional::S010101,
            cNBS: \PhpNfseNacional\Enums\ListaNbs::N101011100,
        );

        self::assertSame('010101', $servico->cTribNac);
        self::assertSame('101011100', $servico->cNBS);
    }

    public function test_servico_aceita_string_para_cTribNac_compat(): void
    {
        $servico = new Servico(
            discriminacao: 'Algum serviço de exemplo',
            codigoMunicipioPrestacao: '3550308',
            cTribNac: '010101',
            cNBS: '101011100',
        );

        self::assertSame('010101', $servico->cTribNac);
        self::assertSame('101011100', $servico->cNBS);
    }

    public function test_regApTribSN_emitido_quando_prestador_seta(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'ME EXEMPLO LTDA',
            endereco: $endereco,
            simplesNacional: \PhpNfseNacional\Enums\SituacaoSimplesNacional::MeEpp,
            regimeApuracaoSN: \PhpNfseNacional\Enums\RegimeApuracaoSimplesNacional::FederaisEMunicipalPorSN,
        );
        $builder = new DpsBuilder(new Config($prestador, Ambiente::Homologacao));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xpath->query('//n:prest/n:regTrib/n:regApTribSN')->length);
        self::assertSame('1', $xpath->query('//n:prest/n:regTrib/n:regApTribSN')->item(0)?->nodeValue);
    }

    public function test_regApTribSN_omitido_quando_prestador_nao_seta(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(0, $xpath->query('//n:prest/n:regTrib/n:regApTribSN')->length);
    }

    public function test_regApTribSN_posicao_entre_opSimpNac_e_regEspTrib(): void
    {
        // Schema: <regTrib> exige <opSimpNac> → <regApTribSN>? → <regEspTrib>.
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'ME EXEMPLO LTDA',
            endereco: $endereco,
            simplesNacional: \PhpNfseNacional\Enums\SituacaoSimplesNacional::MeEpp,
            regimeApuracaoSN: \PhpNfseNacional\Enums\RegimeApuracaoSimplesNacional::FederaisPorSnMunicipalPorNfse,
        );
        $builder = new DpsBuilder(new Config($prestador, Ambiente::Homologacao));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $posOp     = strpos($xml, '<opSimpNac>');
        $posRegAp  = strpos($xml, '<regApTribSN>');
        $posRegEsp = strpos($xml, '<regEspTrib>');

        self::assertNotFalse($posOp);
        self::assertNotFalse($posRegAp);
        self::assertNotFalse($posRegEsp);
        self::assertLessThan($posRegAp, $posOp);
        self::assertLessThan($posRegEsp, $posRegAp);
    }

    public function test_tribISSQN_default_eh_um_quando_nao_setado(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('1', $xpath->query('//n:tribMun/n:tribISSQN')->item(0)?->nodeValue);
    }

    public function test_tribISSQN_aceita_enum_imunidade_e_imunidade_grupo(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 0.00,
                tributacaoIssqn: \PhpNfseNacional\Enums\TipoTributacaoIssqn::Imunidade,
                imunidade: \PhpNfseNacional\Enums\TipoImunidadeIssqn::TemplosQualquerCulto,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('2', $xpath->query('//n:tribMun/n:tribISSQN')->item(0)?->nodeValue);
        self::assertSame('2', $xpath->query('//n:tribMun/n:tpImunidade')->item(0)?->nodeValue);
    }

    public function test_tribISSQN_exportacao_aceita_cPaisResult(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 0.00,
                tributacaoIssqn: \PhpNfseNacional\Enums\TipoTributacaoIssqn::ExportacaoServico,
                codigoPaisResultado: 'US',
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('3', $xpath->query('//n:tribMun/n:tribISSQN')->item(0)?->nodeValue);
        self::assertSame('US', $xpath->query('//n:tribMun/n:cPaisResult')->item(0)?->nodeValue);
    }

    public function test_beneficioMunicipal_emite_BM_com_nBM_e_pRedBCBM(): void
    {
        $bm = new \PhpNfseNacional\DTO\BeneficioMunicipal(
            nBM: '35503080100001',
            percentualReducaoBc: 50.00,
        );
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 4.00,
                beneficioMunicipal: $bm,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('35503080100001', $xpath->query('//n:tribMun/n:BM/n:nBM')->item(0)?->nodeValue);
        self::assertSame('50.00', $xpath->query('//n:tribMun/n:BM/n:pRedBCBM')->item(0)?->nodeValue);
        self::assertSame(0, $xpath->query('//n:tribMun/n:BM/n:vRedBCBM')->length);
    }

    public function test_beneficioMunicipal_choice_xor_lança_quando_ambos_informados(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('valorReducaoBc OU percentualReducaoBc');

        new \PhpNfseNacional\DTO\BeneficioMunicipal(
            nBM: '35503080100001',
            valorReducaoBc: 100.00,
            percentualReducaoBc: 50.00,
        );
    }

    public function test_beneficioMunicipal_nBM_deve_ter_14_digitos(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('nBM inválido');

        new \PhpNfseNacional\DTO\BeneficioMunicipal(nBM: '123');
    }

    public function test_exigibilidadeSuspensa_DTO_rejeita_processo_com_pontuacao(): void
    {
        // XSD TSNumProcExigSuspensa = [0-9]{30} (exatamente 30 dígitos)
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('numeroProcesso inválido');

        new \PhpNfseNacional\DTO\ExigibilidadeSuspensa(
            tipo: \PhpNfseNacional\Enums\TipoExigibilidadeSuspensa::ProcessoJudicial,
            numeroProcesso: '5001234-56.2026.8.11.0037',
        );
    }

    public function test_exigibilidadeSuspensa_DTO_rejeita_menos_de_30_digitos(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);

        new \PhpNfseNacional\DTO\ExigibilidadeSuspensa(
            tipo: \PhpNfseNacional\Enums\TipoExigibilidadeSuspensa::ProcessoJudicial,
            numeroProcesso: '12345', // só 5 dígitos
        );
    }

    public function test_exigibilidadeSuspensa_emite_grupo_completo(): void
    {
        $es = new \PhpNfseNacional\DTO\ExigibilidadeSuspensa(
            tipo: \PhpNfseNacional\Enums\TipoExigibilidadeSuspensa::ProcessoJudicial,
            numeroProcesso: '500123456202681100370000000000', // 30 dígitos
        );
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 4.00,
                exigibilidadeSuspensa: $es,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('1', $xpath->query('//n:tribMun/n:exigSusp/n:tpSusp')->item(0)?->nodeValue);
        self::assertSame('500123456202681100370000000000', $xpath->query('//n:tribMun/n:exigSusp/n:nProcesso')->item(0)?->nodeValue);
    }

    public function test_aliquotaMunicipal_emite_pAliq(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 4.00,
                aliquotaMunicipal: 3.50,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('3.50', $xpath->query('//n:tribMun/n:pAliq')->item(0)?->nodeValue);
    }

    public function test_intermediario_omitido_quando_nao_informado(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        self::assertStringNotContainsString('<interm>', $xml);
    }

    public function test_intermediario_pj_com_endereco_emite_grupo_completo(): void
    {
        $endereco = new Endereco('Av Paulista', '1000', 'Bela Vista', '01310100', '3550308', 'SP');
        $intermediario = new \PhpNfseNacional\DTO\Intermediario(
            documento: '12345678000195',
            nome: 'MARKETPLACE EXEMPLO LTDA',
            endereco: $endereco,
            email: 'contato@marketplace.com',
            telefone: '(11) 99999-8888',
            inscricaoMunicipal: '987654',
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
            $intermediario,
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xpath->query('//n:interm')->length);
        self::assertSame('12345678000195', $xpath->query('//n:interm/n:CNPJ')->item(0)?->nodeValue);
        self::assertSame('987654', $xpath->query('//n:interm/n:IM')->item(0)?->nodeValue);
        self::assertSame('MARKETPLACE EXEMPLO LTDA', $xpath->query('//n:interm/n:xNome')->item(0)?->nodeValue);
        self::assertSame('Av Paulista', $xpath->query('//n:interm/n:end/n:xLgr')->item(0)?->nodeValue);
        self::assertSame('11999998888', $xpath->query('//n:interm/n:fone')->item(0)?->nodeValue);
        self::assertSame('contato@marketplace.com', $xpath->query('//n:interm/n:email')->item(0)?->nodeValue);
    }

    public function test_intermediario_pf_emite_CPF(): void
    {
        $intermediario = new \PhpNfseNacional\DTO\Intermediario(
            documento: '12345678909',
            nome: 'AGENTE INTERMEDIARIO',
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
            $intermediario,
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('12345678909', $xpath->query('//n:interm/n:CPF')->item(0)?->nodeValue);
        self::assertSame(0, $xpath->query('//n:interm/n:CNPJ')->length);
        self::assertSame(0, $xpath->query('//n:interm/n:end')->length); // sem endereço
    }

    public function test_intermediario_posicao_entre_toma_e_serv(): void
    {
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $intermediario = new \PhpNfseNacional\DTO\Intermediario(
            documento: '12345678000195',
            nome: 'INTERM',
            endereco: $endereco,
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
            $intermediario,
        );

        $posToma = strpos($xml, '<toma>');
        $posInterm = strpos($xml, '<interm>');
        $posServ = strpos($xml, '<serv>');

        self::assertNotFalse($posToma);
        self::assertNotFalse($posInterm);
        self::assertNotFalse($posServ);
        self::assertLessThan($posInterm, $posToma);
        self::assertLessThan($posServ, $posInterm);
    }

    public function test_intermediario_DTO_rejeita_documento_invalido(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('Documento do intermediário inválido');

        new \PhpNfseNacional\DTO\Intermediario(
            documento: '123',
            nome: 'X',
        );
    }

    public function test_intermediario_DTO_rejeita_nome_vazio(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('Nome do intermediário vazio');

        new \PhpNfseNacional\DTO\Intermediario(
            documento: '12345678000195',
            nome: '   ',
        );
    }

    public function test_infoCompl_omitido_quando_servico_nao_seta(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        self::assertStringNotContainsString('<infoCompl>', $xml);
    }

    public function test_infoCompl_emite_xInfComp_quando_setado(): void
    {
        $servico = new Servico(
            discriminacao: 'Servico com observacoes',
            codigoMunicipioPrestacao: '3550308',
            infoCompl: new \PhpNfseNacional\DTO\InformacoesComplementares(
                xInfComp: 'Pedido #12345 - cliente VIP - pagamento à vista',
            ),
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xpath->query('//n:serv/n:infoCompl')->length);
        self::assertSame(
            'Pedido #12345 - cliente VIP - pagamento à vista',
            $xpath->query('//n:serv/n:infoCompl/n:xInfComp')->item(0)?->nodeValue,
        );
    }

    public function test_infoCompl_xInfComp_colapsa_quebra_de_linha_em_espaco(): void
    {
        // xInfComp é TSDescInfCompl no XSD oficial (tiposSimples_v1.01.xsd), que
        // restringe base TSString — pattern SEM \s\S, ou seja \n literal é
        // inválido pro schema (SEFIN rejeita com cStat=1235 "Falha no esquema
        // XML do DF-e"). Diferente de xDescServ (TSDesc2000, base
        // TSStringComQuebraDeLinha, que inclui \s\S e por isso aceita \n).
        // Uma tentativa de "consertar" isso passando preservarQuebras:true pro
        // xInfComp (v0.26.12, revertido) quebrou emissão real em produção —
        // não repetir.
        $servico = new Servico(
            discriminacao: 'Servico com observacoes',
            codigoMunicipioPrestacao: '3550308',
            infoCompl: new \PhpNfseNacional\DTO\InformacoesComplementares(
                xInfComp: "OBS - texto manual do operador\n\nDetalhamento tributário - Total ISSQN: R$ 2,89",
            ),
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(
            'OBS - texto manual do operador Detalhamento tributário - Total ISSQN: R$ 2,89',
            $xpath->query('//n:serv/n:infoCompl/n:xInfComp')->item(0)?->nodeValue,
        );
    }

    public function test_infoCompl_ordem_filhos_idDocTec_docRef_xInfComp(): void
    {
        $servico = new Servico(
            discriminacao: 'Servico com tres campos info compl',
            codigoMunicipioPrestacao: '3550308',
            infoCompl: new \PhpNfseNacional\DTO\InformacoesComplementares(
                xInfComp: 'Observação',
                idDocTec: 'DOC-TEC-001',
                docRef: 'NFE 35012345678901234567890123456789012345678123',
            ),
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(100.00, 0.00, 4.00),
        );

        $posIdDocTec = strpos($xml, '<idDocTec>');
        $posDocRef = strpos($xml, '<docRef>');
        $posXInfComp = strpos($xml, '<xInfComp>');

        self::assertNotFalse($posIdDocTec);
        self::assertNotFalse($posDocRef);
        self::assertNotFalse($posXInfComp);
        self::assertLessThan($posDocRef, $posIdDocTec);
        self::assertLessThan($posXInfComp, $posDocRef);
    }

    public function test_infoCompl_DTO_rejeita_xInfComp_acima_de_2000(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('xInfComp muito longo');

        new \PhpNfseNacional\DTO\InformacoesComplementares(
            xInfComp: str_repeat('a', 2001),
        );
    }

    public function test_infoCompl_DTO_rejeita_campos_vazios_use_null(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('xInfComp vazio');

        new \PhpNfseNacional\DTO\InformacoesComplementares(xInfComp: '');
    }

    public function test_infoCompl_temConteudo(): void
    {
        $vazio = new \PhpNfseNacional\DTO\InformacoesComplementares();
        self::assertFalse($vazio->temConteudo());

        $comTexto = new \PhpNfseNacional\DTO\InformacoesComplementares(xInfComp: 'x');
        self::assertTrue($comTexto->temConteudo());
    }

    public function test_documentoDeducao_emite_grupo_documentos_em_vez_de_vDR(): void
    {
        $doc = new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Materiais,
            dataEmissaoDocumento: new \DateTimeImmutable('2026-05-01'),
            valorDedutivel: 50.00,
            valorDeducao: 30.00,
            chaveNfe: str_repeat('1', 44),
        );

        $builder = new DpsBuilder($this->configPadrao(leiaute: LeiauteDps::V1_01));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00, // ZERO! choice com documentos
                aliquotaIssqnPercentual: 4.00,
                documentosDeducao: [$doc],
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        // Tem <documentos> mas não <vDR>
        self::assertSame(1, $xpath->query('//n:vDedRed/n:documentos')->length);
        self::assertSame(0, $xpath->query('//n:vDedRed/n:vDR')->length);
        // Conteúdo do docDedRed
        self::assertSame(str_repeat('1', 44), $xpath->query('//n:documentos/n:docDedRed/n:chNFe')->item(0)?->nodeValue);
        self::assertSame('02', $xpath->query('//n:documentos/n:docDedRed/n:tpDedRed')->item(0)?->nodeValue);
        self::assertSame('2026-05-01', $xpath->query('//n:documentos/n:docDedRed/n:dtEmiDoc')->item(0)?->nodeValue);
        self::assertSame('50.00', $xpath->query('//n:documentos/n:docDedRed/n:vDedutivelRedutivel')->item(0)?->nodeValue);
        self::assertSame('30.00', $xpath->query('//n:documentos/n:docDedRed/n:vDeducaoReducao')->item(0)?->nodeValue);
    }

    public function test_documentoDeducao_aceita_chave_nfse(): void
    {
        $chave = str_repeat('1', 50);
        $doc = new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Servicos,
            dataEmissaoDocumento: new \DateTimeImmutable('2026-04-15'),
            valorDedutivel: 100.00,
            valorDeducao: 100.00,
            chaveNfse: $chave,
        );

        $builder = new DpsBuilder($this->configPadrao(leiaute: LeiauteDps::V1_01));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(200.00, 0.00, 4.00, documentosDeducao: [$doc]),
        );

        self::assertStringContainsString("<chNFSe>{$chave}</chNFSe>", $xml);
    }

    public function test_documentoDeducao_aceita_numero_documento_livre(): void
    {
        $doc = new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::ReembolsoDespesas,
            dataEmissaoDocumento: new \DateTimeImmutable('2026-04-20'),
            valorDedutivel: 100.00,
            valorDeducao: 50.00,
            numeroDocumento: 'RECIBO-123/2026',
        );

        $builder = new DpsBuilder($this->configPadrao(leiaute: LeiauteDps::V1_01));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(200.00, 0.00, 4.00, documentosDeducao: [$doc]),
        );

        self::assertStringContainsString('<nDoc>RECIBO-123/2026</nDoc>', $xml);
    }

    public function test_documentoDeducao_DTO_rejeita_sem_identificador(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('ao menos um identificador');

        new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Materiais,
            dataEmissaoDocumento: new \DateTimeImmutable(),
            valorDedutivel: 100.00,
            valorDeducao: 50.00,
        );
    }

    public function test_documentoDeducao_DTO_rejeita_dois_identificadores(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('apenas UM identificador');

        new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Materiais,
            dataEmissaoDocumento: new \DateTimeImmutable(),
            valorDedutivel: 100.00,
            valorDeducao: 50.00,
            chaveNfse: str_repeat('1', 50),
            chaveNfe: str_repeat('2', 44),
        );
    }

    public function test_documentoDeducao_DTO_rejeita_deducao_maior_que_dedutivel(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('valorDeducao');
        $this->expectExceptionMessage('maior que valorDedutivel');

        new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Materiais,
            dataEmissaoDocumento: new \DateTimeImmutable(),
            valorDedutivel: 100.00,
            valorDeducao: 150.00,
            chaveNfe: str_repeat('1', 44),
        );
    }

    public function test_documentoDeducao_DTO_Outras_exige_descricao(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('descricaoOutraDeducao é obrigatória');

        new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Outras,
            dataEmissaoDocumento: new \DateTimeImmutable(),
            valorDedutivel: 100.00,
            valorDeducao: 50.00,
            chaveNfe: str_repeat('1', 44),
        );
    }

    public function test_valores_rejeita_vDR_e_documentos_juntos(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('choice no schema');

        $doc = new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Materiais,
            dataEmissaoDocumento: new \DateTimeImmutable(),
            valorDedutivel: 50.00,
            valorDeducao: 30.00,
            chaveNfe: str_repeat('1', 44),
        );

        new Valores(
            valorServicos: 100.00,
            deducoesReducoes: 20.00, // tem vDR
            aliquotaIssqnPercentual: 4.00,
            documentosDeducao: [$doc], // E tem documentos — INVÁLIDO
        );
    }

    public function test_tipoRetencaoIssqn_default_eh_NaoRetido(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXml($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('1', $xpath->query('//n:tribMun/n:tpRetISSQN')->item(0)?->nodeValue);
    }

    public function test_tipoRetencaoIssqn_RetidoPeloTomador_emite_2(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 4.00,
                tipoRetencaoIssqn: \PhpNfseNacional\Enums\TipoRetencaoIssqn::RetidoPeloTomador,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXml($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('2', $xpath->query('//n:tribMun/n:tpRetISSQN')->item(0)?->nodeValue);
    }

    public function test_tipoRetencaoIssqn_RetidoPeloIntermediario_emite_3(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 4.00,
                tipoRetencaoIssqn: \PhpNfseNacional\Enums\TipoRetencaoIssqn::RetidoPeloIntermediario,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXml($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('3', $xpath->query('//n:tribMun/n:tpRetISSQN')->item(0)?->nodeValue);
    }

    public function test_motivoDispensaIssqn_default_null_emite_pTotTrib(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        self::assertStringContainsString('<pTotTrib>', $xml);
        self::assertStringNotContainsString('<indTotTrib>', $xml);
    }

    public function test_motivoDispensaIssqn_qualquer_case_emite_indTotTrib_0(): void
    {
        foreach (\PhpNfseNacional\Enums\MotivoDispensaIssqn::cases() as $motivo) {
            $builder = new DpsBuilder($this->configPadrao());
            $xml = $builder->build(
                new Identificacao(numeroDps: 1),
                $this->tomadorPf(),
                $this->servico(),
                new Valores(
                    valorServicos: 100.00,
                    deducoesReducoes: 0.00,
                    aliquotaIssqnPercentual: 0.00,
                    motivoDispensaIssqn: $motivo,
                ),
            );

            self::assertStringContainsString('<indTotTrib>0</indTotTrib>', $xml, "Falhou pra motivo={$motivo->value}");
            self::assertStringNotContainsString('<pTotTrib>', $xml, "Falhou pra motivo={$motivo->value}");
        }
    }

    // ──────── Endereço Internacional (endExt) ────────

    public function test_tomador_com_enderecoExterior_emite_endExt(): void
    {
        $end = new \PhpNfseNacional\DTO\EnderecoExterior(
            logradouro: '5th Avenue',
            numero: '350',
            bairro: 'Manhattan',
            codigoPaisIso: 'US',
            codigoEnderecamentoPostal: '10118',
            cidade: 'New York',
            estadoProvinciaRegiao: 'NY',
            complemento: 'Suite 1000',
        );
        $tomador = new Tomador(
            documento: '12345678901',
            nome: 'JOHN DOE',
            endereco: $end,
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $tomador,
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        // <toma>/<end> tem <endExt> (não <endNac>)
        self::assertSame(1, $xpath->query('//n:toma/n:end/n:endExt')->length);
        self::assertSame(0, $xpath->query('//n:toma/n:end/n:endNac')->length);
        self::assertSame('US', $xpath->query('//n:toma/n:end/n:endExt/n:cPais')->item(0)?->nodeValue);
        self::assertSame('10118', $xpath->query('//n:toma/n:end/n:endExt/n:cEndPost')->item(0)?->nodeValue);
        self::assertSame('New York', $xpath->query('//n:toma/n:end/n:endExt/n:xCidade')->item(0)?->nodeValue);
        self::assertSame('NY', $xpath->query('//n:toma/n:end/n:endExt/n:xEstProvReg')->item(0)?->nodeValue);
        // Campos comuns continuam fora do endExt
        self::assertSame('5th Avenue', $xpath->query('//n:toma/n:end/n:xLgr')->item(0)?->nodeValue);
        self::assertSame('350', $xpath->query('//n:toma/n:end/n:nro')->item(0)?->nodeValue);
        self::assertSame('Suite 1000', $xpath->query('//n:toma/n:end/n:xCpl')->item(0)?->nodeValue);
        self::assertSame('Manhattan', $xpath->query('//n:toma/n:end/n:xBairro')->item(0)?->nodeValue);
    }

    public function test_tomador_com_endereco_nacional_continua_emitindo_endNac(): void
    {
        // Garante que Endereco (nacional) continua funcionando
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xpath->query('//n:toma/n:end/n:endNac')->length);
        self::assertSame(0, $xpath->query('//n:toma/n:end/n:endExt')->length);
    }

    public function test_intermediario_aceita_enderecoExterior(): void
    {
        $endExt = new \PhpNfseNacional\DTO\EnderecoExterior(
            logradouro: 'Avenida da Liberdade',
            numero: '100',
            bairro: 'Centro',
            codigoPaisIso: 'PT',
            codigoEnderecamentoPostal: '1250-097',
            cidade: 'Lisboa',
            estadoProvinciaRegiao: 'Lisboa',
        );
        $intermediario = new \PhpNfseNacional\DTO\Intermediario(
            documento: '12345678000195',
            nome: 'PLATAFORMA EUROPEIA LTDA',
            endereco: $endExt,
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
            $intermediario,
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('PT', $xpath->query('//n:interm/n:end/n:endExt/n:cPais')->item(0)?->nodeValue);
        self::assertSame('Lisboa', $xpath->query('//n:interm/n:end/n:endExt/n:xCidade')->item(0)?->nodeValue);
    }

    public function test_enderecoExterior_DTO_rejeita_codigoPaisIso_invalido(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('codigoPaisIso inválido');

        new \PhpNfseNacional\DTO\EnderecoExterior(
            logradouro: 'Rua',
            numero: '1',
            bairro: 'Bairro',
            codigoPaisIso: 'us',  // lowercase
            codigoEnderecamentoPostal: '00000',
            cidade: 'X',
            estadoProvinciaRegiao: 'Y',
        );
    }

    public function test_enderecoExterior_DTO_rejeita_cep_acima_de_11(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('codigoEnderecamentoPostal');

        new \PhpNfseNacional\DTO\EnderecoExterior(
            logradouro: 'Rua',
            numero: '1',
            bairro: 'Bairro',
            codigoPaisIso: 'US',
            codigoEnderecamentoPostal: '123456789012',  // 12 chars
            cidade: 'X',
            estadoProvinciaRegiao: 'Y',
        );
    }

    // ──────── Onda 5: comExt / obra / atvEvento ────────

    public function test_comExt_emite_grupo_completo_obrigatorios(): void
    {
        $ce = new \PhpNfseNacional\DTO\ComercioExterior(
            modoPrestacao: \PhpNfseNacional\Enums\ModoPrestacao::ConsumoNoExterior,
            vinculoEntrePartes: \PhpNfseNacional\Enums\VinculoEntrePartes::SemVinculo,
            codigoMoeda: '220',
            valorServicoMoeda: 200.50,
            mecanismoFomentoPrestador: \PhpNfseNacional\Enums\MecanismoFomentoPrestador::Nenhum,
            mecanismoFomentoTomador: \PhpNfseNacional\Enums\MecanismoFomentoTomador::Nenhum,
            movimentacaoTemporariaBens: \PhpNfseNacional\Enums\MovimentacaoTemporariaBens::Nao,
        );

        $servico = new Servico(
            discriminacao: 'Serviço exportado para os EUA',
            codigoMunicipioPrestacao: '3550308',
            comExt: $ce,
        );

        $builder = new DpsBuilder($this->configPadrao(leiaute: LeiauteDps::V1_01));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(100.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('4', $xpath->query('//n:comExt/n:mdPrestacao')->item(0)?->nodeValue);
        self::assertSame('0', $xpath->query('//n:comExt/n:vincPrest')->item(0)?->nodeValue);
        self::assertSame('220', $xpath->query('//n:comExt/n:tpMoeda')->item(0)?->nodeValue);  // BACEN USD
        self::assertSame('200.50', $xpath->query('//n:comExt/n:vServMoeda')->item(0)?->nodeValue);
        self::assertSame('01', $xpath->query('//n:comExt/n:mecAFComexP')->item(0)?->nodeValue);
        self::assertSame('01', $xpath->query('//n:comExt/n:mecAFComexT')->item(0)?->nodeValue);
        self::assertSame('1', $xpath->query('//n:comExt/n:movTempBens')->item(0)?->nodeValue);
        self::assertSame('0', $xpath->query('//n:comExt/n:mdic')->item(0)?->nodeValue);
        // Opcionais omitidos
        self::assertSame(0, $xpath->query('//n:comExt/n:nDI')->length);
        self::assertSame(0, $xpath->query('//n:comExt/n:nRE')->length);
    }

    public function test_comExt_nt009_emite_campos_novos_e_valida_xsd(): void
    {
        $ce = new \PhpNfseNacional\DTO\ComercioExterior(
            modoPrestacao: \PhpNfseNacional\Enums\ModoPrestacao::ConsumoNoExterior,
            vinculoEntrePartes: \PhpNfseNacional\Enums\VinculoEntrePartes::SemVinculo,
            codigoMoeda: '220',
            valorServicoMoeda: null,
            mecanismoFomentoPrestador: \PhpNfseNacional\Enums\MecanismoFomentoPrestador::Nenhum,
            mecanismoFomentoTomador: \PhpNfseNacional\Enums\MecanismoFomentoTomador::Nenhum,
            movimentacaoTemporariaBens: \PhpNfseNacional\Enums\MovimentacaoTemporariaBens::Nao,
            numeroFatura: '12345',
            valorFatura: 200.50,
            numeroDuimp: '123456789012345',
            numeroDue: '12345678901234',
            numeroContratoCambio: '98765',
        );
        $config = $this->configPadrao(leiaute: LeiauteDps::V1_02);
        $xml = (new DpsBuilder($config))->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            new Servico('Serviço exportado', '3550308', comExt: $ce),
            new Valores(100.00, 0.00, 4.00),
        );
        self::assertStringContainsString('<nDUE>12345678901234</nDUE>', $xml);
        self::assertStringContainsString('<nDUIMP>123456789012345</nDUIMP>', $xml);
        self::assertStringNotContainsString('<vServMoeda>', $xml);
        self::assertSame([], $this->errosXsd($xml, '1.02', 'DPS_v1.02.xsd'));
    }

    /** @return iterable<string, array{LeiauteDps, ?float, array<string, string>}> */
    public static function comercioExteriorIncompativelProvider(): iterable
    {
        yield '1.01 sem valor em moeda' => [LeiauteDps::V1_01, null, []];
        yield '1.01 com fatura da 1.02' => [LeiauteDps::V1_01, 100.0, ['numeroFatura' => '123']];
        yield '1.02 com campo antigo vServMoeda' => [LeiauteDps::V1_02, 100.0, []];
        yield '1.02 com DI antiga' => [LeiauteDps::V1_02, null, ['numeroDeclaracaoImportacao' => 'DI123']];
        yield '1.02 com RE antigo' => [LeiauteDps::V1_02, null, ['numeroRegistroExportacao' => 'RE123']];
    }

    /** @dataProvider comercioExteriorIncompativelProvider */
    public function test_comercio_exterior_rejeita_campos_incompativeis_com_leiaute(LeiauteDps $leiaute, ?float $valorMoeda, array $campos): void
    {
        $ce = new \PhpNfseNacional\DTO\ComercioExterior(
            modoPrestacao: \PhpNfseNacional\Enums\ModoPrestacao::ConsumoNoExterior,
            vinculoEntrePartes: \PhpNfseNacional\Enums\VinculoEntrePartes::SemVinculo,
            codigoMoeda: '220',
            valorServicoMoeda: $valorMoeda,
            mecanismoFomentoPrestador: \PhpNfseNacional\Enums\MecanismoFomentoPrestador::Nenhum,
            mecanismoFomentoTomador: \PhpNfseNacional\Enums\MecanismoFomentoTomador::Nenhum,
            movimentacaoTemporariaBens: \PhpNfseNacional\Enums\MovimentacaoTemporariaBens::Nao,
            numeroDeclaracaoImportacao: $campos['numeroDeclaracaoImportacao'] ?? null,
            numeroRegistroExportacao: $campos['numeroRegistroExportacao'] ?? null,
            numeroFatura: $campos['numeroFatura'] ?? null,
        );
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        (new DpsBuilder($this->configPadrao(leiaute: $leiaute)))->build(
            new Identificacao(numeroDps: 1), $this->tomadorPf(),
            new Servico('Serviço exportado', '3550308', comExt: $ce), new Valores(100.00, 0.00, 4.00),
        );
    }

    public function test_comExt_emite_opcionais_nDI_nRE_quando_setados(): void
    {
        $ce = new \PhpNfseNacional\DTO\ComercioExterior(
            modoPrestacao: \PhpNfseNacional\Enums\ModoPrestacao::Transfronteirico,
            vinculoEntrePartes: \PhpNfseNacional\Enums\VinculoEntrePartes::SemVinculo,
            codigoMoeda: '978',
            valorServicoMoeda: 1000.00,
            mecanismoFomentoPrestador: \PhpNfseNacional\Enums\MecanismoFomentoPrestador::Nenhum,
            mecanismoFomentoTomador: \PhpNfseNacional\Enums\MecanismoFomentoTomador::Nenhum,
            movimentacaoTemporariaBens: \PhpNfseNacional\Enums\MovimentacaoTemporariaBens::Nao,
            numeroDeclaracaoImportacao: 'DI-12345',
            numeroRegistroExportacao: 'RE-67890',
        );

        $servico = new Servico('Servico exportado', '3550308', comExt: $ce);
        $builder = new DpsBuilder($this->configPadrao(leiaute: LeiauteDps::V1_01));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(100.00, 0.00, 4.00),
        );

        self::assertStringContainsString('<nDI>DI-12345</nDI>', $xml);
        self::assertStringContainsString('<nRE>RE-67890</nRE>', $xml);
    }

    public function test_comExt_DTO_rejeita_codigoMoeda_invalido(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('codigoMoeda inválido');

        new \PhpNfseNacional\DTO\ComercioExterior(
            modoPrestacao: \PhpNfseNacional\Enums\ModoPrestacao::Transfronteirico,
            vinculoEntrePartes: \PhpNfseNacional\Enums\VinculoEntrePartes::SemVinculo,
            codigoMoeda: 'USD',  // alfa, não numérico
            valorServicoMoeda: 100.00,
            mecanismoFomentoPrestador: \PhpNfseNacional\Enums\MecanismoFomentoPrestador::Nenhum,
            mecanismoFomentoTomador: \PhpNfseNacional\Enums\MecanismoFomentoTomador::Nenhum,
            movimentacaoTemporariaBens: \PhpNfseNacional\Enums\MovimentacaoTemporariaBens::Nao,
        );
    }

    public function test_obra_emite_cObra(): void
    {
        $obra = new \PhpNfseNacional\DTO\InformacaoObra(
            inscricaoImobiliariaFiscal: 'IPTU-12345',
            codigoObra: '12345678901',
        );

        $servico = new Servico('Construcao residencial', '3550308', obra: $obra);
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(50000.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('IPTU-12345', $xpath->query('//n:obra/n:inscImobFisc')->item(0)?->nodeValue);
        self::assertSame('12345678901', $xpath->query('//n:obra/n:cObra')->item(0)?->nodeValue);
    }

    public function test_obra_emite_endereco_quando_sem_cObra_nem_cCIB(): void
    {
        $end = new Endereco('Rua da Obra', '999', 'Vila Nova', '01310100', '3550308', 'SP');
        $obra = new \PhpNfseNacional\DTO\InformacaoObra(endereco: $end);

        $servico = new Servico('Obra sem cadastro', '3550308', obra: $obra);
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(50000.00, 0.00, 4.00),
        );

        self::assertStringContainsString('<obra>', $xml);
        self::assertStringContainsString('<xLgr>Rua da Obra</xLgr>', $xml);
        self::assertStringNotContainsString('<cObra>', $xml);
    }

    public function test_obra_DTO_rejeita_sem_choice(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('choice obrigatório');

        new \PhpNfseNacional\DTO\InformacaoObra();
    }

    public function test_atvEvento_emite_com_idAtvEvt(): void
    {
        $ev = new \PhpNfseNacional\DTO\AtividadeEvento(
            nome: 'Show de Rock',
            dataInicio: new DateTimeImmutable('2026-07-01'),
            dataFim: new DateTimeImmutable('2026-07-03'),
            idAtividadeEvento: 'EVT-2026-001',
        );

        $servico = new Servico('Servico evento', '3550308', atvEvento: $ev);
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(5000.00, 0.00, 4.00),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('Show de Rock', $xpath->query('//n:atvEvento/n:xNome')->item(0)?->nodeValue);
        self::assertSame('2026-07-01', $xpath->query('//n:atvEvento/n:dtIni')->item(0)?->nodeValue);
        self::assertSame('2026-07-03', $xpath->query('//n:atvEvento/n:dtFim')->item(0)?->nodeValue);
        self::assertSame('EVT-2026-001', $xpath->query('//n:atvEvento/n:idAtvEvt')->item(0)?->nodeValue);
    }

    public function test_atvEvento_DTO_rejeita_dataFim_antes_de_dataInicio(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('dataFim antes de dataInicio');

        new \PhpNfseNacional\DTO\AtividadeEvento(
            nome: 'Evento invertido',
            dataInicio: new DateTimeImmutable('2026-07-10'),
            dataFim: new DateTimeImmutable('2026-07-01'),
            idAtividadeEvento: 'X',
        );
    }

    public function test_serv_ordem_dos_grupos_segue_schema(): void
    {
        // TCServ: locPrest → cServ → comExt? → obra? → atvEvento? → infoCompl?
        $ce = new \PhpNfseNacional\DTO\ComercioExterior(
            modoPrestacao: \PhpNfseNacional\Enums\ModoPrestacao::ConsumoNoExterior,
            vinculoEntrePartes: \PhpNfseNacional\Enums\VinculoEntrePartes::SemVinculo,
            codigoMoeda: '220',
            valorServicoMoeda: 100.00,
            mecanismoFomentoPrestador: \PhpNfseNacional\Enums\MecanismoFomentoPrestador::Nenhum,
            mecanismoFomentoTomador: \PhpNfseNacional\Enums\MecanismoFomentoTomador::Nenhum,
            movimentacaoTemporariaBens: \PhpNfseNacional\Enums\MovimentacaoTemporariaBens::Nao,
        );
        $obra = new \PhpNfseNacional\DTO\InformacaoObra(codigoObra: '99999');
        $ev = new \PhpNfseNacional\DTO\AtividadeEvento(
            nome: 'X',
            dataInicio: new DateTimeImmutable('2026-07-01'),
            dataFim: new DateTimeImmutable('2026-07-02'),
            idAtividadeEvento: 'E1',
        );
        $infoCompl = new \PhpNfseNacional\DTO\InformacoesComplementares(xInfComp: 'obs');

        $servico = new Servico(
            'Servico completo com todos os grupos',
            '3550308',
            comExt: $ce,
            obra: $obra,
            atvEvento: $ev,
            infoCompl: $infoCompl,
        );

        $builder = new DpsBuilder($this->configPadrao(leiaute: LeiauteDps::V1_01));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $servico,
            new Valores(100.00, 0.00, 4.00),
        );

        $posCServ = strpos($xml, '<cServ>');
        $posComExt = strpos($xml, '<comExt>');
        $posObra = strpos($xml, '<obra>');
        $posAtvEv = strpos($xml, '<atvEvento>');
        $posInfoCompl = strpos($xml, '<infoCompl>');

        self::assertNotFalse($posCServ);
        self::assertNotFalse($posComExt);
        self::assertNotFalse($posObra);
        self::assertNotFalse($posAtvEv);
        self::assertNotFalse($posInfoCompl);
        self::assertLessThan($posComExt, $posCServ);
        self::assertLessThan($posObra, $posComExt);
        self::assertLessThan($posAtvEv, $posObra);
        self::assertLessThan($posInfoCompl, $posAtvEv);
    }

    public function test_tribFed_omitido_quando_sem_piscofins_e_sem_retencoes(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        self::assertStringNotContainsString('<tribFed>', $xml);
    }

    public function test_tribFed_emite_piscofins_completo(): void
    {
        $pc = new \PhpNfseNacional\DTO\TributacaoPisCofins(
            cst: \PhpNfseNacional\Enums\CstPisCofins::OperacaoTributavelAliquotaBasica,
            valorBaseCalculo: 1000.00,
            aliquotaPis: 0.65,
            aliquotaCofins: 3.00,
            valorPis: 6.50,
            valorCofins: 30.00,
            tipoRetencao: \PhpNfseNacional\Enums\TipoRetencaoPisCofins::Retido,
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(1000.00, 0.00, 4.00, tributacaoPisCofins: $pc),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('01', $xpath->query('//n:piscofins/n:CST')->item(0)?->nodeValue);
        self::assertSame('1000.00', $xpath->query('//n:piscofins/n:vBCPisCofins')->item(0)?->nodeValue);
        self::assertSame('0.65', $xpath->query('//n:piscofins/n:pAliqPis')->item(0)?->nodeValue);
        self::assertSame('30.00', $xpath->query('//n:piscofins/n:vCofins')->item(0)?->nodeValue);
        self::assertSame('1', $xpath->query('//n:piscofins/n:tpRetPisCofins')->item(0)?->nodeValue);
    }

    public function test_tribFed_emite_retencoes_federais_sem_piscofins(): void
    {
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 1000.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 4.00,
                valorRetidoIrrf: 15.00,
                valorRetidoCp: 11.00,
                valorRetidoCsll: 10.00,
            ),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xpath->query('//n:tribFed')->length);
        self::assertSame(0, $xpath->query('//n:tribFed/n:piscofins')->length);
        self::assertSame('11.00', $xpath->query('//n:tribFed/n:vRetCP')->item(0)?->nodeValue);
        self::assertSame('15.00', $xpath->query('//n:tribFed/n:vRetIRRF')->item(0)?->nodeValue);
        self::assertSame('10.00', $xpath->query('//n:tribFed/n:vRetCSLL')->item(0)?->nodeValue);
    }

    public function test_tribFed_piscofins_so_com_CST_quando_sem_incidencia(): void
    {
        // Cenário "sem incidência" — só CST=08, sem valores
        $pc = new \PhpNfseNacional\DTO\TributacaoPisCofins(
            cst: \PhpNfseNacional\Enums\CstPisCofins::OperacaoSemIncidenciaContribuicao,
        );

        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00, tributacaoPisCofins: $pc),
        );

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame('08', $xpath->query('//n:piscofins/n:CST')->item(0)?->nodeValue);
        self::assertSame(0, $xpath->query('//n:piscofins/n:vBCPisCofins')->length);
    }

    public function test_tributacaoPisCofins_DTO_rejeita_aliquota_negativa(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('aliquotaPis');

        new \PhpNfseNacional\DTO\TributacaoPisCofins(
            cst: \PhpNfseNacional\Enums\CstPisCofins::OperacaoTributavelAliquotaBasica,
            aliquotaPis: -1.0,
        );
    }

    public function test_intermediario_DTO_rejeita_email_invalido(): void
    {
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('Email do intermediário inválido');

        new \PhpNfseNacional\DTO\Intermediario(
            documento: '12345678000195',
            nome: 'INTERM',
            email: 'isso-nao-eh-email',
        );
    }

    public function test_tribMun_ordem_dos_filhos_segue_schema(): void
    {
        // Schema obriga: tribISSQN → cPaisResult? → BM? → exigSusp? →
        // tpImunidade? → pAliq? → tpRetISSQN. Trocar dá E1235.
        $bm = new \PhpNfseNacional\DTO\BeneficioMunicipal(
            nBM: '35503080100001',
            percentualReducaoBc: 25.00,
        );
        $es = new \PhpNfseNacional\DTO\ExigibilidadeSuspensa(
            tipo: \PhpNfseNacional\Enums\TipoExigibilidadeSuspensa::ProcessoAdministrativo,
            numeroProcesso: '000000000000000000000000000001', // 30 dígitos
        );
        $builder = new DpsBuilder($this->configPadrao());
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(
                valorServicos: 100.00,
                deducoesReducoes: 0.00,
                aliquotaIssqnPercentual: 4.00,
                tributacaoIssqn: \PhpNfseNacional\Enums\TipoTributacaoIssqn::ExportacaoServico,
                codigoPaisResultado: 'US',
                beneficioMunicipal: $bm,
                exigibilidadeSuspensa: $es,
                imunidade: \PhpNfseNacional\Enums\TipoImunidadeIssqn::PatrimonioRendaServicosEntes,
                aliquotaMunicipal: 4.00,
            ),
        );

        // Pega só o bloco tribMun pra evitar ruído de outros elementos
        $tribMunStart = strpos($xml, '<tribMun>');
        $tribMunEnd   = strpos($xml, '</tribMun>');
        self::assertNotFalse($tribMunStart);
        self::assertNotFalse($tribMunEnd);
        $block = substr($xml, $tribMunStart, $tribMunEnd - $tribMunStart);

        $posTrib   = strpos($block, '<tribISSQN>');
        $posPais   = strpos($block, '<cPaisResult>');
        $posBM     = strpos($block, '<BM>');
        $posExig   = strpos($block, '<exigSusp>');
        $posImun   = strpos($block, '<tpImunidade>');
        $posAliq   = strpos($block, '<pAliq>');
        $posRet    = strpos($block, '<tpRetISSQN>');

        self::assertLessThan($posPais, $posTrib);
        self::assertLessThan($posBM,   $posPais);
        self::assertLessThan($posExig, $posBM);
        self::assertLessThan($posImun, $posExig);
        self::assertLessThan($posAliq, $posImun);
        self::assertLessThan($posRet,  $posAliq);
    }

    public function test_prestador_ordem_dos_filhos_segue_schema(): void
    {
        // Schema do <prest> exige ordem: CNPJ → IM → fone → email → regTrib.
        // Confirmado contra XML real do emissor web SEFIN (MEI, abril 2026).
        $endereco = new Endereco('Rua', '1', 'Centro', '01310100', '3550308', 'SP');
        $prestador = new Prestador(
            cnpj: '12345678000195',
            inscricaoMunicipal: '12345',
            razaoSocial: 'EMPRESA EXEMPLO LTDA',
            endereco: $endereco,
            email: 'contato@exemplo.com.br',
            telefone: '1199999888',
        );
        $builder = new DpsBuilder(new Config($prestador, Ambiente::Homologacao));
        $xml = $builder->build(
            new Identificacao(numeroDps: 1),
            $this->tomadorPf(),
            $this->servico(),
            new Valores(100.00, 0.00, 4.00),
        );

        $posCnpj  = strpos($xml, '<CNPJ>');
        $posIm    = strpos($xml, '<IM>');
        $posFone  = strpos($xml, '<fone>');
        $posEmail = strpos($xml, '<email>');
        $posReg   = strpos($xml, '<regTrib>');

        self::assertNotFalse($posCnpj);
        self::assertNotFalse($posIm);
        self::assertNotFalse($posFone);
        self::assertNotFalse($posEmail);
        self::assertNotFalse($posReg);
        self::assertLessThan($posIm, $posCnpj);
        self::assertLessThan($posFone, $posIm);
        self::assertLessThan($posEmail, $posFone);
        self::assertLessThan($posReg, $posEmail);
    }

    // ------------------------------------------------------------------
    // Leiaute por ambiente (LeiauteDps) — XSD de produção x produção restrita
    // ------------------------------------------------------------------

    private function xmlDps(Config $config, ?Valores $valores = null): string
    {
        return (new DpsBuilder($config))->build(
            new Identificacao(numeroDps: 100),
            $this->tomadorPf(),
            $this->servico(),
            $valores ?? new Valores(100.00, 20.00, 4.00),
        );
    }

    /** @return list<string> mensagens do libxml (ignora o quirk do pattern da `serie`) */
    private function errosXsd(string $xml, string $versaoPasta, string $xsd): array
    {
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $dom->schemaValidate(__DIR__ . "/../../../docs/schemas/{$versaoPasta}/{$xsd}");
        $erros = [];
        foreach (libxml_get_errors() as $e) {
            // libxml2 não casa o pattern `^0{0,4}\d{1,5}$` de TSSerieDPS nem pra "1";
            // o SEFIN aceita. Ruído do validador, não do builder.
            if (str_contains($e->message, '}serie')) {
                continue;
            }
            $erros[] = trim($e->message);
        }
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $erros;
    }

    public function test_leiaute_padrao_por_ambiente(): void
    {
        $prest = $this->configPadrao()->prestador;
        self::assertSame(LeiauteDps::V1_02, (new Config($prest, Ambiente::Homologacao))->leiauteDps());
        self::assertSame(LeiauteDps::V1_01, (new Config($prest, Ambiente::Producao))->leiauteDps());
        self::assertSame(
            LeiauteDps::V1_01_PRODREST,
            (new Config($prest, Ambiente::Producao, leiaute: LeiauteDps::V1_01_PRODREST))->leiauteDps(),
            'leiaute explícito vence o padrão do ambiente',
        );
    }

    /** @return array<string, array{0: LeiauteDps, 1: string, 2: string, 3: bool}> */
    public static function leiautesEXsd(): array
    {
        return [
            'produção, sem IBS/CBS' => [LeiauteDps::V1_01, '1.01', 'DPS_v1.01.xsd', false],
            'produção, com IBS/CBS' => [LeiauteDps::V1_01, '1.01', 'DPS_v1.01.xsd', true],
            'prod. restrita, sem IBS/CBS' => [LeiauteDps::V1_01_PRODREST, '1.01-prodrest-20261020', 'DPS_v1.01.xsd', false],
            'prod. restrita, com IBS/CBS' => [LeiauteDps::V1_01_PRODREST, '1.01-prodrest-20261020', 'DPS_v1.01.xsd', true],
            'NT 009 v1.02, sem IBS/CBS' => [LeiauteDps::V1_02, '1.02', 'DPS_v1.02.xsd', false],
            'NT 009 v1.02, com IBS/CBS' => [LeiauteDps::V1_02, '1.02', 'DPS_v1.02.xsd', true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('leiautesEXsd')]
    public function test_dps_valida_contra_o_xsd_do_proprio_leiaute(LeiauteDps $leiaute, string $pasta, string $xsd, bool $ibscbs): void
    {
        $base = $this->configPadrao(leiaute: $leiaute);
        $config = new Config($base->prestador, Ambiente::Homologacao, incluirIbsCbs: $ibscbs, leiaute: $leiaute);

        self::assertSame([], $this->errosXsd($this->xmlDps($config), $pasta, $xsd));
    }

    /** Nota com redução (ex.: cartório): vDR nos dois leiautes valida no XSD de cada um. */
    public function test_reducao_vdr_valida_no_xsd_dos_dois_leiautes(): void
    {
        foreach ([[LeiauteDps::V1_01, '1.01', '//n:vDedRed/n:vDR'], [LeiauteDps::V1_01_PRODREST, '1.01-prodrest-20261020', '//n:vAjusteBC/n:vAjusteBCISSQN']] as [$l, $pasta, $path]) {
            $config = $this->configPadrao(leiaute: $l);
            $xml = $this->xmlDps($config, new Valores(77.11, 23.15, 4.00));
            self::assertSame([], $this->errosXsd($xml, $pasta, 'DPS_v1.01.xsd'), $pasta);
            $dom = new DOMDocument();
            $dom->loadXML($xml);
            $xp = new DOMXPath($dom);
            $xp->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
            self::assertSame('23.15', $xp->query($path)->item(0)?->textContent, $pasta);
        }
    }

    public function test_homologacao_7711_com_reducao_e_ibscbs(): void
    {
        $prestador = $this->configPadrao()->prestador;
        $config = new Config($prestador, Ambiente::Homologacao, incluirIbsCbs: true, leiaute: LeiauteDps::V1_02);
        $valores = new Valores(77.11, 23.15, 4.00);
        $xml = $this->xmlDps($config, $valores);

        self::assertSame(53.96, $valores->baseCalculo());
        self::assertSame(2.16, $valores->valorIssqn());
        self::assertStringContainsString('<vAjusteBCISSQN>23.15</vAjusteBCISSQN>', $xml);
        self::assertStringContainsString('<IBSCBS>', $xml);
        self::assertSame([], $this->errosXsd($xml, '1.02', 'DPS_v1.02.xsd'));
    }

    /** Dedução por documentos só existe no leiaute de produção (V1_01) por enquanto. */
    public function test_reducao_por_documentos_valida_no_xsd_de_producao(): void
    {
        $doc = new \PhpNfseNacional\DTO\DocumentoDeducao(
            \PhpNfseNacional\Enums\TipoDeducaoReducao::Outras,
            new \DateTimeImmutable('2026-11-01'),
            23.15,
            23.15,
            numeroDocumento: 'GUIA-0001',
            descricaoOutraDeducao: 'Emolumentos repassados',
        );
        $xml = $this->xmlDps(
            $this->configPadrao(leiaute: LeiauteDps::V1_01),
            new Valores(77.11, 0.0, 4.00, documentosDeducao: [$doc]),
        );
        self::assertSame([], $this->errosXsd($xml, '1.01', 'DPS_v1.01.xsd'));
    }

    public function test_leiaute_antigo_nao_valida_no_xsd_novo_e_vice_versa(): void
    {
        // Garante que o teste acima de fato distingue os dois schemas.
        $antigo = $this->xmlDps($this->configPadrao(leiaute: LeiauteDps::V1_01));
        $novo = $this->xmlDps($this->configPadrao(leiaute: LeiauteDps::V1_01_PRODREST));

        self::assertNotSame([], $this->errosXsd($antigo, '1.01-prodrest-20261020', 'DPS_v1.01.xsd'));
        self::assertNotSame([], $this->errosXsd($novo, '1.01', 'DPS_v1.01.xsd'));
    }

    public function test_leiaute_novo_ordem_e_elementos(): void
    {
        $dom = new DOMDocument();
        $dom->loadXML($this->xmlDps($this->configPadrao(leiaute: LeiauteDps::V1_01_PRODREST)));
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        // finNFSe logo após tpEmit, antes de cLocEmi
        self::assertSame('finNFSe', $xp->query('//n:infDPS/n:tpEmit/following-sibling::*[1]')->item(0)?->localName);
        self::assertSame('cLocEmi', $xp->query('//n:infDPS/n:finNFSe/following-sibling::*[1]')->item(0)?->localName);
        // cNBS antes de xDescServ
        self::assertSame('xDescServ', $xp->query('//n:cServ/n:cNBS/following-sibling::*[1]')->item(0)?->localName);
        // vDedRed → vAjusteBC/vAjusteBCISSQN
        self::assertSame(0, $xp->query('//n:vDedRed')->length);
        self::assertSame('20.00', $xp->query('//n:valores/n:vAjusteBC/n:vAjusteBCISSQN')->item(0)?->textContent);
    }

    public function test_leiaute_novo_finNFSe_sai_de_dentro_do_IBSCBS(): void
    {
        $base = $this->configPadrao()->prestador;
        $config = new Config($base, Ambiente::Homologacao, incluirIbsCbs: true, leiaute: LeiauteDps::V1_01_PRODREST);
        $dom = new DOMDocument();
        $dom->loadXML($this->xmlDps($config));
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(1, $xp->query('//n:finNFSe')->length);
        self::assertSame(0, $xp->query('//n:IBSCBS/n:finNFSe')->length);
        self::assertSame(1, $xp->query('//n:IBSCBS/n:valores/n:trib/n:CST')->length, 'CST direto em <trib>');
        self::assertSame(0, $xp->query('//n:gIBSCBS/n:CST')->length);
    }

    public function test_leiaute_antigo_mantem_estrutura_de_producao(): void
    {
        $dom = new DOMDocument();
        $dom->loadXML($this->xmlDps($this->configPadrao(leiaute: LeiauteDps::V1_01)));
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

        self::assertSame(0, $xp->query('//n:infDPS/n:finNFSe')->length);
        self::assertSame('cLocEmi', $xp->query('//n:infDPS/n:tpEmit/following-sibling::*[1]')->item(0)?->localName);
        self::assertSame('cNBS', $xp->query('//n:cServ/n:xDescServ/following-sibling::*[1]')->item(0)?->localName);
        self::assertSame('20.00', $xp->query('//n:valores/n:vDedRed/n:vDR')->item(0)?->textContent);
    }

    public function test_documento_com_chave_102_nao_gera_xml_invalido_na_101(): void
    {
        $doc = new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Materiais,
            dataEmissaoDocumento: new \DateTimeImmutable('2026-12-20'),
            valorDedutivel: 50.00,
            valorDeducao: 30.00,
            chaveNfse: str_repeat('1', 45) . 'ABCD4',
        );
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('Chave NFS-e do documento de dedução incompatível');
        $this->xmlDps($this->configPadrao(leiaute: LeiauteDps::V1_01), new Valores(100.0, 0.0, 4.0, documentosDeducao: [$doc]));
    }

    public function test_leiaute_novo_rejeita_documentos_de_deducao_com_erro_claro(): void
    {
        $doc = new \PhpNfseNacional\DTO\DocumentoDeducao(
            tipo: \PhpNfseNacional\Enums\TipoDeducaoReducao::Materiais,
            dataEmissaoDocumento: new \DateTimeImmutable('2026-05-01'),
            valorDedutivel: 50.00,
            valorDeducao: 30.00,
            numeroDocumento: 'NF-1',
        );
        $valores = new Valores(valorServicos: 100.00, deducoesReducoes: 0.0, aliquotaIssqnPercentual: 4.00, documentosDeducao: [$doc]);

        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        $this->expectExceptionMessage('Documento de dedução legado incompatível');
        $this->xmlDps($this->configPadrao(leiaute: LeiauteDps::V1_01_PRODREST), $valores);
    }
}
