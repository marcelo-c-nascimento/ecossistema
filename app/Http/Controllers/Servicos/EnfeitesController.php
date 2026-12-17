<?php

namespace App\Http\Controllers\Servicos;

use App\Http\Controllers\Controller;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\TelasDoConectus;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/**
 * Serviços › Enfeites: as datas especiais (incluir, editar, excluir, a padrão nos dias em comum),
 * as camadas, as peças de cada data (envio da imagem e zoom), o efeito do mouse e a transparência
 * padrão. Valem para todos os sistemas e empresas. Os dados e as imagens ficam no Conectus, que
 * serve os enfeites aos sistemas e os avisa a cada mudança; daqui só se lê e se manda gravar.
 */
class EnfeitesController extends Controller
{
    /** O maior arquivo de peça (o Conectus confere de novo, com as regras dele). */
    private const MEGABYTES = 50;

    public function index(Request $request): Response
    {
        $data = $request->query('data');
        [$dados, $erro] = TelasDoConectus::ler('servicos/enfeites'.(is_string($data) && ctype_digit($data) ? "?data={$data}" : ''));

        return TelasDoConectus::tela('servicos/Enfeites', $dados, $erro, 'Enfeites');
    }

    public function store(Request $request): RedirectResponse
    {
        $corpo = $this->camposDaData($request);
        $novo = null;

        $resposta = TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->post('servicos/enfeites/datas', $corpo),
            function (array $r) use ($corpo, &$novo) {
                $novo = is_int($r['data'] ?? null) ? $r['data'] : null;
                Registros::registrar('enfeites.data.incluida', "Incluiu a data especial «{$corpo['nome']}» nos Enfeites.", null, ['data' => $novo]);
            },
        );

        // A data nova fica aberta, como era no Painel.
        return $novo !== null ? $resposta->setTargetUrl(url("/servicos/enfeites?data={$novo}")) : $resposta;
    }

    public function update(Request $request, int $data): RedirectResponse
    {
        $corpo = $this->camposDaData($request);

        return $this->gravar('put', "datas/{$data}", $corpo, 'enfeites.data.editada', "Editou a data especial «{$corpo['nome']}» dos Enfeites.", ['data' => $data]);
    }

    public function destroy(int $data): RedirectResponse
    {
        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->delete("servicos/enfeites/datas/{$data}"),
            fn (array $r) => Registros::registrar('enfeites.data.excluida', "Excluiu a data especial #{$data} dos Enfeites (com as imagens).", null, ['data' => $data]),
            redirect()->to('/servicos/enfeites'),
        );
    }

    public function padrao(Request $request, int $data): RedirectResponse
    {
        $corpo = $request->validate(['frente_a' => ['required', 'integer']]);

        return $this->gravar('put', "datas/{$data}/padrao", $corpo, 'enfeites.data.padrao', "Escolheu a data #{$data} como a padrão nos dias em comum com a #{$corpo['frente_a']} (Enfeites).", ['data' => $data, 'frente_a' => $corpo['frente_a']]);
    }

    public function camadas(Request $request, int $data): RedirectResponse
    {
        $corpo = $request->validate(['camadas' => ['required', 'array'], 'camadas.*' => ['required', 'string', 'max:30']]);

        return $this->gravar('put', "datas/{$data}/camadas", $corpo, 'enfeites.camadas', "Mudou a ordem das camadas da data #{$data} (Enfeites).", ['data' => $data]);
    }

    public function zoomDaPeca(Request $request, int $data, string $peca): RedirectResponse
    {
        $corpo = $request->validate(['zoom' => ['required', 'numeric']]);

        return $this->gravar('put', "datas/{$data}/pecas/{$peca}/zoom", $corpo, 'enfeites.zoom', "Mudou o zoom da peça {$peca} da data #{$data} (Enfeites).", ['data' => $data, 'peca' => $peca, 'zoom' => (float) $corpo['zoom']]);
    }

    /** A imagem vai no corpo cru (o que a assinatura confere), com a extensão no endereço. */
    public function enviarPeca(Request $request, int $data, string $peca): RedirectResponse
    {
        $request->validate(
            ['arquivo' => ['required', 'file', 'max:'.(self::MEGABYTES * 1024)]],
            [
                'arquivo.required' => 'Escolha um arquivo PNG, WebP, GIF ou SVG.',
                'arquivo.max' => 'O arquivo passa de '.self::MEGABYTES.' MB.',
                'arquivo.uploaded' => 'O envio não chegou inteiro: o arquivo pode passar do limite de envio do servidor.',
            ],
        );
        $arquivo = $request->file('arquivo');
        abort_unless($arquivo instanceof UploadedFile, 422);
        $extensao = strtolower($arquivo->getClientOriginalExtension());

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->ler($c->cru('POST', "servicos/enfeites/datas/{$data}/pecas/".rawurlencode($peca).'?extensao='.rawurlencode($extensao), (string) file_get_contents((string) $arquivo->getRealPath()), 'application/octet-stream')),
            fn () => Registros::registrar('enfeites.peca', "Enviou a imagem da peça {$peca} da data #{$data} (Enfeites).", null, ['data' => $data, 'peca' => $peca, 'formato' => $extensao, 'tamanho' => $arquivo->getSize()]),
        );
    }

    public function removerPeca(int $data, string $peca): RedirectResponse
    {
        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->delete("servicos/enfeites/datas/{$data}/pecas/".rawurlencode($peca)),
            fn () => Registros::registrar('enfeites.peca', "Removeu a imagem da peça {$peca} da data #{$data} (Enfeites).", null, ['data' => $data, 'peca' => $peca, 'evento' => 'removida']),
        );
    }

    public function transparencia(Request $request): RedirectResponse
    {
        $corpo = $request->validate(['enfeites' => ['required', 'integer'], 'fundo' => ['required', 'integer']]);

        return $this->gravar('put', 'transparencia', $corpo, 'enfeites.transparencia', "Mudou a transparência padrão dos Enfeites ({$corpo['enfeites']}% e fundo {$corpo['fundo']}%).", $corpo);
    }

    public function efeitoDoMouse(Request $request): RedirectResponse
    {
        $corpo = $request->validate(['intensidade' => ['required', 'integer']]);

        return $this->gravar('put', 'efeito-do-mouse', $corpo, 'enfeites.efeito_do_mouse', "Mudou o efeito do mouse dos Enfeites ({$corpo['intensidade']}%).", $corpo);
    }

    /**
     * @param  'put'|'post'  $metodo
     * @param  array<string, mixed>  $corpo
     * @param  array<string, mixed>  $detalhes
     */
    private function gravar(string $metodo, string $caminho, array $corpo, string $acao, string $descricao, array $detalhes): RedirectResponse
    {
        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->{$metodo}("servicos/enfeites/{$caminho}", $corpo),
            fn () => Registros::registrar($acao, $descricao, null, $detalhes),
        );
    }

    /**
     * Os campos de uma data: a conferência é do Conectus (os erros voltam campo a campo).
     *
     * @return array<string, mixed>
     */
    private function camposDaData(Request $request): array
    {
        $dados = $request->only(['nome', 'tipo', 'dia', 'mes', 'dias_antes', 'dias_depois', 'confete', 'ligada']);

        if (! is_string($dados['nome'] ?? null) || trim($dados['nome']) === '') {
            throw ValidationException::withMessages(['nome' => 'Informe o nome da data.']);
        }

        return [
            ...$dados,
            'confete' => $request->boolean('confete'),
            'ligada' => $request->boolean('ligada'),
        ];
    }
}
