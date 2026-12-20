<?php

declare(strict_types=1);

namespace PhpNfseNacional\Danfse\Layouts;

use PhpNfseNacional\Danfse\DanfseDados;
use PhpNfseNacional\Danfse\DanfseLayout;
use PhpNfseNacional\Enums\TipoCobrancaCondominio;
use PhpNfseNacional\Enums\TipoDescontoCondominio;
use PhpNfseNacional\Support\IbgeMunicipios;

/** @internal Blocos do Anexo II da NT 008 v1.03.01, usados pelo layout V2. */
trait DanfseEspecialTrait
{
    private function renderDadosOperacaoEspecial(DanfseDados $dados): void
    {
        $i = $dados->imovel;
        if ($i !== []) {
            $this->iniciarBlocoNaLinha(0.30, 5.09, 0.63, 'IMÓVEIS OBJETO DA OPERAÇÃO');
            $municipio = IbgeMunicipios::buscar($i['codigo_municipio'] ?? null);
            $this->renderCelula(5.41, $this->cursorY, 10.19, 0.63, 'Código IBGE / Município / Sigla UF',
                ($i['codigo_municipio'] ?? '-') . ' / ' . ($municipio['nome'] ?? '-') . ' / ' . ($municipio['uf'] ?? '-'));
            $this->renderCelula(15.62, $this->cursorY, 5.09, 0.63, 'Data de Vencimento Original', DanfseLayout::formatarData($i['vencimento'] ?? null));
            $this->cursorY += 0.63;
            if (($i['percentual'] ?? null) !== null || ($i['total'] ?? null) !== null) {
                $this->renderCelula(0.30, $this->cursorY, 5.09, 0.63, 'Percentual de Copropriedade', DanfseLayout::formatarPercentual($i['percentual'] ?? null));
                $this->renderCelula(5.41, $this->cursorY, 5.09, 0.63, 'Valor Total da Operação com Bem Imóvel', DanfseLayout::formatarMoeda($i['total'] ?? null));
                $this->renderCelula(10.51, $this->cursorY, 5.09, 0.63, 'Valor Total do Desconto Incondicionado', DanfseLayout::formatarMoeda($i['desconto_incondicionado'] ?? null));
                $this->renderCelula(15.62, $this->cursorY, 5.09, 0.63, 'Valor Total do Desconto Condicionado', DanfseLayout::formatarMoeda($i['desconto_condicionado'] ?? null));
                $this->cursorY += 0.63;
            }
            $identificacoes = [];
            $inscricoes = [];
            foreach ($i['unidades'] ?? [] as $unidade) {
                $identificacoes[] = ($unidade['cib'] ?? null) ?: ($unidade['endereco'] ?? '-');
                $inscricoes[] = $unidade['inscricao'] ?? '-';
            }
            $this->renderListasEspeciais([
                ['x' => 0.30, 'largura' => 15.30, 'label' => 'CIB(s) / Endereço(s)', 'linhas' => $identificacoes],
                ['x' => 15.62, 'largura' => 5.09, 'label' => 'Inscrição(ões) Imobiliária(s)', 'linhas' => $inscricoes],
            ], 5);
        }
        if ($dados->bensMoveis !== []) {
            $this->iniciarBlocoNaLinha(0.30, 20.40, 0.63, 'BENS MÓVEIS OBJETO DA OPERAÇÃO');
            $this->cursorY += 0.63;
            $ncms = $descricoes = $quantidades = [];
            foreach ($dados->bensMoveis as $bem) {
                $ncm = $bem['ncm'] ?? '-';
                $ncms[] = preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1.$2.$3', $ncm) ?? $ncm;
                $descricoes[] = DanfseLayout::truncarComReticencias($bem['descricao'] ?? '-', 80);
                $quantidades[] = $bem['quantidade'] ?? '-';
            }
            $this->renderListasEspeciais([
                ['x' => 0.30, 'largura' => 5.09, 'label' => 'Código NCM do(s) Bem(ns) Móvel(is)', 'linhas' => $ncms],
                ['x' => 5.41, 'largura' => 10.19, 'label' => 'Descrição do(s) Bem(ns) Móvel(is)', 'linhas' => $descricoes],
                ['x' => 15.62, 'largura' => 5.09, 'label' => 'Quantidade do(s) Bem(ns) Móvel(is)', 'linhas' => $quantidades],
            ], 10);
        }
        if ($dados->condominio !== []) {
            $c = $dados->condominio;
            $this->iniciarBlocoNaLinha(0.30, 15.30, 0.63, 'OPERAÇÕES DE CONDOMÍNIOS');
            $this->renderCelula(15.62, $this->cursorY, 5.09, 0.63, 'Data de Vencimento Original', DanfseLayout::formatarData($c['vencimento'] ?? null));
            $this->cursorY += 0.63;
            foreach (['cobrancas' => 'Cobrança', 'descontos' => 'Desconto'] as $grupo => $label) {
                $tipos = $descricoes = $valores = [];
                foreach ($c[$grupo] ?? [] as $item) {
                    $tipo = $item['tipo'] ?? '';
                    $tipos[] = $grupo === 'cobrancas'
                        ? $this->descricaoTipoCobranca($tipo)
                        : (TipoDescontoCondominio::tryFrom((int) $tipo)?->name ?? ($tipo !== '' ? $tipo : '-'));
                    $descricoes[] = DanfseLayout::truncarComReticencias($item['descricao'] ?? '-', 80);
                    $valores[] = DanfseLayout::formatarMoeda($item['valor']);
                }
                if ($tipos !== []) {
                    $this->renderListasEspeciais([
                        ['x' => 0.30, 'largura' => 5.09, 'label' => 'Tipo(s) de ' . $label, 'linhas' => $tipos],
                        ['x' => 5.41, 'largura' => 10.19, 'label' => 'Descrição do(s) Tipo(s) de ' . $label, 'linhas' => $descricoes],
                        ['x' => 15.62, 'largura' => 5.09, 'label' => 'Valor do(s) ' . $label . '(s)', 'linhas' => $valores],
                    ], 5);
                }
            }
        }
    }

    private function descricaoTipoCobranca(string $tipo): string
    {
        return match (TipoCobrancaCondominio::tryFrom($tipo)) {
            TipoCobrancaCondominio::CondominioOrdinario => 'Condomínio Ordinário',
            TipoCobrancaCondominio::CondominioPrivativo => 'Condomínio Privativo',
            TipoCobrancaCondominio::FundoPromocaoPropaganda => 'Fundo de Promoção e Propaganda',
            TipoCobrancaCondominio::ImpostosTaxas => 'Impostos e Taxas',
            TipoCobrancaCondominio::FundoReserva => 'Fundo de Reserva',
            TipoCobrancaCondominio::Outra => 'Outra Cobrança',
            null => $tipo !== '' ? $tipo : '-',
        };
    }

    /** @param list<array{x: float, largura: float, label: string, linhas: list<string>}> $colunas */
    private function renderListasEspeciais(array $colunas, int $limite): void
    {
        $altura = 0.63;
        $textos = [];
        $this->setFonte(DanfseLayout::FONTE_CONTEUDO, '', DanfseLayout::TAM_CONTEUDO);
        foreach ($colunas as $coluna) {
            $linhas = array_map(static fn (string $linha): string => DanfseLayout::truncarComReticencias($linha, 170), array_slice($coluna['linhas'], 0, $limite));
            if (count($coluna['linhas']) > $limite) {
                $linhas[] = '(...)';
            }
            $texto = implode("\n", $linhas) ?: '-';
            $textos[] = $texto;
            $altura = max($altura, $this->pdf->getStringHeight(DanfseLayout::cmToMm($coluna['largura']) - 1, $texto) / 10 + 0.35);
        }
        foreach ($colunas as $indice => $coluna) {
            $this->renderCelulaTextoLongo($coluna['x'], $this->cursorY, $coluna['largura'], $altura, $textos[$indice], $coluna['label']);
        }
        $this->cursorY += $altura;
    }

    private function renderSimplesNacional(DanfseDados $dados): void
    {
        if (!in_array($dados->prestador['opta_simples'] ?? null, ['2', '3'], true)) {
            return;
        }
        $s = $dados->simplesNacional;
        $h = 0.63;
        $this->iniciarBlocoNaLinha(0.30, 5.09, $h, 'SIMPLES NACIONAL');
        $this->renderCelula(5.41, $this->cursorY, 15.29, $h, 'Receita Bruta no Simples Nacional', DanfseLayout::formatarMoeda($s['receita_bruta'] ?? null));
        $this->cursorY += $h;
        $this->renderCelula(0.30, $this->cursorY, 5.09, $h, 'Alíq. Total do IBS no Simples Nacional', DanfseLayout::formatarPercentual($s['p_ibs'] ?? null));
        $this->renderCelula(5.41, $this->cursorY, 5.09, $h, 'Valor Apurado do IBS no Simples Nacional', DanfseLayout::formatarMoeda($s['v_ibs'] ?? null));
        $this->renderCelula(10.51, $this->cursorY, 5.09, $h, 'Alíq. da CBS no Simples Nacional', DanfseLayout::formatarPercentual($s['p_cbs'] ?? null));
        $this->renderCelula(15.62, $this->cursorY, 5.09, $h, 'Valor Apurado da CBS no Simples Nacional', DanfseLayout::formatarMoeda($s['v_cbs'] ?? null));
        $this->cursorY += $h;
    }
}
