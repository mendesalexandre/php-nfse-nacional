<?php

declare(strict_types=1);

namespace PhpNfseNacional\Danfse\Layouts;

use PhpNfseNacional\Danfse\DanfseCustomizacao;
use PhpNfseNacional\Danfse\DanfseDados;
use PhpNfseNacional\Danfse\DanfseLayout;
use PhpNfseNacional\Enums\DanfseVersao;
use PhpNfseNacional\Enums\TipoCanhoto;
use PhpNfseNacional\Support\IbgeMunicipios;
use TCPDF;

/**
 * DANFSe Padrão e Especial conforme NT 008 v1.03.01 (15/12/2026).
 *
 * Layout em A4 retrato com a ordem do Anexo I da NT:
 *   Cabeçalho → DADOS DA NFS-e → PRESTADOR → TOMADOR → DESTINATÁRIO →
 *   INTERMEDIÁRIO → SERVIÇO PRESTADO → TRIBUTAÇÃO MUNICIPAL → TRIBUTAÇÃO
 *   FEDERAL → TRIBUTAÇÃO IBS/CBS → VALOR TOTAL → INFORMAÇÕES COMPLEMENTARES.
 *
 * Coordenadas todas em centímetros (conforme tabela 2.4.5), convertidas
 * pra mm na hora de chamar o TCPDF.
 *
 * O canhoto (item 2.1.13) é opcional e não é renderizado por default.
 *
 */
final class DanfseLayoutV2 implements DanfseLayoutStrategy
{
    use DanfseEspecialTrait;

    private TCPDF $pdf;
    private bool $especial = false;
    private float $cursorY = 0.0;
    private ?DanfseCustomizacao $custom = null;
    private bool $destacarRetencoes = false;
    private bool $exibirIbsCbs = false;

    /** Altura do título do bloco (item 2.4.1 — 7pt bold MAIÚSCULAS) */
    private const ALTURA_TITULO_BLOCO_CM = 0.40;

    /** Altura do bloco "Canhoto" opcional (item 2.1.13), quando ativado */
    /** NT 008 tabela 2.4.5: canhoto = 0,67 cm de altura, 20,40 cm de largura, x=0,30, y=28,10. */
    private const ALTURA_CANHOTO_CM = 0.67;

    /** Espessura mínima de linha em mm pra 0,5pt (item 2.2.3) */
    private const ESPESSURA_LINHA_MM = 0.176;

    /** Espessura da borda externa da página em mm pra 1pt */
    private const ESPESSURA_BORDA_MM = 0.353;

    /**
     * Distância (cm) da moldura externa à borda física da folha. Igual a
     * `DanfseLayout::MARGIN_X_CM`/`Y_CABECALHO_CM` (0.30) de propósito —
     * antes era 0.17, deixando uma faixa branca entre a moldura e o
     * conteúdo (cabeçalho e linhas dos blocos "flutuavam" sem encostar
     * na borda). Igualando os dois, tudo fica rente à moldura.
     */
    private const MARGEM_FOLHA_CM = 0.30;

    /**
     * Deslocamento vertical (cm, negativo = pra cima) do QR Code e da
     * legenda de autenticidade só no V2. A última linha da legenda ficava a
     * ~0,6 mm da linha do bloco PRESTADOR (quase encostada); subir 0,12 cm
     * + entrelinha menor dá ~1,5 mm de folga. Não altera `QR_Y_CM`, que o
     * V1 também usa.
     */
    private const AJUSTE_VERTICAL_QR_CM = -0.12;

    /** Entrelinha (mm) da legenda do QR. */
    private const ENTRELINHA_LEGENDA_QR_MM = 1.9;

    public function versao(): DanfseVersao
    {
        return DanfseVersao::V2;
    }

    public function renderizar(DanfseDados $dados, TCPDF $pdf, ?DanfseCustomizacao $custom = null): void
    {
        $this->pdf = $pdf;
        $this->especial = $dados->isEspecial();
        $this->custom = $custom;
        $this->cursorY = 0.0;
        $this->destacarRetencoes = $custom !== null && $custom->destacarRetencoes;
        $this->exibirIbsCbs = $this->deveExibirIbsCbs($custom);

        // Borda externa da página (1pt, item 2.2.3)
        $this->pdf->SetLineWidth(self::ESPESSURA_BORDA_MM);
        $this->pdf->SetDrawColor(...DanfseLayout::COR_BORDA);

        $this->renderCabecalho($dados);
        // Bloco DADOS DA NFS-e: posição fixa pra alinhar com QR Code do cabeçalho
        $this->cursorY = DanfseLayout::Y_DADOS_NFSE_CM;
        $this->renderDadosNfse($dados);
        $this->renderPrestador($dados);
        $this->renderTomador($dados);
        $this->renderDestinatario($dados);
        $this->renderIntermediario($dados);
        $this->renderServico($dados);
        if ($this->especial) {
            $this->renderDadosOperacaoEspecial($dados);
        } else {
            $this->renderTributacaoMunicipal($dados);
        }
        $this->renderTributacaoFederal($dados);
        // Bloco sempre presente conforme a NT 008 v1.03.01.
        $this->renderTributacaoIbsCbs($dados);
        $this->renderSimplesNacional($dados);
        $this->renderValorTotal($dados);
        $this->renderInformacoesComplementares($dados);
        $this->renderCanhoto($dados);

        // Moldura externa da folha por ÚLTIMO (estilo V1 — linha ao redor de
        // toda a página). Como agora encosta exatamente nas células
        // sombreadas (MARGEM_FOLHA_CM = MARGIN_X_CM), precisa ser desenhada
        // por cima de tudo — senão o fundo cinza de EMITENTE DA NFS-e e
        // VALOR LÍQUIDO cobre um pedaço da linha.
        $this->renderBordaFolha();
    }

    /** O destaque segue a NT 008 v1.03.01, respeitando a customização explícita. */
    private function deveExibirIbsCbs(?DanfseCustomizacao $custom): bool
    {
        if ($custom !== null && $custom->exibirValoresIbsCbs !== null) {
            return $custom->exibirValoresIbsCbs;
        }
        // A NT 008 v1.03.01 não condiciona esses campos ao ano de competência.
        return true;
    }

    // ================================================================
    // BLOCO 1 — CABEÇALHO
    // ================================================================

    private function renderCabecalho(DanfseDados $dados): void
    {
        $y = DanfseLayout::cmToMm(DanfseLayout::Y_CABECALHO_CM);
        $larguraTotal = DanfseLayout::cmToMm(DanfseLayout::CONTENT_WIDTH_CM);
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $altCabec = DanfseLayout::cmToMm(1.16);

        // Sem moldura própria (evita borda dupla junto da moldura externa da
        // folha, que já corre nas laterais/topo) — só o fundo sombreado +
        // uma linha inferior full-width, encostada na moldura externa.
        $this->pdf->SetFillColor(...DanfseLayout::COR_SOMBREAMENTO);
        $this->pdf->Rect($marginX, $y, $larguraTotal, $altCabec, 'F');
        $this->linhaSeparadora(DanfseLayout::Y_CABECALHO_CM + 1.16);

        $logoPath = __DIR__ . '/../../../resources/assets/logo-nfse-horizontal.png';
        if (file_exists($logoPath)) {
            $this->pdf->Image(
                DanfseLayout::imagemParaPdf($logoPath),
                $marginX + 1,
                $y + 1,
                DanfseLayout::cmToMm(4.0),
                DanfseLayout::cmToMm(0.85),
                'PNG',
            );
        }

        $xCentro = $marginX + DanfseLayout::cmToMm(5.41);
        $larguraCentro = DanfseLayout::cmToMm(10.19);
        // Título + subtítulo (7.5mm de altura junto) ficam verticalmente
        // centralizados no cabeçalho (11.6mm). Em homologação entra uma
        // 3ª linha (tarja vermelha) logo abaixo, preenchendo o espaço —
        // sem ela, as duas linhas ficavam "grudadas" no topo em vez de
        // centralizadas (a pedido, 05/08/2026).
        $deslocamentoVerticalTitulo = $dados->homologacao ? 0.0 : 2.0;
        $this->setFonte(DanfseLayout::FONTE_TITULO, 'B', DanfseLayout::TAM_CABECALHO_TITULO);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        $this->pdf->SetXY($xCentro, $y + 1 + $deslocamentoVerticalTitulo);
        $this->pdf->Cell($larguraCentro, 4, $this->especial ? 'DANFSe Especial v1.0' : DanfseLayout::TEXTO_DANFSE_TITULO, 0, 0, 'C');
        $this->pdf->SetXY($xCentro, $y + 4 + $deslocamentoVerticalTitulo);
        $this->pdf->Cell($larguraCentro, 3.5, DanfseLayout::TEXTO_DANFSE_SUBTITULO, 0, 0, 'C');

        if ($dados->homologacao) {
            $this->pdf->SetTextColor(...DanfseLayout::COR_VERMELHO_HOMOL);
            $this->pdf->SetXY($xCentro, $y + 7.5);
            $this->pdf->Cell($larguraCentro, 3.5, DanfseLayout::TEXTO_HOMOLOGACAO, 0, 0, 'C');
            $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        }

        $xDir = $marginX + DanfseLayout::cmToMm(15.62);
        $larguraDir = DanfseLayout::cmToMm(
            DanfseLayout::QR_X_CM - 15.62 - 0.1,
        );

        // As 3 linhas (Município/Ambiente Gerador/Tipo de Ambiente) ocupam
        // 8.5mm de conteúdo dentro dos 11.6mm do cabeçalho — desloca 1mm
        // pra centralizar verticalmente (a pedido, 05/08/2026), mesmo
        // ajuste já feito no título "DANFSe v2.0" à esquerda.
        $deslocamentoVerticalDireita = 1.0;
        $municipio = ($dados->prestador['municipio'] ?? '-')
            . ' - ' . ($dados->prestador['uf'] ?? '-');
        $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', DanfseLayout::TAM_CABECALHO_MUNICIPIO);
        $this->pdf->SetXY($xDir, $y + 0.5 + $deslocamentoVerticalDireita);
        $this->pdf->Cell($larguraDir, 3, $this->especial ? 'Operação Não Sujeita ao ISSQN' : 'Município: ' . $municipio, 0, 0, 'L');

        // "Ambiente Gerador" e "Tipo de Ambiente" (item 2.4.3 + tabela 2.4.5
        // do Anexo I, NT 008) são campos do PRÓPRIO XML da NFS-e — `ambGer`
        // (quem AUTORIZOU a NFS-e: 1=Sistema do Município, 2=Sefin Nacional)
        // e `tpAmb` (1=Produção, 2=Homologação) — não descrevem "quem gerou
        // este PDF". Como a emissão sempre passa pelo SEFIN Nacional nesse
        // SDK, `ambGer` normalmente vem "2" independente de quem renderiza
        // o DANFSe (local ou portal oficial). A tabela 2.4.5 marca os dois
        // campos com "Tam. do Campo: 1" — o oficial imprime o valor CRU
        // (dígito), não um rótulo traduzido; reproduzimos exatamente isso
        // pra bater com a DANFSe do portal nacional.
        $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', DanfseLayout::TAM_CABECALHO_AMBIENTE);
        $this->pdf->SetXY($xDir, $y + 4 + $deslocamentoVerticalDireita);
        $this->pdf->Cell($larguraDir, 2.5, $this->especial ? '' : 'Ambiente Gerador: ' . ($dados->identificacao['ambiente_gerador'] ?? '-'), 0, 0, 'L');

        $this->pdf->SetXY($xDir, $y + 6.5 + $deslocamentoVerticalDireita);
        $this->pdf->Cell($larguraDir, 2.5, 'Tipo de Ambiente: ' . ($dados->identificacao['tpAmb_dps'] ?? '-'), 0, 0, 'L');

        if ($dados->qrCodeUrl !== null) {
            $this->pdf->write2DBarcode(
                $dados->qrCodeUrl,
                'QRCODE,M',
                DanfseLayout::cmToMm(DanfseLayout::QR_X_CM),
                DanfseLayout::cmToMm(DanfseLayout::QR_Y_CM + self::AJUSTE_VERTICAL_QR_CM),
                DanfseLayout::cmToMm(DanfseLayout::QR_TAMANHO_CM),
                DanfseLayout::cmToMm(DanfseLayout::QR_TAMANHO_CM),
                ['border' => false, 'padding' => 0],
            );

            $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', DanfseLayout::TAM_DESCRICAO_QR);
            $this->pdf->SetXY(
                DanfseLayout::cmToMm(15.62),
                DanfseLayout::cmToMm(DanfseLayout::QR_Y_CM + self::AJUSTE_VERTICAL_QR_CM + DanfseLayout::QR_TAMANHO_CM + 0.05),
            );
            $this->pdf->MultiCell(
                DanfseLayout::cmToMm(4.78),
                self::ENTRELINHA_LEGENDA_QR_MM,
                DanfseLayout::TEXTO_AUTENTICIDADE_QR,
                0,
                'L',
                false,
            );
        }
    }

    // ================================================================
    // BLOCO 2 — DADOS DA NFS-e
    // ================================================================

    private function renderDadosNfse(DanfseDados $dados): void
    {
        $alturaLinha = 0.63;

        $this->renderCelula(0.30, $this->cursorY, 15.30, $alturaLinha,
            'CHAVE DE ACESSO DA NFS-E',
            DanfseLayout::formatarChave($dados->chave()),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->cursorY += $alturaLinha;

        $this->renderCelula(0.30, $this->cursorY, 5.09, $alturaLinha, 'NÚMERO DA NFS-E',
            $dados->numero() ?? '-',
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->renderCelula(5.41, $this->cursorY, 5.09, $alturaLinha, 'COMPETÊNCIA DA NFS-E',
            DanfseLayout::formatarData($dados->identificacao['data_competencia'] ?? null),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->renderCelula(10.51, $this->cursorY, 5.09, $alturaLinha, 'DATA E HORA DA EMISSÃO DA NFS-E',
            DanfseLayout::formatarDataHora($dados->identificacao['data_emissao_nfse'] ?? null),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->cursorY += $alturaLinha;

        $this->renderCelula(0.30, $this->cursorY, 5.09, $alturaLinha, 'NÚMERO DA DPS',
            $dados->identificacao['numero_dps'] ?? '-',
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->renderCelula(5.41, $this->cursorY, 5.09, $alturaLinha, 'SÉRIE DA DPS',
            $dados->identificacao['serie'] ?? '-',
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->renderCelula(10.51, $this->cursorY, 5.09, $alturaLinha, 'DATA E HORA DA EMISSÃO DA DPS',
            DanfseLayout::formatarDataHora($dados->identificacao['data_emissao_dps'] ?? null),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->cursorY += $alturaLinha;

        $this->renderCelula(0.30, $this->cursorY, 5.09, $alturaLinha, 'EMITENTE DA NFS-e',
            $this->labelTipoEmitente($dados->identificacao['tipo_emitente'] ?? null),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true,
            sombreado: true);
        $this->renderCelula(5.41, $this->cursorY, 5.09, $alturaLinha, 'SITUAÇÃO DA NFS-e',
            $this->labelSituacao((int) ($dados->identificacao['cStat'] ?? 0)),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->renderCelula(10.51, $this->cursorY, 5.09, $alturaLinha, 'FINALIDADE',
            $this->labelFinalidade($dados->identificacao['finalidade'] ?? null),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true);
        $this->cursorY += $alturaLinha;
    }

    // ================================================================
    // BLOCO 3 — PRESTADOR / FORNECEDOR
    // ================================================================

    private function renderPrestador(DanfseDados $dados): void
    {
        $p = $dados->prestador;
        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, $this->especial ? 'FORNECEDOR' : 'PRESTADOR / FORNECEDOR');

        if ($this->custom !== null && $this->custom->temLogoPrestador()) {
            $logoLarguraCm = 4.0;
            $logoAlturaCm = 1.26;
            $xLogo = DanfseLayout::cmToMm(20.70 - $logoLarguraCm - 0.30);
            $yLogo = DanfseLayout::cmToMm($this->cursorY + 0.05);
            try {
                $this->pdf->Image(
                    DanfseLayout::imagemParaPdf((string) $this->custom->logoPrestadorPath),
                    $xLogo,
                    $yLogo,
                    DanfseLayout::cmToMm($logoLarguraCm),
                    DanfseLayout::cmToMm($logoAlturaCm),
                    '',
                    '',
                    'T',
                    true,
                    300,
                    '',
                    false,
                    false,
                    0,
                    'CM',
                );
            } catch (\Throwable) {
                // Logo opcional — ignora falhas (formato exótico, corrompido)
            }
        }

        $this->renderCelula(5.41, $this->cursorY, $this->especial ? 10.19 : 5.09, $h, 'CNPJ / CPF / NIF',
            DanfseLayout::formatarDocumento($p['documento']));
        if (!$this->especial) {
            $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Indicador Municipal (Inscrição)',
                $p['inscricao_municipal'] ?? '-');
        }
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Telefone',
            DanfseLayout::formatarTelefone($p['telefone']));
        $this->cursorY += $h;

        $this->renderCelulaAutoFit(0.30, $this->cursorY, 10.19, $h, 'Nome / Nome Empresarial',
            $p['nome'] ?? '-');
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Município / Sigla UF',
            $this->municipioUf($p));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Código IBGE / CEP',
            DanfseLayout::formatarCodigoIbge($p['codigo_municipio'] ?? null) . ' / ' . DanfseLayout::formatarCep($p['cep']));
        $this->cursorY += $h;

        $this->renderCelula(0.30, $this->cursorY, 10.19, $h, 'Endereço',
            $this->montarEndereco($p));
        $this->renderCelula(10.51, $this->cursorY, 10.19, $h, 'E-mail',
            $p['email'] ?? '-');
        $this->cursorY += $h;

        $this->renderCelulaAutoFit(0.30, $this->cursorY, 5.09, $h, 'Simples Nacional na Data de Competência',
            $this->labelSimplesNacional($p['opta_simples'] ?? null));
        $regimeSn = match ($p['regime_apuracao_sn'] ?? null) {
            '1' => 'Federais e ISSQN pelo SN', '2' => 'Federais pelo SN e ISSQN pela NFS-e',
            '3' => 'Federais e ISSQN pela NFS-e', default => '-',
        };
        $regimeIbs = match ($p['regime_apuracao_ibscbs_sn'] ?? null) {
            '1' => 'IBS e CBS pelo SN', '2' => 'CBS pelo SN e IBS regular',
            '3' => 'IBS e CBS pelo regime regular', default => '-',
        };
        $this->renderCelulaAutoFit(5.41, $this->cursorY, 10.19, $h, 'Regime de Apuração Tributária pelo SN', $regimeSn);
        $this->renderCelulaAutoFit(15.62, $this->cursorY, 5.09, $h, 'Regime SN para IBS/CBS', $regimeIbs);
        $this->cursorY += $h;
    }

    // ================================================================
    // BLOCO 4 — TOMADOR / ADQUIRENTE
    // ================================================================

    private function renderTomador(DanfseDados $dados): void
    {
        $t = $dados->tomador;

        if (($t['documento'] ?? null) === null) {
            $this->renderLinhaSupressao('TOMADOR/ADQUIRENTE DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e');
            return;
        }

        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, $this->especial ? 'ADQUIRENTE' : 'TOMADOR / ADQUIRENTE');
        $this->renderCelula(5.41, $this->cursorY, $this->especial ? 10.19 : 5.09, $h, 'CNPJ / CPF / NIF',
            DanfseLayout::formatarDocumento($t['documento']));
        if (!$this->especial) {
            $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Indicador Municipal (Inscrição)',
                $t['inscricao_municipal'] ?? '-');
        }
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Telefone',
            DanfseLayout::formatarTelefone($t['telefone']));
        $this->cursorY += $h;

        $this->renderCelulaAutoFit(0.30, $this->cursorY, 10.19, $h, 'Nome / Nome Empresarial',
            $t['nome'] ?? '-');
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Município / Sigla UF',
            $this->municipioUf($t));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Código IBGE / CEP',
            DanfseLayout::formatarCodigoIbge($t['codigo_municipio'] ?? null) . ' / ' . DanfseLayout::formatarCep($t['cep']));
        $this->cursorY += $h;

        $this->renderCelula(0.30, $this->cursorY, 10.19, $h, 'Endereço', $this->montarEndereco($t));
        $this->renderCelula(10.51, $this->cursorY, 10.19, $h, 'E-mail', $t['email'] ?? '-');
        $this->cursorY += $h;
    }

    // ================================================================
    // BLOCO 5 — DESTINATÁRIO DA OPERAÇÃO
    // ================================================================

    private function renderDestinatario(DanfseDados $dados): void
    {
        if ($dados->destinatarioIgualTomador()) {
            $this->renderLinhaSupressao('O DESTINATÁRIO É O PRÓPRIO TOMADOR/ADQUIRENTE DA OPERAÇÃO');
            return;
        }

        $d = $dados->destinatario;
        if (($d['documento'] ?? null) === null) {
            $this->renderLinhaSupressao('DESTINATÁRIO DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e');
            return;
        }

        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, 'DESTINATÁRIO DA OPERAÇÃO');
        $this->renderCelula(5.41, $this->cursorY, $this->especial ? 10.19 : 5.09, $h, 'CNPJ / CPF / NIF',
            DanfseLayout::formatarDocumento($d['documento']));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Telefone',
            DanfseLayout::formatarTelefone($d['telefone']));
        $this->cursorY += $h;

        $this->renderCelulaAutoFit(0.30, $this->cursorY, 10.19, $h, 'Nome / Nome Empresarial', $d['nome'] ?? '-');
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Município / Sigla UF',
            $this->municipioUf($d));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Código IBGE / CEP',
            DanfseLayout::formatarCodigoIbge($d['codigo_municipio'] ?? null) . ' / ' . DanfseLayout::formatarCep($d['cep'] ?? null));
        $this->cursorY += $h;

        $this->renderCelula(0.30, $this->cursorY, 10.19, $h, 'Endereço', $this->montarEndereco($d));
        $this->renderCelula(10.51, $this->cursorY, 10.19, $h, 'E-mail', $d['email'] ?? '-');
        $this->cursorY += $h;
    }

    // ================================================================
    // BLOCO 6 — INTERMEDIÁRIO DA OPERAÇÃO
    // ================================================================

    private function renderIntermediario(DanfseDados $dados): void
    {
        if ($dados->semIntermediario()) {
            $this->renderLinhaSupressao('INTERMEDIÁRIO DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e');
            return;
        }

        $i = $dados->intermediario;
        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, 'INTERMEDIÁRIO DA OPERAÇÃO');
        $this->renderCelula(5.41, $this->cursorY, $this->especial ? 10.19 : 5.09, $h, 'CNPJ / CPF / NIF',
            DanfseLayout::formatarDocumento($i['documento'] ?? null));
        if (!$this->especial) {
            $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Indicador Municipal (Inscrição)',
                $i['inscricao_municipal'] ?? '-');
        }
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Telefone',
            DanfseLayout::formatarTelefone($i['telefone'] ?? null));
        $this->cursorY += $h;

        $this->renderCelulaAutoFit(0.30, $this->cursorY, 10.19, $h, 'Nome / Nome Empresarial', $i['nome'] ?? '-');
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Município / Sigla UF',
            $this->municipioUf($i));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Código IBGE / CEP',
            DanfseLayout::formatarCodigoIbge($i['codigo_municipio'] ?? null) . ' / ' . DanfseLayout::formatarCep($i['cep'] ?? null));
        $this->cursorY += $h;

        $this->renderCelula(0.30, $this->cursorY, 10.19, $h, 'Endereço', $this->montarEndereco($i));
        $this->renderCelula(10.51, $this->cursorY, 10.19, $h, 'E-mail', $i['email'] ?? '-');
        $this->cursorY += $h;
    }

    // ================================================================
    // BLOCO 7 — SERVIÇO PRESTADO
    // ================================================================

    private function renderServico(DanfseDados $dados): void
    {
        $s = $dados->servico;
        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, $this->especial ? 'OPERAÇÃO / FORNECIMENTO' : 'SERVIÇO PRESTADO');

        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, $this->especial ? 'Código de Tributação Nacional' : 'Código de Tributação Nacional / Municipal',
            DanfseLayout::formatarCodigoTributacaoNacional($s['codigo_tributacao_nacional'] ?? null)
            . ($this->especial ? '' : ' / ' . ($s['codigo_tributacao_municipal'] ?? '-')));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Código da NBS',
            DanfseLayout::formatarNbs($s['codigo_nbs'] ?? null));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, $this->especial ? 'Local da Operação / Sigla UF / País' : 'Local da Prestação / Sigla UF / País',
            ($s['municipio_prestacao'] ?? '-') . ' / '
            . (IbgeMunicipios::buscar($s['codigo_municipio_prestacao'] ?? null)['uf'] ?? '-') . ' / '
            . ($s['pais_prestacao'] ?? 'BR'));
        $this->cursorY += $h;

        $descricaoTributacao = DanfseLayout::truncarComReticencias((string) (($s['descricao_tributacao_municipal'] ?? null) ?: ($s['descricao_tributacao_nacional'] ?? '-')), 170);
        $this->renderCelulaTextoLongo(0.30, $this->cursorY, $this->especial ? 10.19 : 20.40, 0.45, $descricaoTributacao);
        if ($this->especial) {
            $this->renderCelulaTextoLongo(10.51, $this->cursorY, 10.19, 0.45, DanfseLayout::truncarComReticencias($s['descricao_nbs'] ?? '-', 170));
        }
        $this->cursorY += 0.45;
        if (($s['codigo_atividade_simples'] ?? null) !== null) {
            $atividade = match ($s['codigo_atividade_simples']) {
                '07', '7' => 'Serviços e cessões com ISS - Anexo III',
                '08', '8' => 'Serviços contábeis com ISS fixo - Anexo III',
                '09', '9' => 'Serviços sujeitos ao Fator R - Anexo III ou V',
                '10' => 'Transporte municipal de passageiros - Anexo III',
                '11' => 'Locação e operações sem incidência de ISS - Anexo III',
                '12' => 'Construção civil - Anexo III', '13' => 'Construção civil - Anexo IV',
                '14' => 'Serviços - Anexo IV', '90' => 'Operações não tributadas',
                default => $s['codigo_atividade_simples'],
            };
            $this->renderCelula(0.30, $this->cursorY, 20.40, 0.63, 'Código da Atividade do Simples Nacional', $atividade);
            $this->cursorY += 0.63;
        }

        // Altura dinâmica: descrição de serviço não tem tamanho máximo (até
        // 2000 chars no XML), altura fixa de 1.10cm cortava/sobrepunha o
        // bloco seguinte quando o texto precisava de mais de ~2 linhas.
        // Mede quantas linhas o MultiCell vai realmente usar e reserva esse
        // espaço, com o mínimo de 1.10cm de antes (textos curtos).
        $textoDescricao = DanfseLayout::truncarComReticencias((string) ($s['descricao_servico'] ?? '-'), 1300);
        $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', DanfseLayout::TAM_CONTEUDO);
        $alturaTextoMm = $this->pdf->getStringHeight(
            DanfseLayout::cmToMm(20.40 - 1.0),
            $textoDescricao,
        );
        // NT 008: altura mínima 0,63 cm (cresce com o texto).
        $alturaDescricaoCm = max(0.63, ($alturaTextoMm / 10) + 0.35);
        $this->renderCelulaTextoLongo(0.30, $this->cursorY, 20.40, $alturaDescricaoCm,
            $textoDescricao,
            label: $this->especial ? 'Descrição da Operação' : 'Descrição do Serviço');
        $this->cursorY += $alturaDescricaoCm;
    }

    // ================================================================
    // BLOCO 8 — TRIBUTAÇÃO MUNICIPAL (ISSQN)
    // ================================================================

    private function renderTributacaoMunicipal(DanfseDados $dados): void
    {
        $t = $dados->tributacaoMunicipal;
        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, 'TRIBUTAÇÃO MUNICIPAL (ISSQN)');

        if ($dados->operacaoNaoSujeitaIssqn()) {
            $this->renderCaixaTextoUnico2(5.41, $this->cursorY, 15.29, $h,
                'OPERAÇÃO NÃO SUJEITA AO ISSQN');
            $this->cursorY += $h;
            return;
        }

        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Tipo de Tributação do ISSQN',
            $this->labelTipoTributacaoIssqn($this->ns($t['tipo_tributacao_codigo'])));
        $municipioIncidencia = $dados->identificacao['local_incidencia']
            ?? IbgeMunicipios::buscar($dados->identificacao['cod_municipio_incidencia'] ?? null)['nome']
            ?? null;
        $ufIncidencia = IbgeMunicipios::buscar($dados->identificacao['cod_municipio_incidencia'] ?? null)['uf']
            ?? ($dados->prestador['uf'] ?? null);
        $this->renderCelula(10.51, $this->cursorY, 10.19, $h, 'Município / Sigla UF / País de Incidência do ISSQN',
            ($municipioIncidencia ?? '-') . ' / ' . ($ufIncidencia ?? '-') . ' / BR');
        $this->cursorY += $h;

        // Nota "**" do Anexo I: linha suprimida quando não há dado em NENHUM
        // campo dela. Regime Especial "Nenhum" (código 0/ausente) conta como
        // sem dado — só o valor explícito (1-9) é informativo.
        $regimeCodigo = (int) ($dados->prestador['regime_especial'] ?? 0);
        $temRegimeEspecial = $regimeCodigo !== 0
            || ($t['tipo_imunidade'] ?? null) !== null
            || ($t['tipo_suspensao'] ?? null) !== null
            || ($t['numero_processo_suspensao'] ?? null) !== null;
        if ($temRegimeEspecial) {
            $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'Regime Especial de Tributação do ISSQN',
                DanfseLayout::regimesEspeciais()[$regimeCodigo] ?? '-');
            $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Tipo de Imunidade do ISSQN',
                $this->s($t['tipo_imunidade'] ?? null));
            $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Suspensão da Exigibilidade do ISSQN',
                $this->s($t['tipo_suspensao'] ?? null));
            $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Número Processo Suspensão',
                $this->s($t['numero_processo_suspensao'] ?? null));
            $this->cursorY += $h;
        }

        $temBeneficioMunicipal = ($t['beneficio_municipal'] ?? null) !== null
            || ($t['calculo_bm'] ?? null) !== null
            || ($t['total_deducoes_reducoes'] ?? null) !== null
            || ($t['desconto_incondicionado'] ?? null) !== null;
        if ($temBeneficioMunicipal) {
            $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'Benefício Municipal',
                $this->s($t['beneficio_municipal'] ?? null));
            $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Cálculo do BM',
                DanfseLayout::formatarMoeda($t['calculo_bm'] ?? null));
            $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Total de Ajustes (Deduções/Reduções)',
                DanfseLayout::formatarMoeda($t['total_deducoes_reducoes'] ?? null));
            $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Desconto Incondicionado',
                DanfseLayout::formatarMoeda($t['desconto_incondicionado'] ?? null));
            $this->cursorY += $h;
        }

        $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'BC ISSQN',
            DanfseLayout::formatarMoeda($t['base_calculo_issqn'] ?? null));
        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Alíquota Aplicada',
            DanfseLayout::formatarPercentual($t['aliquota_aplicada'] ?? null));

        // Regra de negócio do ISS: só é elegível para destaque se for efetivamente
        // retido na fonte — Retido pelo Tomador ('2') ou pelo Intermediário ('3').
        // Em apuração própria pelo prestador, o destaque é ignorado. Se retido,
        // delega ao helper, que valida valor > 0 e se a flag global está ligada.
        $tipoRetencaoIss = $this->ns($t['tipo_retencao_issqn'] ?? null);
        $issRetido = in_array($tipoRetencaoIss, ['2', '3'], true);
        $corFundoIss = $issRetido
            ? $this->corDestaqueSePossuirValor($t['issqn_apurado'] ?? null)
            : null;

        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Retenção do ISSQN',
            $this->labelRetencaoIssqn($tipoRetencaoIss),
            corFundo: $corFundoIss);
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'ISSQN Apurado',
            DanfseLayout::formatarMoeda($t['issqn_apurado'] ?? null),
            corFundo: $corFundoIss);
        $this->cursorY += $h;
    }

    // ================================================================
    // BLOCO 9 — TRIBUTAÇÃO FEDERAL (EXCETO CBS)
    // ================================================================

    private function renderTributacaoFederal(DanfseDados $dados): void
    {
        $f = $dados->tributacaoFederal;
        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, 'TRIBUTAÇÃO FEDERAL (EXCETO CBS)');

        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'IRRF',
            DanfseLayout::formatarMoeda($f['irrf'] ?? null),
            corFundo: $this->corDestaqueSePossuirValor($f['irrf'] ?? null));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Contribuição Previdenciária - Retida',
            DanfseLayout::formatarMoeda($f['contribuicao_previdenciaria'] ?? null),
            corFundo: $this->corDestaqueSePossuirValor($f['contribuicao_previdenciaria'] ?? null));
        // NT 008 v1.02: com tpRetPisCofins=1 (PIS/COFINS Retido) o campo traz
        // vRetCSLL + vPis + vCofins; nos demais casos, só o vRetCSLL.
        $tpRetPisCofins = (string) ($f['descricao_contrib_sociais'] ?? '');
        $contribSociaisRetidas = $f['contribuicoes_sociais_retidas'] ?? null;
        if ($tpRetPisCofins === '1' && ($contribSociaisRetidas !== null
            || isset($f['pis_debito']) || isset($f['cofins_debito']))) {
            $contribSociaisRetidas = (float) $contribSociaisRetidas
                + (float) ($f['pis_debito'] ?? 0)
                + (float) ($f['cofins_debito'] ?? 0);
        }
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Contribuições Sociais - Retidas',
            DanfseLayout::formatarMoeda($contribSociaisRetidas),
            corFundo: $this->corDestaqueSePossuirValor($contribSociaisRetidas));
        $this->cursorY += $h;

        // Nota "***" do Anexo I (NT 008): a linha PIS/COFINS/Descrição só é
        // impressa pra NFS-e com competência até DATA_LIMITE_LINHA_PIS_COFINS
        // — regra transitória da rampa da Reforma Tributária. Sem dCompet
        // (nunca deveria acontecer numa NFS-e autorizada), imprime por padrão.
        $competencia = $dados->identificacao['data_competencia'] ?? null;
        $imprimirPisCofins = $competencia === null
            || $competencia <= DanfseLayout::DATA_LIMITE_LINHA_PIS_COFINS;

        if ($imprimirPisCofins) {
            // "Descrição Contrib. Sociais - Retidas" expõe o tpRetPisCofins
            // (1=Retido, 2=NãoRetido). Só destaca quando há retenção efetiva
            // (código '1') e a flag de conferência está ligada. PIS/COFINS de
            // apuração própria (débito) não são retenções — não recebem destaque.
            $tpPC = (string) ($f['descricao_contrib_sociais'] ?? '');
            $pisCofRetido = $tpPC !== '' && $tpPC !== '0' && $tpPC !== '2';
            $corFundoPisCofins = ($this->destacarRetencoes && $pisCofRetido)
                ? DanfseLayout::COR_AMARELO_DESTAQUE
                : null;

            // NT 008 v1.02: com tpRetPisCofins=1 o débito de apuração própria
            // é 0,00 (o valor já foi agregado em "Contribuições Sociais - Retidas").
            $pisDebito = $tpPC === '1' ? 0.0 : ($f['pis_debito'] ?? null);
            $cofinsDebito = $tpPC === '1' ? 0.0 : ($f['cofins_debito'] ?? null);
            $descricaoRetencao = ctype_digit($tpPC)
                ? (DanfseLayout::tipoRetencaoPisCofins()[(int) $tpPC] ?? $tpPC)
                : $tpPC;

            $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'PIS - Débito Apuração Própria',
                DanfseLayout::formatarMoeda($pisDebito));
            $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'COFINS - Débito Apuração Própria',
                DanfseLayout::formatarMoeda($cofinsDebito));
            $this->renderCelula(10.51, $this->cursorY, 10.19, $h, 'Descrição Contrib. Sociais - Retidas',
                $this->s($descricaoRetencao),
                corFundo: $corFundoPisCofins);
            $this->cursorY += $h;
        }
    }

    // ================================================================
    // BLOCO 10 — TRIBUTAÇÃO IBS / CBS (Reforma Tributária)
    // ================================================================

    private function renderTributacaoIbsCbs(DanfseDados $dados): void
    {
        // A customização pode suprimir os detalhes, preservando os totais.
        $i = $this->exibirIbsCbs ? $dados->tributacaoIbsCbs : [];
        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, 'TRIBUTAÇÃO IBS/CBS');

        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'CST / cClassTrib',
            ($i['cst'] ?? '-') . ' / ' . ($i['cclass_trib'] ?? '-'));
        $this->renderCelula(10.51, $this->cursorY, 10.19, $h,
            'Indicador de Operação / Código IBGE Incidência / Município Incidência / Sigla UF',
            ($i['cod_indicador_operacao'] ?? '-') . ' / '
            . ($i['cod_localidade_incidencia'] ?? '-') . ' / '
            . ($i['localidade_incidencia'] ?? '-') . ' / '
            . (IbgeMunicipios::buscar(isset($i['cod_localidade_incidencia']) ? (string) $i['cod_localidade_incidencia'] : null)['uf'] ?? '-'));
        $this->cursorY += $h;

        $exclusoes = $this->somarExclusoes($dados);
        $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'Ajustes da Base de Cálculo',
            DanfseLayout::formatarMoeda($exclusoes));
        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Base de Cálculo Após Ajustes',
            DanfseLayout::formatarMoeda($i['vbc_apos_exclusoes'] ?? null));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Red. Alíquota IBS / Red. Alíquota CBS',
            // NT 008: pRedAliqUF + pRedAliqMun + pRedAliqCBS, formato "%/%/%".
            DanfseLayout::formatarPercentual($i['p_red_aliq_uf'] ?? null) . ' / '
            . DanfseLayout::formatarPercentual($i['p_red_aliq_mun'] ?? null) . ' / '
            . DanfseLayout::formatarPercentual($i['p_red_aliq_cbs'] ?? null));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Alíquota - IBS UF / IBS Mun',
            DanfseLayout::formatarPercentual($i['p_ibs_uf'] ?? null) . ' / '
            . DanfseLayout::formatarPercentual($i['p_ibs_mun'] ?? null));
        $this->cursorY += $h;

        $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'Alíq. Efetiva Municipal - IBS',
            DanfseLayout::formatarPercentual($i['p_aliq_efet_mun'] ?? null));
        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Valor Apurado Municipal - IBS',
            DanfseLayout::formatarMoeda($i['v_ibs_mun'] ?? null));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Alíq. Efetiva Estadual - IBS',
            DanfseLayout::formatarPercentual($i['p_aliq_efet_uf'] ?? null));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Valor Apurado Estadual - IBS',
            DanfseLayout::formatarMoeda($i['v_ibs_uf'] ?? null));
        $this->cursorY += $h;

        $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'Valor Total Apurado - IBS',
            DanfseLayout::formatarMoeda($i['v_ibs_total'] ?? null));
        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Alíquota - CBS',
            DanfseLayout::formatarPercentual($i['p_cbs'] ?? null));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Alíq. Efetiva - CBS',
            DanfseLayout::formatarPercentual($i['p_aliq_efet_cbs'] ?? null));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Valor Total Apurado - CBS',
            DanfseLayout::formatarMoeda($i['v_cbs'] ?? null));
        $this->cursorY += $h;
    }

    // ================================================================
    // BLOCO 11 — VALOR TOTAL DA NFS-E
    // ================================================================

    private function renderValorTotal(DanfseDados $dados): void
    {
        $v = $dados->valorTotal;
        $h = 0.67;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, 'VALOR TOTAL DA NFS-E');

        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, $this->especial ? 'Valor da Operação / Fornecimento' : 'Valor da Operação / Serviço',
            DanfseLayout::formatarMoeda($v['valor_servicos'] ?? null));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Desconto Incondicionado',
            DanfseLayout::formatarMoeda($v['desconto_incondicionado'] ?? null));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Desconto Condicionado',
            DanfseLayout::formatarMoeda($v['desconto_condicionado'] ?? null));
        $this->cursorY += $h;

        $this->renderCelula(0.30, $this->cursorY, 5.09, $h, $this->especial ? 'Total das Retenções Federais' : 'Total das Retenções (ISSQN / Federais)',
            DanfseLayout::formatarMoeda($v['total_retencoes'] ?? null), 
            corFundo: $this->corDestaqueSePossuirValor($v['total_retencoes'] ?? null));
        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'VALOR LÍQUIDO DA NFS-e',
            DanfseLayout::formatarMoeda($v['valor_liquido'] ?? null),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true,
            sombreado: true);
        // NT 008 v1.03.01: sem IBSCBS no DPS, o parser usa vLiq no total final.
        $totalIbscbs = (float) ($v['total_ibscbs'] ?? 0.0);
        // Até fevereiro/2027 o total exibido não inclui IBS/CBS.
        // A partir de março, usa o total autorizado, sem recalcular tributos.
        $competencia = (string) ($dados->identificacao['data_competencia'] ?? '');
        $incluirIbsCbsNoTotal = $competencia !== ''
            && $competencia >= DanfseLayout::DATA_INICIO_IBSCBS_NO_TOTAL;
        $valorLiquidoMaisIbscbs = (float) ($incluirIbsCbsNoTotal
            ? ($v['valor_liquido_mais_ibscbs'] ?? 0.0)
            : ($v['valor_liquido'] ?? 0.0));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Total do IBS/CBS',
            DanfseLayout::formatarMoeda($totalIbscbs));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'VALOR LÍQUIDO DA NFS-e + IBS/CBS',
            DanfseLayout::formatarMoeda($valorLiquidoMaisIbscbs),
            tamanhoLabel: DanfseLayout::TAM_LABEL_IDENTIFICACAO, labelCaixaAlta: true,
            sombreado: true);
        $this->cursorY += $h;
    }

    // ================================================================
    // BLOCO 12 — INFORMAÇÕES COMPLEMENTARES
    // ================================================================

    private function renderInformacoesComplementares(DanfseDados $dados): void
    {
        $i = $dados->informacoesComplementares;
        $this->iniciarBloco('INFORMAÇÕES COMPLEMENTARES');

        $linhas = array_map(
            static fn (array $l): string => $l[0] . ' ' . $l[1],
            DanfseLayout::linhasInformacoesComplementares($i),
        );

        if ($this->custom !== null && $this->custom->temObservacoesAdicionais()) {
            $linhas[] = (string) $this->custom->observacoesAdicionais;
        }

        $linhas[] = DanfseLayout::linhaTotaisAproximadosTributos($dados->valorTotal, [
            'federais' => (float) ($dados->tributacaoFederal['irrf'] ?? 0)
                + (float) ($dados->tributacaoFederal['contribuicao_previdenciaria'] ?? 0)
                + (float) ($dados->tributacaoFederal['contribuicoes_sociais_retidas'] ?? 0)
                + (float) ($dados->tributacaoFederal['pis_debito'] ?? 0)
                + (float) ($dados->tributacaoFederal['cofins_debito'] ?? 0),
            'municipais' => (float) ($dados->tributacaoMunicipal['issqn_apurado'] ?? 0),
        ]);

        // NT 008: reticências quando o conteúdo passa de 1997 caracteres, SEM
        // prejuízo da linha fixa de totais (Lei 12.741), que é a última.
        $totais = array_pop($linhas);
        $corpo = DanfseLayout::truncarComReticencias(implode("\n", $linhas), 1997);
        $texto = $corpo === '' ? (string) $totais : $corpo . "\n" . $totais;
        $limiteInferior = 28.77 - ($this->canhotoEfetivo() !== null ? self::ALTURA_CANHOTO_CM : 0.0);
        $alturaRestante = max(2.0, $limiteInferior - $this->cursorY);
        $this->renderCelulaTextoLongo(0.30, $this->cursorY, 20.40, $alturaRestante, $texto);
        $this->cursorY += $alturaRestante;
    }

    // ================================================================
    // BLOCO 13 — CANHOTO (item 2.1.13, opcional)
    // ================================================================

    /**
     * Recuo lateral (cm) do bloco Canhoto em relação à moldura externa —
     * diferente do resto do documento (que encosta na moldura), o canhoto
     * fica com uma respiração visual pra não parecer "colado" na borda.
     */
    /** Recuo lateral: o canhoto não encosta na moldura da folha (como no portal). */
    private const PADDING_CANHOTO_CM = 0.20;

    /**
     * Valor efetivo do canhoto considerando o default quando NENHUMA
     * `DanfseCustomizacao` é passada (`$custom === null`) — nesse caso
     * o construtor da customização nem chega a rodar, então seu default
     * (`TipoCanhoto::PreenchidoAutomaticamente`) sozinho não bastava.
     * Confirmado contra DANFSe real do portal nacional 05/08/2026: o
     * canhoto é "Opcional" no leiaute, mas o portal sempre inclui.
     */
    private function canhotoEfetivo(): ?TipoCanhoto
    {
        return $this->custom !== null ? $this->custom->canhoto : TipoCanhoto::PreenchidoAutomaticamente;
    }

    private function renderCanhoto(DanfseDados $dados): void
    {
        $canhoto = $this->canhotoEfetivo();
        if ($canhoto === null) {
            return;
        }

        $preenchido = $canhoto === TipoCanhoto::PreenchidoAutomaticamente;
        $dataHoraEmissao = $preenchido
            ? DanfseLayout::formatarDataHora($dados->identificacao['data_emissao_nfse'] ?? null)
            : '';
        $numeroChave = trim(($dados->identificacao['numero'] ?? '-') . ' / ' . ($dados->identificacao['chave'] ?? '-'));

        $xInicioCm = DanfseLayout::MARGIN_X_CM + self::PADDING_CANHOTO_CM;
        $larguraCm = DanfseLayout::CONTENT_WIDTH_CM - 2 * self::PADDING_CANHOTO_CM;

        $marginX = DanfseLayout::cmToMm($xInicioCm);
        $y = DanfseLayout::cmToMm($this->cursorY);
        $largura = DanfseLayout::cmToMm($larguraCm);
        $altura = DanfseLayout::cmToMm(self::ALTURA_CANHOTO_CM);
        // Mesma espessura da moldura da folha (ESPESSURA_BORDA_MM), não a das linhas de célula.
        $this->pdf->SetLineWidth(self::ESPESSURA_BORDA_MM);
        $this->pdf->SetDrawColor(...DanfseLayout::COR_BORDA);
        $this->pdf->Rect($marginX, $y, $largura, $altura, 'D');

        // Colunas assimétricas: "Data Cientificação" e "Identificação e
        // Assinatura" só precisam de espaço pra uma data (~20 chars);
        // "Nº NFS-e / Chave NFS-e" precisa de muito mais (número + chave
        // de 50 caracteres, ~60 chars) — dividir em 3 partes iguais estourava
        // a folha.
        // NT 008: DATA CIENTIFICAÇÃO e IDENTIFICAÇÃO E ASSINATURA com 5,09 cm cada;
        // o restante (10,22 cm) é de "Nº NFS-e / Chave NFS-e".
        $col1Cm = 5.09;
        $col2Cm = 5.09;
        $col3Cm = $larguraCm - $col1Cm - $col2Cm;

        // Linhas divisórias entre as colunas (visual de tabela, como o
        // restante do documento).
        $this->pdf->SetDrawColor(...DanfseLayout::COR_BORDA);
        $this->pdf->Line($marginX + DanfseLayout::cmToMm($col1Cm), $y,
            $marginX + DanfseLayout::cmToMm($col1Cm), $y + $altura);
        $this->pdf->Line($marginX + DanfseLayout::cmToMm($col1Cm + $col2Cm), $y,
            $marginX + DanfseLayout::cmToMm($col1Cm + $col2Cm), $y + $altura);

        $this->renderCelula($xInicioCm, $this->cursorY, $col1Cm, self::ALTURA_CANHOTO_CM,
            'Data Cientificação', $dataHoraEmissao, labelCaixaAlta: true);
        $this->renderCelula($xInicioCm + $col1Cm, $this->cursorY, $col2Cm,
            self::ALTURA_CANHOTO_CM, 'Identificação e Assinatura', $preenchido ? $dataHoraEmissao : '',
            labelCaixaAlta: true);
        $this->renderCelulaAutoFit($xInicioCm + $col1Cm + $col2Cm, $this->cursorY, $col3Cm,
            self::ALTURA_CANHOTO_CM, 'Nº NFS-e / Chave NFS-e', $numeroChave, labelCaixaAlta: true);

        $this->cursorY += self::ALTURA_CANHOTO_CM;
    }

    /** Fonte mínima (pt) do valor em `renderCelulaAutoFit` antes de truncar com reticências. */
    private const TAM_MINIMO_AUTOFIT = 6.0;

    /**
     * Igual `renderCelula`, mas reduz o tamanho da fonte do valor em
     * degraus até caber na largura da célula — protege contra overflow
     * pra valores de tamanho variável (ex: número da NFS-e não tem
     * tamanho fixo, a chave de acesso soma 50 caracteres, e nomes
     * institucionais de cartório podem passar de 100 caracteres).
     *
     * Não encolhe indefinidamente (ficaria ilegível): para no piso
     * `TAM_MINIMO_AUTOFIT` (6pt) e, se ainda não couber nessa fonte,
     * trunca o texto com reticências no final.
     */
    private function renderCelulaAutoFit(
        float $xCm,
        float $yCm,
        float $larguraCm,
        float $alturaCm,
        string $label,
        string $valor,
        bool $labelCaixaAlta = false,
    ): void {
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $x = $marginX + DanfseLayout::cmToMm($xCm - DanfseLayout::MARGIN_X_CM);
        $y = DanfseLayout::cmToMm($yCm);
        $largura = DanfseLayout::cmToMm($larguraCm);

        $this->setFonte(DanfseLayout::FONTE_TITULO, 'B', DanfseLayout::TAM_LABEL_CAMPO);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        $this->pdf->SetXY($x + 0.5, $y + 0.3);
        $this->pdf->Cell($largura - 1, 2.5, $labelCaixaAlta ? $this->caixaAlta($label) : $label, 0, 0, 'L');

        $tamanho = DanfseLayout::TAM_CONTEUDO;
        $larguraDisponivel = $largura - 1.0;
        $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', $tamanho);
        while ($tamanho > self::TAM_MINIMO_AUTOFIT && $this->pdf->GetStringWidth($valor) > $larguraDisponivel) {
            $tamanho -= 0.5;
            $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', $tamanho);
        }

        $valorExibido = $valor;
        if ($this->pdf->GetStringWidth($valorExibido) > $larguraDisponivel) {
            while ($valorExibido !== '' && $this->pdf->GetStringWidth($valorExibido . '...') > $larguraDisponivel) {
                $valorExibido = mb_substr($valorExibido, 0, -1);
            }
            $valorExibido = rtrim($valorExibido) . '...';
        }

        $this->pdf->SetXY($x + 0.5, $y + 2.8);
        $this->pdf->Cell($largura - 1, 3, $valorExibido, 0, 0, 'L');
    }

    // ================================================================
    // HELPERS DE RENDERIZAÇÃO
    // ================================================================

    /**
     * @param list<int>|null $corFundo RGB do fundo da célula; null usa o padrão
     */
    private function renderCelula(
        float $xCm,
        float $yCm,
        float $larguraCm,
        float $alturaCm,
        string $label,
        string $valor,
        int $tamanhoLabel = DanfseLayout::TAM_LABEL_CAMPO,
        bool $labelCaixaAlta = false,
        bool $sombreado = false,
        ?array $corFundo = null,
    ): void {
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $x = $marginX + DanfseLayout::cmToMm($xCm - DanfseLayout::MARGIN_X_CM);
        $y = DanfseLayout::cmToMm($yCm);
        $largura = DanfseLayout::cmToMm($larguraCm);
        $altura = DanfseLayout::cmToMm($alturaCm);

        // Estilo V1: sem caixa por campo. Só preenche o fundo quando há
        // sombreamento (célula de destaque/total) ou destaque de retenção —
        // sem traço de borda (fill puro 'F').
        if ($sombreado || $corFundo !== null) {
            $cor = $corFundo ?? DanfseLayout::COR_SOMBREAMENTO;
            $this->pdf->SetFillColor(...$cor);
            $this->pdf->Rect($x, $y, $largura, $altura, 'F');
        }

        $this->setFonte(DanfseLayout::FONTE_TITULO, 'B', $tamanhoLabel);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        $this->pdf->SetXY($x + 0.5, $y + 0.3);
        $this->pdf->Cell($largura - 1, 2.5, $labelCaixaAlta ? $this->caixaAlta($label) : $label, 0, 0, 'L');

        $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', DanfseLayout::TAM_CONTEUDO);
        $this->pdf->SetXY($x + 0.5, $y + 2.8);
        $this->pdf->Cell($largura - 1, 3, $valor, 0, 0, 'L');
    }

    private function renderCelulaTextoLongo(
        float $xCm,
        float $yCm,
        float $larguraCm,
        float $alturaCm,
        string $texto,
        ?string $label = null,
    ): void {
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $x = $marginX + DanfseLayout::cmToMm($xCm - DanfseLayout::MARGIN_X_CM);
        $y = DanfseLayout::cmToMm($yCm);
        $largura = DanfseLayout::cmToMm($larguraCm);
        $altura = DanfseLayout::cmToMm($alturaCm);

        $offsetTexto = 1.0;
        if ($label !== null) {
            $this->setFonte(DanfseLayout::FONTE_TITULO, 'B', DanfseLayout::TAM_LABEL_CAMPO);
            $this->pdf->SetXY($x + 0.5, $y + 0.3);
            $this->pdf->Cell($largura - 1, 2.5, $label, 0, 0, 'L');
            $offsetTexto = 3.0;
        }

        $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', DanfseLayout::TAM_CONTEUDO);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        $this->pdf->SetXY($x + 0.5, $y + $offsetTexto);
        $this->pdf->MultiCell($largura - 1, 3, $texto, 0, 'L');
    }

    private function renderLinhaSupressao(string $texto): void
    {
        // Estilo V1: texto centralizado entre linhas divisórias finas,
        // sem caixa full-width.
        $alturaCm = self::ALTURA_TITULO_BLOCO_CM;
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $y = DanfseLayout::cmToMm($this->cursorY);
        $largura = DanfseLayout::cmToMm(DanfseLayout::CONTENT_WIDTH_CM);
        $altura = DanfseLayout::cmToMm($alturaCm);

        $this->linhaSeparadora($this->cursorY);

        $this->setFonte(DanfseLayout::FONTE_TITULO, '', DanfseLayout::TAM_LABEL_BLOCO);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        $this->pdf->SetXY($marginX, $y + 0.6);
        $this->pdf->Cell($largura, $altura - 1.0, $texto, 0, 0, 'C');

        $this->cursorY += $alturaCm;
    }

    private function renderCaixaTextoUnico2(float $xCm, float $yCm, float $larguraCm, float $alturaCm, string $texto): void
    {
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $x = $marginX + DanfseLayout::cmToMm($xCm - DanfseLayout::MARGIN_X_CM);
        $y = DanfseLayout::cmToMm($yCm);
        $largura = DanfseLayout::cmToMm($larguraCm);
        $altura = DanfseLayout::cmToMm($alturaCm);

        $this->setFonte(DanfseLayout::FONTE_TITULO, 'B', DanfseLayout::TAM_CONTEUDO);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        $this->pdf->SetXY($x, $y + $altura / 2 - 2);
        $this->pdf->Cell($largura, 3, $texto, 0, 0, 'C');
    }

    private function iniciarBloco(string $titulo): void
    {
        $this->renderTituloBloco($this->cursorY, $titulo);
        $this->cursorY += self::ALTURA_TITULO_BLOCO_CM;
    }

    /**
     * Título do bloco como 1ª coluna da 1ª linha de campos (em vez de
     * barra própria full-width) — confirmado contra DANFSe real do
     * portal nacional 05/08/2026: "PRESTADOR / FORNECEDOR" fica na MESMA
     * linha de "CNPJ / CPF / NIF" etc., só a célula do título com fundo
     * cinza. Desenha a linha divisória (como `iniciarBloco`), mas NÃO
     * avança `cursorY` — quem chama ainda precisa desenhar os outros
     * campos dessa linha e avançar pela altura da linha (não
     * `ALTURA_TITULO_BLOCO_CM`).
     */
    private function iniciarBlocoNaLinha(float $xCm, float $larguraCm, float $alturaCm, string $titulo): void
    {
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $x = $marginX + DanfseLayout::cmToMm($xCm - DanfseLayout::MARGIN_X_CM);
        $y = DanfseLayout::cmToMm($this->cursorY);
        $largura = DanfseLayout::cmToMm($larguraCm);
        $altura = DanfseLayout::cmToMm($alturaCm);

        $this->pdf->SetFillColor(...DanfseLayout::COR_SOMBREAMENTO);
        $this->pdf->Rect($x, $y, $largura, $altura, 'F');
        // Linha divisória DEPOIS do fill (por cima) — senão o retângulo
        // cinza cobria a linha preta que separa as seções (a pedido,
        // 05/08/2026).
        $this->linhaSeparadora($this->cursorY);

        $this->setFonte(DanfseLayout::FONTE_TITULO, 'B', DanfseLayout::TAM_LABEL_CAMPO);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        // Mesmo Y do rótulo em renderCelula() (y + 0.3) — não "centralizado
        // no meio da linha": alinhamento diferente fazia o pdftotext
        // extrair esse texto fora de ordem (linha própria, longe das
        // outras células da mesma linha visual), quebrando testes que
        // dependem da ordem do texto, além de ficar visualmente
        // desalinhado dos rótulos ao lado.
        $this->pdf->SetXY($x + 0.5, $y + 0.3);
        $this->pdf->Cell($largura - 1, 3, $this->caixaAlta($titulo), 0, 0, 'L');
    }

    /**
     * Só usado por INFORMAÇÕES COMPLEMENTARES hoje — os outros blocos
     * migraram pra `iniciarBlocoNaLinha()`. SEM fundo cinza (diferente
     * dos demais títulos de bloco) — confirmado contra DANFSe real do
     * portal nacional 05/08/2026, esse bloco específico fica branco.
     */
    private function renderTituloBloco(float $yCm, string $titulo): void
    {
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $y = DanfseLayout::cmToMm($yCm);
        $largura = DanfseLayout::cmToMm(DanfseLayout::CONTENT_WIDTH_CM);
        $altura = DanfseLayout::cmToMm(self::ALTURA_TITULO_BLOCO_CM);

        $this->linhaSeparadora($yCm);

        $this->setFonte(DanfseLayout::FONTE_TITULO, 'B', DanfseLayout::TAM_LABEL_BLOCO);
        $this->pdf->SetTextColor(...DanfseLayout::COR_TEXTO);
        $this->pdf->SetXY($marginX + 1, $y + 0.7);
        $this->pdf->Cell($largura - 2, $altura - 0.5, $this->caixaAlta($titulo), 0, 0, 'L');
    }

    /**
     * Linha horizontal full-width — retângulo PREENCHIDO (não stroke), pra
     * evitar o anti-aliasing fuzzy que viewers aplicam em traços finos.
     * Mesma técnica do V1.
     */
    private function linhaSeparadora(float $yCm): void
    {
        $marginX = DanfseLayout::cmToMm(DanfseLayout::MARGIN_X_CM);
        $largura = DanfseLayout::cmToMm(DanfseLayout::CONTENT_WIDTH_CM);
        $this->pdf->SetFillColor(...DanfseLayout::COR_BORDA);
        $this->pdf->Rect($marginX, DanfseLayout::cmToMm($yCm), $largura, self::ESPESSURA_LINHA_MM, 'F');
    }

    /**
     * Moldura externa da folha — 4 retângulos preenchidos (top/bottom/left/
     * right) formando o quadro. Mesma técnica dos separadores (preto sólido
     * sem AA). Estilo V1/ADN.
     */
    private function renderBordaFolha(): void
    {
        $margem = DanfseLayout::cmToMm(self::MARGEM_FOLHA_CM);
        $espessura = self::ESPESSURA_BORDA_MM;
        $larguraBorda = DanfseLayout::PAGE_WIDTH_MM - 2 * $margem;
        $alturaBorda = DanfseLayout::PAGE_HEIGHT_MM - 2 * $margem;

        $this->pdf->SetFillColor(...DanfseLayout::COR_BORDA);
        $this->pdf->Rect($margem, $margem, $larguraBorda, $espessura, 'F');
        $this->pdf->Rect($margem, $margem + $alturaBorda - $espessura, $larguraBorda, $espessura, 'F');
        $this->pdf->Rect($margem, $margem, $espessura, $alturaBorda, 'F');
        $this->pdf->Rect($margem + $larguraBorda - $espessura, $margem, $espessura, $alturaBorda, 'F');
    }

    private function setFonte(string $familia, string $estilo, float $tamanho): void
    {
        $this->pdf->SetFont($familia, $estilo, $tamanho);
    }

    /**
     * Caixa alta (item 2.4.1/2.1.2 da NT 008), preservando "NFS-e" com o
     * "e" minúsculo — grafia da marca mantida mesmo em texto maiúsculo,
     * confirmado contra DANFSe real do portal nacional (ex: "VALOR TOTAL
     * DA NFS-e", "SITUAÇÃO DA NFS-e" → valor "NFS-e Gerada"). `mb_strtoupper`
     * puro vira "NFS-E", que a oficial nunca mostra.
     */
    private function caixaAlta(string $texto): string
    {
        return str_ireplace('NFS-E', 'NFS-e', mb_strtoupper($texto));
    }

    private function s(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '-';
        }
        return is_scalar($v) ? (string) $v : '-';
    }

    private function ns(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        return is_scalar($v) ? (string) $v : null;
    }

    /**
     * @param array<string, string|null> $endereco
     */
    private function municipioUf(array $endereco): string
    {
        $municipio = $endereco['municipio'] ?? null;
        $uf = $endereco['uf'] ?? null;
        if ($municipio === null || $uf === null) {
            $info = IbgeMunicipios::buscar($endereco['codigo_municipio'] ?? null);
            if ($info !== null) {
                $municipio ??= $info['nome'];
                $uf ??= $info['uf'];
            }
        }
        if ($municipio === null && $uf === null) {
            return '-';
        }
        return ($municipio ?? '-') . ' / ' . ($uf ?? '-');
    }

    /**
     * @param array<string, string|null> $endereco
     */
    private function montarEndereco(array $endereco): string
    {
        $partes = [];
        if (!empty($endereco['logradouro'])) {
            $partes[] = $endereco['logradouro'];
        }
        if (!empty($endereco['numero'])) {
            $partes[] = $endereco['numero'];
        }
        if (!empty($endereco['complemento'])) {
            $partes[] = $endereco['complemento'];
        }
        if (!empty($endereco['bairro'])) {
            $partes[] = $endereco['bairro'];
        }
        return $partes !== [] ? implode(', ', $partes) : '-';
    }

    private function labelTipoEmitente(?string $codigo): string
    {
        return match ($codigo) {
            '1' => 'Prestador',
            '2' => 'Tomador',
            '3' => 'Intermediário',
            default => 'Prestador',
        };
    }

    private function labelSituacao(int $cStat): string
    {
        // "Situação da NFS-e" (fonte: NFSe/infNFSe/cStat) é DIFERENTE de
        // "Finalidade" (fonte: finNFSe) — não reusar o mesmo texto.
        // "NFS-e regular" é exemplo oficial da NT 008 pra Finalidade, não
        // pra Situação; usava-se por engano aqui (bug encontrado 02/07/2026
        // comparando com DANFSe real de outro sistema próprio).
        //
        // ATENÇÃO: este `cStat` é o campo `infNFSe/cStat` (Anexo IV, campo
        // 17) — domínio PRÓPRIO e restrito a {100,101,102,103}, DIFERENTE
        // do cStat de resposta de emissão/evento (`CStat` enum, ~54 casos,
        // onde 101/102 = cancelada/cancelada por substituição). Cancelamento
        // é EVENTO e não muda esse campo — 101/102 aqui significam "NFS-e
        // GERADA como substituição" / "gerada por decisão judicial", nada a
        // ver com cancelamento. Confirmado contra o CSV oficial (campo 17,
        // "Situações possíveis: 100/101/102/103") — corrigido v0.29.0, o
        // mapeamento anterior (101→Cancelada, 102→Cancelada por
        // Substituição) nunca esteve certo, só passou despercebido porque
        // cancelamento real não passa por aqui (ver DanfseCustomizacao::$cancelada).
        return match ($cStat) {
            100 => 'NFS-e Gerada',
            101 => 'NFS-e de Substituição Gerada',
            102 => 'NFS-e de Decisão Judicial',
            103 => 'NFS-e Avulsa',
            default => $cStat > 0 ? "cStat={$cStat}" : 'NFS-e Gerada',
        };
    }

    private function labelFinalidade(?string $codigo): string
    {
        return match ($codigo) {
            '0' => 'NFS-e regular',
            '1' => 'NFS-e Complementar',
            '2' => 'NFS-e Substituição',
            default => 'NFS-e regular',
        };
    }

    private function labelSimplesNacional(?string $codigo): string
    {
        if ($codigo === null) {
            return '-';
        }
        return DanfseLayout::simplesNacionalLabels()[(int) $codigo] ?? '-';
    }

    private function labelTipoTributacaoIssqn(?string $codigo): string
    {
        if ($codigo === null) {
            return '-';
        }
        return DanfseLayout::tipoTributacaoIssqn()[(int) $codigo] ?? $codigo;
    }

    private function labelRetencaoIssqn(?string $codigo): string
    {
        if ($codigo === null) {
            return '-';
        }
        return DanfseLayout::tipoRetencaoIssqn()[(int) $codigo] ?? $codigo;
    }

    private function somarExclusoes(DanfseDados $dados): float
    {
        // O portal exibe as exclusões de tributos mesmo sem base de IBS/CBS apurada.
        if (array_key_exists('v_calc_ajuste_bc_ibscbs', $dados->valorTotal)
            && $dados->valorTotal['v_calc_ajuste_bc_ibscbs'] !== null
        ) {
            $ajusteCalculado = (float) $dados->valorTotal['v_calc_ajuste_bc_ibscbs'];
        } elseif (($dados->valorTotal['v_calc_ajuste_bc_loc_imoveis'] ?? null) !== null) {
            $ajusteCalculado = (float) $dados->valorTotal['v_calc_ajuste_bc_loc_imoveis'];
        } else {
            $ajusteCalculado = (isset($dados->tributacaoIbsCbs['vbc_apos_exclusoes']) ? (float) ($dados->valorTotal['v_calc_dr'] ?? 0) : 0.0)
                + (float) ($dados->valorTotal['v_calc_ree_rep_res'] ?? 0);
        }
        return abs((float) ($dados->valorTotal['desconto_incondicionado'] ?? 0)
            + (float) ($dados->tributacaoMunicipal['issqn_apurado'] ?? 0)
            + $ajusteCalculado
            + (float) ($dados->tributacaoFederal['pis_debito'] ?? 0)
            + (float) ($dados->tributacaoFederal['cofins_debito'] ?? 0)
            + (float) ($dados->valorTotal['ajuste_bc_com_ext'] ?? 0));
    }

    /**
     * Retorna a cor de destaque (amarelo) se a opção estiver ativa na
     * customização e o valor retido for maior que zero.
     *
     * @return list<int>|null
     */
    private function corDestaqueSePossuirValor(mixed $valor): ?array
    {
        // Se a opção não foi ativada na customização, retorna null direto
        if (!$this->destacarRetencoes) {
            return null;
        }

        if ($valor === null) {
            return null;
        }

        $numero = (float) $valor;

        return $numero > 0
            ? DanfseLayout::COR_AMARELO_DESTAQUE
            : null;
    }
}
