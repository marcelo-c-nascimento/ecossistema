<?php

namespace App\Support\Integracao;

use App\Models\Sistema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * As telas da MarkCel que eram do Painel antigo no Conectus (Serviços › Suporte e Enfeites; o
 * painel do Conectus em Sistemas e em cada empresa). Os dados ficam no Conectus: daqui só se lê e
 * se manda gravar, pela API assinada ({@see ClienteDoSistema}). O Conectus é o item de Sistemas com
 * o código de ECOSSISTEMA_CODIGO_DO_CONECTUS (padrão "conectus").
 */
final class TelasDoConectus
{
    public static function codigo(): string
    {
        return (string) config('services.ecossistema.conectus', 'conectus');
    }

    public static function eOConectus(Sistema $sistema): bool
    {
        return $sistema->codigo === self::codigo();
    }

    /** O Conectus cadastrado (null se não há). */
    public static function sistema(): ?Sistema
    {
        return Sistema::query()->where('codigo', self::codigo())->first();
    }

    /** O cliente da API do Conectus; sem o cadastro ou sem a conexão, a falha explica o que falta. */
    public static function cliente(): ClienteDoSistema
    {
        $sistema = self::sistema() ?? throw new FalhaNoSistema('O Conectus não está cadastrado em Sistemas (código "'.self::codigo().'").');

        return ClienteDoSistema::para($sistema);
    }

    /**
     * Lê do Conectus para montar a tela. Sem resposta, devolve null e a mensagem (a tela mostra o
     * aviso no lugar dos dados).
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    public static function ler(string $caminho): array
    {
        try {
            return [self::cliente()->get($caminho), null];
        } catch (FalhaNoSistema $e) {
            return [null, $e->getMessage()];
        }
    }

    /**
     * A tela com os dados lidos do Conectus; sem resposta, a tela que explica o que houve (com o
     * "Tentar de novo"), no lugar dos dados.
     *
     * @param  array<string, mixed>|null  $dados
     * @param  array<string, mixed>  $extra
     */
    public static function tela(string $pagina, ?array $dados, ?string $erro, string $titulo, array $extra = []): Response
    {
        if ($dados === null) {
            return Inertia::render('conectus/SemResposta', ['titulo' => $titulo, 'erro' => $erro ?? 'O Conectus não respondeu.']);
        }

        return Inertia::render($pagina, [...$dados, ...$extra]);
    }

    /**
     * Uma gravação: chama o Conectus e volta para a tela com o aviso que ele deu. Dados recusados
     * (422) voltam campo a campo para o formulário; outra falha vira um aviso de erro.
     *
     * @param  callable(ClienteDoSistema): array<string, mixed>  $chamada
     * @param  (callable(array<string, mixed>): mixed)|null  $depois  o que fazer com a resposta (registrar)
     */
    public static function gravar(callable $chamada, ?callable $depois = null, ?RedirectResponse $destino = null): RedirectResponse
    {
        try {
            $resposta = $chamada(self::cliente());
        } catch (FalhaNoSistema $e) {
            if ($e->status === 422 && $e->erros !== []) {
                throw ValidationException::withMessages($e->erros);
            }

            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        if ($depois !== null) {
            $depois($resposta);
        }

        $mensagem = is_string($resposta['mensagem'] ?? null) ? $resposta['mensagem'] : 'Salvo.';
        $tipo = in_array($resposta['tipo'] ?? null, ['success', 'warning', 'error'], true) ? $resposta['tipo'] : 'success';

        return ($destino ?? back())->with('toast', ['type' => $tipo, 'message' => $mensagem]);
    }

    /**
     * Um arquivo enviado pela tela, como o Conectus recebe no corpo JSON: { nome, conteudo (base64) }.
     *
     * @return array{nome: string, conteudo: string}
     */
    public static function arquivo(UploadedFile $arquivo): array
    {
        return ['nome' => $arquivo->getClientOriginalName(), 'conteudo' => base64_encode((string) file_get_contents((string) $arquivo->getRealPath()))];
    }
}
