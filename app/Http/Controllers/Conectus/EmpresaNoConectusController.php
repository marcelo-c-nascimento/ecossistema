<?php

namespace App\Http\Controllers\Conectus;

use App\Enums\SituacaoDaAtivacao;
use App\Http\Controllers\Controller;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\TelasDoConectus;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Empresas › a empresa › Sistemas › Conectus › Painel do Conectus: o que é da empresa no Conectus
 * (era do Painel MarkCel): os dados próprios do Conectus (fuso, cores, logo, limite de números e
 * o contato do suporte), as unidades e o identificador de cada uma nos sistemas ligados, as
 * integrações (IA, Google, Firecrawl, ERP) com o teste, e o espelho dos números de WhatsApp. O nome,
 * a situação, os módulos, os serviços, a ligação e as credenciais são da ficha da empresa (a
 * ativação); aqui não se repetem.
 */
class EmpresaNoConectusController extends Controller
{
    private const ABAS = ['dados', 'unidades', 'integracoes', 'numeros'];

    public function show(Request $request, Empresa $empresa, Contratacao $contratacao): Response
    {
        $id = $this->identificador($empresa, $contratacao);
        $aba = in_array($request->query('aba'), self::ABAS, true) ? (string) $request->query('aba') : 'dados';
        $caminho = ['dados' => 'dados', 'unidades' => 'unidades', 'integracoes' => 'integracoes', 'numeros' => 'numeros'][$aba];
        [$dados, $erro] = TelasDoConectus::ler("empresas/{$id}/{$caminho}");

        return Inertia::render('conectus/Empresa', [
            ...$this->cabecalho($empresa, $contratacao),
            'aba' => $aba,
            'dados' => $dados,
            'erro' => $erro,
        ]);
    }

    public function numero(Empresa $empresa, Contratacao $contratacao, int $numero): Response
    {
        $id = $this->identificador($empresa, $contratacao);
        [$dados, $erro] = TelasDoConectus::ler("empresas/{$id}/numeros/{$numero}");

        return TelasDoConectus::tela('conectus/Numero', $dados !== null ? ['dados' => $dados] : null, $erro, 'Número de WhatsApp', $this->cabecalho($empresa, $contratacao));
    }

    public function salvarDados(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $id = $this->identificador($empresa, $contratacao);
        $dados = $request->validate([
            'fuso' => ['required', 'string', 'max:64'],
            'cor_primaria' => ['required', 'string', 'max:7'],
            'cor_secundaria' => ['required', 'string', 'max:7'],
            'limite_de_numeros' => ['required', 'integer'],
            'suporte_email' => ['nullable', 'string', 'max:255'],
            'suporte_celular' => ['nullable', 'string', 'max:30'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:1024'],
            'remover_logo' => ['boolean'],
        ]);
        $logo = $request->file('logo');

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->put("empresas/{$id}/dados", [
                ...$dados,
                'logo' => $logo instanceof UploadedFile ? TelasDoConectus::arquivo($logo) : null,
                'remover_logo' => $request->boolean('remover_logo'),
            ]),
            fn () => Registros::registrar('conectus.empresa_dados', 'Salvou os dados do Conectus da empresa (fuso, cores, logo, limite de números, contato do suporte).', $empresa, ['contratacao' => $contratacao->id]),
        );
    }

    public function criarUnidade(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $id = $this->identificador($empresa, $contratacao);
        $dados = $this->unidade($request);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->post("empresas/{$id}/unidades", $dados),
            fn () => Registros::registrar('conectus.unidade_criada', "Criou a unidade «{$dados['nome']}» no Conectus.", $empresa),
        );
    }

    public function salvarUnidade(Request $request, Empresa $empresa, Contratacao $contratacao, int $unidade): RedirectResponse
    {
        $id = $this->identificador($empresa, $contratacao);
        $dados = $this->unidade($request);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->put("empresas/{$id}/unidades/{$unidade}", $dados),
            fn () => Registros::registrar('conectus.unidade_salva', "Salvou a unidade «{$dados['nome']}» no Conectus.", $empresa, ['unidade' => $unidade]),
        );
    }

    public function salvarLigacao(Request $request, Empresa $empresa, Contratacao $contratacao, int $ligacao): RedirectResponse
    {
        $id = $this->identificador($empresa, $contratacao);
        $dados = $request->validate([
            'url_de_avisos' => ['nullable', 'string', 'max:255'],
            'ativo' => ['required', 'boolean'],
            'principal' => ['sometimes', 'boolean'],
            'unidades' => ['present', 'array'],
            'unidades.*' => ['nullable', 'string', 'max:100'],
        ]);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->put("empresas/{$id}/unidades/ligacoes/{$ligacao}", [...$dados, 'unidades' => (object) $dados['unidades']]),
            fn () => Registros::registrar('conectus.ligacao_salva', "Salvou a ligação #{$ligacao} no Conectus (identificadores das unidades, avisos, ativa e principal).", $empresa, ['ligacao' => $ligacao]),
        );
    }

    public function salvarIntegracao(Request $request, Empresa $empresa, Contratacao $contratacao, string $tipo): RedirectResponse
    {
        $id = $this->identificador($empresa, $contratacao);
        $dados = $request->validate(['ativa' => ['required', 'boolean'], 'credenciais' => ['nullable', 'array'], 'credenciais.*' => ['nullable', 'string', 'max:500']]);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->put("empresas/{$id}/integracoes/".rawurlencode($tipo), ['ativa' => (bool) $dados['ativa'], 'credenciais' => (object) ($dados['credenciais'] ?? [])]),
            // Sem as credenciais: só o tipo e se ficou ligada.
            fn () => Registros::registrar('conectus.integracao_salva', "Salvou a integração {$tipo} do Conectus.", $empresa, ['tipo' => $tipo, 'ativa' => (bool) $dados['ativa']]),
        );
    }

    public function removerIntegracao(Empresa $empresa, Contratacao $contratacao, string $tipo): RedirectResponse
    {
        $id = $this->identificador($empresa, $contratacao);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->delete("empresas/{$id}/integracoes/".rawurlencode($tipo)),
            fn () => Registros::registrar('conectus.integracao_removida', "Removeu a integração {$tipo} do Conectus.", $empresa, ['tipo' => $tipo]),
        );
    }

    public function testarIntegracao(Empresa $empresa, Contratacao $contratacao, string $tipo): RedirectResponse
    {
        $id = $this->identificador($empresa, $contratacao);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->post("empresas/{$id}/integracoes/".rawurlencode($tipo).'/testar'),
            fn (array $r) => Registros::registrar('conectus.integracao_testada', "Testou a integração {$tipo} do Conectus: ".(($r['ok'] ?? false) ? 'funcionou.' : 'falhou.'), $empresa, ['tipo' => $tipo, 'ok' => (bool) ($r['ok'] ?? false)]),
        );
    }

    /**
     * O identificador da empresa no Conectus (a contratação do Conectus desta empresa, já ligada lá).
     */
    private function identificador(Empresa $empresa, Contratacao $contratacao): string
    {
        abort_unless($contratacao->empresa_id === $empresa->id && TelasDoConectus::eOConectus($contratacao->sistema), 404);
        abort_unless(
            filled($contratacao->identificador) && in_array($contratacao->situacao_da_ativacao, [SituacaoDaAtivacao::Ativada, SituacaoDaAtivacao::Antiga], true),
            409,
            'Ative o Conectus desta empresa primeiro (Empresas › a empresa › Sistemas).',
        );

        return rawurlencode((string) $contratacao->identificador);
    }

    /** @return array<string, mixed> */
    private function cabecalho(Empresa $empresa, Contratacao $contratacao): array
    {
        return [
            'empresa' => ['id' => $empresa->id, 'nome' => $empresa->nome],
            'contratacao' => ['id' => $contratacao->id, 'identificador' => $contratacao->identificador, 'sistema' => $contratacao->sistema->nome],
            'base' => "/empresas/{$empresa->id}/sistemas/{$contratacao->id}/painel",
            'painelDoSistema' => "/sistemas/{$contratacao->sistema_id}/painel",
        ];
    }

    /** @return array{nome: string, codigo: string|null, ativa: bool} */
    private function unidade(Request $request): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'codigo' => ['nullable', 'string', 'max:30'],
            'ativa' => ['required', 'boolean'],
        ]);

        return ['nome' => (string) $dados['nome'], 'codigo' => $dados['codigo'] ?? null, 'ativa' => (bool) $dados['ativa']];
    }
}
