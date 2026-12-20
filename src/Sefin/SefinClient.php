<?php

declare(strict_types=1);

namespace PhpNfseNacional\Sefin;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use PhpNfseNacional\Certificate\Certificate;
use PhpNfseNacional\Config;
use PhpNfseNacional\Exceptions\SefinException;

/**
 * Cliente HTTP pro Portal Nacional SEFIN.
 *
 * Wrapper fino sobre o cliente Guzzle (ou outro PSR-18). Autentica com
 * certificado A1 (mutual TLS), trata gzip/base64 dos retornos e parseia
 * pra `SefinResposta` normalizada.
 *
 * Pode receber qualquer cliente PSR-18 — testes injetam um mock.
 */
final class SefinClient
{
    private ClientInterface $http;
    private LoggerInterface $logger;

    /**
     * Função de sleep usada entre retries do `baixarDanfse`. Em testes
     * é substituída por uma função no-op pra não congelar a suite.
     *
     * @var \Closure(int): void
     */
    private \Closure $sleeper;

    public function __construct(
        private readonly Config $config,
        private readonly Certificate $certificate,
        private readonly SefinEndpoints $endpoints,
        ?ClientInterface $httpClient = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->http = $httpClient ?? $this->buildDefaultGuzzle();
        $this->sleeper = static fn (int $microsegundos) => usleep($microsegundos);
    }

    /**
     * Substitui a função de sleep — uso interno em testes.
     *
     * @param \Closure(int): void $sleeper
     * @internal
     */
    public function setSleeper(\Closure $sleeper): void
    {
        $this->sleeper = $sleeper;
    }

    /**
     * Envia o XML do DPS (já assinado) ao SEFIN.
     *
     * Wire format do Portal Nacional:
     *   - Content-Type: application/json
     *   - Body: { "dpsXmlGZipB64": "<XML gzipped + base64>" }
     *
     * O SEFIN responde com JSON contendo `nfseXmlGZipB64` (sucesso) ou
     * `mensagens` (erro) — descompressão é feita em parsearResposta().
     */
    public function enviarDps(string $xmlAssinado): SefinResposta
    {
        $this->logger->info('[SefinClient] Enviando DPS', [
            'ambiente' => $this->config->ambiente->label(),
            'tamanho_xml' => strlen($xmlAssinado),
            'debug_payload' => $this->config->debugLogPayload,
        ]);
        if ($this->config->debugLogPayload) {
            $this->logger->debug('[SefinClient] XML enviado', ['xml' => $xmlAssinado]);
        }

        return $this->postJsonGzipB64(
            $this->endpoints->enviarDps(),
            'dpsXmlGZipB64',
            $xmlAssinado,
        );
    }

    /**
     * Faz GET genérico nos endpoints de consulta (NFS-e por chave, DPS, eventos).
     *
     * Confere o status HTTP antes de tratar o corpo como resposta válida —
     * em instabilidade do ADN (502/503/504), o corpo costuma ser uma página
     * de erro HTML, não XML/JSON do SEFIN. Sem essa checagem, o caller
     * (ex: `xmlNfse()`) recebia esse HTML como se fosse XML válido e podia
     * cachear/persistir o lixo, mascarando a instabilidade como erro
     * permanente. Mesmo padrão já usado em `postJsonGzipB64()`.
     */
    public function get(string $url): SefinResposta
    {
        $response = $this->http->request('GET', $url, [
            'timeout' => $this->config->timeoutSegundos,
            'http_errors' => false,
        ]);

        $statusHttp = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($statusHttp >= 500) {
            throw new SefinException(
                cStat: null,
                xMotivo: null,
                message: "SEFIN retornou erro HTTP {$statusHttp} — tente novamente em alguns minutos",
                rawResponse: $body,
            );
        }

        return $this->parsearResposta($body);
    }

    /**
     * Faz POST de evento (cancelamento, etc.) ao endpoint de eventos.
     * Wire format igual ao DPS mas com campo `pedidoRegistroEventoXmlGZipB64`.
     */
    public function postEvento(string $url, string $xmlAssinado): SefinResposta
    {
        return $this->postJsonGzipB64(
            $url,
            'pedidoRegistroEventoXmlGZipB64',
            $xmlAssinado,
        );
    }

    /**
     * Helper interno — POST com payload JSON contendo um único campo cujo
     * valor é gzip+base64 do XML assinado. Padrão do SEFIN Nacional pra
     * envio de DPS e eventos.
     */
    private function postJsonGzipB64(string $url, string $fieldName, string $xmlAssinado): SefinResposta
    {
        // O DOMDocument::saveXML já inclui o prolog XML. Não duplicar.
        $gz = gzencode($xmlAssinado);
        if ($gz === false) {
            throw new SefinException(null, null, 'Falha ao comprimir XML pra envio');
        }
        $payload = json_encode([$fieldName => base64_encode($gz)]);
        if ($payload === false) {
            throw new SefinException(null, null, 'Falha ao serializar payload JSON');
        }

        $response = $this->http->request('POST', $url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => $payload,
            'timeout' => $this->config->timeoutSegundos,
            'http_errors' => false,
        ]);

        $body = (string) $response->getBody();
        $statusHttp = $response->getStatusCode();

        $this->logger->info('[SefinClient] Resposta recebida', [
            'status_http' => $statusHttp,
            'tamanho_resp' => strlen($body),
        ]);

        if ($statusHttp >= 500) {
            throw new SefinException(
                cStat: null,
                xMotivo: null,
                message: "SEFIN retornou erro HTTP {$statusHttp} — tente novamente em alguns minutos",
                rawResponse: $body,
            );
        }
        return $this->parsearResposta($body);
    }

    /**
     * Baixa o DANFSE (PDF) bruto com retry exponencial.
     *
     * O endpoint `/danfse/{chave}` no ADN é conhecidamente instável
     * (especialmente em homologação) — confirmado empiricamente que
     * devolve HTTP 502 em ambos NFS-es válidas. Re-tenta automaticamente
     * em 502/503/504 e erros de conexão, com backoff `1.5 * (n+1)` seg.
     *
     * Para outros HTTP error codes (4xx, etc.) lança imediatamente —
     * provavelmente é problema permanente (chave inválida, sem permissão).
     *
     * Atenção: o ADN está em descontinuação (anunciado pra 01/07/2026).
     * Em produção pós-data, use `$nfse->danfseLocal($xml)` (geração local
     * pelo SDK conforme NT 008/2026).
     */
    public function baixarDanfse(string $chave, int $tentativas = 3): string
    {
        $ultimoStatus = null;
        $ultimoErro = null;
        $ultimoBody = '';

        for ($n = 0; $n < $tentativas; $n++) {
            try {
                $response = $this->http->request('GET', $this->endpoints->downloadDanfse($chave), [
                    'timeout' => $this->config->timeoutSegundos,
                    'http_errors' => false,
                    'headers' => ['Accept' => 'application/pdf'],
                ]);
            } catch (\Throwable $exc) {
                $ultimoErro = $exc->getMessage();
                $this->logger->warning('[SefinClient] DANFSE conexão falhou', [
                    'chave' => $chave,
                    'tentativa' => $n + 1,
                    'erro' => $ultimoErro,
                ]);
                if ($n < $tentativas - 1) {
                    ($this->sleeper)((int) (1_500_000 * ($n + 1)));
                }
                continue;
            }

            $body = (string) $response->getBody();
            $ultimoBody = $body;
            $status = $response->getStatusCode();
            $ultimoStatus = $status;

            if ($status === 200) {
                if (substr($body, 0, 4) !== '%PDF') {
                    throw new SefinException(
                        cStat: null,
                        xMotivo: null,
                        message: "Resposta não é PDF válido (chave={$chave})",
                        rawResponse: substr($body, 0, 200),
                    );
                }
                return $body;
            }

            // 502/503/504 são transientes — tenta de novo
            if (in_array($status, [502, 503, 504], true) && $n < $tentativas - 1) {
                $this->logger->warning('[SefinClient] DANFSE HTTP transiente, retry', [
                    'chave' => $chave,
                    'tentativa' => $n + 1,
                    'status' => $status,
                ]);
                ($this->sleeper)((int) (1_500_000 * ($n + 1)));
                continue;
            }

            // 4xx ou esgotou tentativas — lança
            throw new SefinException(
                cStat: null,
                xMotivo: null,
                message: "Falha ao baixar DANFSE chave={$chave}: HTTP {$status}",
                rawResponse: $body,
            );
        }

        throw new SefinException(
            cStat: null,
            xMotivo: null,
            message: "DANFSE chave={$chave} indisponível após {$tentativas} tentativas"
                . ($ultimoStatus !== null ? " (último HTTP {$ultimoStatus})" : '')
                . ($ultimoErro !== null ? " (último erro: {$ultimoErro})" : ''),
            rawResponse: $ultimoBody,
        );
    }

    /**
     * Verifica se um DPS já existe no SEFIN sem baixar o corpo. Usa HEAD —
     * leve, útil pra evitar dupla emissão antes de tentar `emitir()`.
     *
     * Retorna true em HTTP 200, false em 404. Outros códigos lançam
     * SefinException.
     */
    public function verificarDps(string $idDps): bool
    {
        $url = $this->endpoints->consultarDpsPorChave($idDps);
        $response = $this->http->request('HEAD', $url, [
            'timeout' => $this->config->timeoutSegundos,
            'http_errors' => false,
        ]);
        $status = $response->getStatusCode();

        if ($status === 200) {
            return true;
        }
        if ($status === 404) {
            return false;
        }
        throw new SefinException(
            cStat: null,
            xMotivo: null,
            message: "Falha ao verificar DPS id={$idDps}: HTTP {$status}",
            rawResponse: (string) $response->getBody(),
        );
    }

    /**
     * Lista todos os documentos (NFS-e + eventos) vinculados a uma chave
     * de NFS-e específica. Endpoint `GET /contribuintes/NFSe/{chave}/Eventos`
     * no ADN. Confirmado empiricamente (18/mai/2026) que retorna a **mesma
     * estrutura** do `GET /contribuintes/DFe/{NSU}` — `LoteDFe[]` com a
     * NFS-e + cada evento (cancelamento, manifestações, substituição).
     *
     * Retorna o array `LoteDFe` cru — caller pode iterar pra encontrar
     * eventos específicos.
     *
     * @return array<int, mixed>
     */
    public function listarEventosNfse(string $chave): array
    {
        $response = $this->http->request('GET', $this->endpoints->listarEventosNfse($chave), [
            'timeout' => $this->config->timeoutSegundos,
            'http_errors' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);
        $body = (string) $response->getBody();
        $status = $response->getStatusCode();

        if ($status === 200) {
            $json = @json_decode($body, true);
            if (is_array($json)) {
                // Formato canônico (confirmado empiricamente): { LoteDFe: [...] }
                if (isset($json['LoteDFe']) && is_array($json['LoteDFe'])) {
                    return $json['LoteDFe'];
                }
                if (isset($json['loteDFe']) && is_array($json['loteDFe'])) {
                    return $json['loteDFe'];
                }
                // Fallbacks para resposta plana (compat)
                if (isset($json['Eventos']) && is_array($json['Eventos'])) {
                    return $json['Eventos'];
                }
                if (isset($json['eventos']) && is_array($json['eventos'])) {
                    return $json['eventos'];
                }
                return $json;
            }
            return [];
        }
        if ($status === 404) {
            return [];
        }
        throw new SefinException(
            cStat: null,
            xMotivo: null,
            message: "Falha ao listar eventos chave={$chave}: HTTP {$status}",
            rawResponse: $body,
        );
    }

    /**
     * Sincroniza DFe (caixa postal de eventos) consultando o ADN por NSU
     * (Número Sequencial Único). Retorna o body JSON cru — o caller usa
     * `DfeService` pra parsear pra DTOs.
     */
    public function sincronizarDfe(int $nsu, string $cnpj, bool $lote = true): string
    {
        $response = $this->http->request('GET', $this->endpoints->sincronizarDfe($nsu, $cnpj, $lote), [
            'timeout' => $this->config->timeoutSegundos,
            'http_errors' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);
        $body = (string) $response->getBody();
        $status = $response->getStatusCode();

        if ($status === 200 || $status === 404) {
            return $body;
        }
        throw new SefinException(
            cStat: null,
            xMotivo: null,
            message: "Falha ao sincronizar DFe NSU={$nsu}: HTTP {$status}",
            rawResponse: $body,
        );
    }

    /**
     * GET em endpoint JSON do ADN (API de Parâmetros Municipais). Devolve o
     * corpo decodificado; qualquer status diferente de 200 vira
     * `SefinException` com a `mensagem` do ADN quando houver — não confunde
     * "município sem parametrização" (404) com sucesso.
     *
     * @return array<string, mixed>
     */
    public function getParametros(string $url): array
    {
        $response = $this->http->request('GET', $url, [
            'timeout' => $this->config->timeoutSegundos,
            'http_errors' => false,
            'headers' => ['Accept' => 'application/json'],
        ]);
        $body = (string) $response->getBody();
        $status = $response->getStatusCode();
        $json = @json_decode($body, true);

        if ($status === 200 && is_array($json)) {
            return $json;
        }

        $detalhe = is_array($json) ? (string) ($json['mensagem'] ?? $json['Mensagem'] ?? '') : '';
        throw new SefinException(
            cStat: null,
            xMotivo: $detalhe !== '' ? $detalhe : null,
            message: "Falha ao consultar parâmetros municipais: HTTP {$status}" . ($detalhe !== '' ? " — {$detalhe}" : ''),
            rawResponse: $body,
        );
    }

    /**
     * Parseia o XML retornado pelo SEFIN (possivelmente com gzip+base64
     * em campos `*GZipB64`) e normaliza pra `SefinResposta`.
     */
    private function parsearResposta(string $body): SefinResposta
    {
        // Caso 1: erro estruturado em JSON (formato SEFIN). O SEFIN devolve com
        // várias variações de chave/case: `erros`/`erro` (a emissão e o evento de
        // cancelamento usam o singular `erro`). Os subcampos também alternam entre
        // `Codigo/Descricao/Complemento` (maiúsculas) e `codigo/descricao/complemento`.
        $json = @json_decode($body, true);
        if (is_array($json)) {
            $listaErros = null;
            foreach (['erros', 'erro'] as $chave) {
                if (isset($json[$chave]) && is_array($json[$chave]) && !empty($json[$chave])) {
                    $listaErros = $json[$chave];
                    break;
                }
            }
            if ($listaErros !== null) {
                $primeiro = $listaErros[0];
                $codigo = $primeiro['Codigo'] ?? $primeiro['codigo'] ?? null;
                $descricao = $primeiro['Descricao'] ?? $primeiro['descricao'] ?? null;
                $complemento = $primeiro['Complemento'] ?? $primeiro['complemento'] ?? null;
                $cStat = is_string($codigo) && preg_match('/(\d+)/', $codigo, $m) ? (int) $m[1] : null;
                $xMotivo = trim(($descricao ?? '') . ($complemento !== null ? ' — ' . mb_substr($complemento, 0, 200) : ''));
                return new SefinResposta(
                    chaveAcesso: null,
                    cStat: $cStat,
                    xMotivo: $xMotivo !== '' ? $xMotivo : null,
                    protocolo: null,
                    numeroNfse: null,
                    codigoVerificacao: null,
                    dataProcessamento: $json['dataHoraProcessamento'] ?? null,
                    xmlRetorno: null,
                    rawResponse: $body,
                );
            }
        }

        // Caso 2: sucesso em JSON com XML gzip+base64 (emissão, consulta, eventos).
        // Estrutura: { chaveAcesso, dataHoraProcessamento, <algoXmlGZipB64> }
        // Cobre `nfseXmlGZipB64`, `dpsXmlGZipB64`, `eventoNfseXmlGZipB64`, etc.
        $temCampoGZipB64 = is_array($json) && (function (array $j): bool {
            foreach ($j as $k => $_) {
                if (is_string($k) && str_ends_with($k, 'XmlGZipB64')) {
                    return true;
                }
            }
            return false;
        })($json);
        if ($temCampoGZipB64) {
            $xmlRetorno = $this->extrairXmlDoEnvelope($body);
            // cStat 100 implícito no caso de sucesso (não vem no payload de consulta)
            $chaveJson = is_string($json['chaveAcesso'] ?? null) ? $json['chaveAcesso'] : null;
            $chaveFinal = $chaveJson ?? $this->extrairTag($xmlRetorno, 'chNFSe')
                ?? $this->extrairAtributo($xmlRetorno, 'Id', 'NFS');
            return new SefinResposta(
                chaveAcesso: $chaveFinal,
                cStat: 100,
                xMotivo: null,
                protocolo: $this->extrairTag($xmlRetorno, 'nDFSe') ?? $this->extrairTag($xmlRetorno, 'nProt'),
                numeroNfse: $this->extrairTag($xmlRetorno, 'nNFSe'),
                codigoVerificacao: $this->extrairTag($xmlRetorno, 'cVerif'),
                dataProcessamento: $json['dataHoraProcessamento'] ?? $this->extrairTag($xmlRetorno, 'dhProc'),
                xmlRetorno: $xmlRetorno,
                rawResponse: $body,
            );
        }

        // Caso 3: resposta XML direta (raro, mas mantido por retrocompat)
        $xmlRetorno = $this->extrairXmlDoEnvelope($body);

        $chave = $this->extrairTag($xmlRetorno, 'chNFSe')
            ?? $this->extrairAtributo($xmlRetorno, 'Id', 'NFS')
            ?? null;
        $cStat = $this->extrairTagInt($xmlRetorno, 'cStat');
        $xMotivo = $this->extrairTag($xmlRetorno, 'xMotivo');
        $protocolo = $this->extrairTag($xmlRetorno, 'nProt')
            ?? $this->extrairTag($xmlRetorno, 'protocolo');
        $nNFSe = $this->extrairTag($xmlRetorno, 'nNFSe');
        $cVerif = $this->extrairTag($xmlRetorno, 'cVerif');
        $dhProc = $this->extrairTag($xmlRetorno, 'dhProc');

        return new SefinResposta(
            chaveAcesso: $chave,
            cStat: $cStat,
            xMotivo: $xMotivo,
            protocolo: $protocolo,
            numeroNfse: $nNFSe,
            codigoVerificacao: $cVerif,
            dataProcessamento: $dhProc,
            xmlRetorno: $xmlRetorno,
            rawResponse: $body,
        );
    }

    /**
     * Extrai o XML cru do envelope JSON usado pelo SEFIN Nacional.
     *
     * O portal devolve respostas no formato:
     *   { "<nome>XmlGZipB64": "<base64(gzip(xml))>", ... }
     *
     * Onde `<nome>` varia conforme a operação (`nfse`, `dps`, `eventoNfse`, ...).
     * Faz base64_decode + gzdecode do primeiro campo `*XmlGZipB64` encontrado.
     * Se o body não for um envelope JSON com esse campo, retorna o body original
     * (assume que já é XML).
     */
    private function extrairXmlDoEnvelope(string $body): string
    {
        if (!str_contains($body, 'GZipB64')) {
            return $body;
        }
        $json = @json_decode($body, true);
        if (!is_array($json)) {
            return $body;
        }
        foreach ($json as $chave => $valor) {
            if (!is_string($chave) || !is_string($valor) || !str_ends_with($chave, 'GZipB64')) {
                continue;
            }
            $decoded = base64_decode($valor, true);
            if ($decoded === false) {
                continue;
            }
            $gz = @gzdecode($decoded);
            if ($gz !== false) {
                return $gz;
            }
        }
        return $body;
    }

    private function extrairTag(string $xml, string $tagName): ?string
    {
        if (preg_match('/<' . preg_quote($tagName, '/') . '[^>]*>([^<]*)<\/' . preg_quote($tagName, '/') . '>/u', $xml, $m)) {
            return trim($m[1]) ?: null;
        }
        return null;
    }

    private function extrairTagInt(string $xml, string $tagName): ?int
    {
        $v = $this->extrairTag($xml, $tagName);
        return $v !== null && ctype_digit($v) ? (int) $v : null;
    }

    private function extrairAtributo(string $xml, string $attr, string $prefix): ?string
    {
        if (preg_match('/' . preg_quote($attr, '/') . '="' . preg_quote($prefix, '/') . '([0-9A-Z]{50})"/', $xml, $m)) {
            return $m[1];
        }
        return null;
    }

    private function buildDefaultGuzzle(): ClientInterface
    {
        // Mutual TLS: passamos o cert+key extraídos como arquivos temporários
        // do certificado. Guzzle exige path (não suporta conteúdo direto).
        $tmpCert = tempnam(sys_get_temp_dir(), 'nfse_cert_');
        $tmpKey = tempnam(sys_get_temp_dir(), 'nfse_key_');
        if ($tmpCert === false || $tmpKey === false) {
            throw new SefinException(null, null, 'Falha ao criar arquivos temp pro certificado');
        }
        file_put_contents($tmpCert, $this->certificate->certificatePem);
        file_put_contents($tmpKey, $this->certificate->privateKeyPem);

        return new Client([
            'cert' => $tmpCert,
            'ssl_key' => $tmpKey,
            'verify' => true,
            'connect_timeout' => $this->config->timeoutConexaoSegundos,
        ]);
    }
}
