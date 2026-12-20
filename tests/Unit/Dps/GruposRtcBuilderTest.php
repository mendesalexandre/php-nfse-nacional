<?php

declare(strict_types=1);

namespace PhpNfseNacional\Tests\Unit\Dps;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use PhpNfseNacional\Config;
use PhpNfseNacional\Dps\DpsBuilder;
use PhpNfseNacional\DTO as DTO;
use PhpNfseNacional\Enums as Enums;
use PhpNfseNacional\Exceptions\ValidationException;
use PHPUnit\Framework\TestCase;

final class GruposRtcBuilderTest extends TestCase
{
    private function build(DTO\Servico $servico, ?DTO\Valores $valores = null, Enums\LeiauteDps $leiaute = Enums\LeiauteDps::V1_02, bool $ibs = true): string
    {
        $end = new DTO\Endereco('Rua Exemplo', '100', 'Centro', '01310100', '3550308', 'SP');
        $prest = new DTO\Prestador('12345678000195', '12345', 'EMPRESA EXEMPLO', $end);
        $config = new Config($prest, Enums\Ambiente::Homologacao, incluirIbsCbs: $ibs, leiaute: $leiaute);
        return (new DpsBuilder($config))->build(new DTO\Identificacao(1), new DTO\Tomador('12345678909', 'TOMADOR EXEMPLO', $end), $servico,
            $valores ?? new DTO\Valores(1000.0, 0.0, 0.0, tributacaoIssqn: Enums\TipoTributacaoIssqn::NaoIncidencia));
    }

    private function validarXsd(string $xml): DOMXPath
    {
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($xml));
        $anterior = libxml_use_internal_errors(true);
        try {
            libxml_clear_errors();
            $ok = $dom->schemaValidate(__DIR__ . '/../../../docs/schemas/1.02/DPS_v1.02.xsd');
            $erros = array_map(static fn (\LibXMLError $e): string => trim($e->message), libxml_get_errors());
            self::assertTrue($ok, implode("\n", $erros));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('n', Config::NFSE_NAMESPACE);
        return $xp;
    }

    private function imovel(bool $locacao): DTO\Imovel
    {
        return new DTO\Imovel('3550308', $locacao ? new DTO\LocacaoImovel(50.0, 2000.0, 20.0, 10.0, new DateTimeImmutable('2026-12-20')) : null, [
            new DTO\UnidadeImobiliaria(codigoCib: 'ABC12345', inscricaoImobiliaria: '123456', ajustes: $locacao ? [new DTO\AjusteLocacaoImovel(Enums\TipoAjusteLocacaoImovel::Tributos, 20.0)] : []),
            new DTO\UnidadeImobiliaria(endereco: new DTO\EnderecoImovel('01310-100', 'Rua A & B', '10', 'Sala 1', 'Centro')),
        ]);
    }

    private function condominio(): DTO\Condominio
    {
        return new DTO\Condominio(new DateTimeImmutable('2026-12-20'), [
            new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::CondominioOrdinario, 900.0, detalhes: [
                new DTO\DetalheCobrancaCondominio(Enums\TipoDetalheCobrancaCondominio::CondominioComumFixo, 900.0),
            ]),
            new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::Outra, 100.0, 'Cobrança A & B', [
                new DTO\DetalheCobrancaCondominio(Enums\TipoDetalheCobrancaCondominio::Outro, 100.0, 'Detalhe A & B'),
            ]),
        ], [
            new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Incondicionado, 'Desconto comercial', 10.0),
            new DTO\DescontoCondominio(Enums\TipoDescontoCondominio::Condicionado, 'Pagamento pontual', 5.0),
        ]);
    }

    /** @return iterable<string, array{Enums\ListaServicosNacional}> */
    public static function operacoesProvider(): iterable
    {
        foreach (['990201', '990301', '990302', '990303', '990304', '990305', '990401', '990501'] as $codigo) {
            yield $codigo => [Enums\ListaServicosNacional::from($codigo)];
        }
    }

    /** @dataProvider operacoesProvider */
    public function test_operacoes_9902_a_9905_geram_dps_valida_no_xsd(Enums\ListaServicosNacional $codigo): void
    {
        $locacao = str_starts_with($codigo->value, '9903');
        $condominio = $codigo === Enums\ListaServicosNacional::S990501 ? $this->condominio() : null;
        $serv = new DTO\Servico('Operação de teste da NT 009', '3550308', $codigo, cNBS: '110021000', cIndOp: '020101',
            imovel: ($locacao || $condominio !== null) ? $this->imovel($locacao) : null,
            bensMoveis: $codigo === Enums\ListaServicosNacional::S990401 ? [new DTO\BemMovel('84713012', 'Computador & acessórios', 2), new DTO\BemMovel('94013010', 'Cadeira', 1)] : [],
            condominio: $condominio);
        $valores = new DTO\Valores(1000.0, 0.0, 0.0, descontoIncondicionado: 10.0, tributacaoIssqn: Enums\TipoTributacaoIssqn::NaoIncidencia, descontoCondicionado: 5.0);
        $xp = $this->validarXsd($this->build($serv, $valores));
        self::assertSame($codigo->value, $xp->evaluate('string(//n:cTribNac)'));
        self::assertSame('5.00', $xp->evaluate('string(//n:vDescCond)'));
        if ($locacao) {
            self::assertSame('50.00', $xp->evaluate('string(//n:gLocacao/n:pCopropriedade)'));
            self::assertSame('2000.00', $xp->evaluate('string(//n:gLocacao/n:vTotOper)'));
            self::assertSame(2.0, $xp->evaluate('count(//n:gUnidImob)'));
            self::assertSame('Rua A & B', $xp->evaluate('string(//n:gUnidImob/n:end/n:xLgr)'));
        }
        if ($condominio !== null) {
            self::assertSame('2026-12-20', $xp->evaluate('string(//n:condominios/n:dVencOrig)'));
            self::assertSame('xTpDesconto', $xp->query('//n:gDesconto/n:tpDesconto/following-sibling::*[1]')->item(0)?->localName);
        }
    }

    /** @return iterable<string, array{DTO\DocumentoFiscalNacional|DTO\DocumentoFiscalOutro|DTO\DocumentoNaoFiscal}> */
    public static function documentosProvider(): iterable
    {
        yield 'NFS-e alfanumérica' => [new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Nfse, str_repeat('1', 45) . 'ABCD4')];
        yield 'NF-e' => [new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Nfe, str_repeat('2', 44))];
        yield 'CT-e' => [new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Cte, str_repeat('3', 44))];
        yield 'Outro DF-e' => [new DTO\DocumentoFiscalNacional(Enums\TipoDocumentoNacional::Outro, 'OUTRO-123', 'Documento nacional de teste')];
        yield 'Outro fiscal' => [new DTO\DocumentoFiscalOutro('3550308', 'NF-123', 'Documento fiscal de teste')];
        yield 'Não fiscal' => [new DTO\DocumentoNaoFiscal('REC-123', 'Recibo A & B')];
    }

    /** @dataProvider documentosProvider */
    public function test_doc_ajuste_bc_serializa_todas_as_referencias_sem_exigir_ibscbs(DTO\DocumentoFiscalNacional|DTO\DocumentoFiscalOutro|DTO\DocumentoNaoFiscal $ref): void
    {
        $ajuste = new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::Materiais, 100.0, 50.0, $ref, dataEmissao: new DateTimeImmutable('2025-12-20'), dataCompetencia: new DateTimeImmutable('2025-12-01'));
        $valores = new DTO\Valores(1000.0, 50.0, 4.0, documentosAjusteBc: [$ajuste]);
        $xp = $this->validarXsd($this->build(new DTO\Servico('Serviço com ajuste documental', '3550308'), $valores, ibs: false));
        self::assertSame('2', $xp->evaluate('string(//n:docAjusteBC/n:tpAjusteBC)'));
        self::assertSame('50.00', $xp->evaluate('string(//n:vAjusteBC/n:vAjusteBCISSQN)'));
        self::assertSame('50.00', $xp->evaluate('string(//n:docAjusteBC/n:vAjusteAplic)'));
        self::assertSame(0.0, $xp->evaluate('count(//n:docDedRed | //n:IBSCBS)'));
    }

    /** @return iterable<string, array{DTO\Fornecedor}> */
    public static function fornecedoresProvider(): iterable
    {
        yield 'CPF' => [new DTO\Fornecedor('12345678909', 'FORNECEDOR TESTE')];
        yield 'CNPJ e endereço nacional' => [new DTO\Fornecedor('12345678000195', 'EMPRESA A & B', new DTO\Endereco('Rua Exemplo', '100', 'Centro', '01310100', '3550308', 'SP'), caepf: '12345678901234', inscricaoMunicipal: '12345', telefone: '(11) 3333-4444', email: 'teste@example.com')];
        yield 'NIF e endereço exterior' => [new DTO\Fornecedor(nome: 'FORNECEDOR EXTERIOR', endereco: new DTO\EnderecoExterior('Rua Exterior', '10', 'Centro', 'US', '10001', 'New York', 'NY'), nif: 'US123')];
        foreach ([0, 1, 2] as $motivo) {
            yield 'Sem NIF ' . $motivo => [new DTO\Fornecedor(motivoAusenciaNif: $motivo)];
        }
    }

    /** @dataProvider fornecedoresProvider */
    public function test_fornecedor_preserva_choice_e_ordem_no_xsd(DTO\Fornecedor $fornecedor): void
    {
        $ajuste = new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::OutrasDeducoesIssqn, 100.0, 50.0, new DTO\DocumentoNaoFiscal('DOC1', 'Documento de teste'), 'Dedução de teste', fornecedor: $fornecedor);
        $xp = $this->validarXsd($this->build(new DTO\Servico('Serviço com fornecedor de ajuste', '3550308'), new DTO\Valores(1000.0, 0.0, 4.0, documentosAjusteBc: [$ajuste])));
        self::assertSame(1.0, $xp->evaluate('count(//n:fornec/n:CPF | //n:fornec/n:CNPJ | //n:fornec/n:NIF | //n:fornec/n:cNaoNIF)'));
        if ($fornecedor->motivoAusenciaNif === 0) {
            self::assertSame('0', $xp->evaluate('string(//n:fornec/n:cNaoNIF)'));
        }
    }

    public function test_builder_rejeita_dtos_102_em_leiaute_antigo(): void
    {
        $serv = new DTO\Servico('Locação de bens móveis de teste', '3550308', '990401', bensMoveis: [new DTO\BemMovel('84713012', 'Computador', 1)]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('V1_02');
        $this->build($serv, leiaute: Enums\LeiauteDps::V1_01);
    }

    public function test_builder_nao_descarta_grupos_quando_ibscbs_desativado(): void
    {
        $serv = new DTO\Servico('Locação de bens móveis de teste', '3550308', '990401', bensMoveis: [new DTO\BemMovel('84713012', 'Computador', 1)]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('incluirIbsCbs=true');
        $this->build($serv, ibs: false);
    }
    public function test_doc_ajuste_bc_rejeitado_no_leiaute_antigo(): void
    {
        $ajuste = new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::Materiais, 100.0, 50.0, new DTO\DocumentoNaoFiscal('DOC1', 'Recibo'));
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('V1_02');
        $this->build(new DTO\Servico('Serviço com ajuste documental', '3550308'), new DTO\Valores(1000.0, 0.0, 4.0, documentosAjusteBc: [$ajuste]), Enums\LeiauteDps::V1_01);
    }

    public function test_limites_de_1000_documentos_e_bens_validam_no_xsd(): void
    {
        $ajuste = new DTO\DocumentoAjusteBc(Enums\TipoAjusteBc::Materiais, 1.0, 1.0, new DTO\DocumentoNaoFiscal('DOC1', 'Recibo'));
        $serv = new DTO\Servico('Locação de bens móveis de teste', '3550308', '990401', bensMoveis: array_fill(0, 1000, new DTO\BemMovel('84713012', 'Computador', 999)));
        $xp = $this->validarXsd($this->build($serv, new DTO\Valores(1000.0, 0.0, 0.0, documentosAjusteBc: array_fill(0, 1000, $ajuste))));
        self::assertSame(1000.0, $xp->evaluate('count(//n:docAjusteBC)'));
        self::assertSame(1000.0, $xp->evaluate('count(//n:bensMoveis)'));
    }

    /** @return iterable<string, array{DTO\Servico, string}> */
    public static function gruposIncompativeisProvider(): iterable
    {
        yield 'imóvel sem locação' => [new DTO\Servico('Operação de teste', '3550308', '990301'), 'requerem imovel com locacao'];
        yield 'móveis sem itens' => [new DTO\Servico('Operação de teste', '3550308', '990401'), 'ao menos um BemMovel'];
        yield 'condomínio sem grupos' => [new DTO\Servico('Operação de teste', '3550308', '990501'), 'requer condominio e imovel'];
        yield 'móveis em outro código' => [new DTO\Servico('Operação de teste', '3550308', bensMoveis: [new DTO\BemMovel('84713012', 'Computador', 1)]), 'bensMoveis só pode'];
        yield 'condomínio em outro código' => [new DTO\Servico('Operação de teste', '3550308', condominio: new DTO\Condominio(new DateTimeImmutable(), [new DTO\CobrancaCondominio(Enums\TipoCobrancaCondominio::CondominioOrdinario, 10.0)])), 'condominio só pode'];
        yield 'locação em outro código' => [new DTO\Servico('Operação de teste', '3550308', imovel: new DTO\Imovel('3550308', new DTO\LocacaoImovel(100.0, 1000.0))), 'locacao só pode'];
    }

    /** @dataProvider gruposIncompativeisProvider */
    public function test_rejeita_grupo_incompativel_com_operacao(DTO\Servico $servico, string $mensagem): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage($mensagem);
        $this->build($servico);
    }

}
