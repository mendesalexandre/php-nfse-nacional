# IBS/CBS — ativação explícita e transição de 2027

`Config::$incluirIbsCbs` permanece `false` por padrão em todos os ambientes,
regimes e competências. A aplicação que integra o SDK decide a ativação por
contribuinte. O SDK não identifica automaticamente a opção pelo regime regular
do IBS/CBS a partir da situação no Simples Nacional ou de `regimeApuracaoSN`.

## Calendário fiscal e configuração

Conforme o [comunicado conjunto RFB/CGIBS de dezembro de 2026](https://www.gov.br/fazenda/pt-br/canais_atendimento/imprensa/notas-conjuntas/comite-gestor-do-IBS-e-receita-federal-emitem-comunicado-conjunto-sobre-adiamento-da-reforma-tributaria/),
consultado em 28/12/2026:

| Cenário | Orientação |
|---|---|
| Regime regular, inclusive Simples com opção por esse regime | Manter o destaque conforme o cronograma aplicável; habilitar o grupo no SDK. |
| Competências de janeiro e fevereiro de 2027 | Destaque em teste, sem incidência/recolhimento; alíquotas reais de CBS 10,4% e IBS 0,1%, com eventuais redutores. |
| Simples sem opção pelo regime regular | Dispensa do destaque até 28/02/2027; preparar a configuração para março conforme as regras aplicáveis. |
| A partir de 01/03/2027 | Início da incidência/cobrança conforme o comunicado. |

A aceitação de XML sem IBS/CBS não representa dispensa legal. A proteção do
Programa de Conformidade até fevereiro depende dos requisitos do programa.
A opção desligada é uma escolha de compatibilidade da biblioteca.

## Como ativar

```php
use PhpNfseNacional\Config;
use PhpNfseNacional\DTO\Valores;
use PhpNfseNacional\Enums\Ambiente;
use PhpNfseNacional\Enums\LeiauteDps;

// $prestador deve estar configurado com os dados do contribuinte.
$config = new Config(
    prestador: $prestador,
    ambiente: Ambiente::Homologacao,
    incluirIbsCbs: true,
    leiaute: LeiauteDps::V1_02,
);

// Exemplo de tributação regular; ajuste a classificação à operação.
$valores = new Valores(
    valorServicos: 100.00,
    deducoesReducoes: 0.00,
    aliquotaIssqnPercentual: 0.00,
    cstIbsCbs: '000',
    cClassTrib: '000001',
);
```

Recrie a instância de `NFSe` com essa configuração imutável. Ao migrar para
`Ambiente::Producao`, mantenha explicitamente a opção e o leiaute homologados.
A produção ainda usa 1.01 por padrão; selecionar 1.02 também seleciona a rota
SEFIN `/v2`. Veja [seleção de leiaute e endpoints](leiaute-1.02.md).

Configure `Servico::$cTribNac`, `$cNBS`, `$cIndOp` e, quando exigido, `$tpOper`.
Os valores padrão do SDK não servem a todas as atividades. Use a
[tabela de indicadores por competência](indicador-operacao.md) para conferir
a combinação. O builder valida o formato e a relação entre os prefixos de
CST e classificação; não determina o enquadramento fiscal do contribuinte.

Para experimentar a ativação sem certificado e sem enviar documentos:

```sh
php examples/gerar-dps-ibs-cbs.php
php examples/gerar-dps-ibs-cbs.php --ativar
```

O primeiro comando omite `IBSCBS`; o segundo inclui o grupo. Ambos apenas
imprimem uma DPS não assinada, com dados fictícios, para inspeção local.

## Alíquotas, XML autorizado e DANFSe

A DPS gerada envia a classificação; o SDK não oferece parâmetros `pCBS` ou
`pIBS` para fixar as alíquotas de apuração. Esses percentuais e os valores são
recebidos na NFS-e autorizada pela SEFIN. `aliquotaIssqnPercentual` é informação
aproximada de tributos municipais e não configura CBS, IBS ou a alíquota
efetiva do ISSQN. Redutores dependem da classificação e dos dados da operação.

A opção `incluirIbsCbs` controla o envio. Para gerar o DANFSe local, o SDK lê
o XML autorizado independentemente dessa opção. No V2, os detalhes de IBS/CBS
presentes no XML são exibidos por padrão, inclusive em 2026; a customização
`exibirValoresIbsCbs` permite controlar essa exibição. O total usa `vLiq`
até fevereiro de 2027 e `vTotNF` a partir de março. A linha de PIS/COFINS
é preservada até fevereiro. O parser conserva os valores originais do XML.

## Conferência em homologação

Antes de ativar um contribuinte, confira a operação com sua contabilidade e
execute a emissão no ambiente de homologação com a configuração pretendida:

1. Inspecione a DPS: versão, competência, grupo `IBSCBS` e classificação.
2. Após a autorização, consulte/baixe o XML e confira `pCBS`, `pIBSUF`,
   `pIBSMun`, reduções, base, `vCBS`, `vIBSTot`, `vLiq` e `vTotNF`.
   No cenário regular sem redução em 2027, a referência é CBS de 10,4%
   e soma dos percentuais de IBS de 0,1%.
3. Gere o DANFSe e confira o destaque e o total conforme a competência.
4. Confira também a emissão do Simples conforme sua opção pelo regime regular,
   e uma operação reduzida quando aplicável. Cancele as notas de teste.

Use competências de janeiro, último dia de fevereiro e primeiro dia de março
quando o ambiente permitir essas datas. Não antecipe competência posterior à
emissão: a SEFIN pode rejeitar o documento. Se a parametrização de 2027 ainda
não estiver disponível, registre a pendência e repita a conferência após sua
implantação; não altere artificialmente o XML autorizado para comprovar taxas.

Os [testes registrados em 20/12/2026](leiaute-1.02.md#validação-em-20122026)
cobrem emissões com e sem IBS/CBS no leiaute 1.02, inclusive redução, mas não
comprovam as alíquotas nem a autorização para competências de 2027. Os testes
locais cobrem estrutura e transição do DANFSe. Nenhum deles substitui essa
conferência externa. O SDK não realiza recolhimento nem apuração mensal.
