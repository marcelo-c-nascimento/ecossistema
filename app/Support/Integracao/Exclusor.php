<?php

namespace App\Support\Integracao;

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDoPasso;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Exclusao;
use App\Models\Usuario;
use App\Support\Registros\Registros;
use Illuminate\Support\Collection;
use Throwable;

/**
 * A exclusão de verdade (contrato da Etapa 3, seção 3): apagar a empresa inteira, ou tirar um
 * sistema dela, dentro de cada sistema, subsistema e serviço (base, arquivos, chaves, ligações).
 *
 * A ordem: em cada sistema ativado, primeiro os serviços (que apagam os dados deles no sistema e
 * nos subsistemas que os atendem), depois os subsistemas (a conexão no hospedeiro e a empresa no
 * subsistema) e por último o próprio sistema. O que não foi ativado sai só do Ecossistema, sem
 * chamar nada. Se um passo falha, para ali (nada se desfaz numa exclusão) e "Tentar de novo"
 * continua do passo que parou. A empresa (ou a contratação) só some do Ecossistema quando todos
 * os sistemas confirmaram. A empresa que o sistema já não tem (404) conta como já excluída.
 */
class Exclusor
{
    /**
     * As contratações de que a exclusão trata: as da empresa inteira, ou a contratação e o que
     * está dentro dela.
     *
     * @return Collection<int, Contratacao>
     */
    public static function contratacoes(Empresa $empresa, ?Contratacao $alvo): Collection
    {
        $todas = Contratacao::query()->with(['sistema', 'empresa', 'dentroDe.sistema'])->where('empresa_id', $empresa->id)->get();

        if ($alvo === null) {
            return $todas;
        }

        return $todas->filter(fn (Contratacao $c) => $c->id === $alvo->id || $c->dentro_de_id === $alvo->id)->values();
    }

    /**
     * Os passos da exclusão (todos pendentes), na ordem em que rodam.
     *
     * @return list<array{chave: string, tipo: string, contratacao_id: int, sistema: string, nome: string, situacao: string, mensagem: null, em: null}>
     */
    public static function passos(Empresa $empresa, ?Contratacao $alvo): array
    {
        $contratacoes = self::contratacoes($empresa, $alvo);
        $raizes = $alvo !== null ? collect([$contratacoes->firstWhere('id', $alvo->id)]) : $contratacoes->whereNull('dentro_de_id');
        $passos = [];

        foreach ($raizes->filter()->sortBy(fn (Contratacao $c) => $c->sistema->nome) as $raiz) {
            if ($raiz->dentro_de_id !== null) {
                $passos = [...$passos, ...self::passosDeDentro($raiz)];

                continue;
            }

            if (! $raiz->ativada()) {
                continue;
            }

            $dentro = $contratacoes->where('dentro_de_id', $raiz->id);

            // Os serviços antes dos subsistemas (os dados do serviço ficam no subsistema que o atende).
            foreach ($dentro->filter(fn (Contratacao $d) => $d->eServico())->sortBy(fn (Contratacao $d) => $d->sistema->nome) as $d) {
                $passos = [...$passos, ...self::passosDeDentro($d)];
            }

            foreach ($dentro->filter(fn (Contratacao $d) => $d->eSubsistema())->sortBy(fn (Contratacao $d) => $d->sistema->nome) as $d) {
                $passos = [...$passos, ...self::passosDeDentro($d)];
            }

            $passos[] = self::novoPasso('empresa', $raiz, $raiz->sistema->nome, "Apagar a empresa {$raiz->identificador} em {$raiz->sistema->nome}");
        }

        return $passos;
    }

    /**
     * @return list<array{chave: string, tipo: string, contratacao_id: int, sistema: string, nome: string, situacao: string, mensagem: null, em: null}>
     */
    private static function passosDeDentro(Contratacao $d): array
    {
        $hospedeiro = $d->dentroDe;

        if ($hospedeiro === null || ! $d->ativada() || ! $hospedeiro->ativada()) {
            return [];
        }

        if ($d->eServico()) {
            return [self::novoPasso('servico', $d, $hospedeiro->sistema->nome, "Apagar {$d->sistema->nome} da empresa em {$hospedeiro->sistema->nome}")];
        }

        return [
            self::novoPasso('conexao', $d, $hospedeiro->sistema->nome, "Tirar a conexão de {$d->sistema->nome} em {$hospedeiro->sistema->nome}"),
            self::novoPasso('empresa', $d, $d->sistema->nome, "Apagar a empresa {$d->identificador} em {$d->sistema->nome} (dentro de {$hospedeiro->sistema->nome})"),
        ];
    }

    /**
     * @return array{chave: string, tipo: string, contratacao_id: int, sistema: string, nome: string, situacao: string, mensagem: null, em: null}
     */
    private static function novoPasso(string $tipo, Contratacao $c, string $sistema, string $nome): array
    {
        return ['chave' => "{$tipo}-{$c->id}", 'tipo' => $tipo, 'contratacao_id' => $c->id, 'sistema' => $sistema, 'nome' => $nome, 'situacao' => SituacaoDoPasso::Pendente->value, 'mensagem' => null, 'em' => null];
    }

    /**
     * O que será apagado em cada sistema (o GET .../exclusao de cada um; só contagens) e o que sai
     * só do Ecossistema. Um sistema que não responde aparece com o erro (a exclusão vai parar nele).
     *
     * @return array{passos: list<array{chave: string, sistema: string, nome: string, itens: list<array{descricao: string, quantidade: int|null}>, erro: string|null}>, soNoEcossistema: list<string>}
     */
    public static function previa(Empresa $empresa, ?Contratacao $alvo): array
    {
        $contratacoes = self::contratacoes($empresa, $alvo)->keyBy('id');
        $passos = [];

        foreach (self::passos($empresa, $alvo) as $passo) {
            $c = $contratacoes[$passo['contratacao_id']];
            $itens = [];
            $erro = null;

            try {
                $itens = match ($passo['tipo']) {
                    'servico' => self::previaDoServico($c),
                    'conexao' => [['descricao' => "Conexão com {$c->sistema->nome} (endereço, token e segredo)", 'quantidade' => null]],
                    default => self::itens(ClienteDoSistema::para($c->sistema), "empresas/{$c->identificador}/exclusao", $c->sistema->nome),
                };
            } catch (FalhaNoSistema $e) {
                $erro = $e->getMessage();
            }

            $passos[] = ['chave' => $passo['chave'], 'sistema' => $passo['sistema'], 'nome' => $passo['nome'], 'itens' => $itens, 'erro' => $erro];
        }

        $soNoEcossistema = $contratacoes->filter(fn (Contratacao $c) => ! $c->ativada())
            ->map(fn (Contratacao $c) => $c->dentroDe !== null ? "{$c->sistema->nome} em {$c->dentroDe->sistema->nome}" : $c->sistema->nome)
            ->sort()->all();

        return ['passos' => $passos, 'soNoEcossistema' => array_values($soNoEcossistema)];
    }

    /**
     * @return list<array{descricao: string, quantidade: int|null}>
     */
    private static function previaDoServico(Contratacao $servico): array
    {
        $hospedeiro = $servico->dentroDe ?? throw new FalhaNoSistema('Serviço sem o sistema onde roda.');
        $codigo = $servico->sistema->codigo;
        $itens = self::itens(ClienteDoSistema::para($hospedeiro->sistema), "empresas/{$hospedeiro->identificador}/servicos/{$codigo}/exclusao", $hospedeiro->sistema->nome);

        foreach (self::subsistemasAtivados($hospedeiro) as $sub) {
            $itens = [...$itens, ...self::itens(ClienteDoSistema::para($sub->sistema), "empresas/{$sub->identificador}/servicos/{$codigo}/exclusao", $sub->sistema->nome)];
        }

        return $itens;
    }

    /**
     * Os itens que um sistema informa, com o nome dele na frente. A empresa que ele já não tem: nada.
     *
     * @return list<array{descricao: string, quantidade: int|null}>
     */
    private static function itens(ClienteDoSistema $cliente, string $caminho, string $nome): array
    {
        try {
            $resposta = $cliente->get($caminho);
        } catch (FalhaNoSistema $e) {
            if ($e->status === 404) {
                return [['descricao' => "{$nome}: a empresa já não está lá (nada a apagar)", 'quantidade' => null]];
            }

            throw $e;
        }

        $itens = [];

        foreach (is_array($resposta['itens'] ?? null) ? $resposta['itens'] : [] as $item) {
            if (is_array($item) && is_string($item['descricao'] ?? null)) {
                $itens[] = ['descricao' => "{$nome}: {$item['descricao']}", 'quantidade' => is_int($item['quantidade'] ?? null) ? $item['quantidade'] : null];
            }
        }

        return $itens;
    }

    /**
     * Os subsistemas ativados dentro de um sistema (atendem os serviços dele).
     *
     * @return Collection<int, Contratacao>
     */
    private static function subsistemasAtivados(Contratacao $hospedeiro): Collection
    {
        return $hospedeiro->dentro()->with('sistema')->get()->filter(fn (Contratacao $s) => ! $s->eServico() && $s->ativada())->values();
    }

    /**
     * Cria a rodada da exclusão (os passos pendentes). A anterior que parou fica substituída.
     */
    public static function preparar(Empresa $empresa, ?Contratacao $alvo, ?Usuario $usuario): Exclusao
    {
        $emAndamento = Contratacao::query()->whereIn('id', self::contratacoes($empresa, $alvo)->pluck('id'))
            ->where('situacao_da_ativacao', SituacaoDaAtivacao::EmAndamento->value)->exists();

        if ($emAndamento) {
            throw new FalhaNoSistema('Há uma ativação em andamento: espere terminar para excluir.');
        }

        if (Exclusao::query()->where('empresa_id', $empresa->id)->where('situacao', 'em_andamento')->where('updated_at', '>=', now()->subMinutes(15))->exists()) {
            throw new FalhaNoSistema('Já há uma exclusão em andamento nesta empresa.');
        }

        Exclusao::query()->where('empresa_id', $empresa->id)->whereIn('situacao', ['falhou', 'em_andamento'])
            ->update(['situacao' => 'substituida', 'terminada_em' => now()]);

        $descricao = $alvo === null
            ? "Excluir a empresa {$empresa->nome} (código {$empresa->codigo})"
            : 'Tirar '.self::nome($alvo)." de {$empresa->nome}";

        return Exclusao::query()->create([
            'empresa_id' => $empresa->id,
            'contratacao_id' => $alvo?->id,
            'usuario_id' => $usuario?->id,
            'alvo' => $alvo === null ? 'empresa' : 'contratacao',
            'descricao' => $descricao,
            'situacao' => 'em_andamento',
            'passos' => self::passos($empresa, $alvo),
        ]);
    }

    /** Recomeça do passo que parou (os feitos não se repetem). */
    public static function recomecar(Exclusao $exclusao): void
    {
        $passos = array_map(fn (array $p) => $p['situacao'] === SituacaoDoPasso::Feito->value ? $p : [...$p, 'situacao' => SituacaoDoPasso::Pendente->value, 'mensagem' => null, 'em' => null], $exclusao->passos);
        $exclusao->update(['situacao' => 'em_andamento', 'terminada_em' => null, 'passos' => $passos]);
    }

    public function executar(Exclusao $exclusao): void
    {
        $exclusao->loadMissing(['empresa', 'usuario']);
        $empresa = $exclusao->empresa;
        $autor = $exclusao->usuario;

        if ($empresa === null) {
            $exclusao->update(['situacao' => 'feita', 'terminada_em' => now()]);

            return;
        }

        Registros::registrar('exclusao.iniciada', "Começou: {$exclusao->descricao}.", $empresa, ['exclusao' => $exclusao->id], $autor);

        foreach ($exclusao->passos as $passo) {
            if ($passo['situacao'] === SituacaoDoPasso::Feito->value) {
                continue;
            }

            $exclusao->marcarPasso($passo['chave'], SituacaoDoPasso::EmAndamento);

            try {
                $c = Contratacao::query()->with(['sistema', 'empresa', 'dentroDe.sistema'])->find($passo['contratacao_id'])
                    ?? throw new FalhaNoSistema('A contratação deste passo não existe mais no Ecossistema.');
                $mensagem = $this->passo($passo['tipo'], $c);
            } catch (Throwable $e) {
                $mensagem = $e instanceof FalhaNoSistema ? $e->getMessage() : 'Erro inesperado: '.class_basename($e).'.';

                if (! $e instanceof FalhaNoSistema) {
                    report($e);
                }

                $exclusao->marcarPasso($passo['chave'], SituacaoDoPasso::Falhou, $mensagem);
                $exclusao->update(['situacao' => 'falhou', 'terminada_em' => now()]);
                Registros::registrar('exclusao.falhou', "{$exclusao->descricao}: parou em \"{$passo['nome']}\": {$mensagem} Nada mais foi apagado; dá para tentar de novo.", $empresa, ['exclusao' => $exclusao->id, 'passo' => $passo['chave']], $autor);

                return;
            }

            $exclusao->marcarPasso($passo['chave'], SituacaoDoPasso::Feito, $mensagem);
            Registros::registrar('exclusao.passo_feito', "{$exclusao->descricao}: {$passo['nome']}. {$mensagem}", $empresa, ['exclusao' => $exclusao->id, 'passo' => $passo['chave']], $autor);
        }

        $this->terminar($exclusao, $empresa, $autor);
    }

    /** Todos os sistemas confirmaram: só agora some do Ecossistema. */
    private function terminar(Exclusao $exclusao, Empresa $empresa, ?Usuario $autor): void
    {
        $exclusao->update(['situacao' => 'feita', 'terminada_em' => now()]);

        if ($exclusao->alvo === 'empresa') {
            $empresa->delete();
            Registros::registrar('empresa.excluida', "Excluiu a empresa {$empresa->nome} (código {$empresa->codigo}): apagada em cada sistema e no Ecossistema.", null, ['codigo' => $empresa->codigo, 'exclusao' => $exclusao->id], $autor);

            return;
        }

        $alvo = Contratacao::query()->with(['sistema', 'dentroDe.sistema'])->find($exclusao->contratacao_id);

        if ($alvo !== null) {
            $nome = self::nome($alvo);
            $alvo->delete();
            Registros::registrar('empresa.sistema_retirado', "Tirou {$nome} de {$empresa->nome}: apagado em cada sistema e no Ecossistema.", $empresa, ['sistema' => $alvo->sistema->codigo, 'exclusao' => $exclusao->id], $autor);
        }
    }

    /** Faz um passo e devolve a mensagem para a tela. */
    private function passo(string $tipo, Contratacao $c): string
    {
        if ($tipo === 'servico') {
            $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Serviço sem o sistema onde roda.');
            $codigo = $c->sistema->codigo;
            $nomes = [$this->pedir(ClienteDoSistema::para($hospedeiro->sistema), "empresas/{$hospedeiro->identificador}/servicos/{$codigo}/exclusao", (string) $hospedeiro->identificador, $hospedeiro->sistema->nome)];

            foreach (self::subsistemasAtivados($hospedeiro) as $sub) {
                $nomes[] = $this->pedir(ClienteDoSistema::para($sub->sistema), "empresas/{$sub->identificador}/servicos/{$codigo}/exclusao", (string) $sub->identificador, $sub->sistema->nome);
            }

            $c->update(['ligado' => false, 'situacao_da_ativacao' => SituacaoDaAtivacao::NaoAtivada, 'ativada_em' => null, 'mudou_em' => now()]);

            return implode(' ', $nomes);
        }

        if ($tipo === 'conexao') {
            $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');

            try {
                ClienteDoSistema::para($hospedeiro->sistema)->delete("empresas/{$hospedeiro->identificador}/{$c->sistema->codigo}");
            } catch (FalhaNoSistema $e) {
                if ($e->status !== 404) {
                    throw $e;
                }

                return "{$hospedeiro->sistema->nome} já não tinha a empresa.";
            }

            return "{$hospedeiro->sistema->nome} apagou a conexão com {$c->sistema->nome}.";
        }

        $mensagem = $this->pedir(ClienteDoSistema::para($c->sistema), "empresas/{$c->identificador}/exclusao", (string) $c->identificador, $c->sistema->nome);
        // A empresa não existe mais lá: a contratação volta a "não ativada" (sem credenciais).
        $c->update(['situacao_da_ativacao' => SituacaoDaAtivacao::NaoAtivada, 'ativada_em' => null, 'credenciais' => null]);

        return $mensagem;
    }

    /** O POST .../exclusao com a confirmação; 404 = já excluída. */
    private function pedir(ClienteDoSistema $cliente, string $caminho, string $identificador, string $nome): string
    {
        try {
            $resposta = $cliente->post($caminho, ['confirmar' => $identificador]);
        } catch (FalhaNoSistema $e) {
            if ($e->status === 404) {
                return "{$nome}: já não estava lá.";
            }

            throw $e;
        }

        if (($resposta['excluida'] ?? false) !== true) {
            throw new FalhaNoSistema("{$nome} respondeu sem confirmar a exclusão.");
        }

        return "{$nome} confirmou.";
    }

    public static function nome(Contratacao $c): string
    {
        return $c->dentroDe !== null ? "{$c->sistema->nome} em {$c->dentroDe->sistema->nome}" : $c->sistema->nome;
    }
}
