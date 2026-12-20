<?php

declare(strict_types=1);

namespace PhpNfseNacional\Tests\Unit\Services;

use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PhpNfseNacional\Certificate\Certificate;
use PhpNfseNacional\Config;
use PhpNfseNacional\DTO\Endereco;
use PhpNfseNacional\DTO\Prestador;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;
use PhpNfseNacional\NFSe;
use PHPUnit\Framework\TestCase;

final class Leiaute102ServiceTest extends TestCase
{
    public function test_facade_preserva_chave_alfanumerica_e_usa_rotas_corretas(): void
    {
        $chave = '355030822' . '12345678000195' . str_repeat('1', 22) . 'ABCD4';
        $entrada = ' ' . strtolower(substr($chave, 0, 25)) . '-' . strtolower(substr($chave, 25)) . ' ';
        $json = json_encode(['chaveAcesso' => $chave, 'tipoAmbiente' => 1, 'nfseXmlGZipB64' => base64_encode(gzencode('<NFSe/>') ?: '')]);
        self::assertNotFalse($json);
        $xml = '<NFSe>teste</NFSe>';
        $mock = new MockHandler([
            new Response(200, [], $json), new Response(200, [], $json), new Response(200, [], $json),
            new Response(200, [], $xml), new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.4'),
            new Response(200, [], '{"LoteDFe":[]}'),
        ]);
        $historico = [];
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($historico));
        $prestador = new Prestador('12345678000195', '12345', 'EMPRESA EXEMPLO', new Endereco('Rua Exemplo', '100', 'Centro', '01310100', '3550308', 'SP'));
        $cert = new Certificate('DUMMY', 'DUMMY', new DateTimeImmutable('+1 year'), '12345678000195', 'TESTE');
        $nfse = NFSe::create(new Config($prestador, Ambiente::Producao, leiaute: LeiauteDps::V1_02), $cert, new Client(['handler' => $stack]));
        self::assertSame($chave, $nfse->consultar($entrada)->chaveAcesso);
        $nfse->consultarDps($entrada);
        $nfse->consultarEventos($entrada);
        self::assertSame($xml, $nfse->baixarXml($entrada));
        self::assertSame('%PDF-1.4', $nfse->baixarPdf($entrada));
        self::assertSame([], $nfse->listarEventos($entrada));
        $urls = array_map(static fn (array $item): string => (string) $item['request']->getUri(), $historico);
        self::assertSame([
            'https://sefin.nfse.gov.br/v2/nfse/' . $chave,
            'https://sefin.nfse.gov.br/v2/dps/' . $chave,
            'https://sefin.nfse.gov.br/v2/nfse/' . $chave . '/eventos',
            'https://sefin.nfse.gov.br/v2/nfse/' . $chave,
            'https://adn.nfse.gov.br/danfse/' . $chave,
            'https://adn.nfse.gov.br/contribuintes/NFSe/' . $chave . '/Eventos',
        ], $urls);
    }
}
