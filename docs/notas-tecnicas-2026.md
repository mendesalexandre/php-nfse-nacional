# Notas técnicas 008 a 011 — revisão de 20/12/2026

A numeração das notas técnicas não corresponde à versão do XML da DPS.
O leiaute DPS/NFS-e 1.02 é tratado pela NT 009; a NT 008 define a apresentação
no DANFSe. Via e Digi são modalidades com contratos de integração próprios.

| Documento oficial | Impacto | Situação no SDK |
|---|---|---|
| [NT 008 v1.03.01](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc/nt-008-se-cgnfse-danfse-20261215-v-1-03-01.pdf) | DANFSe padrão atualizado e DANFSe Especial para o item 99 | Adequações no layout V2 descritas abaixo; V1 permanece legado |
| [NT 009 v1.02](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc/nt-009-se-cgnfse-v1-02.pdf) | DPS/NFS-e 1.02, ajustes e novas operações | DTOs desde v0.51.0; locações autorizadas em homologação. [Escopo e limites](leiaute-1.02.md) |
| [NT 010 v1.00](https://www.gov.br/nfse/pt-br/nfs-e-via/documentacao-tecnica/notas-tecnicas/nt-010-se-cgnfse-leiaute-nfse-via-v-1.00.pdf) | NFS-e Via, modalidade de pagamento 6 (sem cobrança) e eventos de manifestação do adquirente | Não implementada. Exige módulo Via, seus schemas e eventos próprios |
| [NT 011 v1.00](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc/nt-011-se-cgnfse-v1-0.pdf) | NFS-e Digi para plataformas e serviços digitais, com reporte ReOps e Protobuf | Não implementada. A NT apresenta leiaute inicial/preliminar e prevê manual de integração e cronograma próprios |

Os PDFs oficiais estão preservados em [nts/](nts/). A NT 009 v1.02 recebida
nesta revisão é idêntica ao documento já versionado; não foi duplicada.

## DANFSe V2 — NT 008 v1.03.01 (v0.52.0)

- Seleção automática do **DANFSe Especial v1.0** pelo `cTribNac` iniciado em 99:
  fornecedor, adquirente, operação/fornecimento e dados específicos de imóveis,
  bens móveis e condomínios, sem o bloco de tributação municipal do modelo padrão.
- Imóveis: município, vencimento original quando informado, copropriedade,
  valor e descontos totais, CIB/endereço e inscrições. Exibe até cinco unidades.
  Bens móveis: NCM formatado, descrição e quantidade, até dez bens.
  Condomínios: vencimento, cobranças e descontos, até cinco de cada grupo.
  Coleções maiores terminam com `(...)`; os dados do XML não são removidos.
- Total de ajustes do ISSQN soma o valor declarado e o calculado pela SEFIN,
  conforme a correção da v1.03.01. Os campos antigos continuam como fallback
  para XMLs anteriores.
- Ajustes de IBS/CBS usam o consolidado da SEFIN (ou o ajuste de locação), sem
  duplicar parcelas, e incluem desconto incondicionado, ISSQN, PIS, COFINS e
  ajuste assinado de comércio exterior. A apresentação usa o valor absoluto.
- Sem o grupo IBS/CBS da DPS, o total final usa `vLiq`. Havendo `vTotNF`, seu
  valor autorizado é preservado; o gerador não recalcula os tributos.
- O V2 exibe por padrão os detalhes de IBS/CBS presentes no XML, inclusive
  em 2026. `DanfseCustomizacao(exibirValoresIbsCbs: false)` continua disponível.
  O V1 legado mantém sua regra anterior por competência.
- Leitura dos campos de regime/atividade e totais do Simples Nacional, com
  bloco próprio para optantes. Campos previstos na NT mas ainda ausentes dos
  XSDs de 08/12 são apenas lidos de XMLs recebidos; não foram adicionados à DPS.
- Destinatário da 1.02: `indDest=0` reutiliza o tomador; `dest` é lido no nível
  de `infDPS`, mantendo compatibilidade com a localização anterior.

## Emissões de locação em homologação

Em 20/12/2026, quatro casos percorreram emissão, consulta, download do XML,
validação no XSD NFS-e 1.02, geração local de PDF V1/V2 e cancelamento.
Todos tiveram autorização e cancelamento com `cStat=100`.

| Caso | cTribNac | NBS | cIndOp / cClassTrib | Valor declarado | Base IBS/CBS | Líquido |
|---|---|---|---|---|---|---|
| Imóvel residencial | 990301 | 110021000 | 020101 / 200027 | R$ 200,00 | R$ 200,00 | R$ 200,00 |
| Imóvel comercial | 990301 | 110022000 | 020101 / 200027 | R$ 200,00 | R$ 200,00 | R$ 200,00 |
| Imóvel residencial com copropriedade de 50% | 990301 | 110021000 | 020101 / 200027 | R$ 100,00 | R$ 80,00 | R$ 92,50 |
| Bem móvel — computador | 990401 | 111015000 | 010101 / 000001 | R$ 100,00 | R$ 100,00 | R$ 100,00 |

Na copropriedade, a operação total foi R$ 200,00, com descontos totais de
R$ 10,00 incondicionado e R$ 5,00 condicionado. Na fração do fornecedor:
R$ 100,00, descontos de R$ 5,00 e R$ 2,50. Os ajustes brutos de IPTU e condomínio
somaram R$ 30,00; a SEFIN calculou R$ 15,00 proporcionais. O DANFSe apresenta
R$ 20,00 de ajustes (R$ 5,00 + R$ 15,00), preservando a base autorizada de R$ 80,00.

Esses resultados se limitam aos cenários e à parametrização usados em homologação.
Não houve emissão em produção. Condomínios, operações 99.02 e os demais códigos
99.03 têm validação estrutural/local, sem autorização fiscal comprovada aqui.
A rejeição E0450 de `docAjusteBC` tipo 99 foi de outro cenário de serviço e
continua documentada; não ocorreu nas quatro locações acima.

A fixture pública `tests/fixtures/nfse-locacao-imovel-v1.02.xml` preserva a
estrutura do caso de copropriedade com identidades e assinatura fictícias.
Os XMLs e PDFs reais de homologação não são incluídos no repositório.

## Próximas integrações independentes

Para Via: levantar o pacote vigente de XSD, autenticação/rotas, pagamento
sem cobrança e eventos específicos; validar em ambiente próprio antes de anunciar suporte.
Para Digi: conferir o Anexo X, os contratos `.proto`, o manual de desenvolvedores,
o credenciamento e os ambientes disponibilizados. A integração deverá tratar
lotes, protocolo de recepção, operações individualizadas e processamento
síncrono/assíncrono. Nenhum endpoint ou contrato foi presumido a partir da DPS comum.
