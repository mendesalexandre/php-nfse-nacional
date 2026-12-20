<?php

declare(strict_types=1);

namespace PhpNfseNacional\Services;

use PhpNfseNacional\Exceptions\ValidationException;
use PhpNfseNacional\Sefin\SefinClient;
use PhpNfseNacional\Sefin\SefinEndpoints;
use PhpNfseNacional\Sefin\SefinResposta;
use PhpNfseNacional\Support\ChaveNfse;

/**
 * Download de NFS-e e DANFSE diretamente do Portal Nacional.
 *
 * Útil pra:
 *   - Pipeline legado (NFS-e emitida fora do SDK que precisa do PDF)
 *   - Re-download de DANFSE após cancelamento (vem com tarja)
 *   - Backup/auditoria
 */
final class DownloadService
{
    public function __construct(
        private readonly SefinClient $client,
        private readonly SefinEndpoints $endpoints,
    ) {}

    /**
     * Retorna o XML completo da NFS-e (com DPS + assinaturas + autorização).
     */
    public function xmlNfse(string $chaveAcesso): string
    {
        $resp = $this->consultarNfse($chaveAcesso);
        if ($resp->xmlRetorno === null) {
            throw new \RuntimeException("XML não disponível pra chave {$chaveAcesso}");
        }
        return $resp->xmlRetorno;
    }

    /**
     * Baixa a DANFSE (PDF gerado pelo Portal Nacional).
     *
     * Após cancelamento, esse PDF retorna com tarja "CANCELADA".
     * Retorna os bytes do PDF. Retenta automaticamente em 502/503/504
     * (endpoint conhecidamente instável); ver `SefinClient::baixarDanfse`.
     *
     * IMPORTANTE: o endpoint oficial está em descontinuação pelo SEFIN
     * (anunciado para 01/07/2026). Após essa data, use `danfseLocal()`
     * para gerar o PDF localmente conforme NT 008/2026.
     */
    public function pdfDanfse(string $chaveAcesso, int $tentativas = 3): string
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        return $this->client->baixarDanfse($chaveAcesso, $tentativas);
    }

    /**
     * Verifica se um DPS já foi enviado/processado no SEFIN sem baixar
     * o corpo da resposta (usa HEAD). Útil pra evitar dupla emissão
     * antes de tentar `emitir()`.
     *
     * Retorna true se o DPS existe (HTTP 200), false se não existe
     * (HTTP 404). Outros códigos lançam SefinException.
     */
    public function verificarDps(string $idDps): bool
    {
        $idLimpo = trim($idDps);
        if ($idLimpo === '') {
            throw new ValidationException(['idDps vazio'], 'Verificação DPS');
        }
        return $this->client->verificarDps($idLimpo);
    }

    /**
     * Lista todos os eventos vinculados a uma NFS-e (cancelamento,
     * substituição, manifestações). Útil pra auditoria.
     *
     * Retorna o array bruto `LoteDFe` do ADN — cada item tem
     * `TipoDocumento` ('NFSE' ou 'EVENTO'), `ChaveAcesso`, `TipoEvento`
     * (quando aplicável), `DataHoraGeracao`, `ArquivoXml` (gzip+base64).
     *
     * @return array<int, mixed>
     */
    public function listarEventosNfse(string $chaveAcesso): array
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        return $this->client->listarEventosNfse($chaveAcesso);
    }

    /**
     * Verifica (consulta os eventos no ADN) se uma NFS-e tem evento de
     * **CANCELAMENTO** ou **SUBSTITUICAO** vinculado — forma canônica de
     * detectar cancelamento.
     *
     * Atenção: `consultar($chave)->cancelada()` NÃO funciona para detectar
     * cancelamento — a consulta retorna cStat=100 (autorizada) mesmo após
     * cancelar. O cancelamento é um evento separado vinculado à NFS-e, não
     * altera o status da emissão original.
     */
    public function verificarCancelamentoNfse(string $chaveAcesso): bool
    {
        $itens = $this->listarEventosNfse($chaveAcesso);
        foreach ($itens as $item) {
            if (!is_array($item)) {
                continue;
            }
            $tipoDoc = $item['TipoDocumento'] ?? $item['tipoDocumento'] ?? null;
            if ($tipoDoc !== 'EVENTO') {
                continue;
            }
            $tipoEv = $item['TipoEvento'] ?? $item['tipoEvento'] ?? null;
            if (!is_string($tipoEv)) {
                continue;
            }
            $tipoEvUpper = strtoupper($tipoEv);
            if (str_contains($tipoEvUpper, 'CANCELAMENTO')
                || str_contains($tipoEvUpper, 'SUBSTITUICAO')
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * @deprecated Renomeado para {@see verificarCancelamentoNfse()} — o nome
     *             antigo sugeria um getter barato, mas faz chamada de rede.
     *             Mantido como alias por compatibilidade.
     */
    public function nfseEstaCancelada(string $chaveAcesso): bool
    {
        return $this->verificarCancelamentoNfse($chaveAcesso);
    }

    /**
     * Consulta a NFS-e (helper).
     */
    public function consultarNfse(string $chaveAcesso): SefinResposta
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        return $this->client->get($this->endpoints->consultarNfsePorChave($chaveAcesso));
    }

    private function validarChave(string $chave): string
    {
        $clean = ChaveNfse::normalizar($chave);
        if (!ChaveNfse::valida($clean)) {
            throw new ValidationException(
                ["Chave de acesso inválida: esperado formato NFS-e 1.01 ou 1.02 (recebeu {$clean})"],
                'Download NFS-e',
            );
        }
        return $clean;
    }
}
