<?php

namespace App\Http\Controllers\Conectus;

use App\Http\Controllers\Controller;
use App\Models\Sistema;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\TelasDoConectus;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sistemas › Conectus › Painel do Conectus: o que é do Conectus inteiro (era do Painel MarkCel):
 * o resumo (o antigo Início), o provedor do WhatsApp, os sistemas ligados (domínios, IPs, endereço
 * dos avisos, token da API e segredo dos avisos) e os Registros da plataforma do Conectus. Os dados
 * ficam no Conectus; daqui só se lê e se manda gravar, pela API assinada.
 */
class PainelDoConectusController extends Controller
{
    private const ABAS = ['inicio', 'provedor', 'sistemas'];

    public function show(Request $request, Sistema $sistema): Response
    {
        abort_unless(TelasDoConectus::eOConectus($sistema), 404);
        $aba = in_array($request->query('aba'), self::ABAS, true) ? (string) $request->query('aba') : 'inicio';

        [$dados, $erro] = match ($aba) {
            'provedor' => TelasDoConectus::ler('whatsapp/provedor'),
            'sistemas' => TelasDoConectus::ler('sistemas-ligados'),
            // Os totais e as últimas ações (sem as leituras do Ecossistema); a lista inteira fica
            // na aba genérica Registros › Conectus (/registros/sistemas/{id}).
            default => TelasDoConectus::ler('registros?chamadas=0&por_pagina=8'),
        };

        return Inertia::render('conectus/Painel', [
            'sistema' => ['id' => $sistema->id, 'nome' => $sistema->nome],
            'aba' => $aba,
            'dados' => $dados,
            'erro' => $erro,
            'registros' => "/registros/sistemas/{$sistema->id}",
        ]);
    }

    public function salvarProvedor(Request $request, Sistema $sistema): RedirectResponse
    {
        abort_unless(TelasDoConectus::eOConectus($sistema), 404);
        $dados = $request->validate([
            'endereco' => ['required', 'string', 'max:500'],
            'chave' => ['nullable', 'string', 'max:500'],
            'endereco_do_conectus' => ['nullable', 'string', 'max:500'],
        ]);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->put('whatsapp/provedor', [...$dados, 'autor' => Auth::user()?->nome]),
            // Sem a chave: só o que mudou.
            fn () => Registros::registrar('conectus.provedor', 'Salvou o provedor do WhatsApp do Conectus'.(filled($dados['chave'] ?? null) ? ' (com chave nova).' : '.'), $sistema, ['host' => parse_url($dados['endereco'], PHP_URL_HOST)]),
        );
    }

    public function sistemaLigado(Sistema $sistema, int $ligado): Response
    {
        abort_unless(TelasDoConectus::eOConectus($sistema), 404);
        [$dados, $erro] = TelasDoConectus::ler("sistemas-ligados/{$ligado}");

        return TelasDoConectus::tela('conectus/SistemaLigado', $dados !== null ? ['dados' => $dados] : null, $erro, 'Sistema ligado', [
            'sistema' => ['id' => $sistema->id, 'nome' => $sistema->nome],
            'ligado' => $ligado,
            // Credencial recém-gerada: vem da sessão só uma vez e nunca mais aparece.
            'credencialNova' => session('credencialNova'),
        ]);
    }

    public function salvarSistemaLigado(Request $request, Sistema $sistema, int $ligado): RedirectResponse
    {
        abort_unless(TelasDoConectus::eOConectus($sistema), 404);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'dominios' => ['required', 'string', 'max:2000'],
            'ips_permitidos' => ['nullable', 'string', 'max:2000'],
            'url_de_avisos' => ['nullable', 'string', 'max:255'],
            'ativo' => ['required', 'boolean'],
        ]);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->put("sistemas-ligados/{$ligado}", $dados),
            fn () => Registros::registrar('conectus.sistema_ligado', "Salvou o sistema ligado «{$dados['nome']}» no Conectus.", $sistema, ['sistema_ligado' => $ligado]),
        );
    }

    public function gerarToken(Sistema $sistema, int $ligado): RedirectResponse
    {
        return $this->credencial($sistema, $ligado, 'token', 'Gerou um token novo da API para o sistema ligado #%d no Conectus (o anterior deixou de valer).');
    }

    public function gerarSegredo(Sistema $sistema, int $ligado): RedirectResponse
    {
        return $this->credencial($sistema, $ligado, 'segredo', 'Gerou um segredo novo dos avisos para o sistema ligado #%d no Conectus.');
    }

    public function revogarToken(Sistema $sistema, int $ligado): RedirectResponse
    {
        abort_unless(TelasDoConectus::eOConectus($sistema), 404);

        return TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->delete("sistemas-ligados/{$ligado}/token"),
            fn () => Registros::registrar('conectus.token_revogado', "Revogou o token da API do sistema ligado #{$ligado} no Conectus.", $sistema, ['sistema_ligado' => $ligado]),
        );
    }

    /** A credencial aparece uma vez só, na sessão (nunca no registro). */
    private function credencial(Sistema $sistema, int $ligado, string $tipo, string $descricao): RedirectResponse
    {
        abort_unless(TelasDoConectus::eOConectus($sistema), 404);
        $credencial = null;

        $resposta = TelasDoConectus::gravar(
            fn (ClienteDoSistema $c) => $c->post("sistemas-ligados/{$ligado}/{$tipo}"),
            function (array $r) use ($sistema, $ligado, $tipo, $descricao, &$credencial) {
                $credencial = is_array($r['credencial'] ?? null) ? $r['credencial'] : null;
                Registros::registrar("conectus.{$tipo}_gerado", sprintf($descricao, $ligado), $sistema, ['sistema_ligado' => $ligado]);
            },
        );

        return $credencial !== null ? $resposta->with('credencialNova', $credencial) : $resposta;
    }
}
