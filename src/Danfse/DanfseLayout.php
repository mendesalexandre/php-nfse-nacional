<?php

declare(strict_types=1);

namespace PhpNfseNacional\Danfse;

use PhpNfseNacional\Support\Documento;

/**
 * Constantes de layout pro DANFSe conforme NT 008/2026 (SE/CGNFS-e v1.0).
 *
 * Documento A4 retrato (210 × 297 mm). Todas as coordenadas em centímetros
 * batem com a tabela 2.4.5 da NT 008. Layout é absoluto (não fluido) —
 * blocos têm posição fixa pra garantir conformidade visual com o Anexo I.
 *
 * Ordem dos blocos (Anexo I):
 *   1. Cabeçalho  (logo NFSe + título + município + ambiente + QR Code)
 *   2. DADOS DA NFS-e (chave, número, datas, situação)
 *   3. PRESTADOR / FORNECEDOR
 *   4. TOMADOR / ADQUIRENTE
 *   5. DESTINATÁRIO DA OPERAÇÃO
 *   6. INTERMEDIÁRIO DA OPERAÇÃO
 *   7. SERVIÇO PRESTADO
 *   8. TRIBUTAÇÃO MUNICIPAL (ISSQN)
 *   9. TRIBUTAÇÃO FEDERAL (EXCETO CBS)
 *  10. TRIBUTAÇÃO IBS / CBS
 *  11. VALOR TOTAL DA NFS-E
 *  12. INFORMAÇÕES COMPLEMENTARES
 *  13. CANHOTO (opcional)
 *
 * Marca d'água "CANCELADA"/"SUBSTITUÍDA" — diagonal, 50pt mínimo, cinza K35
 * (item 2.5.1/2.5.2 da NT 008).
 */
final class DanfseLayout
{
    // ================================================================
    // REGRA TRANSITÓRIA — nota "***" do Anexo I (NT 008). ATUALIZAR AQUI
    // se a SE/CGNFS-e estender/alterar o prazo.
    // ================================================================
    /**
     * Data-limite (`dCompet`) até a qual a linha "PIS - Débito Apuração
     * Própria / COFINS - Débito Apuração Própria / Descrição Contrib.
     * Sociais - Retidas" (bloco TRIBUTAÇÃO FEDERAL) é impressa no DANFSe.
     * NFS-e com competência POSTERIOR a esta data não imprimem a linha —
     * Transição prorrogada até fevereiro pelo comunicado RFB/CGIBS de
     * dezembro de 2026; veja docs/ibs-cbs.md.
     */
    public const DATA_LIMITE_LINHA_PIS_COFINS = '2027-02-28';

    /**
     * Data-limite (`dCompet`) a partir da qual o DETALHE do bloco
     * "TRIBUTAÇÃO IBS/CBS" (CST/cClassTrib, alíquotas, valores apurados)
     * passa a ser impresso no DANFSe. Antes disso o IBS/CBS já pode ser
     * ENVIADO no DPS (evita rejeição do SEFIN quando o grupo se tornar
     * obrigatório), mas o detalhe não é destacado no documento auxiliar.
     * Override manual via `DanfseCustomizacao::$exibirValoresIbsCbs`.
     *
     * NÃO afeta as colunas "Total do IBS/CBS" / "VALOR LÍQUIDO DA NFS-e +
     * IBS/CBS" (bloco VALOR TOTAL DA NFS-E) — essas sempre mostram o
     * valor real (0,00 default), confirmado contra DANFSe real do portal
     * nacional. `vTotNF = vLiq` (2026) se dá porque o total do IBS/CBS é
     * 0 na prática durante a rampa, não porque o campo é escondido.
     */
    public const DATA_INICIO_DESTAQUE_IBSCBS = '2027-01-01';

    /** Competência inicial para incluir IBS/CBS no valor total do DANFSe. */
    public const DATA_INICIO_IBSCBS_NO_TOTAL = '2027-03-01';

    // ============ Dimensões da página (A4 retrato) ============
    public const PAGE_WIDTH_MM = 210.0;
    public const PAGE_HEIGHT_MM = 297.0;

    // Margem 0,30cm conforme tabela 2.4.5 (coluna "Esq." mínima = 0.30)
    public const MARGIN_X_CM = 0.30;
    public const MARGIN_Y_CM = 0.30;
    public const CONTENT_WIDTH_CM = 20.40;  // largura útil (tabela 2.4.5)

    // ============ Cores ============
    /** Texto preto sólido K100 (NT 008 item 2.4) */
    public const COR_TEXTO = [0, 0, 0];

    /** Fundo amarelo para destaque de retenções (conferência opt-in) */
    public const COR_AMARELO_DESTAQUE = [255, 255, 153];

    /** Borda preta (linhas divisórias 0,5pt — item 2.2.3) */
    public const COR_BORDA = [0, 0, 0];

    /** Sombreamento cinza claro 5% (cabeçalho, títulos de blocos, Emitente) */
    public const COR_SOMBREAMENTO = [242, 242, 242];

    /** Tarja vermelho sólido M100/Y100 = #FF0000 (homologação "SEM VALIDADE JURÍDICA") */
    public const COR_VERMELHO_HOMOL = [255, 0, 0];

    /** Marca d'água "CANCELADA" — cinza K35 (NT 008 item 2.5.1) */
    public const COR_MARCA_AGUA = [165, 165, 165];

    // ============ Fontes (NT 008 item 2.4) ============
    // Arial pros títulos/labels, Microsoft Sans Serif pros conteúdos.
    // Como TCPDF não inclui essas fontes nativamente, usamos `helvetica`
    // (substituto métrico de Arial) e `helvetica` também pra conteúdos —
    // visualmente compatível e sem necessidade de instalar fontes externas.
    // Quem quiser as fontes originais pode instalar via tools/fonts_install.
    public const FONTE_TITULO = 'helvetica';      // ≈ Arial
    public const FONTE_CONTEUDO = 'helvetica';    // ≈ Microsoft Sans Serif

    /** Item 2.4.3 — "DANFSe v2.0" e "Documento Auxiliar da NFS-e": 9pt bold Arial */
    public const TAM_CABECALHO_TITULO = 9;

    /** Item 2.4.3 — Município no canto direito: 8pt normal */
    public const TAM_CABECALHO_MUNICIPIO = 8;

    /** Item 2.4.3 — Ambiente Gerador / Tipo de Ambiente: 6pt normal */
    public const TAM_CABECALHO_AMBIENTE = 6;

    /** Item 2.4.3 — texto abaixo do QR Code (3 linhas): 6pt normal */
    public const TAM_DESCRICAO_QR = 6;

    /** Item 2.4.1 — labels dos blocos: 7pt bold MAIÚSCULAS */
    public const TAM_LABEL_BLOCO = 7;

    /** Item 2.4.2 — labels dos campos: 6pt bold (primeira letra maiúscula) */
    public const TAM_LABEL_CAMPO = 6;

    /** Item 2.4.2 — labels do bloco IDENTIFICAÇÃO: 7pt bold MAIÚSCULAS */
    public const TAM_LABEL_IDENTIFICACAO = 7;

    /** Item 2.4.4 — conteúdo dos campos: 7pt normal */
    public const TAM_CONTEUDO = 7;

    // ============ Marca d'água (item 2.5.1 NT 008) ============
    /** Tamanho mínimo da marca d'água "CANCELADA"/"SUBSTITUÍDA": 50pt */
    // NT 008 exige mínimo 50pt (item 2.5.1) — dobrado a pedido do usuário
    // (05/08/2026), tarja pequena demais na prática.
    public const TAM_MARCA_AGUA = 100;

    // ============ Espessura de linhas (item 2.2.3) ============
    /** Linhas divisórias dos blocos: 0,5pt */
    public const ESPESSURA_LINHA_DIVISORIA = 0.5;
    /** Borda externa da página: 1pt */
    public const ESPESSURA_LINHA_BORDA = 1.0;

    // ============ Posições/dimensões da grade ============
    // Conforme tabela 2.4.5 — coordenadas (Esq./Sup.) e tamanhos (Alt./Larg.) em cm.
    // Layout funciona como uma grade de 4 colunas:
    //   Col 1: Esq=0.30,  Larg=5.09
    //   Col 2: Esq=5.41,  Larg=5.09
    //   Col 3: Esq=10.51, Larg=5.09
    //   Col 4: Esq=15.62, Larg=5.09 (varia em alguns blocos)
    public const COL_1_X_CM = 0.30;
    public const COL_2_X_CM = 5.41;
    public const COL_3_X_CM = 10.51;
    public const COL_4_X_CM = 15.62;
    public const COL_LARGURA_CM = 5.09;

    // QR Code — item 2.4.3: mínimo 1,52 × 1,52 cm em X=17,48 / Y=1,67
    public const QR_X_CM = 17.48;
    public const QR_Y_CM = 1.67;
    public const QR_TAMANHO_CM = 1.52;

    // Posições Y das principais seções (tabela 2.4.5, coluna "Sup.")
    public const Y_CABECALHO_CM = 0.30;
    public const Y_DADOS_NFSE_CM = 1.48;
    public const Y_PRESTADOR_CM = 4.34;
    public const Y_TOMADOR_CM = 6.92;
    public const Y_DESTINATARIO_CM = 8.86;
    public const Y_INTERMEDIARIO_CM = 10.80;
    public const Y_SERVICO_CM = 12.74;
    public const Y_TRIBUTACAO_MUNICIPAL_CM = 14.43;
    public const Y_TRIBUTACAO_FEDERAL_CM = 17.02;
    public const Y_TRIBUTACAO_IBSCBS_CM = 18.32;
    public const Y_VALOR_TOTAL_CM = 20.90;
    public const Y_INFO_COMPL_CM = 22.27;
    public const Y_CANHOTO_CM = 28.10;

    // ============ URLs e textos fixos ============
    public const URL_CONSULTA_PUBLICA = 'https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave=';

    public const TEXTO_AUTENTICIDADE_QR = "A autenticidade desta NFS-e pode ser verificada\npela leitura deste código QR ou pela consulta da\nchave de acesso no portal nacional da NFS-e";

    public const TEXTO_HOMOLOGACAO = 'NFS-e SEM VALIDADE JURÍDICA';
    public const TEXTO_DANFSE_TITULO = 'DANFSe v2.0';
    public const TEXTO_DANFSE_SUBTITULO = 'Documento Auxiliar da NFS-e';

    // ============ Helpers de conversão ============
    public static function cmToMm(float $cm): float
    {
        return $cm * 10.0;
    }

    /**
     * Imagem no formato `'@' . bytes` aceito por `TCPDF::Image()` (6 e 7).
     *
     * O TCPDF 7 só lê arquivos locais do diretório corrente, do diretório do
     * script, do temporário e de `K_ALLOWED_PATHS`: passar o caminho do logo
     * (pasta da biblioteca no vendor ou logo customizado) falha com
     * "Unable to read image file". Se não conseguir ler, devolve o caminho.
     */
    public static function imagemParaPdf(string $caminho): string
    {
        $conteudo = @file_get_contents($caminho);
        return ($conteudo === false || $conteudo === '') ? $caminho : '@' . $conteudo;
    }

    // ============ Helpers de formatação ============

    /**
     * Labels textuais dos códigos de Regime Especial de Tributação (tabela do leiaute).
     *
     * @return array<int, string>
     */
    public static function regimesEspeciais(): array
    {
        return [
            0 => 'Nenhum',
            1 => 'Microempresa Municipal',
            2 => 'Estimativa',
            3 => 'Sociedade de Profissionais',
            4 => 'Notário ou Registrador',
            5 => 'Cooperativa',
            6 => 'Microempreendedor Individual (MEI)',
            7 => 'Microempresa ou EPP (Simples Nacional)',
            8 => 'Lucro Real',
            9 => 'Lucro Presumido',
        ];
    }

    /**
     * Labels do código `opSimpNac` (Simples Nacional na Data de
     * Competência). Texto conforme o domínio oficial do leiaute (CSV
     * Anexo IV, campo `opSimpNac`) — os valores 2/3 são bem mais longos
     * que só "MEI"/"ME EPP" (valor anterior, errado) e truncam com
     * reticências em telas estreitas, confirmado contra DANFSe real
     * (`renderCelulaAutoFit`). "Não optante" com "o" minúsculo confirmado
     * em 2 DANFSe reais (05/08/2026) — só a primeira letra da frase é
     * maiúscula, "Microempreendedor Individual"/"Microempresa..." seguem
     * maiúsculos por serem nome do regime, não por regra de frase.
     *
     * @return array<int, string>
     */
    public static function simplesNacionalLabels(): array
    {
        return [
            1 => 'Não optante',
            2 => 'Optante - Microempreendedor Individual (MEI)',
            3 => 'Optante - Microempresa ou Empresa de Pequeno Porte (ME/EPP)',
        ];
    }

    /**
     * Labels do tipo de tributação do ISSQN (tribISSQN).
     *
     * Mapeamento conforme leiaute oficial SefinNacional V1.00.02
     * (Anexo IV, linha 256 — `tribMun/tribISSQN`).
     *
     * @return array<int, string>
     */
    public static function tipoTributacaoIssqn(): array
    {
        return [
            1 => 'Operação Tributável',
            2 => 'Imunidade',
            3 => 'Exportação de Serviço',
            4 => 'Não Incidência',
        ];
    }

    /**
     * Labels da retenção do ISSQN (tpRetISSQN).
     *
     * @return array<int, string>
     */
    public static function tipoRetencaoIssqn(): array
    {
        return [
            1 => 'Não Retido',
            2 => 'Retido pelo Tomador',
            3 => 'Retido pelo Intermediário',
        ];
    }

    /**
     * Descrições do `tpRetPisCofins` (Anexo I v1.01 de 20/10/2026, domínio
     * 0–9). A NT 008 v1.02 manda imprimir a DESCRIÇÃO da opção em
     * "Descrição Contrib. Sociais - Retidas", não o código.
     *
     * @return array<int, string>
     */
    public static function tipoRetencaoPisCofins(): array
    {
        return [
            0 => 'PIS/COFINS/CSLL Não Retidos',
            1 => 'PIS/COFINS Retido',
            2 => 'PIS/COFINS Não Retido',
            3 => 'PIS/COFINS/CSLL Retidos',
            4 => 'PIS/COFINS Retidos, CSLL Não Retido',
            5 => 'PIS Retido, COFINS/CSLL Não Retido',
            6 => 'COFINS Retido, PIS/CSLL Não Retido',
            7 => 'PIS Não Retido, COFINS/CSLL Retidos',
            8 => 'PIS/COFINS Não Retidos, CSLL Retido',
            9 => 'COFINS Não Retido, PIS/CSLL Retidos',
        ];
    }

    public static function formatarMoeda(mixed $valor): string
    {
        if ($valor === null || $valor === '' || !is_numeric($valor)) {
            return '-';
        }
        return 'R$ ' . number_format((float) $valor, 2, ',', '.');
    }

    public static function formatarMoedaSemPrefixo(mixed $valor): string
    {
        if ($valor === null || $valor === '' || !is_numeric($valor)) {
            return '-';
        }
        return number_format((float) $valor, 2, ',', '.');
    }

    public static function formatarPercentual(mixed $valor): string
    {
        if ($valor === null || $valor === '' || !is_numeric($valor)) {
            return '-';
        }
        return number_format((float) $valor, 2, ',', '.') . ' %';
    }

    /**
     * Formata CPF/CNPJ pra exibição na DANFSe — delega pra `Documento`
     * (mesma normalização usada na emissão) pra não descartar as letras
     * do CNPJ alfanumérico. NIF/documento estrangeiro (nem 11 nem 14
     * caracteres) sai como veio do XML, sem máscara.
     */
    public static function formatarDocumento(?string $valor): string
    {
        if ($valor === null) {
            return '-';
        }
        $formatado = Documento::formatar($valor);
        return $formatado !== '' ? $formatado : '-';
    }

    /**
     * `DD.DDD-DDD` — confirmado contra DANFSe reais do portal nacional
     * (gov.br) 05/08/2026, ex: `01310100` → `01.310-100`. Difere do
     * formato comum de CEP (`DDDDD-DDD`, sem o ponto) usado em outros
     * contextos.
     */
    public static function formatarCep(?string $valor): string
    {
        if ($valor === null) {
            return '-';
        }
        $d = preg_replace('/\D/', '', $valor) ?? '';
        if (strlen($d) !== 8) {
            return $d !== '' ? $d : '-';
        }
        return substr($d, 0, 2) . '.' . substr($d, 2, 3) . '-' . substr($d, 5);
    }

    /**
     * Código IBGE do município (`cMun`, 7 dígitos) formatado `UF.MMMMM`
     * (2 dígitos da UF + 5 do município) — confirmado contra DANFSe reais
     * do portal nacional 05/08/2026 (ex: código de 7 dígitos vira
     * `UF.MMMMM`).
     */
    public static function formatarCodigoIbge(?string $valor): string
    {
        if ($valor === null) {
            return '-';
        }
        $d = preg_replace('/\D/', '', $valor) ?? '';
        if (strlen($d) !== 7) {
            return $d !== '' ? $d : '-';
        }
        return substr($d, 0, 2) . '.' . substr($d, 2);
    }

    /**
     * Código de Tributação Nacional (`cTribNac`, 6 dígitos) formatado
     * `XX.XX.XX` (item.subitem.desdobro) — confirmado contra DANFSe reais
     * do portal nacional 05/08/2026, ex: `210101` → `21.01.01`.
     */
    public static function formatarCodigoTributacaoNacional(?string $valor): string
    {
        if ($valor === null) {
            return '-';
        }
        $d = preg_replace('/\D/', '', $valor) ?? '';
        if (strlen($d) !== 6) {
            return $d !== '' ? $d : '-';
        }
        return substr($d, 0, 2) . '.' . substr($d, 2, 2) . '.' . substr($d, 4, 2);
    }

    /**
     * Código NBS (`cNBS`, 9 dígitos) formatado `S.CCCC.SS.II` (seção,
     * capítulo, subcapítulo, item, conforme a Nomenclatura Brasileira de
     * Serviços) — confirmado contra DANFSe reais do portal nacional
     * 05/08/2026, ex: `113040000` → `1.1304.00.00`.
     */
    public static function formatarNbs(?string $valor): string
    {
        if ($valor === null) {
            return '-';
        }
        $d = preg_replace('/\D/', '', $valor) ?? '';
        if (strlen($d) !== 9) {
            return $d !== '' ? $d : '-';
        }
        return substr($d, 0, 1) . '.' . substr($d, 1, 4) . '.' . substr($d, 5, 2) . '.' . substr($d, 7, 2);
    }

    public static function formatarTelefone(?string $valor): string
    {
        if ($valor === null) {
            return '-';
        }
        $d = preg_replace('/\D/', '', $valor) ?? '';
        return match (strlen($d)) {
            10 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6)),
            11 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7)),
            default => $d !== '' ? $d : '-',
        };
    }

    public static function formatarDataHora(?string $iso): string
    {
        if ($iso === null) {
            return '-';
        }
        try {
            $dt = new \DateTimeImmutable($iso);
            return $dt->format('d/m/Y H:i:s');
        } catch (\Exception) {
            return $iso;
        }
    }

    public static function formatarData(?string $iso): string
    {
        if ($iso === null) {
            return '-';
        }
        try {
            $dt = new \DateTimeImmutable($iso);
            return $dt->format('d/m/Y');
        } catch (\Exception) {
            return $iso;
        }
    }

    /**
     * Formata chave de acesso (50 caracteres alfanuméricos) — sem
     * separação em grupos (a pedido, 02/07/2026; antes agrupava de 4 em 4
     * com espaço, "costume das DANFSE oficiais" que não bateu com o que
     * o cartório queria). Preserva as letras introduzidas na chave v1.02.
     */
    public static function formatarChave(?string $chave): string
    {
        if ($chave === null) {
            return '-';
        }
        $d = \PhpNfseNacional\Support\ChaveNfse::normalizar($chave);
        return $d !== '' ? $d : '-';
    }

    /**
     * Linhas do bloco INFORMAÇÕES COMPLEMENTARES na ordem e com os prefixos
     * da NT 008 (tabela do bloco): `Inf. Cont.:`, `NFS-e Subst.:`,
     * `Doc. Ref.:`, `Cod. Obra:`, `Insc. Imob.:`, `Cod. Evt.:`, `Doc. Tec.:`,
     * `Núm. Ped.:`, `Item Ped.:`, `Inf. A. T. Mun.:`. Campos vazios são
     * omitidos. Compartilhado por V1 e V2 pra não divergirem.
     *
     * @param array<string, mixed> $i `DanfseDados::$informacoesComplementares`
     * @return list<array{0: string, 1: string}> pares [prefixo, valor]
     */
    public static function linhasInformacoesComplementares(array $i): array
    {
        $campos = [
            'Inf. Cont.:' => 'informacoes_complementares',
            'NFS-e Subst.:' => 'chave_substituida',
            'Doc. Ref.:' => 'documento_referencia',
            'Cod. Obra:' => 'codigo_obra',
            'Insc. Imob.:' => 'inscricao_imobiliaria',
            'Cod. Evt.:' => 'id_atividade_evento',
            'Doc. Tec.:' => 'documento_tecnico',
            'Núm. Ped.:' => 'numero_pedido',
            'Item Ped.:' => 'item_pedido',
            'Inf. A. T. Mun.:' => 'outras_informacoes_atm',
        ];
        $linhas = [];
        foreach ($campos as $prefixo => $chave) {
            $valor = trim((string) ($i[$chave] ?? ''));
            if ($valor !== '') {
                $linhas[] = [$prefixo, $valor];
            }
        }
        return $linhas;
    }

    /**
     * Linha "Totais Aproximados dos Tributos cfe. Lei nº 12.741/2012" no formato
     * do portal nacional (DANFSe real de 20/11/2026): `Federais R$ x ; Estaduais
     * R$ y ; Municipais R$ z` — sem dois-pontos, com espaço antes do `;`. (O
     * modelo da NT 008 e o gerador da RFB usam `Federais: ...;`; o portal manda.)
     *
     * Valores: `vTotTrib*` do DPS quando algum for > 0; senão os tributos
     * apurados na própria nota (`$apurados['federais'|'estaduais'|'municipais']`).
     * `pTotTrib*` (percentual) não entra: o portal mostra sempre R$.
     *
     * @param array<string, mixed> $v `DanfseDados::$valorTotal`
     * @param array{federais?: float, estaduais?: float, municipais?: float} $apurados
     */
    public static function linhaTotaisAproximadosTributos(array $v, array $apurados = []): string
    {
        $valores = [];
        foreach (['federais', 'estaduais', 'municipais'] as $nivel) {
            $valores[$nivel] = (float) ($v['valor_total_tributos_' . $nivel] ?? 0);
        }
        if (max($valores) <= 0) {
            foreach ($valores as $nivel => $_) {
                $valores[$nivel] = (float) ($apurados[$nivel] ?? 0);
            }
        }
        $fmt = static fn (float $x): string => 'R$ ' . number_format($x, 2, ',', '.');

        return 'Totais Aproximados dos Tributos cfe. Lei nº 12.741/2012: '
            . 'Federais ' . $fmt($valores['federais']) . ' ; '
            . 'Estaduais ' . $fmt($valores['estaduais']) . ' ; '
            . 'Municipais ' . $fmt($valores['municipais']);
    }

    /**
     * "Local da Prestação / Sigla UF / País": o portal imprime `Município / País`
     * (ex.: `Cuiabá / BR`), sem a UF, apesar do rótulo — DANFSe real 20/11/2026.
     * Partes sem informação viram "-"; país "BR" quando ausente.
     *
     * @param array<string, mixed> $servico `DanfseDados::$servico`
     */
    public static function formatarLocalPrestacao(array $servico): string
    {
        $municipio = trim((string) ($servico['municipio_prestacao'] ?? ''));
        $pais = strtoupper(trim((string) ($servico['pais_prestacao'] ?? '')));

        return ($municipio !== '' ? $municipio : '-') . ' / ' . ($pais !== '' ? $pais : 'BR');
    }

    /**
     * Trunca com reticências ("...") quando o texto passa de `$limite`
     * caracteres: mantém `$limite - 3` + "..." (NT 008 tabela 2.4.5, ex.:
     * descrição do serviço 1300 → "supere 1297"; descrição do código de
     * tributação 170 → 167; informações complementares 2000 → 1997).
     */
    public static function truncarComReticencias(string $texto, int $limite): string
    {
        if (mb_strlen($texto) <= $limite) {
            return $texto;
        }
        return rtrim(mb_substr($texto, 0, $limite - 3), " \n") . '...';
    }
}
