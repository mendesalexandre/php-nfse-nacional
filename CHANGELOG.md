# Changelog

Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e
versionamento conforme [SemVer](https://semver.org/lang/pt-BR/).

## [Unreleased]

## [0.52.2] — 2026-12-28

### Corrigido

- DANFSe V2 preserva a linha de PIS/COFINS até a competência de 28/02/2027,
  acompanhando a prorrogação da transição. A supressão começa em março.
- Orientações de IBS/CBS deixam de associar aceitação técnica sem o grupo
  à dispensa fiscal e corrigem a descrição da classificação regular.

### Adicionado

- Guia de ativação explícita de IBS/CBS, configuração do leiaute 1.02,
  calendário de transição e conferência das alíquotas na NFS-e autorizada.
- Exemplo local `examples/gerar-dps-ibs-cbs.php [--ativar]`, sem envio.
- Regressões de geração/XSD por situação do Simples e competência nos marcos
  de janeiro, fevereiro e março de 2027. O default continua `false`, sem
  ativação automática por regime ou data.

### Validação

- 581 testes e 8.194 asserções; PHPStan nível 8 sem erros.
- Exemplo local conferido com envio de IBS/CBS ligado e desligado.
- Duas depreciações existentes no PHPUnit. Alíquotas de 2027 ainda dependem
  de conferência na SEFIN; nenhuma emissão externa realizada nesta alteração.

## [0.52.1] — 2026-12-27

### Corrigido

- O valor total do DANFSe V2 usa o líquido (`vLiq`), sem acrescentar IBS/CBS,
  até a competência de fevereiro de 2027. A partir de 01/03/2027, passa a
  exibir o total autorizado (`vTotNF`). Os detalhes de IBS/CBS e os dados
  do XML autorizado são preservados.

### Validação

- 558 testes e 8.089 asserções; PHPStan nível 8 sem erros.
- Regressões para dezembro, janeiro, último dia de fevereiro, primeiro dia
  de março e abril. Duas depreciações existentes no PHPUnit.

## [0.52.0] — 2026-12-20

### Adicionado

- DANFSe Especial no layout V2 para operações 99, conforme o Anexo II da
  NT 008 v1.03.01: imóveis/copropriedade, bens móveis e condomínios, com
  limites de apresentação e marcador de continuação.
- Leitura de regime, atividade e totais do Simples Nacional e bloco próprio
  para optantes, sem emitir campos ausentes do XSD atual.
- Matriz de suporte das NT 008–011 e PDFs oficiais atualizados. Via (NT 010)
  e Digi (NT 011) ainda não têm módulos de emissão.

### Corrigido

- Total de ajustes ISSQN soma parcelas declarada e calculada; ajustes de
  IBS/CBS consideram o consolidado da SEFIN, locações e comércio exterior
  sem duplicar valores. Sem IBS/CBS na DPS, o total final do V2 usa `vLiq`.
- V2 destaca IBS/CBS também em 2026 conforme a NT 008 atualizada, mantendo
  o override explícito e o comportamento do layout V1 legado.
- Destinatário no leiaute 1.02: `indDest=0` e grupo `infDPS/dest`.

### Validação

- Quatro locações autorizadas, consultadas, baixadas e canceladas em
  homologação: residencial, comercial, copropriedade e bem móvel. XMLs
  validados no XSD 1.02 e DANFSe V1/V2 gerados; nenhum envio em produção.
- Fixture anonimizada de copropriedade e regressões de cálculos, DANFSe
  Especial, limites de listas, Simples Nacional e destaque IBS/CBS.
- 553 testes, 8.059 asserções; PHPStan nível 8 sem erros, Composer válido e
  auditoria de dependências sem alertas. Duas depreciações já existentes no PHPUnit.

## [0.51.0] — 2026-12-20

### Adicionado

- **15 DTOs e seis enums da NT 009:** `DocumentoAjusteBc` com referências
  nacionais, outros documentos fiscais e documentos não fiscais e fornecedor;
  imóveis, locação, unidades e ajustes; bens móveis; condomínio, cobranças,
  detalhamentos e descontos. Validação de formatos, escolhas exclusivas,
  valores finitos e limites de ocorrência do XSD 1.02.
- `Valores::$documentosAjusteBc` gera `vAjusteBC/documentos/docAjusteBC`;
  `Servico::$imovel`, `$bensMoveis` e `$condominio` geram os grupos em `IBSCBS`.
  Os campos foram acrescentados ao final dos construtores existentes.
- Oito códigos em `ListaServicosNacional`: 99.02.01, 99.03.01–99.03.05,
  99.04.01 e 99.05.01. A 99.02 usa os campos comuns, sem grupo XML específico.
- `Valores::$descontoCondicionado` gera `vDescCond`. Helpers explícitos de
  valores proporcionais de copropriedade e de somas condominiais; os valores
  da emissão e da tributação não são sobrescritos pelo SDK.
- Guia `docs/dtos-rtc.md` e exemplo local `examples/gerar-dps-rtc.php`, sem
  certificado ou chamadas HTTP.

### Validação e compatibilidade

- DPS completos dos oito códigos e de todas as referências de ajuste validados
  contra o XSD 1.02. Testes de fornecedor nacional/estrangeiro, escape XML,
  limites inclusivos, coleções inválidas e rejeição no leiaute antigo.
- `DocumentoDeducao` permanece na 1.01; não há conversão automática para
  `DocumentoAjusteBc`. Os DTOs novos são rejeitados fora da 1.02 e os grupos
  de operação não são descartados silenciosamente se `IBSCBS` estiver desativado.
- Caso documental tipo 99 enviado à homologação recebeu E0450 por parametrização
  municipal. Não houve autorização desse caso; os novos grupos têm validação
  estrutural pelo XSD, sem alegação de autorização fiscal das operações 99.

## [0.50.0] — 2026-12-20

### Adicionado

- `LeiauteDps::V1_02`: DPS e pedidos de evento com XML 1.02, `indDest` em
  `infDPS`, comércio exterior com fatura/DUIMP/DUE/contrato de câmbio e endpoint
  SEFIN `/v2` em produção. A produção continua em 1.01 por padrão.
- XSDs oficiais 1.02 de 08/12/2026, Anexo I de 10/12, Anexo II de eventos de
  08/12 e NT 009 v1.02. Guia de migração em `docs/leiaute-1.02.md`.
- Validação estrutural de todos os eventos suportados nos XSDs 1.01 e 1.02,
  fixture sintética de NFS-e 1.02 e testes de rotas, comércio exterior e DANFSe.

### Alterado

- **Homologação passa a usar 1.02 por padrão.** `V1_01_PRODREST` permanece
  disponível para reproduzir testes do schema anterior.
- `ComercioExterior::$valorServicoMoeda` aceita `null` na 1.02; o builder rejeita
  campos de versões incompatíveis. Os novos campos opcionais ficam no final
  do construtor, preservando as chamadas existentes da 1.01.

### Corrigido

- Chaves alfanuméricas preservadas em consultas, downloads, eventos, extração
  de respostas XML/JSON e DANFSe. As URLs usam a chave normalizada.
- Referência de anulação de rejeição adaptada ao formato de 56 caracteres da
  1.02, mantendo a entrada legada com sequência. Motivos dos eventos escapam
  caracteres XML como `&`.

### Validação e limites

- Homologação em 20/12: emissão sem IBS/CBS, com IBS/CBS e com redução da base
  do ISSQN, consulta, XML autorizado validado no XSD, DANFSe V1/V2 e cancelamento.
  Emissões e cancelamentos retornaram cStat 100, com chaves alfanuméricas.
- `docAjusteBC` e os grupos específicos das operações 99.02 a 99.05 ainda não
  possuem DTOs próprios. `documentosDeducao` segue rejeitado nos leiautes novos;
  redução por valor está coberta. Nenhuma emissão em produção nesta validação.

## [0.49.0] — 2026-12-20

### Incompatibilidade

- **PHP mínimo passa de 8.1 para 8.2 e TCPDF mínimo passa para 7.0.** O TCPDF 7 exige
  PHP 8.2; a linha 6 está vulnerável e é bloqueada pelo Composer. Projetos em PHP 8.1
  precisam atualizar o PHP antes de adotar esta versão. A matriz CI acompanha o novo mínimo.

### Corrigido

- Removidas referências ao município do emissor de homologação da documentação.
- O teste de sanitização agora cobre também os arquivos de `docs/`.
- Compatibilidade da análise estática com TCPDF 6 e 7 no rodapé e na medição de texto do DANFSe V1.

### Alterado

- **Compatibilidade com TCPDF 7** (`tecnickcom/tcpdf` `^7.0`). As versões 6.x têm
  alerta de segurança (PKSA-2q83) que o Composer bloqueia por padrão. Com o TCPDF 7 as fontes
  precisam ser geradas na instalação: ver "Fontes do DANFSe com TCPDF 7" no README.
- `TcpdfSemLink::setTcpdfLink()` só altera `tcpdflink` quando a propriedade existe (o TCPDF 7
  não tem mais o link no rodapé); evita criar propriedade dinâmica, *deprecated* no PHP 8.2+.
- **DANFSe:** logos (NFS-e e logo do prestador) passados ao TCPDF como conteúdo (`'@' . bytes`)
  em vez de caminho, via `DanfseLayout::imagemParaPdf()`. O TCPDF 7 só lê arquivos locais do
  diretório corrente, do script, do temporário e de `K_ALLOWED_PATHS`; com a biblioteca no
  `vendor/` e o script em outra pasta a geração falhava com "Unable to read image file".

## [0.48.2] — 2026-11-23

### Corrigido

- **DANFSe:** sem base de IBS/CBS apurada, a dedução municipal calculada fica apenas no quadro do ISSQN. O campo de exclusões de IBS/CBS segue a exibição do Portal Nacional para o caso homologado (R$ 2,16).

## [0.48.1] — 2026-11-20

### Corrigido

- **DANFSe: CST / cClassTrib saíam `- / -` com o leiaute novo (20/10/2026).** O parser lia só
  `trib/gIBSCBS/CST`; no leiaute novo (homologação) CST e cClassTrib ficam direto em `trib/`
  (`gIBSCBS` só envolve `cCredPres`/`gTribRegular`/`gDif`). Agora aceita os dois. Achado ao
  simular uma competência de 2027 (o SEFIN não deixa emitir: cStat=15).

## [0.48.0] — 2026-11-20

### Corrigido

- **Canhoto da DANFSe (V2) fora das medidas da NT 008**: tinha 1,30 cm de altura,
  recuo de 0,20 cm e colunas de 4,50 cm. Agora 0,67 cm de altura, y=28,10 e células
  "Data Cientificação"/"Identificação e Assinatura" de 5,09 cm, com recuo lateral de 0,20 cm para não encostar na moldura da folha.
  Borda do canhoto com a mesma espessura da moldura da folha (0,353 mm).
  O bloco de informações complementares ganha ~0,6 cm.
- **Descrição do Serviço (DANFSe V2)**: altura mínima de 1,10 cm caindo pra 0,63 cm (NT 008);
  cresce com o texto, até o teto de 1300 caracteres da NT (corta em 1297 + `...`).
  Textos de uma linha ocupavam quase o dobro.
- **DANFSe: "Local da Prestação" e linha da Lei 12.741 voltam ao formato do portal.** A
  comparação com uma DANFSe real do portal (20/11/2026) mostrou que a v0.47.0 tinha
  seguido o gerador da RFB onde o portal difere: Local = `Município / País` (sem UF) e
  totais = `Federais R$ x ; Estaduais R$ y ; Municipais R$ z` (sem dois-pontos). Sem
  `vTotTrib` no DPS, os valores vêm dos tributos apurados na nota (Municipais = ISSQN).

### Testes

- Nota **com redução** (`vDR`) validada em homologação SEFIN (cStat=100, serviço 77,11 /
  dedução 23,15 → `vBC` 53,96, ISSQN 2,16) e a DANFSe local confere campo a campo com uma
  DANFSe real do portal. O SEFIN **não** grava `vCalcDR` na NFS-e: "Exclusões e Reduções da
  BC" = ISSQN, igual ao portal. XSD do DPS com redução (`vDR` e `documentos`) coberto nos
  dois leiautes. Lacuna: dedução por `documentos` não existe no leiaute novo (ver SDK).

### Segurança

- Mínimo do **`guzzlehttp/guzzle` elevado de `^7.5` para `^7.15.2`**: as versões
  abaixo tinham 13 advisories (cookies/host/proxy/CRLF, em guzzle e psr7). Testes
  e phpstan verdes com a versão nova.

### Adicionado

- **Tabela NBS → cIndOp** — `Support\IndicadorOperacao` (`combinacoes()`,
  `indicadores()`, `sugerido()`, `valida()`, `descricao()`, `baseDados()`),
  com a tabela oficial cTribNac × NBS × cIndOp × cClassTrib **com vigência**
  (731 NBS; muda em 2026-12-01). Dados em `resources/data/indop-nbs.json`,
  gerados por `tools/gerar-indop-nbs.py` a partir do repositório oficial da RFB
  (MIT). Não é imposta pelo `DpsBuilder` (escopo = sintaxe). Ver
  `docs/indicador-operacao.md`. A tabela também filtra por **aplicabilidade do
  cClassTrib à NFS-e** (`classTribAplicavelNfse()`): `011002`/`011005` constam na
  tabela de NBS mas o SEFIN recusa (cStat 958).
- **`Servico::$tpOper`** (1 a 5) emitido em `<IBSCBS>` logo após `cIndOp`. O SEFIN
  exige (cStat 903) pra 25.05, 15.09, 17.12, 10.05 e compra governamental —
  `IndicadorOperacao::exigeTpOper()`. Opcional, sem BC-break.
- `examples/campanha-indop-homologacao.php` — campanha de combinações em
  homologação (controle + amostra da tabela + negativos). Resultado em
  `docs/indicador-operacao.md`: SEFIN valida cClassTrib × NFS-e e `tpOper`, mas
  **não valida cIndOp × NBS**.

## [0.47.0] — 2026-11-20

### Corrigido

- **DANFSe local alinhada ao gerador oficial da RFB** (`ReceitaFederal/calculadora-rtc-gerador-danfse`,
  comparado por diff de PDF; ver `docs/gerador-oficial-rfb.md`):
  "VALOR LÍQUIDO + IBS/CBS" lê `vTotNF` (não soma mais por conta própria);
  linha Lei 12.741 no formato da NT (`vTotTrib`/`pTotTrib`, com `:` e `;`);
  "Exclusões e Reduções da BC" inclui `vCalcDR`/`vCalcReeRepRes`;
  "Red. Alíquota IBS / CBS" mostra UF / Mun / CBS; "Local da Prestação" resolve UF e país.
- `DanfseXmlParser` rejeita XML com `DOCTYPE`/`ENTITY`.
- **Destinatário ausente**: DPS sem `<dest>` agora imprime "DESTINATÁRIO DA OPERAÇÃO
  NÃO IDENTIFICADO NA NFS-e" (NT 008 nota 2); "É O PRÓPRIO TOMADOR" só quando o
  `<dest>` tem o mesmo documento do tomador (nota 3).
- **Truncamento com reticências** conforme a NT: descrição do serviço (1300),
  descrição do código de tributação (170) e informações complementares (2000,
  preservando a linha da Lei 12.741).
- **`xTribMun`** era lido de `cServ/xTribMun` (inexistente); agora de
  `infNFSe/xTribMun`, e a DANFSe usa a descrição municipal quando existe.

### Adicionado

- **Parâmetros municipais (ADN)** — `$nfse->consultarConvenioMunicipio($ibge)`
  (`ConvenioMunicipal`: adesão ao ambiente/emissor nacional, MAN, aproveitamento
  de créditos) e `$nfse->consultarAliquotaMunicipal($ibge, $servico, $competencia?)`
  (`AliquotaMunicipal`: alíquota do ISS vigente na competência, com `incidencia`
  e vigência). Servem pra conferir, antes de emitir, se a alíquota configurada
  ainda é a publicada pelo município. Endpoints `GET /parametrizacao/{mun}/convenio`
  e `/parametrizacao/{mun}/{servico}/{MM-DD-AAAA}/aliquota` no ADN do ambiente.
  Status diferente de 200 (ex.: município sem parametrização) vira
  `SefinException` com a mensagem do ADN. Ideia vinda da lib Java `t3wv/nfse`.

## [0.46.0] — 2026-11-06

### Adicionado

- **Leiaute do DPS por ambiente** — `Enums\LeiauteDps` (`V1_01` = produção,
  `V1_01_PRODREST` = schema de 20/10/2026) e `Config::$leiaute`
  (`?LeiauteDps`, default `null` = decide pelo ambiente: Homologação →
  novo, Produção → `V1_01`). A homologação passou a rejeitar o leiaute
  antigo com `cStat=1235`. No leiaute novo o `DpsBuilder` emite: `finNFSe`
  em `infDPS` após `tpEmit` (e não mais dentro de `<IBSCBS>`), `cNBS` antes
  do `xDescServ`, `vAjusteBC/vAjusteBCISSQN` no lugar de `vDedRed/vDR`, e
  `CST`/`cClassTrib` direto em `IBSCBS/valores/trib` (`gIBSCBS` só envolve
  `cCredPres`/`gTribRegular`). Validado: DPS gerado passa no `schemaValidate`
  do XSD de cada leiaute (testes) e NFS-e emitida em homologação (cStat 100).
  `incluirIbsCbs` continua `false` por padrão.
- O parser da DANFSe lê os dois leiautes (`finNFSe` em `infDPS` ou em
  `<IBSCBS>`; `vAjusteBC/vAjusteBCISSQN` ou `vDedRed/vDR`) — sem isso a
  "Finalidade" saía "-" em NFS-e do leiaute novo.

### Corrigido

- **DANFSe V2: legenda de autenticidade do QR Code quase encostada na linha**
  do bloco PRESTADOR (~0,6 mm). QR e legenda sobem 0,12 cm e a entrelinha da
  legenda passa de 2,0 para 1,9 mm (~1,5 mm de folga). Só o V2; `QR_Y_CM`
  (compartilhada com o V1) não mudou.

- **SEFIN: timeout de conexão configurável, padrão de 30s** — o cliente mTLS
  padrão usava `connect_timeout=10` fixo, mesmo com timeout total maior. Novo
  `Config::timeoutConexaoSegundos` (1..300, default30), acrescentado ao fim do
  construtor para preservar chamadas posicionais. `timeoutSegundos` continua
  independente, sem alterar retries, autenticação ou verificação TLS. Clientes
  HTTP externos mantêm suas opções de conexão. Regressão coberta sem rede.

- **DANFSe V2 alinhado à NT 008 v1.02 (14/07/2026)** — bloco TRIBUTAÇÃO
  FEDERAL: com `tpRetPisCofins=1` (PIS/COFINS Retido), "Contribuições
  Sociais - Retidas" passa a mostrar `vRetCSLL + vPis + vCofins` e
  "PIS/COFINS - Débito Apuração Própria" mostra `0,00`; nos demais casos
  mostra o valor informado. "Descrição Contrib. Sociais - Retidas" agora
  imprime a **descrição** da opção (domínio 0–9 do Anexo I v1.01
  20/10/2026, ex.: "PIS/COFINS Retido"), não o código cru
  (`DanfseLayout::tipoRetencaoPisCofins()`). O V1 não foi alterado.

### Mudança de comportamento

- Quem usa `Ambiente::Homologacao` sem informar `leiaute` passa a gerar o
  leiaute novo (o único aceito pela produção restrita desde 20/10/2026).
  Produção não muda.

### Limitações

- No leiaute novo, `Valores::$documentosDeducao` lança `ValidationException`
  (`docDedRed` virou `docAjusteBC`, estrutura diferente, ainda não mapeada).
  Use `deducoesReducoes` (valor) ou `Config::$leiaute = LeiauteDps::V1_01`.

### Documentação

- **`docs/` reorganizado por tipo e versão**, com índice em `docs/README.md`:
  `schemas/` (1.00, 1.01 produção, **1.01-prodrest-20261020** + diff entre
  os dois), `anexos/` (Anexos I/II da produção restrita 20/10/2026, VI/VII
  da NT 009, CSV V1.00.02) e `nts/` (NT 007, **NT 008 v1.02**, NT 009).
  Registra que a homologação valida o schema novo (`finNFSe` em `infDPS`,
  `vDedRed` → `vAjusteBC`, `cNBS` antes do `xDescServ`), já suportado via
  `LeiauteDps`.

## [0.45.2] — 2026-11-06

### Corrigido

- **DANFSe: bloco INFORMAÇÕES COMPLEMENTARES fora da NT 008** (V1 e V2) —
  achado comparando com `paseto/nfse-nacional-pdf`. A NT fixa a ordem
  `Inf. Cont.:` → `NFS-e Subst.:` → `Doc. Ref.:` → `Cod. Obra:` →
  `Insc. Imob.:` → `Cod. Evt.:` → `Doc. Tec.:` → `Núm. Ped.:` →
  `Item Ped.:` → `Inf. A. T. Mun.:`. Antes: `xInfComp` saía por último e sem
  prefixo, `xPed` era rotulado "Doc. Tec." (o certo é "Núm. Ped."),
  `docRef` e `idDocTec` não eram lidos e `xOutInf` era lido mas nunca
  impresso. Lógica centralizada em
  `DanfseLayout::linhasInformacoesComplementares()`.

## [0.45.1] — 2026-08-13

### Corrigido

- **`SefinClient::get()` não conferia o status HTTP antes de tratar o corpo
  como resposta válida** — usado por `consultarNfse()`/`xmlNfse()`/
  `baixarXml()`. Em instabilidade do ADN (502/503/504), o corpo costuma ser
  uma página de erro HTML, não XML/JSON do SEFIN; sem a checagem, esse HTML
  virava "XML da NFS-e" pro caller, que podia cachear/persistir o lixo
  (achado real em produção: `EnviarNFSeLegadoJob` de um consumidor salvou uma
  página `503 Service Unavailable` como XML autorizado, mascarando uma
  instabilidade transitória do ADN como erro permanente "XML da NFS-e
  inválido" — o cache corrompido impedia qualquer retry de acertar depois
  do ADN normalizar). Agora `get()` lança `SefinException` em HTTP ≥500,
  mesmo padrão já usado em `postJsonGzipB64()` e `baixarDanfse()`.

## [0.45.0] — 2026-08-06

### Adicionado

- **Validação estrutural CST × cClassTrib do grupo IBS/CBS** (RN 627 do
  ADN, achado analisando `nfse-nacional/nfse-php`) — `Valores` e
  `TribRegular` agora exigem que os 3 primeiros dígitos de
  `cClassTrib`/`cClassTribReg` sejam iguais ao `cstIbsCbs`/`cstReg`
  informado, lançando `ValidationException` quando não bate. Continua
  fora de escopo validar a lista completa de códigos válidos por CST
  contra a tabela oficial da Reforma Tributária (regra de negócio,
  fica por conta do SEFIN) — só a consistência estrutural entre os dois
  campos, que é fixa pelo domínio (todo `cClassTrib` é namespaceado
  pelo próprio CST).

## [0.44.0] — 2026-08-06

### Adicionado

- **`Config::$endpointPersonalizado`** (novo `DTO\EndpointPersonalizado`)
  — override das URLs base do SEFIN Nacional pra municípios que seguem
  o leiaute nacional mas hospedam infraestrutura própria (IP/subdomínio
  da prefeitura) em vez de `sefin.nfse.gov.br`. Default `null` = domínios
  nacionais padrão, comportamento inalterado. Não afeta ADN (download
  de DANFSe oficial, sincronização de DFe) — infraestrutura
  compartilhada que municípios não replicam. O SDK não mantém uma lista
  curada de municípios que precisam disso (fora do escopo de manutenção
  — quem integra passa explicitamente). Achado analisando o SDK
  comunitário `nfse-nacional/nfse-php`, que documenta pelo menos um caso
  real (Catanduva/SP).

## [0.43.0] — 2026-08-05

### Corrigido

- **DANFSe: título "INFORMAÇÕES COMPLEMENTARES" ganhou fundo cinza por
  engano na v0.37.0** — esse bloco específico não leva sombreamento,
  diferente dos demais títulos de bloco. Confirmado contra DANFSe real
  do portal nacional 05/08/2026. `renderTituloBloco()` (único uso
  restante é esse bloco) não preenche mais o fundo.

## [0.42.0] — 2026-08-05

### Corrigido

- **DANFSe: título "INFORMAÇÕES COMPLEMENTARES" — fundo cinza cobria só
  0,32cm de um espaço reservado de 0,40cm**, sobrando uma faixa branca
  entre o título e o texto (parecia "sem fundo cinza" + "uma quebra de
  linha a mais" antes do texto aparecer). Esse é o único bloco que ainda
  usa `renderTituloBloco()` (os outros migraram pra
  `iniciarBlocoNaLinha()` nas versões anteriores) — fill agora usa
  `ALTURA_TITULO_BLOCO_CM` em vez de valor fixo menor.

## [0.41.0] — 2026-08-05

### Alterado

- **DANFSe: bloco "Canhoto" agora aparece por padrão** — o leiaute (item
  2.1.13, Anexo I) marca o bloco como "Opcional", mas o portal nacional
  sempre o inclui. `DanfseCustomizacao::$canhoto` passa a ter default
  `TipoCanhoto::PreenchidoAutomaticamente` (era `null` = não renderiza).
  Corrigido também pro caso de **nenhuma** `DanfseCustomizacao` ser
  passada (`danfseLocal($xml)` sem segundo argumento) — o construtor da
  customização nem roda nesse caso, então só mudar o default do
  parâmetro não bastava; novo `DanfseLayoutV2::canhotoEfetivo()` cobre
  os dois casos. Pra não renderizar, passe
  `new DanfseCustomizacao(canhoto: null)` explicitamente.

## [0.40.0] — 2026-08-05

### Corrigido

- **DANFSe: título em `iniciarBlocoNaLinha()` saía fora de ordem no
  texto extraído do PDF** — a posição Y do título (centralizado no meio
  da altura da linha) não batia com a posição Y do rótulo das outras
  células da mesma linha (topo, `y + 0.3`), fazendo o `pdftotext`
  agrupar esse texto como uma "linha" separada mesmo estando alinhado
  visualmente. Título agora usa o mesmo Y dos rótulos — mais consistente
  visualmente também.

### Alterado

- **DANFSe: título "TRIBUTAÇÃO FEDERAL (EXCETO CBS)", "TRIBUTAÇÃO
  IBS/CBS" e "VALOR TOTAL DA NFS-e" também passam a ficar na mesma linha
  da 1ª linha de campos**, mesmo padrão da v0.38.0/v0.39.0.
- **DANFSe: cabeçalho — "Município"/"Ambiente Gerador"/"Tipo de
  Ambiente" centralizados verticalmente** nos 1,16cm do cabeçalho, mesmo
  ajuste do título "DANFSe v2.0" (v0.36.0).

## [0.39.0] — 2026-08-05

### Corrigido

- **DANFSe: fundo cinza dos títulos de bloco cobria a linha preta que
  separa as seções** — `linhaSeparadora()` era desenhada ANTES do
  `Rect(...,'F')` cinza, na mesma posição Y, então o preenchimento
  ficava por cima da linha. Ordem invertida (fill primeiro, linha
  depois) em `renderTituloBloco()` e `iniciarBlocoNaLinha()`.

### Alterado

- **DANFSe: título "SERVIÇO PRESTADO" e "TRIBUTAÇÃO MUNICIPAL (ISSQN)"
  também passam a ficar na mesma linha da 1ª linha de campos**, mesmo
  padrão da v0.38.0. Em SERVIÇO PRESTADO, "Local da Prestação / Sigla UF
  / País" perdeu a largura dupla (agora 1 coluna, como os outros 3
  campos da linha).

## [0.38.0] — 2026-08-05

### Alterado

- **DANFSe: título dos blocos PRESTADOR/FORNECEDOR, TOMADOR/ADQUIRENTE,
  DESTINATÁRIO DA OPERAÇÃO e INTERMEDIÁRIO DA OPERAÇÃO passa a ficar na
  MESMA linha da 1ª linha de campos** (CNPJ/CPF/NIF, Indicador Municipal,
  Telefone), ocupando a coluna 1 com fundo cinza — em vez de uma barra de
  título própria full-width acima. Confirmado contra DANFSe real do
  portal nacional 05/08/2026. Novo helper
  `DanfseLayoutV2::iniciarBlocoNaLinha()`. Os demais blocos (SERVIÇO
  PRESTADO, TRIBUTAÇÃO MUNICIPAL/FEDERAL/IBS-CBS, VALOR TOTAL,
  INFORMAÇÕES COMPLEMENTARES) continuam com a barra de título própria.

## [0.37.0] — 2026-08-05

### Corrigido

- **DANFSe: título dos blocos (PRESTADOR/FORNECEDOR, TOMADOR/ADQUIRENTE
  etc.) sem o fundo cinza claro** — o próprio comentário da constante
  `DanfseLayout::COR_SOMBREAMENTO` já dizia "cabeçalho, títulos de
  blocos, Emitente", mas o preenchimento nunca tinha sido implementado
  em `renderTituloBloco()` (só o texto em negrito, sem `Rect(...,'F')`).
  Confirmado contra DANFSe real do portal nacional 05/08/2026 — sem o
  fundo, a barra de título ficava visualmente colada na linha de dados
  logo abaixo.

## [0.36.0] — 2026-08-05

### Corrigido

- **DANFSe: título "DANFSe v2.0" / "Documento Auxiliar da NFS-e" ficava
  grudado no topo do cabeçalho fora de homologação** — as duas linhas
  usavam a mesma posição Y pensada pra 3 linhas (título + subtítulo +
  tarja vermelha "SEM VALIDADE JURÍDICA"); sem a tarja (produção), sobrava
  espaço vazio embaixo em vez de centralizar. Título/subtítulo agora
  recebem um deslocamento vertical quando não é homologação, ficando
  centralizados nos 1,16cm do cabeçalho.

## [0.35.0] — 2026-08-05

### Corrigido

- **"VALOR LÍQUIDO DA NFS-e + IBS/CBS" caía pra "VALOR LÍQUIDO DA NFS-e"
  sozinho quando não havia IBS/CBS real — devia ser "R$ 0,00".**
  Corrigido na v0.33.0 pra não mostrar mais "-" nesse cenário, mas o
  fallback usado (`$vLiq` quando `$vTotIbsCbs` é null) estava errado —
  parecia intuitivo (vLiq + 0 = vLiq), mas não é isso que o SEFIN/portal
  nacional faz: confirmado contra DANFSe real (nota sem `<IBSCBS>`,
  VALOR LÍQUIDO = R$ 187,91, mas "+ IBS/CBS" mostra R$ 0,00, não R$
  187,91). `DanfseXmlParser::extrairValorTotal()` não cai mais pra
  `$vLiq` nesse caso — fallback é `0,00` na camada de exibição.

## [0.34.0] — 2026-08-05

### Corrigido

- **REVERTE o fix de "Exclusões e Reduções da Base de Cálculo" da
  v0.26.11 (03/07/2026) — aquele diagnóstico estava errado.** O fix
  antigo suprimia esse campo (mostrava "-") quando a operação não
  declarava `<gIBSCBS>` no DPS, presumindo que `somarExclusoes()`
  (ISSQN apurado + PIS/COFINS débito + desconto incondicionado)
  "fabricava" um valor sem relação com IBS/CBS. Comparação com 2 DANFSe
  reais do portal nacional (gov.br) 05/08/2026 mostra o contrário: o
  ISSQN já recolhido é uma exclusão LEGÍTIMA da base do IBS/CBS durante
  a transição da Reforma Tributária (evita bitributação), e o SEFIN
  mostra esse valor mesmo sem `<gIBSCBS>` declarado. Campo volta a
  mostrar `somarExclusoes()` sempre, sem gate.

## [0.33.0] — 2026-08-05

### Corrigido

- **DANFSe: "Total do IBS/CBS" e "VALOR LÍQUIDO DA NFS-e + IBS/CBS"
  ficavam "-" quando não havia IBS/CBS real, deveriam mostrar "R$ 0,00"**
  — confirmado contra DANFSe real do portal nacional (nota sem
  `<IBSCBS>` no DPS, `dCompet` 2026, mostra "R$ 0,00" nos dois campos,
  nunca "-"). A regra `vTotNF = vLiq` (2026) se dá porque o total do
  IBS/CBS é 0 na prática durante a rampa da Reforma Tributária, não
  porque o campo é escondido — o `DanfseCustomizacao::$exibirValoresIbsCbs`
  (e a data-limite `DATA_INICIO_DESTAQUE_IBSCBS`) agora só controlam o
  DETALHE (bloco "TRIBUTAÇÃO IBS/CBS": CST/cClassTrib/alíquotas), não
  mais esses dois totais.

### Alterado

- **Tamanho da tarja "CANCELADA"/"SUBSTITUÍDA" dobrado** — de 50pt
  (mínimo da NT 008) para 100pt, a pedido do usuário.

Achados/pedidos confirmados comparando com DANFSe reais do portal
nacional (gov.br) 05/08/2026.

## [0.32.0] — 2026-08-05

### Corrigido

- **DANFSe: rótulo "Indicador Municipal" faltava "(Inscrição)"** —
  oficial é "Indicador Municipal (Inscrição)" (PRESTADOR, TOMADOR e
  INTERMEDIÁRIO).
- **DANFSe: texto do regime Simples Nacional estava errado** —
  `DanfseLayout::simplesNacionalLabels()` tinha `2 => 'MEI'` e
  `3 => 'ME EPP (Simples Nacional)'`, mas o oficial mostra o texto
  completo do domínio do leiaute: "Optante - Microempreendedor
  Individual (MEI)" e "Optante - Microempresa ou Empresa de Pequeno
  Porte (ME/EPP)" (truncados com reticências quando não cabem — célula
  trocada pra `renderCelulaAutoFit`). "Não Optante" também virou "Não
  optante" (confirmado em 2 DANFSe reais).

Achados confirmados comparando com DANFSe reais do portal nacional
(gov.br) 05/08/2026.

## [0.31.0] — 2026-08-05

### Corrigido

- **DANFSe: Código IBGE, CEP, Código de Tributação Nacional e Código NBS
  saíam sem a formatação oficial** — o portal nacional agrupa esses
  códigos com pontos conforme a estrutura de cada um:
  - Código IBGE (`cMun`, 7 dígitos): `UF.MMMMM` — ex. `3550308` →
    `35.50308`
  - CEP (8 dígitos): `DD.DDD-DDD` — ex. `01310100` → `01.310-100`
    (tem um ponto a mais que o formato comum de CEP)
  - Código de Tributação Nacional (`cTribNac`, 6 dígitos): `XX.XX.XX`
    (item.subitem.desdobro) — ex. `210101` → `21.01.01`
  - Código NBS (`cNBS`, 9 dígitos): `S.CCCC.SS.II` (seção, capítulo,
    subcapítulo, item) — ex. `113040000` → `1.1304.00.00`

  Novos `DanfseLayout::formatarCodigoIbge()`/`formatarCodigoTributacaoNacional()`/
  `formatarNbs()`; `formatarCep()` ganhou o ponto extra. Confirmado
  contra 3 DANFSe reais baixadas do portal nacional (gov.br) — API de
  download oficial (`baixarPdf`) continua fora do ar em produção
  também (`HTTP 503`, retestado 05/08/2026), `danfseLocal()` é o único
  caminho viável.

## [0.30.0] — 2026-08-05

### Corrigido

- **DANFSe: "NFS-e" virava "NFS-E" em texto caixa alta** — todo título de
  bloco (`iniciarBloco`) e todo rótulo de campo com `labelCaixaAlta: true`
  passavam por `mb_strtoupper()` puro, que não preserva a grafia oficial
  da marca ("NFS-e", com "e" minúsculo). A DANFSe real do portal nacional
  nunca mostra "NFS-E" em lugar nenhum — nem em "VALOR TOTAL DA NFS-e",
  nem em "CHAVE DE ACESSO DA NFS-e", nem no canhoto ("Nº NFS-e / Chave
  NFS-e"). Novo helper `DanfseLayoutV2::caixaAlta()` substitui
  `mb_strtoupper()` nos 3 pontos que usavam (título de bloco + 2 no
  `renderCelula`/`renderCelulaAutoFit`), preservando "NFS-e".
- **DANFSe: título do bloco 10 tinha espaços em "IBS / CBS"** — oficial é
  "TRIBUTAÇÃO IBS/CBS" (sem espaço ao redor da barra).

Achados confirmados comparando com duas DANFSe reais baixadas do site
gov.br (API de download oficial desativada 01/07/2026) — uma de
prestador MEI, outra de prestador não optante.

## [0.29.0] — 2026-08-05

### Corrigido

- **DANFSe: "SITUAÇÃO DA NFS-e" usava domínio errado de `cStat`** —
  `DanfseLayoutV2::labelSituacao()` mapeava `infNFSe/cStat` 101/102 pra
  "NFS-e Cancelada"/"Cancelada por Substituição", herdando por engano o
  domínio do `CStat` enum (resposta de emissão/evento). O campo
  `infNFSe/cStat` (Anexo IV, campo 17) é um domínio próprio, restrito a
  100/101/102/103 = Gerada/Substituição Gerada/Decisão Judicial/Avulsa —
  cancelamento é evento e nunca muda esse campo. Corrigido conforme o
  CSV oficial do leiaute.
- **DANFSe: `Ambiente Gerador`/`Tipo de Ambiente` mostravam rótulo
  traduzido em vez do valor cru do XML** — a NT 008 (tabela 2.4.5)
  define esses campos com "Tam. do Campo: 1" (dígito cru de
  `ambGer`/`tpAmb`), igual ao que a DANFSe oficial do portal nacional
  imprime (`Ambiente Gerador: 2` / `Tipo de Ambiente: 1`). O SDK
  hardcodeava "Sistema Próprio" e traduzia `tpAmb` pra "Produção"/
  "Homologação" — ambos os campos já vinham extraídos do XML pelo
  parser, só não eram usados. Achados confirmados comparando com uma
  DANFSe real baixada do site gov.br.

## [0.28.0] — 2026-08-05

### Alterado

- **Nomenclatura de booleanos: `eh*` → `is*`** — `Documento::ehCpf()`/
  `ehCnpj()`, `Tomador`/`Intermediario::ehPessoaFisica()` e
  `CStat::ehSucesso()`/`ehErroSefin()`/`ehErroAdn()`/`ehErroSchema()`
  foram renomeados pra `isCPF()`/`isCNPJ()`, `isPessoaFisica()` e
  `isSucesso()`/`isErroSefin()`/`isErroAdn()`/`isErroSchema()`. CPF/CNPJ
  ganharam a sigla toda em maiúscula (`isCPF`/`isCNPJ`); os demais
  seguem camelCase padrão. Nomes antigos mantidos como aliases
  `@deprecated` — não é breaking, mas recomendado migrar.

## [0.27.0] — 2026-08-01

### Adicionado

- **Guia: como consultar uma NFS-e e verificar cancelamento** —
  `docs/consultar-nfse-e-cancelamento.md` consolida `consultar()`,
  `verificarCancelamento()`, `listarEventos()` e a geração da DANFSe com
  a tarja "CANCELADA", incluindo a ressalva de eventual consistency do
  ADN (confirmada de novo em smoke real). `MANUAL.md` ganhou
  cross-references e um exemplo enganoso (`$resp->cancelada()` sem o
  alerta) foi corrigido.
- **CNPJ alfanumérico** — `Documento::ehCnpj()`/`formatar()` agora
  aceitam o novo formato da Receita Federal (12 caracteres alfanuméricos
  na raiz+ordem + 2 DVs numéricos, ex: `00.000.000/E08G-12`, primeiro
  emitido de fato pelo Banco do Brasil). `Documento::calcularDvCnpj()` e
  `validarDvCnpj()` (novos) implementam o algoritmo oficial SERPRO
  (módulo 11). `Certificate` também passou a extrair CNPJ alfanumérico
  do CN/SAN do certificado digital. Ver `docs/cnpj-alfanumerico.md`.
- **DANFSe: regra transitória de destaque do IBS/CBS** —
  `DanfseCustomizacao::$exibirValoresIbsCbs` (novo, `?bool`, default
  `null`) controla se o bloco "TRIBUTAÇÃO IBS / CBS" e as colunas "Total
  do IBS/CBS" / "VALOR LÍQUIDO DA NFS-e + IBS/CBS" mostram valor real ou
  "-" no PDF. Sem override, decide pela `dCompet`: suprime antes de
  `DanfseLayout::DATA_INICIO_DESTAQUE_IBSCBS` (2027-01-01), exibe a
  partir dela — reflete `vTotNF = vLiq` (2026) vs. `vTotNF = vLiq + vCBS
  + vIBSTot` (2027+) da rampa da Reforma Tributária. O grupo `<IBSCBS>`
  já pode ser enviado no DPS antes disso via `Config::$incluirIbsCbs`
  (existente desde antes) sem que o DANFSe o destaque.

### Corrigido

- **`Documento::limpar()` descartava letras** — usava `preg_replace('/\D/', ...)`
  (remove tudo que não é dígito), o que quebrava silenciosamente
  qualquer CNPJ alfanumérico passado pro SDK (viraria uma string
  numérica truncada, sem erro). Agora remove só a máscara (`.`, `/`,
  `-`, espaços).
- **`DanfseLayout::formatarDocumento()` tinha o mesmo bug**, numa cópia
  própria da lógica de máscara — descartava as letras do CNPJ
  alfanumérico na exibição da DANFSe. Encontrado num smoke real em
  homologação (tomador CNPJ do Banco do Brasil saindo truncado no PDF).
  Agora delega pra `Documento::formatar()`.

## [0.26.13] — 2026-07-17

### Corrigido

- **Reverte v0.26.12** — `xInfComp` (Informações Complementares) voltou a
  colapsar `\n` em espaço, como era antes. O fix da v0.26.12 partiu de um
  diagnóstico errado: assumi que a assimetria com `xDescServ` era um bug
  de sanitização. Na verdade é o próprio XSD oficial do SEFIN
  (`tiposSimples_v1.01.xsd`) que diferencia os dois campos — `xDescServ`
  é `TSDesc2000` (base `TSStringComQuebraDeLinha`, pattern com `\s\S`,
  aceita `\n`), `xInfComp` é `TSDescInfCompl` (base `TSString`, pattern
  **sem** `\s\S`, não aceita `\n`). A v0.26.12 causou rejeição real do
  SEFIN em produção: `cStat=1235` ("Falha no esquema XML do DF-e") em
  qualquer emissão com quebra de linha no campo. Descoberto ao testar em
  homologação antes do texto com \n ir pra produção de verdade — nenhuma
  nota real chegou a ser emitida com o bug.

## [0.26.12] — 2026-07-17 (⚠️ com bug, ver v0.26.13)

### Corrigido

- **`xInfComp` (Informações Complementares) perdia quebra de linha**:
  `DpsBuilder::montarServ()` chamava `TextoSanitizador::paraNFSe()` sem
  `preservarQuebras: true` pra esse campo — diferente de `xDescServ`
  (Descrição do Serviço), que já tinha o parâmetro desde a v0.19.0. Como
  o colapso acontece na sanitização, ANTES do XML ser montado, qualquer
  `\n`/`\n\n` virava um espaço só e a quebra nunca chegava no SEFIN —
  nem uma DANFSe renderizada de novo a partir do XML autorizado recupera
  o parágrafo. Notas já emitidas antes deste fix mantêm o texto corrido;
  só emissões novas se beneficiam.

## [0.26.11] — 2026-07-03

### Corrigido

- **"Exclusões e Reduções da Base de Cálculo" (bloco TRIBUTAÇÃO IBS / CBS)
  fabricava valor sem IBS/CBS real**: quando a operação não declara
  `<gIBSCBS>` no DPS (CST/cClassTrib "- / -"), o campo mostrava
  `somarExclusoes()` — na prática o ISSQN municipal + PIS/COFINS débito,
  nada a ver com IBS/CBS — como se fosse uma exclusão de base do IBS/CBS.
  Agora mostra "-" quando não há IBS/CBS declarado. Bug real em produção
  (NFS-e 11454, vISSQN=3.69 aparecendo nesse campo).

## [0.26.10] — 2026-07-02

### Alterado

- `renderCelulaAutoFit()` não encolhe mais a fonte indefinidamente — piso
  de 6pt (`TAM_MINIMO_AUTOFIT`, era 4.5pt). Textos que ainda não cabem
  nessa fonte são truncados com reticências (`...`) no final, em vez de
  ficar ilegíveis. Afeta "Nome / Nome Empresarial" (Prestador/Tomador/
  Destinatário/Intermediário) e "Nº NFS-e / Chave NFS-e" (Canhoto).

## [0.26.9] — 2026-07-02

### Corrigido

- **"Nome / Nome Empresarial" sobrepondo "Município / Sigla UF"**: os 4
  blocos que têm esse campo (Prestador, Tomador, Destinatário,
  Intermediário) usavam `Cell()` sem wrap/auto-fit — nomes institucionais
  longos (comuns em cartórios: "OFICIAL DE REGISTRO CIVIL DAS PESSOAS
  NATURAIS E TABELIÃO DE NOTAS DO DISTRITO DE...") vazavam pra cima da
  coluna vizinha. Trocado por `renderCelulaAutoFit()` (mesma técnica da
  chave de acesso no canhoto, v0.26.1) — reduz a fonte em degraus até
  caber.

## [0.26.8] — 2026-07-02

### Corrigido

- **"Ambiente" mostrava "Sistema Nacional" hardcoded, errado**: esse
  campo (item 2.1.1/2.4.3 do Anexo I, "Ambiente Gerador") indica QUEM
  gerou o *documento PDF* — "Sistema Nacional" só vale pro DANFSe oficial
  baixado do ADN. Esse SDK só gera localmente (`danfseLocal`/
  `gerarDoXml`), nunca via ADN nesse fluxo, então o valor correto é
  sempre "Sistema Próprio" (igual ao que outros sistemas terceiros
  mostram nas DANFSe locais deles). Rótulo também corrigido pra
  "Ambiente Gerador" (era só "Ambiente").

## [0.26.7] — 2026-07-02

### Alterado

- Remove fundo cinza (sombreado) de "SITUAÇÃO DA NFS-e" e "FINALIDADE" —
  "EMITENTE DA NFS-e" (mesma linha) mantém o destaque.

## [0.26.6] — 2026-07-02

### Alterado

- `DanfseLayout::formatarChave()` não agrupa mais os 50 dígitos da chave
  de acesso em blocos de 4 separados por espaço — dígitos corridos, a
  pedido.
- Legenda "A autenticidade desta NFS-e pode ser verificada..." abaixo do
  QR Code agora alinhada à esquerda (era centralizada).

## [0.26.5] — 2026-07-02

### Corrigido

- **Moldura externa coberta pelo fundo cinza**: células sombreadas
  encostadas na borda (EMITENTE/SITUAÇÃO/FINALIDADE, VALOR LÍQUIDO DA
  NFS-e, VALOR LÍQUIDO DA NFS-e + IBS/CBS) cobriam um trecho da moldura
  externa, já que ambas ocupam o mesmo X desde a v0.26.4 (moldura sem
  gap). `renderBordaFolha()` movida pro final de `renderizar()` — desenha
  por cima de tudo, garantindo que a linha nunca fica coberta.

### Alterado

- Bloco Canhoto ganha `PADDING_CANHOTO_CM` (0,20cm) de recuo lateral em
  relação à moldura externa — diferente do resto do documento (que
  encosta na moldura por design), o canhoto fica com uma respiração
  visual.

## [0.26.4] — 2026-07-02

### Corrigido

- **Moldura da folha com gap do conteúdo**: `MARGEM_FOLHA_CM` (0.17) era
  menor que `MARGIN_X_CM`/`Y_CABECALHO_CM` (0.30) usados pelo conteúdo —
  deixava uma faixa branca entre a moldura externa e o cabeçalho/blocos
  (nada ficava rente à borda). Igualado a 0.30.
- **Descrição do Serviço sobrepunha TRIBUTAÇÃO MUNICIPAL**: altura fixa
  de 1.10cm pro bloco "Descrição do Serviço" não dava conta de textos
  longos (>2 linhas) — o bloco seguinte começava a desenhar antes do
  texto terminar. Altura agora calculada dinamicamente via
  `TCPDF::getStringHeight()`, mínimo 1.10cm (preserva textos curtos).

## [0.26.3] — 2026-07-02

### Alterado

- Labels do bloco Canhoto ("Data Cientificação", "Identificação e
  Assinatura", "Nº NFS-e / Chave NFS-e") agora em caixa alta, igual ao
  restante dos labels do documento.

## [0.26.2] — 2026-07-02

### Corrigido

- **Cabeçalho com moldura duplicada**: o bloco superior (fundo cinza com
  logo/título/QR) tinha sua própria borda ('DF'), quase encostada na
  moldura externa da folha — efeito visual de borda dupla. Trocado por
  fundo sombreado sem borda própria ('F') + uma única linha divisória
  full-width no rodapé do cabeçalho, encostada na moldura externa (mesmo
  X/largura de `linhaSeparadora()`).

## [0.26.1] — 2026-07-02

### Corrigido

- **Bloco Canhoto estourava a folha**: 3 colunas de largura igual (6,8cm)
  não cabiam "número / chave de 50 dígitos" (~58 chars) na 3ª coluna —
  texto vazava pra fora da borda da página. Colunas agora assimétricas
  (4,5cm / 4,5cm / 11,4cm) + nova `renderCelulaAutoFit()` reduz a fonte
  do valor em degraus até caber, protegendo contra qualquer combinação
  número+chave. Adicionadas linhas divisórias verticais entre as 3
  colunas (visual de tabela, igual ao resto do documento).
- **"SITUAÇÃO DA NFS-e" mostrava o mesmo texto de "FINALIDADE"**: ambos
  usavam "NFS-e regular" — mas são campos com fontes de dados diferentes
  no XML (`cStat` vs `finNFSe`). `labelSituacao()` agora usa "NFS-e
  Gerada" (cStat=100), "NFS-e Cancelada" (101), "NFS-e Cancelada por
  Substituição" (102) — distinto de FINALIDADE.

Bugs encontrados comparando com DANFSe real gerada por outro sistema
próprio (v0.26.0 recém lançada).

## [0.26.0] — 2026-07-02

### Adicionado — Bloco "Canhoto" opcional na DANFSe local (item 2.1.13, Anexo I)

- `DanfseCustomizacao::$canhoto` (novo, `?TipoCanhoto`, default `null` =
  não renderiza — comportamento anterior inalterado). Rodapé com "Data de
  cientificação", "Identificação e Assinatura", "Nº da NFS-e / Chave da
  NFS-e", conforme item 2.1.13 do Anexo I (NT 008/2026), marcado como
  "Opcional" no leiaute.
- `TipoCanhoto::EmBranco` — linhas vazias, pra assinatura física do
  tomador ao receber o DANFSe impresso (uso clássico de "canhoto").
- `TipoCanhoto::PreenchidoAutomaticamente` — preenche "Data de
  cientificação" e "Identificação e Assinatura" com a data/hora de
  emissão da NFS-e, sem exigir assinatura física — só registro formal.
- Implementado só no `DanfseLayoutV2` (V1 sem alteração).

## [0.25.0] — 2026-07-02

### Adicionado — `cCredPres` e `gTribRegular` no grupo IBSCBS

- `Valores::$cCredPres` (opcional, 2 dígitos, `TSRTCCodCredPres`) — Código
  e Classificação do Crédito Presumido de IBS/CBS.
- `Valores::$tribRegular` (opcional, `TribRegular` novo DTO) — grupo
  `<gTribRegular>` com `CSTReg`/`cClassTribReg`, referência à
  classificação tributária regular quando a operação usa uma
  classificação diferente (redução, isenção, diferimento).
- Ordem no XML (`TCRTCInfoTributosSitClas`): `CST → cClassTrib →
  cCredPres? → gTribRegular? → gDif?` (gDif não implementado ainda).

## [0.24.0] — 2026-07-02

### Adicionado — `cTribMun` opcional em `Servico`

- `Servico::$cTribMun` (novo, opcional, 3 dígitos) — Código de tributação
  municipal do ISSQN (`<cTribMun>`, `TCCodTribMun`). Emitido logo após
  `<cTribNac>` em `<cServ>` quando informado. A maioria dos municípios
  não usa esse campo (é só pra prefeituras com codificação própria além
  do `cTribNac` nacional). Validação de formato (3 dígitos) via
  `ValidationException`.

## [0.23.0] — 2026-07-02

### Alterado — `cClassTrib`/`CST` do grupo IBSCBS configuráveis

- `Valores` ganha `$cstIbsCbs` (default `'000'`) e `$cClassTrib` (default
  `'000001'`) — antes hardcoded no `DpsBuilder::appendIBSCBS()`. Só afeta
  o DPS quando `Config::incluirIbsCbs = true` (default `false`,
  inalterado). Validação de formato (3/6 dígitos) via `ValidationException`;
  o SDK não valida a combinação CST × cClassTrib contra a tabela oficial
  da Reforma Tributária — quem chama é responsável por passar a
  combinação certa pro segmento do prestador.

## [0.22.0] — 2026-07-02

### Adicionado — Regras de supressão do Anexo I na DANFSe V2 (notas `**`/`***`)

- **Linha PIS/COFINS transitória (nota `***`)** — "PIS - Débito Apuração
  Própria / COFINS - Débito Apuração Própria / Descrição Contrib. Sociais -
  Retidas" (bloco TRIBUTAÇÃO FEDERAL) só é impressa pra NFS-e com
  competência até `DanfseLayout::DATA_LIMITE_LINHA_PIS_COFINS` — regra
  transitória da rampa da Reforma Tributária prevista no Anexo I. Const
  isolada e comentada (default `2026-12-31`) pra facilitar atualização se
  a SE/CGNFS-e estender o prazo.
- **Linhas `**` suprimidas quando vazias** — "Regime Especial de Tributação
  do ISSQN" (+ Imunidade/Suspensão/Processo) e "Benefício Municipal" (+
  Cálculo do BM/Deduções/Desconto) somem do bloco TRIBUTAÇÃO MUNICIPAL
  quando nenhum dos 4 campos da linha tem dado no XML, conforme nota `**`
  do Anexo I. Regime Especial "Nenhum" (código `0`/ausente) conta como sem
  dado.
- Escopo: só no leiaute V2 (segue o Anexo I da NT 008/2026). V1 é o layout
  legado do ADN e não segue essas notas de rodapé.

## [0.21.0] — 2026-06-25

### Alterado — `NFSe::estaCancelada()` renomeado para `verificarCancelamento()`

- O nome `estaCancelada()` sugeria um getter barato, mas o método **faz uma
  chamada de rede** (consulta os eventos no ADN). Renomeado para
  **`NFSe::verificarCancelamento($chave)`** (e `DownloadService::nfseEstaCancelada`
  → `verificarCancelamentoNfse`). Os nomes antigos continuam funcionando como
  **alias `@deprecated`** — nenhuma quebra de compatibilidade.

### Adicionado — Override de cancelamento/substituição na DANFSe local

A NFS-e do Sistema Nacional **mantém `cStat=100` mesmo após cancelada** —
cancelamento e substituição são *eventos* vinculados, não alteram o status da
emissão original. Logo o XML de `consultar()`/`baixarXml` **não reflete** o
cancelamento, e a DANFSe local nunca exibia a marca d'água "CANCELADA"
(derivava só do `cStat`). Validado: o PDF oficial do SEFIN (`baixarPdf` →
`/danfse/{chave}`) **mostra** a tarja porque o renderizador lê os eventos.

- **Novos campos `DanfseCustomizacao::$cancelada` / `$substituida`** (`?bool`,
  default `null`). Quando não-`null`, **forçam** a marca d'água, com precedência
  sobre o `cStat` do XML. Detecte o estado real via eventos:
  ```php
  $pdf = $nfse->danfseLocal($xml, new DanfseCustomizacao(
      cancelada: $nfse->estaCancelada($chave),
  ));
  ```
- **`DanfseGenerator::definirMarcaAgua()`** — método estático puro que decide a
  marca (`'CANCELADA'` | `'SUBSTITUÍDA'` | `null`) a partir de `DanfseDados` +
  `DanfseCustomizacao`, com a regra de precedência. Testável e usado pelo
  `gerar()`. Default 100% preservado: sem override, o comportamento é idêntico
  (deriva do `cStat`).

## [0.20.0] — 2026-06-25

### Adicionado — Destaque visual de retenções na DANFSe V2 (`destacarRetencoes`)

Recurso de conferência opt-in (base: PR #25 de @luizbasca, com correções).

- **Nova flag `DanfseCustomizacao::$destacarRetencoes`** (`bool`, default
  `false`). Quando `true`, o leiaute V2 pinta de **amarelo** (`COR_AMARELO_DESTAQUE`)
  os campos de retenção efetiva, pra facilitar a conferência do contador:
  ```php
  $pdf = $nfse->danfseLocal($xml, new DanfseCustomizacao(destacarRetencoes: true));
  ```
- **Campos destacados** (só quando há retenção de fato):
  - **ISSQN** — `Retenção do ISSQN` + `ISSQN Apurado`, apenas se `tpRetISSQN`
    for `2` (Retido pelo Tomador) ou `3` (Retido pelo Intermediário) **e** o
    valor apurado for > 0. Em apuração própria pelo prestador, não destaca.
  - **Federal** — `IRRF`, `Contribuição Previdenciária - Retida`,
    `Contribuições Sociais - Retidas` (`vRetCSLL`) e o `Total das Retenções`,
    cada um apenas se o respectivo valor for > 0.
  - **Descrição Contrib. Sociais - Retidas** — destacado apenas quando
    `tpRetPisCofins = 1` (Retido). `PIS/COFINS - Débito Apuração Própria` **não**
    são destacados (débito de apuração própria não é retenção).
- **Default 100% preservado**: sem a flag, o DANFSe sai idêntico ao anterior
  (nenhum campo amarelo). Validado em homologação SEFIN (NFS-e #159, cStat=100)
  gerando o mesmo XML com e sem a flag.

#### Correções sobre a proposta original do PR #25

- O destaque de PIS/COFINS **ignorava a flag** `destacarRetencoes` — pintava de
  amarelo por padrão em qualquer nota com `tpRetPisCofins=1`. Agora passa pelo
  mesmo gate (`$this->destacarRetencoes && ...`).
- O destaque estava sendo aplicado em `PIS/COFINS - Débito Apuração Própria`
  (apuração própria não é retenção) — removido.
- A célula `Contribuições Sociais - Retidas` (`vRetCSLL`) tinha sido removida do
  grid por engano, deixando um vão na primeira linha do bloco federal —
  **restaurada** e incluída no destaque.

### Alterado — Leiaute V2 sem grid de bordas (estilo "formulário aberto" do V1)

- O V2 desenhava um retângulo de borda (`'D'`/`'DF'`) em **cada campo**,
  resultando num grid visualmente pesado. Agora segue o paradigma do V1:
  **sem caixa por campo**. As bordas de célula foram removidas de
  `renderCelula`, `renderCelulaTextoLongo` e `renderCaixaTextoUnico`.
- O preenchimento de fundo (`'F'`, sem traço) é mantido **apenas** para células
  sombreadas (totais/valor líquido) e para o destaque de retenções.

### Alterado — Leiaute V2 adota a moldura e os divisores do V1

Completa o alinhamento visual do V2 ao paradigma "formulário aberto" do V1
(campos com borda em cima/embaixo, sem laterais, e quadro ao redor da folha):

- **Moldura externa da folha**: o V2 não desenhava o quadro ao redor da página.
  Adicionado `renderBordaFolha()` (4 retângulos preenchidos top/bottom/left/
  right, mesma técnica anti-AA do V1), a `0,17 cm` da borda física.
- **Títulos de bloco sem faixa cinza**: `renderTituloBloco` desenhava um
  retângulo cinza (`COR_SOMBREAMENTO`, `'DF'`) atrás do título. Agora segue o
  V1: **linha divisória fina full-width acima** + título em negrito MAIÚSCULAS,
  sem fundo. Novo helper `linhaSeparadora()`.
- **Linhas de supressão** ("DESTINATÁRIO É O PRÓPRIO TOMADOR" / "INTERMEDIÁRIO
  NÃO IDENTIFICADO"): `renderLinhaSupressao` desenhava uma caixa full-width
  (`'D'`). Agora é texto centralizado sob uma linha divisória fina, sem caixa.

### Corrigido — `Total das Retenções` da DANFSe saía sempre `-`

- O `DanfseXmlParser` lia `<vTotalRet>` do **DPS**
  (`//DPS/infDPS/valores/vTotalRet`), onde esse elemento **nunca existe**: pelo
  schema (`TCValoresNFSe`) o `<vTotalRet>` é **computado pelo SEFIN** e vive na
  NFS-e autorizada (`infNFSe/valores`, entre `vISSQN` e `vLiq`). O path errado
  fazia o campo (e seu destaque amarelo) saírem sempre vazios mesmo com
  retenções. Diagnóstico anterior ("não emitimos `<vTotalRet>` no DPS, corrigir
  no `DpsBuilder`") estava equivocado — o DPS **não tem** esse elemento no
  leiaute; não é o emitente que o informa.
- **Fix:** o parser agora lê `infNFSe/valores/vTotalRet` (computado pelo SEFIN).
  **Sem fallback/recálculo**: se o SEFIN não devolver o campo, fica `null`
  (DANFSe mostra `-`). Validado em homologação (NFS-e #161): o SEFIN **emite**
  `<vTotalRet>` e calcula `vRetCP + vRetIRRF + vRetCSLL + vISSQN` (retido).
- A NT SE/CGNFS-e nº 007 esclarece por que não cabe recalcular somando
  `vPis`/`vCofins`: os valores **retidos** de PIS, COFINS e CSLL são **agregados
  no `vRetCSLL`** (conforme `tpRetPisCofins`); os campos `vPis`/`vCofins` são de
  apuração própria (débito), **não** de retenção. Logo somá-los duplicaria.

### Documentação

- Versionada a **NT oficial SE/CGNFS-e nº 007** (adequações RTC) em
  `docs/nt-007-se-cgnfse-rtc-v1.0.pdf` — fonte da regra de agregação de
  retenções PIS/COFINS/CSLL no `vRetCSLL`. Referenciada no `CLAUDE.md`
  (seção Documentação + tabela de achados empíricos).

## [0.19.1] — 2026-06-16

### Corrigido — Caracteres especiais de XML (`&`, `<`, `>`) no conteúdo dos elementos

- `DpsBuilder::el()` usava `DOMDocument::createElement($name, $value)` (forma de
  2 argumentos), que **não escapa** o valor. Qualquer conteúdo com `&`, `<` ou
  `>` — ex: razão social `"COMERCIO & SERVICOS LTDA"` — quebrava a emissão com
  `DOMDocument::createElement(): unterminated entity reference`.
- Agora cria o elemento vazio e anexa o texto via `createTextNode()`, que
  escapa corretamente os caracteres especiais. Como todos os elementos do DPS
  passam por `el()`, o fix cobre tomador, prestador, descrição e demais campos.
- Teste de regressão novo em `DpsBuilderTest` com nome contendo `&` e `<>`.

## [0.19.0] — 2026-06-09

### Adicionado — Quebras de linha preservadas na discriminação do serviço (`xDescServ`)

- `TextoSanitizador::paraNFSe()` ganhou parâmetro opt-in
  `bool $preservarQuebras = false`. Quando ligado, colapsa apenas espaços/tabs
  horizontais e **preserva `\n`** — normaliza `\r\n`/`\r` → `\n`, remove espaço
  nas pontas de cada linha e limita a no máximo 2 quebras consecutivas.
  Comportamento default (single-line) inalterado pros demais campos.
- `DpsBuilder` passa `preservarQuebras: true` ao montar o `<xDescServ>`. Agora
  `Servico::$discriminacao` com `"1 - ordem\n2 - ordem\n3 - ordem"` chega ao
  SEFIN como lista de fato, em vez de virar uma linha só.
- **Validado empiricamente em homologação SEFIN** (NFS-e #152, cStat=100): o
  SEFIN **aceita e preserva** `\n` (0x0A) dentro do `<xDescServ>` — o XML
  autorizado e a DANFSe oficial baixada do ADN renderizam as quebras
  corretamente. Não dá cStat=1235.
- Três testes novos em `TextoSanitizadorTest` cobrindo default (colapsa),
  opt-in (preserva) e limite de quebras consecutivas.

### Adicionado — DANFSe local com leiaute V1 (legado ADN) + arquitetura Strategy

- **Novo enum `PhpNfseNacional\Enums\DanfseVersao`** com `V1` (leiaute ADN
  pré-NT 008) e `V2` (NT 008/2026, default mantido).
- **Refator pra Strategy pattern** — `DanfseGenerator` virou orquestrador
  fino (criação TCPDF + marcas d'água + output); o desenho dos blocos é
  delegado pra `DanfseLayoutStrategy`:
  - `DanfseLayoutV2` (`src/Danfse/Layouts/`) — código original do leiaute
    NT 008/2026 movido aqui sem alteração funcional.
  - `DanfseLayoutV1` (novo) — leiaute pré-NT 008 igual ao ADN, paradigma
    visual "formulário aberto" (sem caixa por campo, separadores horizontais
    finos entre blocos, label-anchor lateral para títulos).
- **API estendida** em `NFSe::danfseLocal()` e `DanfseService::gerarDoXml()`:
  ```php
  $pdf = $nfse->danfseLocal($xml);                              // V2 default
  $pdf = $nfse->danfseLocal($xml, versao: DanfseVersao::V1);    // legado ADN
  ```
- **`DanfseXmlParser` agora extrai `pTotTrib*`** (Federal/Estadual/Municipal
  do grupo `<pTotTrib>` no DPS). Antes não eram parseados; necessário pro
  bloco "Totais Aproximados dos Tributos" do V1.
- **Testes V1 novos** em `DanfseServiceTest`:
  - `test_versao_default_eh_v2` — confirma V2 default
  - `test_versao_v1_renderiza_layout_legado_adn` — verifica marcadores V1
    (título "DANFSe v1.0", label "Inscrição Municipal", ausência de bloco
    IBS/CBS, presença de "TOTAIS APROXIMADOS DOS TRIBUTOS")
  - `test_versao_v1_via_gerarDeDados` — variante low-level
  - `test_versao_v1_homologacao_tem_tarja_sem_validade` — regra `tpAmb=2`
    do bug fix v0.18.1 aplica também ao V1
- **BC-break pré-1.0**: `DanfseGenerator::__construct` agora exige
  `DanfseLayoutStrategy`. Consumidores que instanciavam direto precisam
  passar `new DanfseLayoutV2()` (ou usar `DanfseService` que cuida disso).

### Quando usar V1 vs V2

- **V2 (default)** — NT 008/2026, novo padrão SE/CGNFS-e. Use em novos
  fluxos. Ainda em refino visual (ver disclaimer no `MANUAL.md`).
- **V1** — replica o leiaute que o ADN/SEFIN renderiza hoje em
  `/danfse/{chave}`. Útil pra:
  - Preservar identidade visual quando o ADN desativar o endpoint
    (previsto pra 01/07/2026)
  - Fallback consistente quando o ADN tá instável (HTTP 502 já visto em
    homologação)
  - Clientes que estão acostumados com o layout legado
- V1 NÃO tem bloco TRIBUTAÇÃO IBS/CBS (Reforma Tributária está em rampa,
  ADN ainda não inclui esse bloco). Quando IBS/CBS virar obrigatório, V1
  fica obsoleto.

## [0.18.1] — 2026-06-04

### Corrigido — DANFSe carimbava "SEM VALIDADE JURÍDICA" em NFS-e de PRODUÇÃO via Sistema Nacional

- `DanfseXmlParser` decidia `homologacao = true` com base em
  `ambGer === 2 || tpAmb === 2`. Os dois campos são **conceitos distintos**
  no leiaute oficial (Anexo IV V1.00.02):
  - `ambGer` (linha 14) — **sistema gerador**: 1 = Próprio Município,
    2 = Sefin Nacional.
  - `tpAmb` (linha 50) — **ambiente**: 1 = Produção, 2 = Homologação.
- Como NFS-e emitida pelo **Sistema Nacional em produção** tem
  `ambGer=2 tpAmb=1` (cenário mais comum dos consumidores do SDK em
  produção), a DANFSe vinha com a tarja "NFS-e SEM VALIDADE JURÍDICA"
  carimbada indevidamente.
- O check agora usa apenas `tpAmb === 2`.
- Bug descoberto por **@guicalabria** (Guilherme Calabria Filho) — PR #24.
  Follow-up corrige docblocks/comentários stale em `DanfseXmlParser`,
  `DanfseDados` e `DanfseServiceTest`, e adiciona 3 testes de regressão
  (parser nos dois cenários + DANFSe-PDF sem tarja em produção).

## [0.18.0] — 2026-05-28

### Mudado — `Tomador::$endereco` agora é opcional

- `Tomador::__construct` aceita `endereco: null` (default). Pela leitura do
  Anexo IV V1.00.02 linha 274, o grupo `<toma><end>` é `0-1` (opcional) no
  schema oficial. A lib estava sendo mais estrita que o leiaute exigia.
- `DpsBuilder` omite o grupo `<end>` inteiro quando `endereco === null` —
  ordem TSDestinaDps preservada (`CPF/CNPJ → IM? → xNome → end? → fone? →
  email?`).
- Útil pra emissões avulsas (cartório de balcão, serviço a transeunte,
  qualquer cenário em que o tomador não tem cadastro). Mantém compatibilidade
  total — quem já passava `endereco` continua igual.
- **Validado empiricamente em homologação SEFIN** (NFS-e #146, cStat=100)
  com DPS contendo apenas `<toma><CNPJ>...</CNPJ><xNome>...</xNome></toma>`.
  Outros municípios podem ter parametrização que exija endereço —
  comportamento atrelado a convênio local.
- Dois testes novos: `TomadorTest::test_aceita_endereco_omitido` e
  `DpsBuilderTest::test_tomador_endereco_omitido_nao_emite_grupo_end`.

### Corrigido — Investigação cStat=10 com `serie ≥ 70000` via API

- Achado empírico (não muda código, só documentação): a faixa de série
  `70000+` é reservada pro **EmissorWeb** (`procEmi=2`). Emissões via API
  (`procEmi=1`, que é o que o SDK envia) com `serie="70000"` são rejeitadas
  com **cStat=10** ("série não pertence à faixa do tipo de emissor").
- O SDK já default para `serie="1"` no `Identificacao`. Quem passar série
  explícita deve usar uma faixa fora de 70000+.

## [0.17.0] — 2026-05-18

### Corrigido — `dCompet` saltava pro dia seguinte na virada do dia em SP

- `DpsBuilder` calculava `dhEmi` como `now() - 60s` em `America/Sao_Paulo` e
  `dCompet` via `new DateTimeImmutable()` independente. Na janela
  `00:00:00..00:00:59 SP`, a margem jogava o `dhEmi` pro dia anterior
  enquanto o `dCompet` recém-criado ficava no dia novo — SEFIN rejeitava
  com **E0015** (`dCompet > dhEmi.date`).
- Fix: `dCompet` agora é derivado do mesmo timestamp resolvido do `dhEmi`
  quando `Identificacao::$dataCompetencia` é null. Quando informado
  explicitamente, o override mantém precedência (cenário comum: cobrança
  de competência do mês anterior emitida no início do mês corrente).
- **BC-break (pré-1.0):** `Identificacao::dataCompetenciaResolvida()`
  removido. Era usado só pelo `DpsBuilder` internamente; consumidores que
  chamavam direto precisam ler `Identificacao::$dataCompetencia`.
- Dois testes de regressão novos no `DpsBuilderTest`:
  `test_dCompet_derivado_de_dhEmi_quando_dataCompetencia_nula` simula a
  virada (`dataEmissao=23:59:30 SP`, sem dataCompetencia) e
  `test_dCompet_explicito_independe_do_dhEmi` valida que override toma
  precedência.

### Segurança — Sanitização de dados reais em fixtures e exemplos

- Substituídos por valores fictícios (`12345678000195`, IM `12345`, CPF
  `12345678909`, cMun `3550308`, "Cidade Exemplo", "RUA EXEMPLO", etc.) os
  dados do emissor de smoke real que sobraram em `tests/Unit/**`,
  `tests/fixtures/**` e `examples/**`. Sanitização anterior só cobriu o
  `CHANGELOG.md`.
- Novo `tests/Unit/SanitizacaoTest.php` — guarda que falha o CI se qualquer
  dos padrões sensíveis reaparecer em `src/`, `tests/` ou `examples/`. Lista
  é extensível.

### Corrigido — DANFSe `Red. Alíquota IBS / Red. Alíquota CBS` hardcoded como `- / -`

- **Parser (`DanfseXmlParser`)** — passa a extrair `pRedAliqUF`, `pRedAliqMun`
  e `pRedAliqCBS` de `infNFSe/IBSCBS/valores/{uf,mun,fed}` (XSD V1.01).
- **Gerador (`DanfseGenerator`)** — célula "Red. Alíquota IBS / Red. Alíquota
  CBS" do bloco TRIBUTAÇÃO IBS/CBS agora exibe os valores reais. NFS-e é
  tributo municipal, então o lado IBS prioriza `pRedAliqMun` (fallback
  `pRedAliqUF`); CBS usa `pRedAliqCBS` diretamente. Quando nenhum dos dois
  é informado, mantém `"-"` formatado pra cada lado.
- **Conformidade NT 008/2026 item 2.1.10** — fecha o último gap do checkup
  contra a Nota Técnica que padroniza o DANFSe (API SEFIN de geração será
  descontinuada em 01/jul/2026). Demais requisitos da NT já estavam
  implementados (marca d'água "NFS-e SEM VALIDADE JURÍDICA" em homologação,
  "CANCELADA" e "SUBSTITUÍDA" diagonais, QR Code com texto auxiliar
  apontando pro Portal Nacional, bloco IBS/CBS completo).

## [0.16.0] — 2026-05-18

### Adicionado — Endereço internacional (`<endExt>`)

- **DTO `EnderecoExterior`** — endereço estrangeiro com `codigoPaisIso`
  (2 letras maiúsculas, ex: `'US'`, `'PT'`, `'DE'`), `codigoEnderecamentoPostal`
  (1-11 chars alfanuméricos), `cidade`, `estadoProvinciaRegiao` + os campos
  comuns (logradouro, numero, complemento, bairro). Mapeia para o grupo
  `<endExt>` dentro de `<end>` (XSD V1.01 TCEnderExt linhas 1191-1213).
- **Union type `Endereco|EnderecoExterior`** em `Tomador::$endereco` e
  `Intermediario::$endereco`. O `DpsBuilder` detecta o tipo e emite
  `<endNac>` ou `<endExt>` automaticamente. Caller passa um ou outro.
- **Helper interno `montarEnderecoTcEndereco`** no `DpsBuilder` —
  refatora a montagem de endereço, substituindo a duplicação anterior
  entre tomador e intermediário por uma única função que detecta tipo.

### Casos de uso destravados

- Tomador estrangeiro recebendo serviço (exportação)
- Intermediário internacional (marketplace global)
- Cenários com mistura de partes (prestador BR + tomador exterior + intermediário BR)

### Não incluído (futuro)

- `EnderecoExterior` em `Prestador` — caso raro (prestador estrangeiro
  emitindo NFS-e brasileira); estrutura igual mas requer ajuste no DTO
- `EnderecoExterior` em `obra.endereco` / `atvEvento.endereco` — esses
  usam `TCEnderecoSimples` (sem nação), estrutura diferente do `<endExt>`

### Testes

5 testes novos cobrindo:
- Tomador com endExt + assertions de cada campo
- Tomador continua emitindo endNac quando passa Endereco nacional
- Intermediário com endExt
- Validações de codigoPaisIso (case) e codigoEnderecamentoPostal (length)

Suite total: 286/286 OK. PHPStan level 8 limpo.

## [0.15.0] — 2026-05-18

### Adicionado — Onda 5 (parcial: 3 de 4 grupos do `<serv>`)

Implementa os 3 grupos opcionais de `<serv>` que existem no leiaute
atual (XSD v1.01). Os outros 2 grupos do CSV V1.00.02 (`<explRod>` e
`<lsadppu>`) foram **removidos do leiaute oficial entre v1.00 e v1.01**
— declarados fora-de-escopo.

- **`<comExt>` (Comércio Exterior)** — obrigatório quando
  `tributacaoIssqn = ExportacaoServico` (caso contrário cStat=330):
  - DTO `ComercioExterior` com 8 campos obrigatórios + 2 opcionais
  - 6 enums novos: `ModoPrestacao` (5 cases), `VinculoEntrePartes` (8),
    `MecanismoFomentoPrestador` (9), `MecanismoFomentoTomador` (26),
    `MovimentacaoTemporariaBens` (4), `EnvioMdic` (2)
  - `codigoMoeda` exige 3 dígitos numéricos BACEN (não ISO 4217 alfa):
    USD=220, EUR=978, BRL=790. XSD `TSCodMoeda` pattern `[0-9]{3}`.
  - **Smoke real validou**: NFS-e #142 emitida com cStat=100
    (`tribISSQN=3 + cPaisResult=US + comExt completo`)
- **`<obra>` (Informação de Obra)** — para serviços de construção civil:
  - DTO `InformacaoObra` com `inscImobFisc?` (IPTU) + choice obrigatório
    `cObra` (CNO/CEI) | `cCIB` | `endereco`
- **`<atvEvento>` (Atividade de Evento)** — para shows, conferências:
  - DTO `AtividadeEvento` com nome + período (dtIni/dtFim) + choice
    `idAtividadeEvento` (código municipal) | `endereco`
- **`Servico` ganha 3 parâmetros opcionais**: `$comExt`, `$obra`,
  `$atvEvento`. Ordem oficial no XML: `locPrest → cServ → comExt?
  → obra? → atvEvento? → infoCompl?` (TCServ XSD V1.01).
- **Helper interno `montarEnderecoSimples`** no `DpsBuilder` —
  endereço sem nação, usado em `<obra>/<end>` e `<atvEvento>/<end>`.

### Não incluído

- `<explRod>` (Exploração Rodoviária) — **removido do leiaute v1.01**,
  fora-de-escopo
- `<lsadppu>` (Locação/Sublocação para Particulares) — idem
- Endereço internacional (`endExt`) em `obra/end` e `atvEvento/end` —
  hoje só `endNac`. Onda 4 abrirá isso para todos os endereços.

### Cobertura

9 testes novos cobrindo:
- comExt: emissão completa, opcionais nDI/nRE, validação de codigoMoeda
- obra: cObra, endereço (choice), validação sem choice
- atvEvento: idAtvEvt, validação dataFim < dataInicio
- Ordem dos grupos em `<serv>` segue TCServ

Suite total: 281/281 OK. PHPStan level 8 limpo.

## [0.14.0] — 2026-05-18

### Alterado (BC-break) — caminho para v1.0.0

**Pré-1.0 SemVer permite breaking changes em minor bumps.** Esta release
substitui dois booleans do `Valores` por enums que cobrem todos os
estados reais do leiaute.

- **`Valores::$issqnRetido` (bool) → `Valores::$tipoRetencaoIssqn`
  (`TipoRetencaoIssqn`)**. O campo agora cobre os 3 estados do leiaute
  (XSD `tpRetISSQN`):
  - `TipoRetencaoIssqn::NaoRetido` (1) — default, equivale a `false` antigo
  - `TipoRetencaoIssqn::RetidoPeloTomador` (2) — equivale a `true` antigo
  - `TipoRetencaoIssqn::RetidoPeloIntermediario` (3) — caso novo
- **`Valores::$dispensadoIssqn` (bool) → `Valores::$motivoDispensaIssqn`
  (`?MotivoDispensaIssqn`)**. O bool antigo só dizia "dispensado ou não"
  — o novo enum captura o **motivo** semanticamente (auditoria + log):
  - `null` — default, sem dispensa (emite `<pTotTrib>`)
  - `MotivoDispensaIssqn::OptanteSimplesNacional` — MEI/ME/EPP
  - `MotivoDispensaIssqn::OperacaoImune` — CF 150 VI
  - `MotivoDispensaIssqn::OperacaoIsenta` — isenção municipal
  - `MotivoDispensaIssqn::Outros` — não-incidência, suspensão, etc.

  O valor emitido no XML continua `<indTotTrib>0</indTotTrib>` para
  qualquer case — o motivo é metadado/contexto pra rastreabilidade.

### Migração (consumidores)

```diff
+use PhpNfseNacional\Enums\TipoRetencaoIssqn;
+use PhpNfseNacional\Enums\MotivoDispensaIssqn;

 $valores = new Valores(
     valorServicos: 100.00,
     deducoesReducoes: 20.00,
     aliquotaIssqnPercentual: 4.00,
-    issqnRetido: false,
-    dispensadoIssqn: true,
+    tipoRetencaoIssqn: TipoRetencaoIssqn::NaoRetido,            // ou omitir (default)
+    motivoDispensaIssqn: MotivoDispensaIssqn::OptanteSimplesNacional, // MEI dispensado
 );
```

Mapeamento mecânico:
- `issqnRetido: false` → omitir (default) ou `tipoRetencaoIssqn: NaoRetido`
- `issqnRetido: true` → `tipoRetencaoIssqn: RetidoPeloTomador`
- `dispensadoIssqn: false` → omitir (default null)
- `dispensadoIssqn: true` (cenário típico MEI) → `motivoDispensaIssqn: OptanteSimplesNacional`

### Adicionado
- **Enum `MotivoDispensaIssqn`** (4 cases) — documenta o motivo da
  emissão de `<indTotTrib>0</indTotTrib>` para auditoria.

### Testes
- 5 testes novos cobrindo os 3 estados de `tipoRetencaoIssqn` + os 4
  cases de `motivoDispensaIssqn`. Suite total: 272/272 OK.

## [0.13.0] — 2026-05-18

### Adicionado — Onda 2 (parte 2/2): infoCompl, deduções, PIS/COFINS

- **`<infoCompl>` (Informações Complementares)** — grupo opcional dentro
  de `<serv>`. DTO `InformacoesComplementares` com 3 campos opcionais:
  `xInfComp` (texto livre até 2000 chars), `idDocTec`, `docRef`. Adicionado
  como parâmetro opcional em `Servico::__construct(...)`. Posicionado como
  ÚLTIMO filho de `<serv>` conforme TCServ no XSD.
- **`<documentos>/<docDedRed>` (Deduções com documentos referenciados)** —
  DTO `DocumentoDeducao` cobre o caso comum: choice de identificador
  (`chNFSe` 50 dig | `chNFe` 44 dig | `nDoc` texto livre) + `tpDedRed`
  (enum `TipoDeducaoReducao` com 9 cases) + `dtEmiDoc` + `vDedutivelRedutivel`
  + `vDeducaoReducao`. Enum `Outras` exige `descricaoOutraDeducao`.
  Campo `Valores::$documentosDeducao` (array) — quando preenchido, emite
  `<documentos>` no lugar de `<vDR>` (são choice no schema; validado XOR
  no construtor de `Valores`). Grupo `<fornec>` (fornecedor do documento)
  reservado para iteração futura.
- **`<tribFed>` (Tributação Federal)** — grupo opcional dentro de `<trib>`,
  posicionado entre `<tribMun>` e `<totTrib>`. Inclui:
  - **`<piscofins>`** — DTO `TributacaoPisCofins` + enum `CstPisCofins`
    (10 cases 00-09) + enum `TipoRetencaoPisCofins` (Retido / NaoRetido).
    Cobre CST, BC, alíquotas, valores apurados e indicação de retenção.
  - **Retenções federais flat** — `Valores::$valorRetidoCp`,
    `$valorRetidoIrrf`, `$valorRetidoCsll`. Vão em `<vRetCP>`, `<vRetIRRF>`,
    `<vRetCSLL>`.
- **19 testes novos** cobrindo todos os DTOs, validações XOR/range, ordem
  dos filhos e fluxo emissão. Suite total: 267/267.

## [0.12.0] — 2026-05-18

### Adicionado
- **Grupo `<interm>` (Intermediário da operação)** — DTO `Intermediario`
  + emissão opcional via `$nfse->emitir(..., intermediario: $i)`. Posicionado
  entre `<toma>` e `<serv>` conforme leiaute V1.00.02 (linhas 295-325).
  Suporta PJ (CNPJ) ou PF (CPF), com IM, endereço, fone e email opcionais.
  Útil pra marketplaces/plataformas (delivery, agências de turismo).
  7 testes novos.
- **`NFSe::estaCancelada($chave): bool`** — detecta cancelamento via
  `/contribuintes/NFSe/{chave}/Eventos`. **Forma canônica de detectar
  cancelamento** — `consultar($chave)->cancelada()` NÃO funciona porque
  `consultar()` retorna cStat=100 mesmo após cancelar (cancelamento é
  evento separado, não muda o cStat). 4 testes novos.
- **`docs/schemas/{1.00,1.01}/`** — XSDs oficiais do leiaute SefinNacional
  copiados pra referência local. Cobre DPS, NFSe, evento, pedRegEvento,
  tiposSimples/Complexos/Eventos/Cnc. Fonte canônica para resolver
  patterns, tipos, ocorrências.

### Corrigido
- **`SefinClient::listarEventosNfse` parser** — esperava chave `Eventos`
  mas o endpoint ADN `/contribuintes/NFSe/{chave}/Eventos` retorna na
  verdade o envelope `LoteDFe[]` (mesma estrutura do sync DFe).
  Confirmado empiricamente; aceita o nome canônico + fallbacks compat.
- **`ExigibilidadeSuspensa::$numeroProcesso` valida pattern oficial.**
  XSD `TSNumProcExigSuspensa` (em `tiposSimples_v1.01.xsd`) é
  `[0-9]{30}` — exatamente 30 dígitos numéricos. Antes aceitava qualquer
  string até 30 chars; agora valida estritamente. Empiricamente
  confirmado: NFS-e #141 emitida com sucesso (cStat=100) com formato
  correto, após CNJ formatado/só dígitos serem rejeitados com cStat=1235.

## [0.11.2] — 2026-05-18

### Adicionado
- **`RespostaDfe` ganha métodos derivados** pra responder consultas comuns
  sobre o lote sem novas chamadas HTTP. Listas por status (`chavesCanceladas`,
  `chavesConfirmadas`, `chavesRejeitadas`, `chavesSubstituidas`), filtros de
  itens (`itensNfse`, `itensEvento`), lookup por chave (`foiCancelada`,
  `eventosDaChave`, `statusPorChave`) e agregação (`agruparPorChave`).
  Hierarquia de status: SUBSTITUIDA → CANCELADA → REJEITADA → CONFIRMADA →
  EMITIDA. Filtragem case-insensitive por substring (`CONFIRMACAO_PRESTADOR`,
  `CONFIRMACAO_TOMADOR`, etc. mapeiam todos para "Confirmada"). 15 testes
  novos.

## [0.11.1] — 2026-05-18

### Corrigido
- **`DfeService` parser** — capturava só dois dos três campos importantes
  da resposta do ADN. Smoke real (162 DFes em homologação)
  revelou:
  - SEFIN devolve `DataHoraGeracao` (não `DataHoraRegistro` como presumido).
    Antes do fix, `ItemDfe::$dataHora` ficava sempre `null`.
  - Cada DFe traz `ArquivoXml` embutido (gzip+base64) — XML completo do
    documento já na resposta. Economiza N round-trips de `baixarXml()`
    ao processar um lote.

### Adicionado
- **`ItemDfe::$arquivoXmlGzipB64`** + helper **`arquivoXmlDecodificado(): ?string`**
  pra descompressão sob demanda. Acesso direto ao XML completo de cada
  NFS-e/evento na caixa postal sem chamadas HTTP extras.
- **`examples/sincronizar-dfe-homologacao.php`** — smoke da operação,
  validado em homologação (162 itens em ~1s).

### Notas empíricas
- `tipoEvento` na resposta ADN vem como **string descritiva**
  (`"CANCELAMENTO"`, `"CONFIRMACAO_PRESTADOR"`, `"REJEICAO_PRESTADOR"`),
  não código numérico (`101101`, etc.). PHPDoc do `ItemDfe::$tipoEvento`
  atualizado com valores empíricos.
- Caixa postal do prestador validado tem DFes desde 2023 — **sem limite
  temporal aparente**. Primeira sincronização (`NSU=0`) puxa todo o
  histórico; chamadas subsequentes com `ultimoNsu` persistido são
  incrementais.

## [0.11.0] — 2026-05-18

### Adicionado

- **Retry automático com backoff exponencial em `baixarPdf()`.** O endpoint
  ADN `/danfse/{chave}` é conhecidamente instável (confirmado empiricamente:
  HTTP 502 persistente em homologação). `SefinClient::baixarDanfse()` agora
  retenta em 502/503/504 e erros de conexão, com backoff `1.5s × tentativa`.
  Default 3 tentativas; customizável: `baixarPdf($chave, tentativas: 5)`.
  Códigos 4xx (404, etc.) continuam lançando na primeira (não-transientes).

- **`NFSe::verificarDps($idDps): bool`** — verifica se um DPS já foi enviado
  ao SEFIN sem baixar o corpo (usa `HEAD /dps/{id}`). Útil pra evitar dupla
  emissão (cliente que retenta agressivamente, sequencial reutilizado,
  recovery de crash). Retorna true em 200, false em 404, lança em outros.

- **`NFSe::listarEventos($chave): array`** — lista todos os eventos
  vinculados a uma NFS-e (cancelamento, substituição, manifestações) via
  `GET /contribuintes/NFSe/{chave}/Eventos` no ADN. Útil pra auditoria.

- **`NFSe::sincronizarDfe($ultimoNsu, $maxPaginas): RespostaDfe`** —
  Distribuição de DFe (Documentos Fiscais Eletrônicos). O SEFIN mantém
  uma "caixa postal" por CNPJ onde guarda eventos vinculados — NFS-es
  emitidas contra o CNPJ, cancelamentos recebidos, etc.

  Wire format: `GET /contribuintes/DFe/{NSU}?cnpjConsulta=...&lote=true`.
  Itera paginadamente até esgotar lotes (status `NenhumDocumentoLocalizado`)
  ou atingir `$maxPaginas` (default 20). Retorna `RespostaDfe` com
  `itens`, `ultimoNsu` e `temMais`. O caller persiste `ultimoNsu` pra
  sincronização incremental.

  Novos DTOs em `PhpNfseNacional\Sefin\`: `ItemDfe` e `RespostaDfe`.
  Novo serviço `Services\DfeService` (DI granular).

- **Fallback de extração de CNPJ pelo SAN ICP-Brasil.** `Certificate::fromPfxFile()`
  agora busca o CNPJ na extensão SAN com OID `2.16.76.1.3.3` quando não
  encontra no CN do subject. Resolve certs antigos ou de modelos exóticos
  que têm o CNPJ só no SAN (padrão DOC-ICP-04 da Receita Federal).

- **`TextoSanitizador` com mapping Latin-1 tipográfico.** Substitui en/em-dash,
  aspas curvas, ellipsis Unicode, NBSP e zero-width space pelos equivalentes
  ASCII. Evita E1235 quando o cliente cola texto do Word/Google Docs no
  `xInfComp` ou `discriminacao`. Inspirado no `SUBSTITUICOES_LATIN1` da
  `badbrans/brans-nfe` (MIT).

### Cobertura

32 testes novos (suite total: 219, 587 asserts). PHPStan level 8 limpo.

## [0.10.0] — 2026-05-18

### Adicionado
- **Cobertura completa do `<tribMun>` conforme spec V1.00.02.** O grupo
  passa a aceitar todos os elementos opcionais entre `<tribISSQN>` e
  `<tpRetISSQN>`:
  - **`Enums\TipoTributacaoIssqn`** (4 cases) — substitui o `tribISSQN`
    hardcoded em `1`. Default permanece Operação Tributável.
  - **`Enums\TipoExigibilidadeSuspensa`** (Judicial=1 / Administrativa=2)
    — campo `<tpSusp>` do `<exigSusp>`.
  - **`DTO\BeneficioMunicipal`** — grupo `<BM>` com `nBM` (14 dig)
    + *choice* `vRedBCBM | pRedBCBM`. Validação XOR no construtor.
  - **`DTO\ExigibilidadeSuspensa`** — grupo `<exigSusp>` com
    `tpSusp` + `nProcesso` (até 30 chars).
  - **`Enums\TipoImunidadeIssqn::NaoInformado = 0`** adicionado para
    casar com a spec completa (0–5).
- **Novos campos opcionais em `Valores`** (defaults null, sem BC-break):
  - `?TipoTributacaoIssqn $tributacaoIssqn` → `<tribISSQN>`
  - `?string $codigoPaisResultado` → `<cPaisResult>` (2 chars ISO, p/
    exportação)
  - `?BeneficioMunicipal $beneficioMunicipal` → `<BM>`
  - `?ExigibilidadeSuspensa $exigibilidadeSuspensa` → `<exigSusp>`
  - `?TipoImunidadeIssqn $imunidade` → `<tpImunidade>` (use junto com
    `tributacaoIssqn = Imunidade`)
  - `?float $aliquotaMunicipal` → `<pAliq>` (necessário só p/ município
    NÃO conveniado ao Sistema Nacional NFS-e — não confundir com
    `aliquotaIssqnPercentual` que vai pra `<pTotTribMun>`)
- **`DpsBuilder::appendValores`** emite todos os elementos novos na
  ordem oficial do schema: `tribISSQN → cPaisResult? → BM? → exigSusp?
  → tpImunidade? → pAliq? → tpRetISSQN`. Validado contra spec V1.00.02
  (Anexo IV, linhas 256-267).

### Corrigido
- **`DanfseLayout::tipoTributacaoIssqn()` — labels `tribISSQN` 2/3/4 invertidos.**
  Spec oficial (Anexo IV V1.00.02, linha 256) define:
  `1 = Tributável, 2 = Imunidade, 3 = Exportação, 4 = Não Incidência`.
  Tínhamos `2 = Exportação`, `3 = Não Incidência`, `4 = Imunidade` —
  inversão herdada de presunção sem fonte. Bug latente até hoje porque
  todas as emissões reais até v0.9.0 usavam `tribISSQN=1` (Tributável);
  qualquer NFS-e com imunidade/exportação no DANFSe mostrava texto
  errado. Docblock do `TipoImunidadeIssqn` também corrigido (aplicável
  quando `tribISSQN=2`, não `=4`).

## [0.9.0] — 2026-05-18

### Adicionado
- **`Servico::cTribNac` e `Servico::cNBS` aceitam enum.** O construtor
  agora aceita `ListaServicosNacional|string` e `ListaNbs|string` —
  passar `ListaServicosNacional::S010101` ou a string `'010101'` produz
  o mesmo resultado. As propriedades públicas continuam `string` (BC
  preservado). Quem já passava strings cruas segue funcionando sem
  alterações.
- **`Prestador::$regimeApuracaoSN` (`?RegimeApuracaoSimplesNacional`).**
  Quando setado, o `DpsBuilder` emite `<regApTribSN>` no `<regTrib>` do
  `<prest>`, entre `<opSimpNac>` e `<regEspTrib>`. Default `null` (campo
  é opcional pelo schema — emitido só quando o caller decide). Necessário
  quando o município/SEFIN exige discriminação de regime para ME/EPP.
  Diferente do `gildonei/nfse-nacional`, **não emitimos default mágico**
  (`"1=Caixa"`) quando ausente: deixamos o cStat do portal sinalizar caso
  seja obrigatório no contexto, evitando declarações implícitas erradas.

### Notas
- A flag `Valores::$dispensadoIssqn` (v0.7.0) continua a forma canônica
  pra MEI dispensado — `regimeApuracaoSN` cobre outro plano (regime de
  apuração federal/municipal), são complementares.

## [0.8.0] — 2026-05-18

### Adicionado
- **Enums de tabelas oficiais e cobertura tributária.** Seis novos enums em
  `PhpNfseNacional\Enums\`, sem alterações no `DpsBuilder` ainda (uso
  opcional pelo caller; o wiring no XML virá em PR separado para evitar
  BC-break):
  - `ListaServicosNacional` (335 cases) — códigos `cTribNac` da LC 116/2003
    com `descricao()` íntegra + parsers `item()` / `subitem()` / `desdobro()`.
    Tabela adaptada do projeto MIT [gildonei/nfse-nacional] (atribuição no
    cabeçalho do arquivo).
  - `ListaNbs` (917 cases) — códigos `cNBS` da Nomenclatura Brasileira de
    Serviços, com `descricao()` + parsers `secao()` / `divisao()` / `grupo()`
    / `classe()` / `subclasse()`. Mesma origem MIT.
  - `TipoBeneficioMunicipal` (4 cases: Isenção, RedBC%, RedBCValor,
    AlíquotaDiferenciada) — campo `tpBM` do grupo `<benef>` no DPS.
  - `TipoImunidadeIssqn` (5 cases referentes a CF 150 VI a/b/c/d/e) —
    campo `tpImunidade` do grupo `<tribImunidade>`.
  - `RegimeApuracaoSimplesNacional` (3 cases) — campo `regApTribSN`,
    obrigatório quando `opSimpNac ∈ {2,3}` (MEI/ME/EPP).
  - `TipoRetencaoIssqn` (3 cases: NaoRetido, RetidoTomador,
    RetidoIntermediario) — substituirá o atual `bool $issqnRetido` em
    futura versão maior (BC-break).

  10 testes novos validando `from()`, `descricao()`, parsers e contagem
  mínima. Suite total: 172 testes / 491 asserts.

  [gildonei/nfse-nacional]: https://github.com/gildonei/nfse-nacional

## [0.7.0] — 2026-05-18

### Removido
- **Validação cruzada `"ISSQN apurado = 0 com BC > 0"` no `DpsBuilder`.**
  Validar regra fiscal é responsabilidade do SEFIN, não da lib —
  cenários válidos (MEI dispensado, isenções, novos cTribNac) variam
  por município e mudam com o tempo. A lib agora aceita o cenário e
  monta o XML; quem decide se a operação é fiscalmente válida é o
  portal. O método privado `validarCruzado` foi removido inteiro.

### Adicionado
- **`Valores::$dispensadoIssqn` (default `false`).** Quando `true`, o
  grupo `<totTrib>` é emitido como `<indTotTrib>0</indTotTrib>` em vez
  de `<pTotTrib>` — mesmo padrão que o emissor web do SEFIN utiliza
  para CNPJ MEI. Ambos são opções válidas do *choice* TSTotTrib no
  leiaute SefinNacional 1.6. `pTotTrib` declara as alíquotas
  aproximadas (Lei 12.741/2012); `indTotTrib=0` indica que o valor
  total dos tributos NÃO foi informado — posição correta para
  prestador dispensado.

  Não é BC-break: o default mantém o comportamento atual (pTotTrib).
  3 testes novos em `DpsBuilderTest` cobrem o switch.

- **`<fone>` e `<email>` no grupo `<prest>`.** Quando `Prestador::$telefone`
  ou `Prestador::$email` estão preenchidos, o `DpsBuilder` os emite entre
  `<IM>` e `<regTrib>` — ordem confirmada contra XML real do emissor web
  do SEFIN (NFS-e MEI, abril 2026). Telefone é normalizado (só dígitos),
  email vai como informado. Os campos do DTO existiam desde antes mas não
  iam para o XML, omissão sistemática que ficou evidente no smoke MEI.
  3 testes novos cobrem presença, ausência e ordem dos filhos.

## [0.6.0] — 2026-05-13

### Alterado (BC-break)
- **`Prestador::$inscricaoMunicipal` agora é `?string` (nullable).** Passe
  `null` ou string vazia quando o prestador não deve declarar IM. Quando
  null/vazio, o SDK omite o nó `<IM>` do prestador no DPS. Resolve o
  caso **MEI emitindo em município sem cadastro no CNC NFS-e**, que era
  rejeitado pelo SEFIN com **cStat=120** ("IM do prestador não deve ser
  informada, pois não existem informações complementares registradas no
  CNC NFS-e do município emissor").
- O check `Inscrição municipal vazia` foi removido da validação do
  `Prestador`. String vazia / com espaços agora normaliza para `null`
  em vez de lançar `ValidationException`. Quem sempre passou IM
  preenchida continua funcionando sem mudança.

### Validação empírica
Confirmado em homologação SEFIN com PFX de prestador que TEM informações
complementares registradas no CNC NFS-e do município: DPS construído com
`inscricaoMunicipal: null` resulta em XML SEM `<IM>` dentro do `<prest>`
— SEFIN devolve `cStat=116` "A IM deve ser informada". Inverso simétrico
do `cStat=120` (caso de prestador sem CNC), provando que o mecanismo do
SDK está correto: o caller decide se a IM é enviada, com base no que o
CNC do município espera para o prestador.

## [0.5.2] — 2026-05-13

### Adicionado
- **`CStat::AdnSubstNaoAceitaViaEventos = 1861`** — código do SEFIN/ADN
  que indica que o evento e105102 (Cancelamento por Substituição) não
  pode ser enviado via `POST /nfse/{chave}/eventos`. Pode requerer
  endpoint dedicado ou parametrização específica do município.
  Validado em homologação SEFIN 13/05/2026 — parametrização do
  município ainda não habilita esse evento por essa rota.

## [0.5.1] — 2026-05-13

### Corrigido (3 bugs descobertos por agent durante smoke do nfse-monorepo)

- **Ordem dos elementos `<toma>` no DPS** — schema `TSDestinaDps` exige
  CPF/CNPJ → IM → xNome → **end** → **fone** → **email**. Anterior tinha
  fone/email ANTES do end → cStat=1235 ("invalid child element"). Cenários
  PF/PJ com email/telefone falhavam. Validado em homologação SEFIN.

- **`xDesc` da Substituição (e105102)** — texto exato exigido pela
  enumeração `TS_xDesc` é `"Cancelamento de NFS-e por Substituição"`.
  SDK estava enviando `"Cancelamento por substituição"` → cStat=1235
  ("Enumeration constraint failed"). Mesmo padrão dos eventos de
  Manifestação que já tinham sido corrigidos.

### Modificado (BREAKING — pré-1.0)

- **`EventoSubstituicao` agora usa `MotivoSubstituicao`, não
  `MotivoCancelamento`.** O leiaute SefinNacional 1.6 define dois enums
  distintos pra justificativa de evento:
  - `TSCodJustCanc` (cancelamento simples e101101): 1, 2, 9
  - `TSCodJustSubst` (substituição e105102): 01, 02, 03, 04, 05, 99

  Confundir os dois → cStat=1235. Novo enum `MotivoSubstituicao` com cases:
  - `DesenquadramentoSimples` (01)
  - `EnquadramentoSimples` (02)
  - `InclusaoImunidade` (03)
  - `ExclusaoImunidade` (04)
  - `RejeicaoTomador` (05)
  - `Outros` (99 — exige `xMotivo`)

- **Assinatura de `$nfse->substituir()` mudou:**
  - Antes: `(string $orig, string $subst, MotivoCancelamento, string $just)`
  - Agora: `(string $orig, string $subst, MotivoSubstituicao, string $just = '')`
  - `xMotivo` agora opcional (só obrigatório se `motivo=Outros`)

  Mesma mudança em `SubstituicaoService::substituir()` e
  `EventoSubstituicao::__construct()`.

### Notas

- Suite continua com 152 testes verdes (testes do EventoSubstituicao /
  SubstituicaoService atualizados pra usar `MotivoSubstituicao`).
- PHPStan level 8 limpo.
- Esses bugs nunca foram pegos antes porque não tínhamos testado
  substituição real em homologação SEFIN (só via mock). Smoke do agent
  no `nfse-monorepo` revelou ambos.

## [0.5.0] — 2026-05-13

### Modificado (BREAKING — pré-1.0)

- **API achatada no facade `NFSe`** — removidos os getters de subdomínio
  (`emissao()`, `consulta()`, `cancelamento()`, `substituicao()`,
  `manifestacao()`, `download()`, `danfse()`). As ações agora são métodos
  diretos:

  | Antes (v0.4.x)                                   | Agora (v0.5.0+)              |
  |--------------------------------------------------|------------------------------|
  | `$nfse->emissao()->emitir(...)`                  | `$nfse->emitir(...)`         |
  | `$nfse->consulta()->consultarNfse($chave)`       | `$nfse->consultar($chave)`   |
  | `$nfse->consulta()->consultarDps($chave)`        | `$nfse->consultarDps($chave)`|
  | `$nfse->consulta()->consultarEventos(...)`       | `$nfse->consultarEventos(...)`|
  | `$nfse->cancelamento()->cancelar(...)`           | `$nfse->cancelar(...)`       |
  | `$nfse->substituicao()->substituir(...)`         | `$nfse->substituir(...)`     |
  | `$nfse->manifestacao()->confirmar(...)`          | `$nfse->confirmar(...)`      |
  | `$nfse->manifestacao()->rejeitar(...)`           | `$nfse->rejeitar(...)`       |
  | `$nfse->manifestacao()->anularRejeicao(...)`     | `$nfse->anularRejeicao(...)` |
  | `$nfse->download()->xmlNfse($chave)`             | `$nfse->baixarXml($chave)`   |
  | `$nfse->download()->pdfDanfse($chave)`           | `$nfse->baixarPdf($chave)`   |
  | `$nfse->danfse()->gerarDoXml($xml, $custom)`     | `$nfse->danfseLocal($xml, $custom)` |
  | `$nfse->danfse()->gerarDeDados($dados, $custom)` | `$nfse->danfseLocalDeDados($dados, $custom)` |

  Motivo: a redundância "subdomínio→ação" (`->emissao()->emitir`) era
  ruído visual. API achatada lê melhor pro caso comum.

- **Service classes continuam públicos** em `PhpNfseNacional\Services\` —
  quem usa DI granular (Symfony/Laravel containers, mock por subdomínio)
  pode instanciar `EmissaoService`, `CancelamentoService`, etc. diretamente.
  Só a facade mudou.

### Migração

```php
// v0.4.x
$resp = $nfse->emissao()->emitir($id, $tomador, $servico, $valores);
$resp = $nfse->cancelamento()->cancelar($chave, $motivo, $just);

// v0.5.0
$resp = $nfse->emitir($id, $tomador, $servico, $valores);
$resp = $nfse->cancelar($chave, $motivo, $just);
```

`sed` pra atualizar projeto inteiro:
```bash
sed -i 's/\$nfse->emissao()->emitir/\$nfse->emitir/g; s/\$nfse->cancelamento()->cancelar/\$nfse->cancelar/g; s/\$nfse->substituicao()->substituir/\$nfse->substituir/g; s/\$nfse->manifestacao()->confirmar/\$nfse->confirmar/g; s/\$nfse->manifestacao()->rejeitar/\$nfse->rejeitar/g; s/\$nfse->manifestacao()->anularRejeicao/\$nfse->anularRejeicao/g; s/\$nfse->consulta()->consultarNfse/\$nfse->consultar/g; s/\$nfse->consulta()->consultarDps/\$nfse->consultarDps/g; s/\$nfse->consulta()->consultarEventos/\$nfse->consultarEventos/g; s/\$nfse->download()->xmlNfse/\$nfse->baixarXml/g; s/\$nfse->download()->pdfDanfse/\$nfse->baixarPdf/g; s/\$nfse->danfse()->gerarDoXml/\$nfse->danfseLocal/g; s/\$nfse->danfse()->gerarDeDados/\$nfse->danfseLocalDeDados/g' src/**/*.php
```

### Suite
- 152 testes verdes (sem mudança — testes usam Service direto, não facade).
- PHPStan level 8 limpo.
- Examples e MANUAL.md atualizados.

## [0.4.2] — 2026-05-13

### Adicionado
- **Cobertura de testes ampliada** — 152 testes verdes (era 137):
  - **`ManifestacaoServiceTest`** (7 testes) — Confirmação, Rejeição,
    Anulação Rejeição (PRE+56dig E 59 dígitos puros), idempotência (E0840),
    rejeição (cStat ≠ aceito), validação pré-HTTP de motivo=Outros sem
    xMotivo. Usa Guzzle MockHandler — não depende de SEFIN real.
  - **`DanfseCustomizacaoTest`** ganha `test_pdf_com_logo_prestador_renderiza_sem_quebrar`
    (gera PNG inline via GD pra cobrir o caminho do logo) +
    `test_temLogoPrestador_e_temObservacoesAdicionais_helpers`.
  - **`CertificateTest`** novo (6 testes) — gera PFX self-signed em runtime
    (openssl_pkey_new + openssl_csr_sign + openssl_pkcs12_export). Cobre
    `fromPfxContent`, `fromPfxFile`, senha errada, arquivo inexistente,
    extração de CNPJ do subjectCN, construtor direto com PEMs.
- Cobertura agora atinge ~todas as superfícies públicas do SDK.

## [0.4.1] — 2026-05-13

### Adicionado
- **`DanfseCustomizacao` DTO** — customizações opcionais do DANFSe local:
  - `logoPrestadorPath` — caminho pra logo do prestador (PNG/JPG).
    Renderizado no canto superior direito do bloco PRESTADOR (4cm × 1.26cm).
    NÃO substitui o logo institucional NFSe do cabeçalho (regra NT 008/2026).
  - `observacoesAdicionais` — texto livre concatenado às informações
    complementares vindas do XML (`<xOutInf>`). Max 2000 chars.
- `DanfseService::gerarDoXml($xml, ?$custom)` e
  `DanfseService::gerarDeDados($dados, ?$custom)` aceitam o segundo
  parâmetro opcional.
- `enum CStat`: novo case `ErroFalhaConfiguracao = 999` — erro genérico
  do SEFIN/ADN ("Falha de configuração", geralmente evento não
  habilitado pra município/cenário).

### Validado em homologação SEFIN
- ✅ Confirmação do Prestador (e202201) — cStat=100
- ✅ Rejeição do Prestador (e202205, motivo Duplicidade) — cStat=100
- ⚠️ Anulação da Rejeição (e205208) — cStat=999 ("Falha de configuração").
  Provavelmente parametrização do município ainda não habilita
  esse evento em homologação. Outros municípios podem ter habilitado.

### Corrigido (descoberto durante teste de manifestação)
- **xDesc das manifestações exige prefixo "Manifestação de NFS-e - "** —
  o leiaute SefinNacional 1.6 restringe `TS_xDesc` a uma enumeração
  fechada. Antes: `'Confirmação do Prestador'` (inválido). Agora:
  `'Manifestação de NFS-e - Confirmação do Prestador'` (válido).
  Aplicado em `EventoConfirmacao`, `EventoRejeicao`,
  `EventoAnulacaoRejeicao`.
- **`EventoAnulacaoRejeicao` ganha campo `cpfAgente` obrigatório** —
  schema XSD do `<infAnRej>` exige a ordem `CPFAgTrib → idEvManifRej →
  xMotivo`. Sem o CPF, schema falha com E1235.
- **`EventoAnulacaoRejeicao::idEvManifRej` agora aceita 2 formatos** —
  o leiaute usa `TSIdNumEvento` (59 dígitos puros: chave50 +
  tipoEvento6 + nSeq3), mas o `Id` da Rejeição original vem como
  `PRE` + 56 dígitos. SDK aceita ambos e converte internamente
  pro formato esperado.

### Suite
- 137 testes verdes (+5: 4 do `DanfseCustomizacaoTest` + 1 case novo no enum).
- PHPStan level 8 limpo.

## [0.4.0] — 2026-05-13

### Adicionado
- **Manifestação de NFS-e** — eventos pelo Prestador, Tomador ou
  Intermediário pra confirmar ou rejeitar uma NFS-e emitida. Novo
  service exposto via `$nfse->manifestacao()`:
  - `confirmar(chave, AutorManifestacao)` — gera evento e202201/203202/204203
  - `rejeitar(chave, AutorManifestacao, MotivoRejeicao, ?xMotivo)` — gera
    e202205/203206/204207. xMotivo obrigatório quando motivo=Outros.
  - `anularRejeicao(chave, idRejeicaoOriginal, xMotivo)` — gera e205208,
    desfaz uma Rejeição anterior referenciando o Id dela.
- **3 DTOs de evento novos:** `EventoConfirmacao`, `EventoRejeicao`,
  `EventoAnulacaoRejeicao` (`src/Dps/`).
- **Enum `AutorManifestacao`** com helpers `codigoConfirmacao()` e
  `codigoRejeicao()` que devolvem o código do evento conforme o autor.
- **Enum `MotivoRejeicao`** com 6 cases (Duplicidade, JaEmitidaPeloTomador,
  SemFatoGerador, ErroResponsabilidade, ErroValorOuData, Outros) +
  `label()` e `exigeXMotivo()`.

### Corrigido (breaking)
- **Código do evento de Substituição corrigido** — era `101102`, deveria
  ser **`105102`** conforme o leiaute oficial SefinNacional 1.6
  (Anexo I/Manual de Integração página 56). Bug nunca foi pego porque
  ninguém testou substituição em homologação real (só cancelamento).
  Atualizado:
  - `EventoSubstituicao::codigoTipoEvento()` → `'105102'`
  - Docblocks em `EventoSubstituicao`, `SubstituicaoService`, `EventoNfse`,
    `CStat::CanceladaPorSubstituicao`
  - `MANUAL.md`
  - Teste `EventoSubstituicaoTest`

### Documentado
- `EventoNfse` (interface) lista todos os 16 códigos de evento conhecidos
  do leiaute (cancelamento, substituição, análise fiscal, manifestação,
  ofício, etc.) com descrição. Útil pra quem quiser implementar evento
  customizado fora do SDK.
- `MANUAL.md` ganha seção "Manifestação de NFS-e" com tabela de códigos
  por autor, restrições do leiaute (E1833, E1835) e exemplos de uso.

### Suite
- 131 testes verdes (+12 novos: 4 EventoConfirmacao, 5 EventoRejeicao,
  3 EventoAnulacaoRejeicao).
- PHPStan level 8 limpo.

## [0.3.8] — 2026-05-13

### Adicionado
- **`enum CStat: int`** — códigos de status do SEFIN/ADN tipados.
  53 cases cobrindo:
  - **6 sucessos:** `Emitida` (100), `Cancelada` (101),
    `CanceladaPorSubstituicao` (102), `EventoRegistrado` (135),
    `CancelamentoHomologado` (155), `EventoVinculado` (840 idempotente).
  - **7 erros comuns SEFIN:** `ErroDhEmiPosteriorAoProc` (8),
    `ErroCompetPosteriorAoEmi` (15), `ErroConvenioInativo` (38),
    `ErroRegEspTribComDeducao` (438), `ErroDeducaoNaoPermitida` (440),
    `ErroSchemaXml` (1235), `ErroEmitenteNaoHabilitado` (9996).
  - **40 erros ADN** (1800-2032 — manifestação, análise fiscal,
    bloqueio, compartilhamento) extraídos do Anexo IV oficial do
    leiaute SefinNacional 1.6 (CSV produção).
  - Helpers: `descricao()` retorna mensagem humana; `ehSucesso()`,
    `ehErroSefin()`, `ehErroAdn()`, `ehErroSchema()` pra classificação.
  - Constants estáticos: `aceitosEvento()` ([100, 135, 155, 840]),
    `estadosCancelada()` ([101, 102, 135, 155]).
- **`SefinResposta::eventoIdempotente()`** — true quando cStat=840
  (evento já estava vinculado à NFS-e antes desta tentativa).
  Substitui comparação direta `$resp->cStat === 840` em código cliente.
- **`SefinResposta::cStatTipado()`** — devolve `?CStat`. Use pra
  comparação tipada: `if ($resp->cStatTipado()?->ehErroSchema()) {…}`.

### Modificado
- `CancelamentoService` e `SubstituicaoService` agora usam
  `CStat::aceitosEvento()` em vez de array hardcoded `[100, 135, 155, 840]`.
- Logs `'ja_existia' => $cStat === 840` viraram `=== CStat::EventoVinculado->value`.
- Examples `cancelar.php` e `substituir.php` usam `$resp->eventoIdempotente()`.

### Suite
- 119 testes verdes (+9 novos: 8 do `CStatTest` + 1 ajustado).
- PHPStan level 8 limpo.

## [0.3.7] — 2026-05-13

### Adicionado
- **`Identificacao::$dataEmissao`** opcional — override de `dhEmi`
  pra cenários "tipo contingência" (DPS gerada offline e enviada
  retroativa). Default null = `DpsBuilder` gera com `now()` SP -60s
  como sempre. Quando preenchido, usa o valor exato (sem margem de
  60s), convertido pra `America/Sao_Paulo`.
- **PHP 8.5 na matriz CI** — workflow agora roda em PHP 8.1, 8.2,
  8.3, 8.4, 8.5.
- **Seção "Emissão retroativa (~contingência)" no `MANUAL.md`** com
  tabela de limites empíricos, erros comuns, e exemplos de uso. Validado
  emitindo 6 NFS-es (#64–#66) em homologação SEFIN com `dhEmi` recuado
  -1d, -7d, -30d, -45d, -60d, -61d, -62d, -63d (todas ✅) e `-64d` em
  diante (rejeitadas por motivos diferentes — ver tabela na doc).
- Tabela de arredondamento ampliada no `MANUAL.md` com casos "acima de
  5 na 3ª casa" validados empiricamente em PHP 8.4 + homologação SEFIN:
  - `3.5995` → `pTotTribMun=3.60` (transborda unidade), `pAliqAplic=4.00`
    (NFS-e #63)

### Modificado (breaking — pré-1.0)
- **`TipoEmissaoDps` corrigido** — enum estava conceitualmente errado,
  copiado do mundo NF-e (que tem Normal/Contingencia/ContingenciaOffline).
  No SefinNacional 1.6 o `tpEmit` identifica QUEM emite, não o modo
  online/offline. Cases corretos (alinhado com Anexo IV do leiaute oficial):
  - `Prestador` (1) — antes `Normal` — emissão pelo prestador (default)
  - `Tomador` (2) — antes `Contingencia` — leiaute aceita mas SEFIN
    rejeita com cStat=9996 ("não permitida nesta versão da aplicação")
  - `Intermediario` (3) — antes `ContingenciaOffline` — mesma situação
  Validado empiricamente em homologação 13/05/2026 tentando `tpEmit=2`
  e `tpEmit=3`.
- **Não existe "contingência" como flag dedicada na SefinNacional 1.6**
  (diferente da NF-e). Cenários offline são tratados via `dhEmi`
  retroativo + tpEmit=1 (Prestador). Ver seção dedicada no MANUAL.

### Achados documentados
- Achado reforçado: independente do `pTotTribMun` enviado (3.51, 3.56,
  3.60, 4.00, …), SEFIN sempre aplica o `pAliqAplic` cadastrado pelo
  município — confirmando que o campo é puramente declaratório (Lei
  12.741/2012).
- **Limite de retroatividade do convênio:** SEFIN aceita `dhEmi`
  retroativo sem limite fixo de dias. O que limita é (a) **vigência do
  convênio do município** (cStat=38 quando convênio inativo na data) e
  (b) **parametrização tributária histórica** (cStat=440 quando regra de
  dedução/regime mudou). Pro município validado: convênio ativo
  há aproximadamente 63 dias na data do teste.

### Suite
- 110 testes verdes (+1 novo:
  `test_dhEmi_aceita_override_via_Identificacao_dataEmissao`).
- PHPStan level 8 limpo.

## [0.3.6] — 2026-05-13

### Documentado
- **Achado importante: `pTotTribMun` é declaratório, não tributário.**
  Validado empiricamente em homologação SEFIN: enviando alíquotas 3.51,
  3.56 pro prestador testado (LC 116 item 21.01), SEFIN ignorou o valor
  enviado e usou o `pAliqAplic` oficial cadastrado pela prefeitura
  pra calcular o ISSQN. Ou seja: o `pTotTribMun` no DPS é
  apenas a "alíquota aproximada de tributos municipais" pra Lei
  12.741/2012 (Transparência Fiscal) — NÃO define a alíquota efetiva
  do ISSQN. A alíquota real vem do cadastro tributário do município
  e aparece no `<pAliqAplic>` da resposta autorizada.
- **Tabela de comportamento de arredondamento** validada empiricamente
  em PHP 8.4 (NFS-es #61 e #62 emitidas em homologação) — input vs
  output no DPS vs `pAliqAplic` na resposta SEFIN.
- **Caveat float-point esclarecido:** PHP 8+ corrigiu o caso clássico
  (`round(0.115, 2)` agora retorna `0.12` corretamente em PHP 8.1+).
  Como o SDK requer PHP 8.1+, esse pega não atinge mais.
- **Tabela de `cTribNac` por segmento** adicionada ao `MANUAL.md` —
  cobre cartório, advocacia, medicina, engenharia, contabilidade,
  educação, informática, construção civil, transporte. Cada segmento
  tem seus códigos LC 116/NBS específicos; SDK aceita qualquer um via
  parâmetros do `Servico`.

## [0.3.5] — 2026-05-13

### Adicionado
- **`Tomador::$inscricaoMunicipal`** opcional — quando preenchido, emite
  `<toma><IM>` no DPS conforme leiaute SefinNacional 1.6 (schema TSDestinaDps).
  Útil quando o tomador é PJ no mesmo município do prestador (cruzamento de
  dados pela prefeitura, imunidade tributária por IM). Em cartórios de
  registro de imóveis fica null normalmente.

### Removido (breaking — pré-1.0)
- **`Config::ehProducao()`** — método helper redundante. Use comparação direta
  com o enum: `$config->ambiente === Ambiente::Producao`. Segue convenção do
  `nfephp-org/sped-nfe` que também não tem helper.

### Documentado
- **Precisão e arredondamento** detalhado em `MANUAL.md` e no docblock de
  `Valores`:
  - Valores monetários: 2 casas decimais.
  - Alíquotas (`pTotTribMun`): **2 casas decimais fixas no DPS**, leiaute
    SefinNacional 1.6 restringe ao tipo `TSDec3V2`. **Diferente da NF-e**
    (NT 03.14, que ampliou pra 4 casas) — enviar 4 casas resulta em E1235
    ("Pattern constraint failed"). Confirmado empiricamente em homologação
    SEFIN: tentamos `pTotTribMun=4.0000` e foi rejeitado; `4.00` é aceito.
  - Modo `HALF_UP` do PHP `round()`: 0.125 → 0.13, 0.005 → 0.01.
  - Caveat float-point: `round(0.115, 2) = 0.11` (não `0.12`) porque
    `0.115` em binário é `0.114999…`.

### Modificado
- `MANUAL.md` reflete remoção de `ehProducao` e adição de IM no Tomador.

### Validado
- NFS-e #60 emitida em homologação SEFIN com `pTotTribMun=4.00` (2 casas)
  após confirmar que 4 casas são rejeitadas.
- Suite: 109 testes verdes (+4: `pTotTribMun_2_casas`,
  `pTotTribMun_arredonda`, `tomador_IM_omitida_quando_null`,
  `tomador_IM_emitida_quando_preenchida`).

## [0.3.4] — 2026-05-13

### Adicionado
- **Toggle `Config::incluirIbsCbs`** (default `false`) — controla se o bloco
  `<IBSCBS>` é incluído no DPS de envio. Validado empiricamente em homologação:
  SEFIN aceita DPS com OU sem o bloco — quando ausente, o IBSCBS também não
  aparece na resposta autorizada (opt-in pelo emissor).
  - NFS-e #58 emitida com toggle on → resposta tem IBSCBS completo
    (IBS UF 0.10%, IBS Mun 0%, CBS 0.90%, total R$ 0.97 sobre R$ 100)
  - NFS-e #59 emitida com toggle off → resposta sem IBSCBS, idêntico ao
    comportamento atual do `hadder/nfse-nacional`
- Example `emitir-homologacao.php` aceita env `INCLUIR_IBSCBS=1` pra ligar
  o toggle.

### Modificado (breaking — pré-1.0)
- `DpsBuilder` deixa de incluir `<IBSCBS>` por padrão. Pra manter o
  comportamento da v0.3.3 (sempre incluir): passar `incluirIbsCbs: true` no
  `Config`.

### Corrigido
- **`dCompet` agora respeita timezone do `dhEmi`** — gerava DPS com
  `dCompet > dhEmi.date` em servidores com PHP em UTC durante horário noturno
  (00:00–03:00 UTC = ainda dia anterior em SP). SEFIN rejeitava com cStat=15
  E0015 ("data de competência posterior à data de emissão"). Fix: formatar
  `dCompet` em `America/Sao_Paulo` (mesma tz do `dhEmi`).
- **`Total do IBS/CBS` na DANFSe local** — usava `<vTotNF>` (= valor total
  da nota) em vez de somar `<vIBSTot> + <vCBS>`. Bug visível: NFS-e de R$
  100,00 com IBS/CBS de R$ 0,97 mostrava "Total IBS/CBS = R$ 100,00" e
  "Líquido + IBS/CBS = R$ 200,00". Após fix: R$ 0,97 e R$ 100,97.
- 105 testes verdes (era 103); novos testes regressivos pro dCompet em UTC,
  pro toggle IBSCBS (on/off), e pro cálculo do total IBS/CBS no parser.

## [0.3.3] — 2026-05-12

### Adicionado
- **`MANUAL.md`** — referência completa da API estilo Swagger em Markdown
  (670 linhas). Cobre toda a superfície pública por operação: bootstrap
  (Certificate, Prestador, Endereco, Config, NFSe::create), 6 operações
  com assinatura/parâmetros/retorno/exceções/exemplo (emissão, consulta,
  cancelamento, substituição, download, DANFSe local), tipo de retorno
  (SefinResposta), DTOs de entrada, enums, hierarquia de exceções,
  eventos customizados (extensibilidade), apêndice OpenSSL legacy provider.
- README aponta pro MANUAL no topo.

### Corrigido
- **CI: PHPUnit em PHP 8.3** falhava porque o Composer instalado pelo
  `setup-php@v2` rejeitava o GHS token JWT-formatado e printava ele
  inteiro na mensagem de erro (vazamento em log público — token já
  expirado). Mitigações:
  - `permissions: contents: read` no workflow (limita escopo do GITHUB_TOKEN)
  - `COMPOSER_AUTH: '{}'` no step Install (deps são todas públicas no
    Packagist, não precisa autenticar contra GitHub)
  - `actions/checkout@v4` → `@v5` (Node.js 20 deprecation jun/2026)

## [0.3.2] — 2026-05-12

### Adicionado
- **Substituição de NFS-e (evento e101102)** — `EventoSubstituicao` +
  `SubstituicaoService`, exposto como `$nfse->substituicao()->substituir(
  $chaveOriginal, $chaveSubstituta, $motivo, $justificativa)`. Reusa o
  `EventoBuilder` genérico — só adiciona `chSubstituta` no grupo
  `<e101102>`. Mesma regra de aceitação de cStat do cancelamento (100,
  135, 155 → ok; 840 → idempotente; demais → SefinException).
- **5 examples novos** cobrindo o ciclo de vida completo: `cancelar.php`,
  `substituir.php`, `consultar.php`, `download.php` e `danfse-local.php`,
  mais um `_bootstrap.php` compartilhado (env vars do prestador →
  `NFSe::create()`).
- **Workflow CI no GitHub Actions** (`.github/workflows/ci.yml`) — PHPUnit
  matriz PHP 8.1/8.2/8.3/8.4 + PHPStan level 8 em job separado. Cache do
  Composer.
- **`CancelamentoServiceTest`** (3 testes) — cobre regra de cStat aceito
  ({100, 135, 155, 840} → ok; demais → SefinException).
- **`SubstituicaoServiceTest`** (3 testes) — espelha o cancelamento.
- **`EventoSubstituicaoTest`** (5 testes) — validações da DTO (chaves de 50
  dígitos, chaves diferentes, justificativa 15-200 chars, máscaras).
- **`DownloadServiceTest`** (5 testes) — valida chave de acesso, cobre
  pdfDanfse (sucesso, conteúdo não-PDF, HTTP ≠ 200) e xmlNfse (extração do
  envelope gzip+base64).
- **DTO tests** — `EnderecoTest` (7), `IdentificacaoTest` (7),
  `ServicoTest` (5), `PrestadorTest` (5). Total da suíte: **102 testes**
  (era 62).

### Modificado
- `Signer` deixou de ser `final` pra permitir extensão em testes (mock do
  fluxo de assinatura sem precisar gerar PFX). Sem impacto em código de
  produção.
- `composer.json` — script `phpstan` passa `--memory-limit=512M` (a análise
  estourava o default de 128 MB).

### Documentação
- README — removido "Em desenvolvimento, falta bateria de testes" (já são
  102). Adicionado bloco "Substituição" + roadmap atualizado. Badges CI /
  Packagist / PHP version / License.

## [0.3.1] — 2026-05-12

### Adicionado
- **Lookup IBGE de municípios** (`Support/IbgeMunicipios`) — 5.571 municípios
  brasileiros embarcados em `resources/data/ibge-municipios.json` (240 KB),
  permite resolver "Município / Sigla UF" a partir do código IBGE de 7 dígitos
  quando o XML da NFS-e só traz o código (caso comum em DPS).
- Subclasse `TcpdfSemLink` que neutraliza o link "Powered by TCPDF" injetado
  pelo TCPDF no rodapé.

### Corrigido
- **Texto de autenticidade do QR Code invadindo o bloco PRESTADOR** —
  largura aumentada de 2,2cm pra 4,78cm (toda a coluna 4), o que faz o
  MultiCell respeitar a quebra de 3 linhas prevista na NT 008 item 2.4.3
  em vez de quebrar em 9+ linhas estreitas.
- **Blocos suprimidos (Destinatário/Tomador/Intermediário não identificados)**
  agora ocupam uma linha única (altura 0,40 cm) com o texto centralizado,
  no estilo do ADN, em vez de ocupar título + caixa separados (item 2.3.1
  e 2.3.2 da NT 008).
- **Tomador/Destinatário/Intermediário** mostravam "-/-" no campo
  "Município / Sigla UF" quando o XML do DPS só trazia o código IBGE (sem
  o nome do município) — agora faz lookup automático na base IBGE.
- "Powered by TCPDF (www.tcpdf.org)" removido do rodapé do DANFSe.

### Refatorado
- Extraídas constantes `Config::NFSE_NAMESPACE` e `Config::LEIAUTE_VERSAO`
  pra remover hardcoding de `'http://www.sped.fazenda.gov.br/nfse'` e
  `'1.01'` em `DpsBuilder`, `EventoBuilder` e `DanfseXmlParser`.

## [0.3.0] — 2026-05-12

### Adicionado
- **DANFSe NT 008/2026 completo** — refatoração total do `DanfseGenerator`
  seguindo a Nota Técnica nº 008/2026 da SE/CGNFS-e (v1.0). Implementa
  todos os 13 blocos obrigatórios do Anexo I:
  1. Cabeçalho (logo NFSe + DANFSe v2.0 + município + ambiente + QR Code)
  2. Dados da NFS-e (chave, número, datas, situação, finalidade)
  3. Prestador / Fornecedor (com Simples Nacional e Regime de Apuração)
  4. Tomador / Adquirente
  5. Destinatário da Operação (com supressão automática item 2.3.2)
  6. Intermediário da Operação (com supressão automática item 2.3.1)
  7. Serviço Prestado (códigos + descrição tributação + descrição serviço)
  8. Tributação Municipal (ISSQN)
  9. Tributação Federal (exceto CBS) — IRRF/INSS/CSLL/PIS/COFINS
  10. Tributação IBS/CBS (Reforma Tributária)
  11. Valor Total da NFS-e (com VALOR LÍQUIDO + IBS/CBS sombreado)
  12. Informações Complementares (com Totais Aproximados Lei 12.741/2012)
- **`docs/nt-008-se-cgnfse-danfse-20260505.pdf`** — NT oficial incluída no
  pacote pra referência (sistema deve gerar DANFSe local após 01/07/2026
  quando o ADN/Portal Nacional será desativado).
- **`resources/assets/logo-nfse-horizontal.png`** — logo oficial NFSe
  pra renderização no cabeçalho.
- **Marca d'água "CANCELADA"/"SUBSTITUÍDA"** — diagonal -45°, cinza K35,
  50pt, conforme item 2.5.1/2.5.2 da NT 008.
- **Tarja "NFS-e SEM VALIDADE JURÍDICA"** — vermelha M100/Y100 no
  cabeçalho quando `tpAmb=2` (homologação/produção restrita).
- **Suporte completo a tipos de bloco supressível** (item 2.3 da NT):
  - "TOMADOR/ADQUIRENTE DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e"
  - "O DESTINATÁRIO É O PRÓPRIO TOMADOR/ADQUIRENTE DA OPERAÇÃO"
  - "INTERMEDIÁRIO DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e"
  - "TRIBUTAÇÃO MUNICIPAL (ISSQN) - OPERAÇÃO NÃO SUJEITA AO ISSQN"
- **2 testes novos** validando estrutura NT 008 (16 blocos/labels obrigatórios
  + tarja homologação) — 61 testes totais.

### Modificado (breaking)
- **`DanfseDados`**: novo esquema com arrays por bloco
  (`prestador`, `tomador`, `destinatario`, `intermediario`, `servico`,
  `tributacaoMunicipal`, `tributacaoFederal`, `tributacaoIbsCbs`,
  `valorTotal`, `informacoesComplementares`). Versão 0.2.x tinha
  `valores` e `tributos` planos — quem consumir diretamente o DTO
  precisa migrar.
- **`DanfseXmlParser`**: extração reorganizada por bloco, com helpers
  pra parsing de IBS/CBS, Tributação Federal e Informações Complementares.
- **`DanfseLayout`**: constantes alinhadas com a tabela 2.4.5 da NT 008
  (coordenadas em cm, fontes Arial/Microsoft Sans Serif, sombreamento
  5%, etc).

### Corrigido
- Sobreposição visual entre blocos (era causada por posicionamento Y
  absoluto). Agora layout é sequencial via cursor `$this->cursorY`.
- QR Code não renderizava por falta de autoload do `TCPDF2DBarcode`
  (não é PSR-4). Adicionado require manual em `DanfseGenerator`.

## [0.2.0] — 2026-05-12

### Adicionado
- **`DanfseService`** (`$nfse->danfse()`) — fachada que orquestra
  `DanfseXmlParser` + `DanfseGenerator` pra gerar PDF DANFSE local a partir
  do XML autorizado (NT 008/2026). Alternativa ao download via ADN.
- Testes pra `EventoBuilder`, `DanfseXmlParser`, `DanfseService` e
  `SefinClient::parsearResposta` (23 testes novos, 58 totais).

### Corrigido
- **`EventoBuilder`** — formato do atributo `Id` do `<infPedReg>` ajustado pra
  `PRE+chave(50)+tpEvento(6)` (59 chars), alinhando com o schema
  `TSIdPedRegEvt` do SEFIN Nacional 1.6. Versão anterior usava `EVT` + 2
  dígitos de `nSequencial`, o que disparava E1235 ("Pattern constraint
  failed").
- **`EventoBuilder`** — ordem dos elementos filhos do `<infPedReg>` corrigida
  pra `tpAmb → verAplic → dhEvento → CNPJAutor → chNFSe → grupo`, conforme
  exigido pelo schema. Versão anterior emitia `chNFSe` primeiro e falhava
  com E1235.
- **`SefinClient::parsearResposta`** — agora reconhece também o formato de
  erro do endpoint de eventos, que usa a chave singular `erro` (em vez de
  `erros`) e subcampos `codigo/descricao/complemento` (lowercase, em vez de
  Capitalizado). Cobertura ampliada pra qualquer campo `*XmlGZipB64` no
  payload de sucesso (não só `nfseXmlGZipB64`).
- **`SefinClient::extrairXmlDoEnvelope`** (renomeado de
  `descomprimirSeNecessario`) — agora usa `json_decode` em vez de regex
  pra extrair o campo `*XmlGZipB64`. O regex anterior falhava em JSON
  pretty-printed por causa do espaço em `": "`, fazendo
  `DownloadService::xmlNfse()` devolver o JSON cru em vez do XML.
- **`CancelamentoService`** — aceita cStat ∈ `{100, 135, 155}` como
  sucesso de evento e cStat `840` (E0840) como idempotente (cancelamento
  já registrado previamente).

### Refatorado
- `SefinClient::descomprimirSeNecessario` → `extrairXmlDoEnvelope` (nome
  descreve o que faz: extrai o XML cru do envelope JSON gzip+base64).

## [0.1.0] — 2026-05-12

### Adicionado
- Primeira versão pública. Suporta emissão DPS, consulta, cancelamento,
  download (XML + DANFSE) e geração local do DANFSE (NT 008/2026).
- Framework-agnostic — só depende de PSR-3 (Logger), PSR-18 (HTTP),
  Guzzle e TCPDF.
