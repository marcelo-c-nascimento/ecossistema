<?php

namespace App\Http\Controllers\Servicos;

use App\Http\Controllers\Controller;
use App\Support\Integracao\FalhaNoSistema;
use App\Support\Integracao\TelasDoConectus;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespostaCrua;

/**
 * Serviços › Suporte: os chamados de todas as empresas (filtros, ordem pela coluna e páginas), a
 * conversa de cada um com a resposta da MarkCel (texto com imagens coladas, anexos e a troca do
 * status), os arquivos e as Configurações do Suporte. Os dados ficam no Conectus, que avisa quem
 * abriu o chamado; daqui só se lê e se manda gravar, pela API assinada.
 *
 * Responder um chamado é do papel Suporte também (é o trabalho dele); as Configurações do Suporte,
 * só do Administrador.
 */
class SuporteController extends Controller
{
    /** Os parâmetros da lista que vão ao Conectus. */
    private const DA_LISTA = ['sistema', 'empresa', 'status', 'urgencia', 'ordenar', 'sentido', 'pagina', 'por_pagina'];

    public function index(Request $request): Response
    {
        $consulta = http_build_query(array_filter($request->only(self::DA_LISTA), fn ($v) => is_string($v) && $v !== ''));
        [$dados, $erro] = TelasDoConectus::ler('servicos/suporte/chamados'.($consulta !== '' ? "?{$consulta}" : ''));

        return TelasDoConectus::tela('servicos/suporte/Index', $dados, $erro, 'Suporte');
    }

    public function show(int $chamado): Response
    {
        [$dados, $erro] = TelasDoConectus::ler("servicos/suporte/chamados/{$chamado}");

        if ($dados !== null && is_array($dados['chamado']['conversa'] ?? null)) {
            $dados['chamado']['conversa'] = self::enderecosDosArquivos($dados['chamado']['conversa']);
        }

        return TelasDoConectus::tela('servicos/suporte/Chamado', $dados, $erro, "Chamado #{$chamado}");
    }

    public function responder(Request $request, int $chamado): RedirectResponse
    {
        $request->validate([
            'mensagem' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', 'string', 'max:30'],
            'arquivos' => ['nullable', 'array', 'max:10'],
            'arquivos.*' => ['file'],
            'imagens' => ['nullable', 'array', 'max:10'],
            'imagens.*' => ['file'],
        ]);

        $corpo = [
            'mensagem' => $request->input('mensagem'),
            'status' => $request->input('status'),
            'arquivos' => array_map(fn (UploadedFile $a) => TelasDoConectus::arquivo($a), array_values($request->file('arquivos', []))),
            'imagens' => array_map(fn (UploadedFile $a) => TelasDoConectus::arquivo($a), array_values($request->file('imagens', []))),
        ];

        return TelasDoConectus::gravar(
            fn ($conectus) => $conectus->post("servicos/suporte/chamados/{$chamado}/mensagens", $corpo),
            fn () => Registros::registrar('suporte.resposta', "Respondeu o chamado #{$chamado} do Suporte (status: {$corpo['status']}).", null, [
                'chamado' => $chamado,
                'arquivos' => count($corpo['arquivos']) + count($corpo['imagens']),
            ]),
        );
    }

    /** O arquivo do chamado, entregue como o Conectus entrega (abre quando é seguro; ?baixar=1 baixa). */
    public function arquivo(Request $request, int $arquivo): RespostaCrua
    {
        try {
            $resposta = TelasDoConectus::cliente()->cru('GET', "servicos/suporte/arquivos/{$arquivo}".($request->boolean('baixar') ? '?baixar=1' : ''));
        } catch (FalhaNoSistema $e) {
            abort(502, $e->getMessage());
        }

        abort_unless($resposta->successful(), $resposta->status() === 404 ? 404 : 502);

        $cabecalhos = array_filter([
            'Content-Type' => $resposta->header('Content-Type') ?: 'application/octet-stream',
            'Content-Disposition' => $resposta->header('Content-Disposition') ?: null,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => $resposta->header('Content-Security-Policy') ?: null,
            'Cache-Control' => 'private, no-store',
        ]);

        return response($resposta->body(), 200, $cabecalhos);
    }

    public function configuracoes(): Response
    {
        [$dados, $erro] = TelasDoConectus::ler('servicos/suporte/configuracoes');

        return TelasDoConectus::tela('servicos/suporte/Configuracoes', $dados, $erro, 'Configurações do Suporte');
    }

    public function salvarConfiguracoes(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'celular' => ['nullable', 'string', 'max:30'],
            'prazo_normal_horas' => ['required', 'integer', 'min:1', 'max:720'],
            'prazo_urgente_horas' => ['required', 'integer', 'min:1', 'max:720'],
        ]);

        return TelasDoConectus::gravar(
            fn ($conectus) => $conectus->put('servicos/suporte/configuracoes', $dados),
            fn () => Registros::registrar('suporte.configuracoes', 'Salvou as Configurações do Suporte.'),
        );
    }

    /**
     * Os endereços dos arquivos da conversa: os da API do Conectus viram os desta tela.
     *
     * @param  array<int, mixed>  $conversa
     * @return array<int, mixed>
     */
    private static function enderecosDosArquivos(array $conversa): array
    {
        $daqui = fn (mixed $item): mixed => is_array($item) && isset($item['id']) && array_key_exists('url', $item)
            ? [...$item, 'url' => '/servicos/suporte/arquivos/'.(int) $item['id']]
            : $item;

        return array_map(function (mixed $troca) use ($daqui): mixed {
            if (! is_array($troca)) {
                return $troca;
            }

            $troca['arquivos'] = array_map($daqui, is_array($troca['arquivos'] ?? null) ? $troca['arquivos'] : []);
            $troca['partes'] = array_map(fn (mixed $p) => is_array($p) && ($p['tipo'] ?? null) === 'imagem' ? $daqui($p) : $p, is_array($troca['partes'] ?? null) ? $troca['partes'] : []);

            return $troca;
        }, $conversa);
    }
}
