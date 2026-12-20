<?php

declare(strict_types=1);

namespace PhpNfseNacional\Dps;

use PhpNfseNacional\Exceptions\ValidationException;
use PhpNfseNacional\Support\ChaveNfse;
use PhpNfseNacional\Support\Documento;

/**
 * Evento de Anulação de Rejeição (e205208).
 *
 * Desfaz uma `EventoRejeicao` previamente registrada. Útil quando o autor
 * (Prestador/Tomador/Intermediário) rejeitou uma NFS-e por engano e quer
 * reverter pra estado neutro.
 *
 * Grupo `<infAnRej>` (TCInfoEventoAnulacaoRejeicao) — ORDEM IMPORTA no XSD:
 *   1. CPFAgTrib: CPF da pessoa física que efetua a anulação (11 dígitos)
 *   2. idEvManifRej: Id da Rejeição original (formato `PRE` + chaveAcesso(50)
 *      + tipoEvento(6) = 59 chars). Vem do `<infPedReg Id="...">` da
 *      Rejeição original.
 *   3. xMotivo: descrição do motivo da anulação (15-200 chars).
 *
 * **Atenção pro CPFAgTrib:** apesar do nome "AgTrib" sugerir agente
 * tributário, no leiaute SefinNacional 1.6 esse campo é o CPF do
 * RESPONSÁVEL pela anulação. Em PJ (CNPJ no certificado), use o CPF do
 * sócio/responsável legal. Em PF, o próprio CPF do certificado.
 *
 * Restrição leiaute (E1835): só é permitida UMA Anulação por Rejeição.
 *
 * Restrição leiaute (E1963): a Rejeição referenciada deve existir no ADN
 * (foi previamente registrada e processada).
 */
final class EventoAnulacaoRejeicao implements EventoNfse
{
    public readonly string $chaveAcesso;
    public readonly string $cpfAgente;
    public readonly string $idEvManifRej;
    public readonly string $xMotivo;

    public function __construct(
        string $chaveAcesso,
        string $cpfAgente,
        string $idEvManifRej,
        string $xMotivo,
        public readonly int $sequencial = 1,
    ) {
        $errors = [];

        $clean = ChaveNfse::normalizar($chaveAcesso);
        if (!ChaveNfse::valida($clean)) {
            $errors[] = "Chave de acesso inválida: esperado formato NFS-e 1.01 ou 1.02 (recebeu '{$chaveAcesso}')";
        }
        $this->chaveAcesso = $clean;

        $cpfLimpo = Documento::limpar($cpfAgente);
        if (strlen($cpfLimpo) !== 11) {
            $errors[] = "CPFAgTrib inválido: esperado 11 dígitos (recebeu '{$cpfAgente}')";
        }
        $this->cpfAgente = $cpfLimpo;

        // A 1.01 referencia chave+tipo+sequência (59); a 1.02 usa
        // chave+tipo (56). Mantemos a forma legada no DTO para compatibilidade;
        // o builder adapta o campo ao XSD selecionado em Config.
        $idLimpo = strtoupper(trim($idEvManifRej));
        if (str_starts_with($idLimpo, 'PRE')) {
            $idLimpo = substr($idLimpo, 3);
        }
        if (strlen($idLimpo) === 56) {
            $idLimpo .= '001';
        }
        if (strlen($idLimpo) !== 59
            || !ChaveNfse::valida(substr($idLimpo, 0, 50))
            || !preg_match('/^[0-9]{9}$/', substr($idLimpo, 50))
        ) {
            $errors[] = 'idEvManifRej inválido: esperado chave NFS-e (50) + tipoEvento (6), com sequência (3) opcional ou prefixo PRE';
        }
        $this->idEvManifRej = $idLimpo;

        $motivo = trim($xMotivo);
        if (mb_strlen($motivo) < 15 || mb_strlen($motivo) > 200) {
            $errors[] = "xMotivo deve ter entre 15 e 200 caracteres (atual: " . mb_strlen($motivo) . ')';
        }
        $this->xMotivo = $motivo;

        if ($sequencial < 1 || $sequencial > 99) {
            $errors[] = "Sequencial fora de [1..99]: {$sequencial}";
        }

        if (!empty($errors)) {
            throw new ValidationException($errors, 'EventoAnulacaoRejeicao inválido');
        }
    }

    public function chaveAcesso(): string
    {
        return $this->chaveAcesso;
    }

    public function codigoTipoEvento(): string
    {
        return '205208';
    }

    public function nSequencial(): int
    {
        return $this->sequencial;
    }

    public function descricao(): string
    {
        // xDesc é enumeração restrita do leiaute (TS_xDesc) — texto exato
        // exigido pelo SEFIN. Outros valores resultam em E1235.
        return 'Manifestação de NFS-e - Anulação da Rejeição';
    }

    /**
     * Ordem dos campos é exigida pelo XSD: CPFAgTrib → idEvManifRej → xMotivo.
     *
     * @return array<string, string>
     */
    public function camposGrupo(): array
    {
        return [
            'CPFAgTrib' => $this->cpfAgente,
            'idEvManifRej' => $this->idEvManifRej,
            'xMotivo' => $this->xMotivo,
        ];
    }
}
