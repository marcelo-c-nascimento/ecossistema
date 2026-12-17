<?php

namespace App\Http\Controllers;

use App\Enums\SituacaoDaAtivacao;
use App\Jobs\ExecutarAtivacao;
use App\Models\Ativacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Sistema;
use App\Models\Usuario;
use App\Support\Cadastros\Identificador;
use App\Support\Integracao\Ativador;
use App\Support\Integracao\Provisionamento;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * O que a empresa tem: os sistemas contratados e, dentro de cada um, os subsistemas e serviços.
 * Cada contratação tem o identificador no sistema e a demonstração (editáveis só antes da
 * ativação), os módulos (liga e desliga) e a ativação em um passo (Ativador). Depois de ativada,
 * cada mudança é mandada ao sistema e registrada.
 */
class ContratacoesController extends Controller
{
    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        $dados = $request->validate([
            'sistema_id' => ['required', 'integer', Rule::exists('sistemas', 'id')->where('e_sistema', true)],
        ], ['sistema_id.exists' => 'Escolha um item marcado como Sistema.'], ['sistema_id' => 'sistema']);

        $sistema = Sistema::query()->whereKey($dados['sistema_id'])->firstOrFail();

        if (Contratacao::query()->where('empresa_id', $empresa->id)->where('sistema_id', $sistema->id)->whereNull('dentro_de_id')->exists()) {
            throw ValidationException::withMessages(['sistema_id' => "{$empresa->nome} já tem {$sistema->nome}."]);
        }

        $contratacao = Contratacao::query()->create([
            'empresa_id' => $empresa->id,
            'sistema_id' => $sistema->id,
            'identificador' => Identificador::sugerir($empresa->nome, $sistema->id),
            'ligado' => true,
            'mudou_em' => now(),
        ]);
        Registros::registrar('empresa.sistema_contratado', "Marcou {$sistema->nome} como contratado por {$empresa->nome} (identificador {$contratacao->identificador}).", $empresa, ['sistema' => $sistema->codigo, 'contratacao' => $contratacao->id]);

        return back()->with('toast', ['type' => 'success', 'message' => "{$sistema->nome} registrado. Confira o identificador e ative."]);
    }

    /** O identificador e a demonstração: só antes da ativação. */
    public function update(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->daEmpresa($empresa, $contratacao);
        $dados = $this->validarAntesDaAtivacao($request, $contratacao);

        $administrador = $this->pedeAdministrador($contratacao) ? $this->validarAdministrador($request, false) : null;

        if ($administrador !== null) {
            $dados['administrador'] = $administrador;
        }

        $contratacao->update($dados);

        // Os subsistemas dentro acompanham a demonstração do sistema principal.
        if ($contratacao->dentro_de_id === null && array_key_exists('demonstracao', $dados)) {
            $contratacao->dentro()->whereIn('situacao_da_ativacao', [SituacaoDaAtivacao::NaoAtivada->value, SituacaoDaAtivacao::Falhou->value])
                ->update(['demonstracao' => $dados['demonstracao']]);
        }

        // O e-mail do administrador não vai para os registros (só se foi preenchido).
        Registros::registrar('empresa.contratacao_alterada', "Alterou {$this->nome($contratacao)} de {$empresa->nome}.", $empresa, [
            'contratacao' => $contratacao->id,
            'identificador' => $contratacao->identificador,
            'demonstracao' => $contratacao->demonstracao,
            ...($administrador !== null ? ['administrador_preenchido' => $administrador['email'] !== ''] : []),
        ]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Salvo.']);
    }

    /** Liga ou desliga uma contratação. Ativada: manda ao sistema (sem apagar nada nele). */
    public function ligar(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->daEmpresa($empresa, $contratacao);
        $ligado = (bool) $request->validate(['ligado' => ['required', 'boolean']])['ligado'];

        return $this->mudarLigado($empresa, $contratacao, $ligado);
    }

    /** Liga ou desliga um módulo da contratação. Ativada: manda ao sistema. */
    public function modulo(Request $request, Empresa $empresa, Contratacao $contratacao, string $chave): RedirectResponse
    {
        $this->daEmpresa($empresa, $contratacao);
        abort_unless($contratacao->sistema->modulos()->where('chave', $chave)->exists(), 404);
        $ligado = (bool) $request->validate(['ligado' => ['required', 'boolean']])['ligado'];

        $modulos = $contratacao->modulos;
        unset($modulos[$chave]);

        if (! $ligado) {
            $modulos[$chave] = false;
        }

        $contratacao->update(['modulos' => $modulos]);
        $nome = $contratacao->sistema->modulos()->where('chave', $chave)->value('nome');
        Registros::registrar($ligado ? 'empresa.modulo_ligado' : 'empresa.modulo_desligado', ($ligado ? 'Ligou' : 'Desligou')." o módulo {$nome} de {$this->nome($contratacao)} de {$empresa->nome}.", $empresa, ['contratacao' => $contratacao->id, 'modulo' => $chave]);

        return $this->enviarSeAtivada($contratacao, ($ligado ? 'Módulo ligado' : 'Módulo desligado').'.', 'módulo '.$chave);
    }

    /** A ativação em um passo (roda depois da resposta; a tela acompanha). */
    public function ativar(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->daEmpresa($empresa, $contratacao);
        $contratacao->loadMissing(['sistema', 'dentroDe.sistema']);

        if ($contratacao->situacao_da_ativacao === SituacaoDaAtivacao::EmAndamento) {
            throw ValidationException::withMessages(['ativar' => 'A ativação já está em andamento.']);
        }

        if ($contratacao->ativada()) {
            throw ValidationException::withMessages(['ativar' => 'Já está ativada.']);
        }

        // O que pode mudar antes da ativação vai junto (o identificador e a demonstração).
        if (! $contratacao->eServico()) {
            $contratacao->update($this->validarAntesDaAtivacao($request, $contratacao));
        }

        $administrador = null;

        if ($this->pedeAdministrador($contratacao)) {
            // O que veio na tela; sem nada, o que foi salvo antes ("Salvar").
            if (! $request->has('administrador') || ! filled($request->input('administrador.email'))) {
                $request->merge(['administrador' => $contratacao->administrador ?? []]);
            }

            $administrador = $this->validarAdministrador($request, true);
            $contratacao->update(['administrador' => $administrador]);
        }

        $this->conferirSePodeAtivar($contratacao);

        $contratacao->update(['ligado' => true, 'mudou_em' => now()]);
        $usuario = Auth::user() instanceof Usuario ? Auth::user() : null;
        $ativacao = Ativador::preparar($contratacao, $administrador !== null ? ['administrador' => $administrador] : [], $usuario);
        ExecutarAtivacao::dispatch($ativacao->id);

        return back()->with('toast', ['type' => 'success', 'message' => "Ativando {$this->nome($contratacao)}: acompanhe os passos."]);
    }

    /** Tentar de novo: recomeça a última ativação que falhou, com os mesmos dados. */
    public function tentarDeNovo(Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->daEmpresa($empresa, $contratacao);
        $contratacao->loadMissing(['sistema', 'dentroDe.sistema']);

        if (! $contratacao->podeTentarDeNovo()) {
            throw ValidationException::withMessages(['ativar' => 'Só dá para tentar de novo uma ativação que falhou (ou que parou há mais de 15 minutos).']);
        }

        // A rodada que parou no meio (o processo caiu) fica como falha.
        Ativacao::query()->where('contratacao_id', $contratacao->id)->where('situacao', 'em_andamento')->update(['situacao' => 'falhou', 'terminada_em' => now()]);

        $this->conferirSePodeAtivar($contratacao);
        $anterior = Ativacao::query()->where('contratacao_id', $contratacao->id)->latest('id')->first();
        $usuario = Auth::user() instanceof Usuario ? Auth::user() : null;
        $ativacao = Ativador::preparar($contratacao, $anterior !== null ? $anterior->dados : [], $usuario);
        Registros::registrar('ativacao.tentar_de_novo', "Tentou de novo ativar {$this->nome($contratacao)} de {$empresa->nome}.", $empresa, ['contratacao' => $contratacao->id, 'ativacao' => $ativacao->id]);
        ExecutarAtivacao::dispatch($ativacao->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Recomeçando a ativação.']);
    }

    public function destroy(Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->daEmpresa($empresa, $contratacao);

        $ativadas = Contratacao::query()->where(fn ($q) => $q->whereKey($contratacao->id)->orWhere('dentro_de_id', $contratacao->id))
            ->whereIn('situacao_da_ativacao', [SituacaoDaAtivacao::Ativada->value, SituacaoDaAtivacao::EmAndamento->value])->exists();

        if ($ativadas) {
            throw ValidationException::withMessages(['ligado' => 'Está ativado no sistema: para tirar, confirme na janela de exclusão (apaga a empresa nesse sistema).']);
        }

        $nome = $this->nome($contratacao);
        $codigo = $contratacao->sistema->codigo;
        $contratacao->delete();

        Registros::registrar('empresa.sistema_retirado', "Tirou {$nome} de {$empresa->nome} (com o que estava ligado dentro dele).", $empresa, ['sistema' => $codigo]);

        return back()->with('toast', ['type' => 'success', 'message' => "{$nome} retirado da empresa."]);
    }

    /**
     * Liga ou desliga um subsistema ou serviço dentro de um sistema contratado. Serviço novo num
     * sistema já ativado: ativa sozinho (manda o mapa de serviços).
     */
    public function ligarDentro(Request $request, Empresa $empresa, Contratacao $contratacao, Sistema $sistema): RedirectResponse
    {
        abort_unless($contratacao->empresa_id === $empresa->id && $contratacao->dentro_de_id === null, 404);
        $ligado = (bool) $request->validate(['ligado' => ['required', 'boolean']])['ligado'];
        $hospedeiro = $contratacao->sistema;

        if (! ($sistema->e_subsistema || $sistema->e_servico) || ! $sistema->podeLigarDentroDe($hospedeiro)) {
            throw ValidationException::withMessages(['ligado' => "{$sistema->nome} não pode ser ligado dentro de {$hospedeiro->nome}."]);
        }

        $dentro = Contratacao::query()->where(['empresa_id' => $empresa->id, 'sistema_id' => $sistema->id, 'dentro_de_id' => $contratacao->id])->first();

        if ($dentro !== null) {
            return $this->mudarLigado($empresa, $dentro, $ligado);
        }

        $dentro = Contratacao::query()->create([
            'empresa_id' => $empresa->id,
            'sistema_id' => $sistema->id,
            'dentro_de_id' => $contratacao->id,
            'identificador' => $sistema->e_subsistema ? Identificador::sugerir($empresa->nome, $sistema->id) : null,
            'ligado' => $ligado,
            'mudou_em' => now(),
        ]);

        Registros::registrar($ligado ? 'empresa.item_ligado' : 'empresa.item_desligado', ($ligado ? 'Ligou' : 'Desligou')." {$sistema->nome} dentro de {$hospedeiro->nome} para {$empresa->nome}.", $empresa, ['sistema' => $sistema->codigo, 'dentro_de' => $hospedeiro->codigo]);

        // Serviço: não tem o que perguntar; com o sistema ativado, ativa já.
        if ($ligado && ! $sistema->e_subsistema && $contratacao->ativada() && $hospedeiro->temApi()) {
            $usuario = Auth::user() instanceof Usuario ? Auth::user() : null;
            $ativacao = Ativador::preparar($dentro, [], $usuario);
            ExecutarAtivacao::dispatch($ativacao->id);

            return back()->with('toast', ['type' => 'success', 'message' => "Ligando {$sistema->nome} em {$hospedeiro->nome}: acompanhe os passos."]);
        }

        $mensagem = $sistema->e_subsistema
            ? "{$sistema->nome} marcado. Confira o identificador e ative."
            : "{$sistema->nome} marcado. Vai junto na ativação de {$hospedeiro->nome}.";

        return back()->with('toast', ['type' => 'success', 'message' => $mensagem]);
    }

    private function mudarLigado(Empresa $empresa, Contratacao $contratacao, bool $ligado): RedirectResponse
    {
        $contratacao->update(['ligado' => $ligado, 'mudou_em' => now()]);
        $nome = $this->nome($contratacao);
        Registros::registrar($ligado ? 'empresa.item_ligado' : 'empresa.item_desligado', ($ligado ? 'Ligou' : 'Desligou')." {$nome} de {$empresa->nome}.", $empresa, ['contratacao' => $contratacao->id, 'sistema' => $contratacao->sistema->codigo]);

        return $this->enviarSeAtivada($contratacao, $ligado ? "{$nome} ligado." : "{$nome} desligado.", $ligado ? 'ligar' : 'desligar');
    }

    private function enviarSeAtivada(Contratacao $contratacao, string $texto, string $motivo): RedirectResponse
    {
        $contratacao->loadMissing(['sistema', 'dentroDe']);
        // O serviço vai no mapa do sistema onde roda: vale o sistema estar ativado.
        $servicoNumSistemaAtivado = $contratacao->eServico() && $contratacao->dentroDe?->ativada();

        if (! $contratacao->ativada() && ! $servicoNumSistemaAtivado) {
            return back()->with('toast', ['type' => 'success', 'message' => $texto]);
        }

        $resultado = Provisionamento::enviar($contratacao, $motivo);

        if ($resultado['ok'] && $servicoNumSistemaAtivado && ! $contratacao->ativada()) {
            $contratacao->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada, 'ativada_em' => now()]);
        }

        return back()
            ->with('toast', $resultado['ok']
                ? ['type' => 'success', 'message' => "{$texto} {$resultado['sistema']} recebeu."]
                : ['type' => 'warning', 'message' => "{$texto} Mas {$resultado['sistema']} não recebeu: {$resultado['mensagem']}"])
            ->with('resultados', [$resultado]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validarAntesDaAtivacao(Request $request, Contratacao $contratacao): array
    {
        if (! $contratacao->situacao_da_ativacao->antesDaAtivacao()) {
            throw ValidationException::withMessages(['identificador' => 'Depois da ativação, o identificador não muda; a demonstração muda pelo botão "Converter em demonstração" ou "Tirar da demonstração".']);
        }

        if ($contratacao->eServico()) {
            return [];
        }

        $dados = $request->validate([
            'identificador' => ['required', 'string', 'max:40', 'regex:'.Contratacao::FORMATO_DO_IDENTIFICADOR,
                Rule::unique('contratacoes', 'identificador')->where('sistema_id', $contratacao->sistema_id)->ignore($contratacao->id)],
            'demonstracao' => ['sometimes', 'boolean'],
        ], [
            'identificador.regex' => 'Use letras minúsculas sem acento, números e hífen, começando por letra (2 a 40).',
            'identificador.unique' => "Outra empresa já usa este identificador em {$contratacao->sistema->nome}.",
        ]);

        // A empresa ligada do jeito antigo já existe no sistema com o identificador que tem.
        if ($contratacao->situacao_da_ativacao === SituacaoDaAtivacao::Antiga && $contratacao->identificador !== null && $dados['identificador'] !== $contratacao->identificador) {
            throw ValidationException::withMessages(['identificador' => 'A empresa já existe no sistema com este identificador: ele não muda.']);
        }

        // Ligada do jeito antigo, a demonstração é a que a empresa tem no sistema (lida na adoção):
        // muda pelo botão "Converter em demonstração". O subsistema acompanha o sistema principal.
        if ($contratacao->situacao_da_ativacao === SituacaoDaAtivacao::Antiga || $contratacao->dentro_de_id !== null) {
            return ['identificador' => $dados['identificador']];
        }

        return ['identificador' => $dados['identificador'], 'demonstracao' => (bool) ($dados['demonstracao'] ?? $contratacao->demonstracao)];
    }

    private function pedeAdministrador(Contratacao $contratacao): bool
    {
        return $contratacao->dentro_de_id === null && $contratacao->sistema->pede_administrador && $contratacao->situacao_da_ativacao !== SituacaoDaAtivacao::Antiga;
    }

    /**
     * O primeiro administrador: obrigatório no "Ativar"; no "Salvar", pode ficar em branco.
     *
     * @return array{nome: string, email: string}|null
     */
    private function validarAdministrador(Request $request, bool $obrigatorio): ?array
    {
        $regra = $obrigatorio ? 'required' : 'nullable';
        $dados = $request->validate([
            'administrador' => ['sometimes', 'array'],
            'administrador.nome' => [$regra, 'string', 'max:120'],
            'administrador.email' => [$regra, 'email', 'max:255'],
        ], [], ['administrador.nome' => 'nome do administrador', 'administrador.email' => 'e-mail do administrador']);

        if (! isset($dados['administrador'])) {
            return null;
        }

        return ['nome' => trim((string) ($dados['administrador']['nome'] ?? '')), 'email' => trim((string) ($dados['administrador']['email'] ?? ''))];
    }

    private function conferirSePodeAtivar(Contratacao $contratacao): void
    {
        if (! $contratacao->ligado && $contratacao->dentro_de_id !== null) {
            $contratacao->update(['ligado' => true, 'mudou_em' => now()]);
        }

        $sistema = $contratacao->sistema;
        $hospedeiro = $contratacao->dentroDe;
        $comApi = $contratacao->eServico() ? $hospedeiro?->sistema : $sistema;

        if ($comApi !== null && ! $comApi->temApi()) {
            throw ValidationException::withMessages(['ativar' => "Preencha o endereço e o segredo da API de {$comApi->nome} (Sistemas › {$comApi->nome} › Conexão com o sistema)."]);
        }

        if ($hospedeiro !== null && ! $hospedeiro->ativada()) {
            throw ValidationException::withMessages(['ativar' => "Ative {$hospedeiro->sistema->nome} primeiro."]);
        }

        if ($contratacao->eSubsistema() && $hospedeiro !== null && ! $hospedeiro->sistema->temApi()) {
            throw ValidationException::withMessages(['ativar' => "Preencha o endereço e o segredo da API de {$hospedeiro->sistema->nome}."]);
        }

        if (! $contratacao->eServico() && $contratacao->identificador === null) {
            throw ValidationException::withMessages(['identificador' => 'Preencha o identificador.']);
        }
    }

    private function daEmpresa(Empresa $empresa, Contratacao $contratacao): void
    {
        abort_unless($contratacao->empresa_id === $empresa->id, 404);
    }

    private function nome(Contratacao $contratacao): string
    {
        return $contratacao->dentroDe !== null
            ? "{$contratacao->sistema->nome} em {$contratacao->dentroDe->sistema->nome}"
            : $contratacao->sistema->nome;
    }
}
