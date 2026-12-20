<?php

declare(strict_types=1);

namespace PhpNfseNacional\Tests\Unit\Dps;

use DOMDocument;
use PhpNfseNacional\Config;
use PhpNfseNacional\Dps\EventoAnulacaoRejeicao;
use PhpNfseNacional\Dps\EventoBuilder;
use PhpNfseNacional\Dps\EventoCancelamento;
use PhpNfseNacional\Dps\EventoConfirmacao;
use PhpNfseNacional\Dps\EventoRejeicao;
use PhpNfseNacional\Dps\EventoSubstituicao;
use PhpNfseNacional\DTO\Endereco;
use PhpNfseNacional\DTO\MotivoCancelamento;
use PhpNfseNacional\DTO\MotivoRejeicao;
use PhpNfseNacional\DTO\MotivoSubstituicao;
use PhpNfseNacional\DTO\Prestador;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\AutorManifestacao;
use PhpNfseNacional\Enums\LeiauteDps;
use PHPUnit\Framework\TestCase;

final class Leiaute102Test extends TestCase
{
    /** @return iterable<string, array{LeiauteDps, string}> */
    public static function eventosProvider(): iterable
    {
        foreach ([LeiauteDps::V1_01, LeiauteDps::V1_02] as $leiaute) {
            foreach (['cancelar', 'substituir', 'anular', 'confirmar0', 'confirmar1', 'confirmar2', 'rejeitar0', 'rejeitar1', 'rejeitar2'] as $tipo) {
                yield $leiaute->value . '-' . $tipo => [$leiaute, $tipo];
            }
        }
    }

    /** @dataProvider eventosProvider */
    public function test_todos_os_eventos_validam_no_xsd_do_leiaute(LeiauteDps $leiaute, string $tipo): void
    {
        $chave = $leiaute === LeiauteDps::V1_02
            ? '355030822' . '12ABCDEF000195' . str_repeat('1', 22) . 'ABCD4'
            : str_repeat('1', 50);
        $motivo = 'Teste de evento com motivo A & B';
        $autores = AutorManifestacao::cases();
        $evento = match (true) {
            $tipo === 'cancelar' => new EventoCancelamento($chave, MotivoCancelamento::Outros, $motivo),
            $tipo === 'substituir' => new EventoSubstituicao($chave, substr($chave, 0, 49) . '9', MotivoSubstituicao::Outros, $motivo),
            $tipo === 'anular' => new EventoAnulacaoRejeicao($chave, '12345678909', 'PRE' . $chave . '203206', $motivo),
            str_starts_with($tipo, 'confirmar') => new EventoConfirmacao($chave, $autores[(int) substr($tipo, -1)]),
            default => new EventoRejeicao($chave, $autores[(int) substr($tipo, -1)], MotivoRejeicao::Outros, $motivo),
        };
        $prestador = new Prestador('12345678000195', '12345', 'EMPRESA EXEMPLO', new Endereco('Rua Exemplo', '100', 'Centro', '01310100', '3550308', 'SP'));
        $xml = (new EventoBuilder(new Config($prestador, Ambiente::Homologacao, leiaute: $leiaute)))->build($evento);
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($xml));
        $anterior = libxml_use_internal_errors(true);
        try {
            libxml_clear_errors();
            $valido = $dom->schemaValidate(__DIR__ . '/../../../docs/schemas/' . $leiaute->value . '/pedRegEvento_v' . $leiaute->versaoXml() . '.xsd');
            $erros = array_map(static fn (\LibXMLError $erro): string => trim($erro->message), libxml_get_errors());
            self::assertTrue($valido, implode("\n", $erros));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        if ($tipo === 'anular') {
            $referencia = $dom->getElementsByTagName('idEvManifRej')->item(0)?->nodeValue;
            self::assertSame($chave . '203206' . ($leiaute === LeiauteDps::V1_01 ? '001' : ''), $referencia);
        }
    }

    public function test_evento_102_nao_e_enviado_com_config_101(): void
    {
        $prestador = new Prestador('12345678000195', '12345', 'EMPRESA EXEMPLO', new Endereco('Rua Exemplo', '100', 'Centro', '01310100', '3550308', 'SP'));
        $evento = new EventoCancelamento(str_repeat('1', 45) . 'ABCD4', MotivoCancelamento::Outros, 'Motivo válido para o cancelamento');
        $this->expectException(\PhpNfseNacional\Exceptions\ValidationException::class);
        (new EventoBuilder(new Config($prestador, Ambiente::Producao, leiaute: LeiauteDps::V1_01)))->build($evento);
    }

    public function test_anulacao_aceita_referencia_de_56_caracteres_da_102(): void
    {
        $chave = str_repeat('1', 45) . 'ABCD4';
        $evento = new EventoAnulacaoRejeicao($chave, '12345678909', $chave . '203206', 'Rejeição efetuada por engano');
        self::assertSame($chave . '203206001', $evento->idEvManifRej);
    }
}
