# Leiaute 1.02 — NT 009

O SDK oferece suporte ao leiaute 1.02 a partir da v0.50.0. A seleção do leiaute
controla o XML do DPS, o XML dos pedidos de evento e as rotas da SEFIN.

## Escolha do ambiente

| Configuração | XML | SEFIN |
|---|---|---|
| Produção, sem `leiaute` explícito | 1.01 | `/sefinnacional` |
| Produção, `LeiauteDps::V1_02` | 1.02 | `/v2` |
| Homologação, sem `leiaute` explícito | 1.02 | `/SefinNacional` da produção restrita |

O padrão de produção permanece em 1.01 durante a convivência dos endpoints.
Use a configuração correspondente ao leiaute da nota também nas consultas e nos
pedidos de evento. O override `endpointPersonalizado` continua tendo precedência.
As rotas de contribuinte do ADN, de parâmetros municipais e do DANFSe oficial
mantêm seus endereços próprios; não recebem `/v2` por causa dessa seleção.

```php
use PhpNfseNacional\Config;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;

$config = new Config(
    prestador: $prestador,
    ambiente: Ambiente::Producao,
    leiaute: LeiauteDps::V1_02,
);
```

## Mudanças cobertas

- `versao="1.02"` no DPS e no pedido de registro de evento.
- `indDest` obrigatório em `infDPS`, mesmo sem o bloco `IBSCBS`.
- Chaves de 50 caracteres, com letras no CNPJ e no código aleatório: emissão,
  consulta, download, cancelamento, substituição, manifestações e DANFSe local.
- Referência `idEvManifRej` com 56 caracteres no pedido 1.02. O DTO de anulação
  aceita a referência nova, o identificador `PRE` e a forma legada com sequência;
  o builder emite o formato do XSD selecionado.
- Comércio exterior: `nFatura`, `vFatura`, `nDUIMP`, `nDUE` e `nContCambio`.
  No DTO `ComercioExterior`, passe `valorServicoMoeda: null` para a 1.02.
  `numeroDeclaracaoImportacao` e `numeroRegistroExportacao` continuam exclusivos
  da 1.01. A mistura de campos entre os leiautes lança `ValidationException`.
- Redução por valor em `vAjusteBC/vAjusteBCISSQN` e leitura do XML autorizado
  para gerar os DANFSe V1 e V2, preservando a chave e a URL de consulta do QR Code.

## DTOs de ajuste e novas operações (v0.51.0)

Use `Valores::$documentosAjusteBc` com `DocumentoAjusteBc` para o grupo
`docAjusteBC`. `DocumentoDeducao`/`documentosDeducao` continuam sendo a API legada
1.01; os tipos fiscais não são convertidos automaticamente.

Os grupos de imóveis, bens móveis e condomínios estão disponíveis em
`Servico::$imovel`, `$bensMoveis` e `$condominio`, com os códigos 99.02 a 99.05
adicionados a `ListaServicosNacional`. Consulte [os DTOs, limites e exemplos](dtos-rtc.md).
A seleção de `V1_02` não implica cobertura de todos os demais grupos opcionais
da NT 009 nem substitui as regras fiscais de autorização da SEFIN.

## Validação em 20/12/2026

Foram emitidas três NFS-e em **homologação**, com os seguintes cenários:

| Cenário | Emissão | Consulta/XML | XSD da NFS-e | DANFSe V1/V2 | Cancelamento |
|---|---|---|---|---|---|
| Sem IBS/CBS | cStat 100 | OK | OK | OK | cStat 100 |
| Com IBS/CBS | cStat 100 | OK | OK | OK | cStat 100 |
| Com IBS/CBS e redução de R$ 23,15 sobre R$ 77,11 | cStat 100 | OK | OK | OK | cStat 100 |

Todas as chaves retornadas continham letras. Não houve emissão em produção.
Os eventos de confirmação, rejeição, substituição e anulação foram validados
localmente contra os XSDs; essa validação não confirma a autorização dessas
operações pela parametrização de cada município.

A fixture `tests/fixtures/nfse-autorizada-v1.02.xml` reproduz a estrutura autorizada
com dados fictícios. Os conteúdos de assinatura também são fictícios: a fixture
serve à validação estrutural e à geração do DANFSe.

## Fontes oficiais

- [Releases 1, 2 e 3 em produção e convivência dos endpoints](https://www.gov.br/nfse/pt-br/noticias/releases-1-2-e-3-em-producao/).
- [Documentação de homologação: XSD de 08/12 e Anexo I de 10/12](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita).
- [Documentação de produção](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual).

O pacote oficial `esquemas-xsd-producao-restrita-20261208.zip` foi conferido contra
`docs/schemas/1.02/`, sem diferenças no conteúdo dos XSDs.
SHA-256 do ZIP: `1674752917cda3f7d7ba318c4550e2dd9a1c5af93009680f24f42616db4529e3`.

## Validação complementar de locações e NT 008

Em 20/12/2026 também foram autorizadas, consultadas e canceladas em homologação
quatro locações: imóvel residencial, comercial, copropriedade e bem móvel.
Os XMLs passaram no XSD 1.02 e geraram PDFs locais. Veja os
[resultados e o escopo das NT 008–011](notas-tecnicas-2026.md).
Condomínio e as demais operações não foram autorizados nesse teste.
