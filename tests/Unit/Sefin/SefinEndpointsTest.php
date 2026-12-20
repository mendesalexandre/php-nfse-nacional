<?php

declare(strict_types=1);

namespace PhpNfseNacional\Tests\Unit\Sefin;

use PhpNfseNacional\DTO\EndpointPersonalizado;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;
use PhpNfseNacional\Sefin\SefinEndpoints;
use PHPUnit\Framework\TestCase;

final class SefinEndpointsTest extends TestCase
{
    public function test_homologacao_aponta_para_producao_restrita(): void
    {
        $ep = new SefinEndpoints(Ambiente::Homologacao);
        self::assertStringContainsString('producaorestrita', $ep->baseUrl());
        self::assertStringContainsString('producaorestrita', $ep->adnBaseUrl());
    }

    public function test_producao_aponta_para_url_oficial(): void
    {
        $ep = new SefinEndpoints(Ambiente::Producao);
        self::assertStringContainsString('sefin.nfse.gov.br', $ep->baseUrl());
        self::assertStringContainsString('adn.nfse.gov.br', $ep->adnBaseUrl());
    }

    public function test_nt009_usa_v2_apenas_na_sefin(): void
    {
        $ep = new SefinEndpoints(Ambiente::Producao, leiaute: LeiauteDps::V1_02);
        self::assertSame('https://sefin.nfse.gov.br/v2/nfse', $ep->enviarDps());
        self::assertSame('https://adn.nfse.gov.br', $ep->adnBaseUrl());
    }

    public function test_enviarDps_path_correto(): void
    {
        $ep = new SefinEndpoints(Ambiente::Homologacao);
        self::assertStringEndsWith('/nfse', $ep->enviarDps());
    }

    public function test_downloadDanfse_usa_adn(): void
    {
        $ep = new SefinEndpoints(Ambiente::Homologacao);
        $chave = str_repeat('1', 50);
        $url = $ep->downloadDanfse($chave);
        self::assertStringContainsString('adn.producaorestrita', $url);
        self::assertStringEndsWith('/danfse/' . $chave, $url);
    }

    public function test_sincronizarDfe_inclui_cnpj_e_lote(): void
    {
        $ep = new SefinEndpoints(Ambiente::Homologacao);
        $url = $ep->sincronizarDfe(42, '12345678000195', lote: true);
        self::assertStringContainsString('/contribuintes/DFe/42', $url);
        self::assertStringContainsString('cnpjConsulta=12345678000195', $url);
        self::assertStringContainsString('lote=true', $url);
    }

    public function test_sincronizarDfe_lote_false(): void
    {
        $ep = new SefinEndpoints(Ambiente::Homologacao);
        $url = $ep->sincronizarDfe(0, '12345678000195', lote: false);
        self::assertStringContainsString('lote=false', $url);
    }

    public function test_listarEventosNfse_path_correto(): void
    {
        $ep = new SefinEndpoints(Ambiente::Producao);
        $chave = str_repeat('5', 50);
        $url = $ep->listarEventosNfse($chave);
        self::assertStringContainsString('adn.nfse.gov.br', $url);
        self::assertStringEndsWith('/contribuintes/NFSe/' . $chave . '/Eventos', $url);
    }

    public function test_endpointPersonalizado_sobrescreve_baseUrl(): void
    {
        // Município que segue o leiaute nacional mas hospeda infraestrutura
        // própria (ex: Catanduva/SP, achado comparando com outro SDK).
        $custom = new EndpointPersonalizado(
            producao: 'https://164.152.60.237/nota/nacional',
            homologacao: 'https://catanduva.prefeitura.rlz.com.br/nota/nacional',
        );

        $epProd = new SefinEndpoints(Ambiente::Producao, $custom);
        self::assertSame('https://164.152.60.237/nota/nacional/nfse', $epProd->enviarDps());

        $epHomol = new SefinEndpoints(Ambiente::Homologacao, $custom);
        self::assertStringStartsWith('https://catanduva.prefeitura.rlz.com.br/nota/nacional', $epHomol->baseUrl());
    }

    public function test_endpointPersonalizado_nao_afeta_adn(): void
    {
        // ADN é infraestrutura nacional compartilhada — município não
        // replica isso, mesmo hospedando o SEFIN próprio.
        $custom = new EndpointPersonalizado(
            producao: 'https://164.152.60.237/nota/nacional',
            homologacao: 'https://catanduva.prefeitura.rlz.com.br/nota/nacional',
        );

        $ep = new SefinEndpoints(Ambiente::Producao, $custom);
        self::assertStringContainsString('adn.nfse.gov.br', $ep->adnBaseUrl());
    }

    public function test_parametros_municipais_usam_o_adn_do_ambiente(): void
    {
        $hom = new SefinEndpoints(Ambiente::Homologacao);
        $prod = new SefinEndpoints(Ambiente::Producao);

        self::assertSame(
            'https://adn.producaorestrita.nfse.gov.br/parametrizacao/3550308/convenio',
            $hom->parametrosConvenio('3550308'),
        );
        self::assertSame(
            'https://adn.nfse.gov.br/parametrizacao/3550308/21.01.01.000/11-13-2026/aliquota',
            $prod->parametrosAliquota('3550308', '21.01.01.000', '11-13-2026'),
        );
    }
}
