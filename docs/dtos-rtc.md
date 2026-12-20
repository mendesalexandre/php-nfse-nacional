# DTOs de ajuste de base e operações 99.02 a 99.05

Disponíveis a partir da **v0.51.0**, exclusivos de `LeiauteDps::V1_02`.
Os campos novos foram acrescentados ao final dos construtores de `Servico` e
`Valores`. As chamadas existentes continuam válidas.

## Documentos de ajuste de base

Use `Valores::$documentosAjusteBc` com até 1.000 instâncias de `DocumentoAjusteBc`.
A identificação do documento usa uma alternativa tipada:

| DTO | Grupo do XML | Campos |
|---|---|---|
| `DocumentoFiscalNacional` | `dFeNacional` | `tipo`, `chave`, `descricaoOutro` opcional |
| `DocumentoFiscalOutro` | `docFiscalOutro` | `codigoMunicipioIbge`, `numero`, `descricao` |
| `DocumentoNaoFiscal` | `docOutro` | `numero`, `descricao` |
| `Fornecedor` | `fornec` opcional | CPF/CNPJ **ou** NIF **ou** motivo de ausência de NIF; nome, endereço e contatos opcionais |

```php
use PhpNfseNacional\DTO\DocumentoAjusteBc;
use PhpNfseNacional\DTO\DocumentoFiscalNacional;
use PhpNfseNacional\DTO\Fornecedor;
use PhpNfseNacional\DTO\Valores;
use PhpNfseNacional\Enums\TipoAjusteBc;
use PhpNfseNacional\Enums\TipoDocumentoNacional;

$documento = new DocumentoAjusteBc(
    tipo: TipoAjusteBc::Materiais,
    valorTotal: 100.00,
    valorAjuste: 50.00,
    documento: new DocumentoFiscalNacional(TipoDocumentoNacional::Nfe, $chaveNfe),
    dataEmissao: new DateTimeImmutable('2026-12-01'),
    dataCompetencia: new DateTimeImmutable('2026-12-01'),
    fornecedor: new Fornecedor(documento: '12345678000195', nome: 'FORNECEDOR EXEMPLO'),
);
$valores = new Valores(1000.00, 0.00, 4.00, documentosAjusteBc: [$documento]);
```

`DocumentoAjusteBc` também aceita `descricaoOutro` (obrigatória nos tipos 99 e
199). O valor do ajuste não pode superar o valor total do documento. A competência,
se informada junto da emissão, não pode ser posterior à emissão.

A lista não é somada automaticamente em `deducoesReducoes` nem em
`Valores::baseCalculo()`: os tipos de ajuste podem afetar ISSQN, IBS/CBS ou ambos.
O valor declarado de ajuste de ISSQN e os documentos são campos independentes no
XSD 1.02. A apuração fiscal cabe à SEFIN.

`documentosDeducao`/`DocumentoDeducao` continuam sendo a API legada da 1.01.
Não misture as duas listas; a conversão entre os tipos fiscais não é automática.
Documentos de ajuste de ISSQN podem ser enviados sem o bloco `IBSCBS`.

## Operações sem incidência de ISSQN

Os oito códigos foram adicionados a `ListaServicosNacional`:

| Código / enum | Dados adicionais em `Servico` |
|---|---|
| `990201` / `S990201` — bens imateriais | Campos comuns; não há grupo específico no XSD |
| `990301` a `990305` / `S990301` a `S990305` — operações com imóveis | `imovel` com `locacao` |
| `990401` / `S990401` — locação de bens móveis | Lista `bensMoveis` |
| `990501` / `S990501` — condomínio | `imovel` e `condominio` |

Esses códigos e grupos requerem `Config::$incluirIbsCbs = true`. Configure
explicitamente os códigos NBS, indicador de operação, CST e classificação
tributária correspondentes à operação concreta. O SDK não escolhe a tributação
nem altera os valores informados para tentar obter autorização.

### Imóveis e copropriedade

`Imovel` recebe `codigoMunicipioIbge`, `locacao` opcional e até 99 `unidades`.
Cada `UnidadeImobiliaria` recebe **CIB ou endereço**, inscrição imobiliária
opcional e até 10 instâncias de `AjusteLocacaoImovel`.

```php
use PhpNfseNacional\DTO\{EnderecoImovel, Imovel, LocacaoImovel, Servico, UnidadeImobiliaria};
use PhpNfseNacional\Enums\ListaServicosNacional;

$locacao = new LocacaoImovel(
    percentualCopropriedade: 50.00,
    valorTotalOperacao: 2000.00,
    descontoIncondicionadoTotal: 20.00,
    descontoCondicionadoTotal: 10.00,
);
$imovel = new Imovel('3550308', $locacao, [
    new UnidadeImobiliaria(endereco: new EnderecoImovel('01310100', 'Rua Exemplo', '100')),
]);
$servico = new Servico(
    'LOCAÇÃO DE IMÓVEL — EXEMPLO', '3550308',
    cTribNac: ListaServicosNacional::S990301,
    cNBS: '110021000', cIndOp: '020101', imovel: $imovel,
);
```

Os valores de `LocacaoImovel` representam a operação **inteira**. Para preencher
`Valores`, use explicitamente `valorProporcional()`,
`descontoIncondicionadoProporcional()` e `descontoCondicionadoProporcional()`.
Esses helpers usam os valores e percentuais arredondados às duas casas do XML.
`AjusteLocacaoImovel` usa `TipoAjusteLocacaoImovel`, valor e descrição de outras
parcelas quando o tipo for `OutrasParcelas`.

### Bens móveis

`BemMovel` recebe NCM de oito dígitos, descrição de até 150 caracteres e quantidade
entre 1 e 999. `Servico::$bensMoveis` aceita até 1.000 itens. A existência do NCM
na tabela e o enquadramento da operação são conferidos pela SEFIN.

### Condomínio

`Condominio` recebe data de vencimento original, de 1 a 20 cobranças e até 10 descontos.

- `CobrancaCondominio`: `TipoCobrancaCondominio`, valor, descrição obrigatória para
  `Outra` e até 20 `DetalheCobrancaCondominio`.
- `DetalheCobrancaCondominio`: `TipoDetalheCobrancaCondominio`, valor e descrição
  obrigatória para `Outro`.
- `DescontoCondominio`: `TipoDescontoCondominio`, descrição e valor.

Os tipos de cobrança não podem repetir, exceto `Outra` (99). Os métodos
`valorTotal()`, `descontoIncondicionado()` e `descontoCondicionado()` retornam as
somas para preencher `Valores` explicitamente. A compatibilidade entre tipos de
cobrança e detalhamento e os demais cálculos fiscais permanecem sujeitos às regras
de autorização da SEFIN.

`Valores::$descontoCondicionado` gera `vDescCond`. Esse desconto não reduz o resultado
de `Valores::baseCalculo()`, que mantém o cálculo do ISSQN.

## Exemplos e validação

[O exemplo local](../examples/gerar-dps-rtc.php) gera XML com dados fictícios,
sem certificado e sem chamadas HTTP:

```bash
php examples/gerar-dps-rtc.php ajuste
php examples/gerar-dps-rtc.php 990301
php examples/gerar-dps-rtc.php 990401
php examples/gerar-dps-rtc.php 990501
```

Os testes validam o DPS completo no XSD oficial 1.02 para todos os oito códigos,
as três alternativas de referência documental, fornecedores nacionais e
estrangeiros, escape de XML, limites inclusivos e rejeição no leiaute antigo.
Essa validação estrutural não equivale à autorização fiscal das novas operações
em homologação ou produção. Em 20/12/2026, o caso de integração com `docAjusteBC`
do tipo 99 recebeu E0450 em homologação: o município não permite aquele ajuste
para o serviço testado. O caso não foi autorizado; a resposta foi registrada como
rejeição por parametrização municipal.

Fontes: [Anexo I de 10/12 e XSD de 08/12](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita),
versionados em `docs/anexos/` e `docs/schemas/1.02/`. Nos domínios dos enums,
prevalecem as enumerações do XSD publicado; por exemplo, `TipoDocumentoNacional::Outro`
é `9` e `TipoAjusteBc` usa os tipos efetivamente permitidos nesse schema.

## Validação complementar de locações e NT 008

Em 20/12/2026 também foram autorizadas, consultadas e canceladas em homologação
quatro locações: imóvel residencial, comercial, copropriedade e bem móvel.
Os XMLs passaram no XSD 1.02 e geraram PDFs locais. Veja os
[resultados e o escopo das NT 008–011](notas-tecnicas-2026.md).
Condomínio e as demais operações não foram autorizados nesse teste.
