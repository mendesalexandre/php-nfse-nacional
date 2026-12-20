<?php

declare(strict_types=1);

namespace PhpNfseNacional\DTO;

use DateTimeImmutable;
use PhpNfseNacional\Enums\TipoCobrancaCondominio;
use PhpNfseNacional\Enums\TipoDescontoCondominio;
use PhpNfseNacional\Support\ValidacaoRtc;

/** IBSCBS/condominios: vencimento, 1–20 cobranças e até 10 descontos. */
final class Condominio
{
    /**
     * @param array<int, CobrancaCondominio> $cobrancas
     * @param array<int, DescontoCondominio> $descontos
     */
    public function __construct(
        public readonly DateTimeImmutable $dataVencimentoOriginal,
        public readonly array $cobrancas,
        public readonly array $descontos = [],
    ) {
        $erros = [];
        ValidacaoRtc::lista($erros, 'cobrancas', $cobrancas, CobrancaCondominio::class, 1, 20);
        ValidacaoRtc::lista($erros, 'descontos', $descontos, DescontoCondominio::class, 0, 10);
        $tipos = [];
        foreach ($cobrancas as $cobranca) {
            if ($cobranca instanceof CobrancaCondominio && $cobranca->tipo !== TipoCobrancaCondominio::Outra) {
                if (in_array($cobranca->tipo, $tipos, true)) {
                    $erros[] = 'Tipos de cobrança não podem repetir, exceto Outra (99)';
                }
                $tipos[] = $cobranca->tipo;
            }
        }
        ValidacaoRtc::concluir($erros, 'Condomínio inválido');
    }

    public function valorTotal(): float
    {
        return round(array_sum(array_map(static fn (CobrancaCondominio $item): float => round($item->valor, 2), $this->cobrancas)), 2);
    }

    public function descontoIncondicionado(): float
    {
        return $this->totalDescontos(TipoDescontoCondominio::Incondicionado);
    }

    public function descontoCondicionado(): float
    {
        return $this->totalDescontos(TipoDescontoCondominio::Condicionado);
    }

    private function totalDescontos(TipoDescontoCondominio $tipo): float
    {
        $total = 0.0;
        foreach ($this->descontos as $desconto) {
            if ($desconto->tipo === $tipo) {
                $total += round($desconto->valor, 2);
            }
        }
        return round($total, 2);
    }
}
