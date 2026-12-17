<?php

namespace App\Support\Integracao;

use App\Models\Sistema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Chama a API de provisionamento de um sistema (o contrato da Etapa 2), com a assinatura HMAC:
 * X-Ecossistema-Timestamp (segundos) e X-Ecossistema-Assinatura = "sha256=" + hex(HMAC-SHA256(
 * segredo, "{timestamp}.{corpo cru}")); no GET e no DELETE, o corpo é vazio. O segredo nunca sai
 * daqui (nem nas mensagens de erro).
 */
class ClienteDoSistema
{
    public function __construct(private readonly Sistema $sistema) {}

    public static function para(Sistema $sistema): self
    {
        if (! $sistema->temApi()) {
            throw new FalhaNoSistema("{$sistema->nome} não tem o endereço e o segredo da API (Sistemas › {$sistema->nome} › Conexão).");
        }

        return new self($sistema);
    }

    /** A assinatura de um corpo (o que o sistema confere). */
    public static function assinatura(string $segredo, int $timestamp, string $corpo): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$corpo, $segredo);
    }

    /** @return array<string, mixed> */
    public function get(string $caminho): array
    {
        return $this->chamar('GET', $caminho);
    }

    /**
     * @param  array<string, mixed>  $corpo
     * @return array<string, mixed>
     */
    public function put(string $caminho, array $corpo): array
    {
        return $this->chamar('PUT', $caminho, $corpo);
    }

    /**
     * @param  array<string, mixed>  $corpo
     * @return array<string, mixed>
     */
    public function post(string $caminho, array $corpo = []): array
    {
        return $this->chamar('POST', $caminho, $corpo);
    }

    /** @return array<string, mixed> */
    public function delete(string $caminho): array
    {
        return $this->chamar('DELETE', $caminho);
    }

    /** A base da API sem o sufixo da API do Ecossistema (o endereço do sistema para quem o usa). */
    public function enderecoDoSistema(): string
    {
        $base = rtrim((string) $this->sistema->endereco_da_api, '/');

        return (string) preg_replace('#(/api)?/ecossistema/v\d+$#', '', $base);
    }

    /**
     * @param  array<string, mixed>|null  $corpo
     * @return array<string, mixed>
     */
    private function chamar(string $metodo, string $caminho, ?array $corpo = null): array
    {
        $cru = $corpo === null ? '' : (string) json_encode($corpo === [] ? new \stdClass : $corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->ler($this->cru($metodo, $caminho, $cru, $corpo === null ? null : 'application/json'));
    }

    /**
     * A chamada com o corpo cru e a resposta crua, sem conferir a situação (arquivos: o envio de
     * uma imagem no corpo, a entrega de um anexo). A assinatura vale para o corpo como vai.
     */
    public function cru(string $metodo, string $caminho, string $corpo = '', ?string $tipo = null): Response
    {
        $url = rtrim((string) $this->sistema->endereco_da_api, '/').'/'.ltrim($caminho, '/');
        $timestamp = now()->getTimestamp();
        [$url, $host] = self::redirecionar($url);

        $pedido = Http::timeout((int) config('services.ecossistema.timeout', 15))
            ->connectTimeout(5)
            ->acceptJson()
            ->withHeaders([
                'X-Ecossistema-Timestamp' => (string) $timestamp,
                'X-Ecossistema-Assinatura' => self::assinatura((string) $this->sistema->segredo_da_api, $timestamp, $corpo),
            ]);

        if ($host !== null) {
            $pedido = $pedido->withHeaders(['Host' => $host]);
        }

        try {
            return $tipo === null
                ? $pedido->send($metodo, $url)
                : $pedido->withBody($corpo, $tipo)->send($metodo, $url);
        } catch (ConnectionException) {
            throw new FalhaNoSistema("{$this->sistema->nome} não respondeu (sem conexão ou demorou demais).");
        }
    }

    /**
     * O endereço com o nome trocado pelo de ECOSSISTEMA_REDIRECIONAR_NOMES, se houver, e o nome
     * original para o cabeçalho Host (só desenvolvimento).
     *
     * @return array{0: string, 1: string|null}
     */
    public static function redirecionar(string $url): array
    {
        $nome = (string) parse_url($url, PHP_URL_HOST);

        foreach (array_filter(array_map('trim', explode(',', (string) config('services.ecossistema.redirecionar_nomes')))) as $par) {
            [$de, $para] = array_pad(array_map('trim', explode('=', $par, 2)), 2, '');

            if ($de !== '' && $para !== '' && strcasecmp($de, $nome) === 0) {
                $porta = parse_url($url, PHP_URL_PORT);

                return [(string) preg_replace('#^(\w+://)[^/:]+#', '${1}'.$para, $url), $nome.($porta ? ':'.$porta : '')];
            }
        }

        return [$url, null];
    }

    /** @return array<string, mixed> */
    public function ler(Response $resposta): array
    {
        $json = $resposta->json();
        $dados = is_array($json) ? $json : [];

        if ($resposta->failed()) {
            $mensagem = is_string($dados['mensagem'] ?? null) && $dados['mensagem'] !== ''
                ? $dados['mensagem']
                : match (true) {
                    $resposta->status() === 401 => 'o sistema recusou a assinatura (confira o segredo da API dos dois lados).',
                    $resposta->status() === 404 => 'o sistema não achou o endereço (confira o endereço da API e se a API está ligada no sistema).',
                    default => "o sistema respondeu com erro {$resposta->status()}.",
                };

            $erros = is_array($dados['erros'] ?? null) ? $dados['erros'] : [];

            throw new FalhaNoSistema("{$this->sistema->nome}: {$mensagem}", $resposta->status(), $erros);
        }

        return $dados;
    }
}
