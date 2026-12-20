<?php

declare(strict_types=1);

namespace PhpNfseNacional\Tests\Unit\DTO;

use Closure;
use DateTimeImmutable;
use DOMDocument;
use PhpNfseNacional\DTO as DTO;
use PhpNfseNacional\Enums as Enums;
use PhpNfseNacional\Exceptions\ValidationException;
use PHPUnit\Framework\TestCase;

final class RtcDtoTest extends TestCase
{
    /** @return iterable<string, array{Closure}> */
    public static function invalidosProvider(): iterable
    {
        yield 'documento nacional sem descrição de Outro' => [static fn () => new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Outro, 'REF1')];
        yield 'NFS-e curta' => [static fn () => new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Nfse, '123')];
        yield 'NF-e curta' => [static fn () => new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Nfe, '123')];
        yield 'município inválido' => [static fn () => new DTO\DocumentoFiscalOutro('123', '1', 'Documento')];
        yield 'documento sem número' => [static fn () => new DTO\DocumentoNaoFiscal('', 'Documento')];
        yield 'descrição longa' => [static fn () => new DTO\DocumentoNaoFiscal('1', str_repeat('A', 256))];
        yield 'fornecedor sem identificação' => [static fn () => new DTO\Fornecedor()];
        yield 'fornecedor com duas identificações' => [static fn () => new DTO\Fornecedor('12345678909', nif: 'EXT1')];
        yield 'motivo NIF inválido' => [static fn () => new DTO\Fornecedor(motivoAusenciaNif: 3)];
        yield 'CAEPF inválido' => [static fn () => new DTO\Fornecedor('12345678909', caepf: '1')];
        yield 'email inválido' => [static fn () => new DTO\Fornecedor('12345678909', email: 'email')];
        yield 'ajuste maior que documento' => [static fn () => new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::Materiais, 10.0, 11.0, new DTO\DocumentoNaoFiscal('1', 'Recibo'))];
        yield 'outro ajuste sem descrição' => [static fn () => new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::OutrosReembolsos, 10.0, 1.0, new DTO\DocumentoNaoFiscal('1', 'Recibo'))];
        yield 'competência posterior à emissão' => [static fn () => new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::Materiais, 10.0, 1.0, new DTO\DocumentoNaoFiscal('1', 'Recibo'), dataEmissao: new DateTimeImmutable('2026-01-01'), dataCompetencia: new DateTimeImmutable('2026-02-01'))];
        yield 'unidade sem identificação' => [static fn () => new DTO\UnidadeImobiliaria()];
        yield 'unidade com duas identificações' => [static fn () => new DTO\UnidadeImobiliaria('ABC12345', new DTO\EnderecoImovel('01310100', 'Rua', '10'))];
        yield 'CIB curto' => [static fn () => new DTO\UnidadeImobiliaria('ABC')];
        yield 'CEP curto' => [static fn () => new DTO\EnderecoImovel('123', 'Rua', '10')];
        yield 'ajuste locação sem descrição' => [static fn () => new DTO\AjusteLocacaoImovel(Enums\TipoAjusteLocacaoImovel::OutrasParcelas, 1.0)];
        yield 'percentual maior que 100' => [static fn () => new DTO\LocacaoImovel(100.01, 1000.0)];
        yield 'percentual não finito' => [static fn () => new DTO\LocacaoImovel(NAN, 1000.0)];
        yield 'valor negativo' => [static fn () => new DTO\LocacaoImovel(100.0, -1.0)];
        yield 'valor infinito' => [static fn () => new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::CondominioOrdinario, INF)];
        yield 'valor NaN' => [static fn () => new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Condicionado, 'Desconto', NAN)];
        yield 'valor excede XSD' => [static fn () => new DTO\AjusteLocacaoImovel(Enums\TipoAjusteLocacaoImovel::Tributos, 1e15)];
        yield 'NCM curto' => [static fn () => new DTO\BemMovel('123', 'Bem móvel', 1)];
        yield 'quantidade zero' => [static fn () => new DTO\BemMovel('84713012', 'Bem móvel', 0)];
        yield 'quantidade acima do XSD' => [static fn () => new DTO\BemMovel('84713012', 'Bem móvel', 1000)];
        yield 'outra cobrança sem descrição' => [static fn () => new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::Outra, 1.0)];
        yield 'outro detalhe sem descrição' => [static fn () => new DTO\DetalheCobrancaCondominio(Enums\TipoDetalheCobrancaCondominio::Outro, 1.0)];
        yield 'condomínio sem cobranças' => [static fn () => new DTO\Condominio(new DateTimeImmutable(), [])];
        yield 'tipo incorreto na coleção' => [static fn () => new DTO\Imovel('3550308', unidades: ['inválido'])];
        yield 'unidades acima de 99' => [static fn () => new DTO\Imovel('3550308', unidades: array_fill(0, 100, new DTO\UnidadeImobiliaria('ABC12345')))];
        yield 'ajustes acima de 10' => [static fn () => new DTO\UnidadeImobiliaria('ABC12345', ajustes: array_fill(0, 11, new DTO\AjusteLocacaoImovel(Enums\TipoAjusteLocacaoImovel::Tributos, 1.0)))];
        yield 'detalhes acima de 20' => [static fn () => new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::CondominioOrdinario, 1.0, detalhes: array_fill(0, 21, new DTO\DetalheCobrancaCondominio(Enums\TipoDetalheCobrancaCondominio::CondominioComumFixo, 1.0)))];
        yield 'descontos acima de 10' => [static fn () => new DTO\Condominio(new DateTimeImmutable(), [new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::CondominioOrdinario, 10.0)], array_fill(0, 11, new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Condicionado, 'Desconto', 1.0)))];
        yield 'cobrança duplicada' => [static fn () => new DTO\Condominio(new DateTimeImmutable(), array_fill(0, 2, new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::CondominioOrdinario, 1.0)))];
        yield 'documentos acima de 1000' => [static fn () => new DTO\Valores(100.0, 0.0, 0.0, documentosAjusteBc: array_fill(0, 1001, new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::Materiais, 1.0, 1.0, new DTO\DocumentoNaoFiscal('1', 'Recibo'))))];
        yield 'bens acima de 1000' => [static fn () => new DTO\Servico('Operação de teste', '3550308', bensMoveis: array_fill(0, 1001, new DTO\BemMovel('84713012', 'Computador', 1)))];
    }

    public function test_listas_aceitam_limites_inclusivos_e_valores_opcionais_zero(): void
    {
        $ajuste = new DTO\AjusteLocacaoImovel(Enums\TipoAjusteLocacaoImovel::Tributos, 0.0);
        $unidade = new DTO\UnidadeImobiliaria('abc12345', ajustes: array_fill(0, 10, $ajuste));
        self::assertSame('ABC12345', $unidade->codigoCib);
        self::assertCount(10, $unidade->ajustes);
        self::assertCount(99, (new DTO\Imovel('3550308', unidades: array_fill(0, 99, $unidade)))->unidades);
        $cobranca = new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::Outra, 0.0, 'Cobrança de teste', array_fill(0, 20, new DTO\DetalheCobrancaCondominio(Enums\TipoDetalheCobrancaCondominio::Outro, 0.0, 'Detalhe de teste')));
        $condominio = new DTO\Condominio(new DateTimeImmutable(), array_fill(0, 20, $cobranca), array_fill(0, 10, new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Condicionado, 'Desconto', 0.0)));
        self::assertCount(20, $condominio->cobrancas);
        self::assertCount(20, $cobranca->detalhes);
        self::assertCount(10, $condominio->descontos);
        self::assertSame(0.0, (new DTO\LocacaoImovel(0.0, 1000.0))->valorProporcional());
    }

    public function test_rejeita_mistura_de_documentos_legados_e_102(): void
    {
        $legado = new DTO\DocumentoDeducao(Enums\TipoDeducaoReducao::Materiais, new DateTimeImmutable(), 10.0, 1.0, numeroDocumento: 'LEGADO1');
        $novo = new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::Materiais, 10.0, 1.0, new DTO\DocumentoNaoFiscal('NOVO1', 'Recibo'));
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('não podem coexistir');
        new DTO\Valores(100.0, 0.0, 4.0, documentosDeducao: [$legado], documentosAjusteBc: [$novo]);
    }

    /** @dataProvider invalidosProvider */
    public function test_rejeita_dados_invalidos_antes_de_gerar_xml(Closure $criar): void
    {
        $this->expectException(ValidationException::class);
        $criar();
    }

    public function test_totais_explicitos_preservam_proporcao_e_tipos_de_desconto(): void
    {
        $locacao = new DTO\LocacaoImovel(25.0, 1000.0, 40.0, 20.0);
        self::assertSame(250.0, $locacao->valorProporcional());
        self::assertSame(10.0, $locacao->descontoIncondicionadoProporcional());
        self::assertSame(5.0, $locacao->descontoCondicionadoProporcional());
        $condominio = new DTO\Condominio(new DateTimeImmutable('2026-12-20'), [
            new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::Outra, 80.0, 'Cobrança A'),
            new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::Outra, 20.0, 'Cobrança B'),
        ], [new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Incondicionado, 'Desconto A', 10.0), new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Condicionado, 'Desconto B', 5.0)]);
        self::assertSame(100.0, $condominio->valorTotal());
        self::assertSame(10.0, $condominio->descontoIncondicionado());
        self::assertSame(5.0, $condominio->descontoCondicionado());
        self::assertSame(90.0, (new DTO\Valores(100.0, 0.0, 4.0, descontoIncondicionado: 10.0, descontoCondicionado: 5.0))->baseCalculo());
    }

    public function test_helpers_calculam_sobre_os_valores_arredondados_do_xml(): void
    {
        $locacao = new DTO\LocacaoImovel(33.335, 150.005);
        self::assertSame(50.01, $locacao->valorProporcional());
        $condominio = new DTO\Condominio(new DateTimeImmutable(), [
            new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::Outra, 0.005, 'Cobrança A'),
            new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::Outra, 0.005, 'Cobrança B'),
        ], [
            new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Incondicionado, 'Desconto A', 0.005),
            new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Incondicionado, 'Desconto B', 0.005),
        ]);
        self::assertSame(0.02, $condominio->valorTotal());
        self::assertSame(0.02, $condominio->descontoIncondicionado());
    }

    public function test_enums_reproduzem_os_dominios_do_xsd_oficial(): void
    {
        $schema = new DOMDocument();
        self::assertTrue($schema->load(__DIR__ . '/../../../docs/schemas/1.02/tiposSimples_v1.02.xsd'));
        $xp = new \DOMXPath($schema);
        $xp->registerNamespace('xs', 'http://www.w3.org/2001/XMLSchema');
        foreach ([Enums\TipoAjusteBc::class => 'TSRTCTpAjusteBC', Enums\TipoDocumentoNacional::class => 'TSRTCTipoChaveDFe', Enums\TipoAjusteLocacaoImovel::class => 'TSAjusteBCLocImoveis', Enums\TipoCobrancaCondominio::class => 'TSRTCTpCobranca', Enums\TipoDetalheCobrancaCondominio::class => 'TSRTCTpDetCobranca', Enums\TipoDescontoCondominio::class => 'TSRTCTpDesconto'] as $enum => $tipo) {
            $esperados = [];
            foreach ($xp->query("//xs:simpleType[@name='{$tipo}']//xs:enumeration/@value") as $valor) {
                $esperados[] = $valor->nodeValue;
            }
            $valores = array_map(static fn (\BackedEnum $caso): string => (string) $caso->value, $enum::cases());
            sort($esperados);
            sort($valores);
            self::assertSame($esperados, $valores, $enum);
        }
    }
}
