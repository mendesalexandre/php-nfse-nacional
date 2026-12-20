<?php

declare(strict_types=1);

namespace PhpNfseNacional\Services;

use PhpNfseNacional\Exceptions\ValidationException;
use PhpNfseNacional\Sefin\SefinClient;
use PhpNfseNacional\Sefin\SefinEndpoints;
use PhpNfseNacional\Sefin\SefinResposta;
use PhpNfseNacional\Support\ChaveNfse;

/**
 * Consultas ao Portal Nacional:
 *   - status de uma NFS-e por chave de acesso (50 caracteres)
 *   - dados da DPS por chave
 *   - eventos vinculados a uma NFS-e (cancelamento, substituição)
 *
 * Útil pra sincronização periódica e detecção de canceladas por fora.
 */
final class ConsultaService
{
    public function __construct(
        private readonly SefinClient $client,
        private readonly SefinEndpoints $endpoints,
    ) {}

    /**
     * Status atual de uma NFS-e no SEFIN.
     */
    public function consultarNfse(string $chaveAcesso): SefinResposta
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        return $this->client->get($this->endpoints->consultarNfsePorChave($chaveAcesso));
    }

    /**
     * Status da DPS por chave (usado quando emissão saiu em transit
     * e queremos confirmar se foi processada).
     */
    public function consultarDps(string $chaveAcesso): SefinResposta
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        return $this->client->get($this->endpoints->consultarDpsPorChave($chaveAcesso));
    }

    /**
     * Eventos vinculados (cancelamento, substituição, carta de correção etc.).
     *
     * @param string $chaveAcesso Chave da NFS-e
     * @param string|null $tipoEvento Filtro: '101101' (cancelamento), null pra todos
     * @param int|null $nSequencial Filtro: sequencial específico, null pra mais recente
     */
    public function consultarEventos(
        string $chaveAcesso,
        ?string $tipoEvento = null,
        ?int $nSequencial = null,
    ): SefinResposta {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        return $this->client->get(
            $this->endpoints->consultarEventos($chaveAcesso, $tipoEvento, $nSequencial),
        );
    }

    private function validarChave(string $chave): string
    {
        $clean = ChaveNfse::normalizar($chave);
        if (!ChaveNfse::valida($clean)) {
            throw new ValidationException(
                ["Chave de acesso inválida: esperado formato NFS-e 1.01 ou 1.02 (recebeu {$clean})"],
                'Consulta NFS-e',
            );
        }
        return $clean;
    }
}
