<?php

namespace App\Support\Integracao;

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDoPasso;
use App\Models\Contratacao;
use App\Models\ConversaoDeDemonstracao;
use App\Models\Exclusao;
use App\Models\Usuario;
use App\Support\Registros\Registros;
use Illuminate\Support\Collection;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Converter e desconverter em demonstração um sistema contratado já ativado (ou ligado do jeito
 * antigo), com os subsistemas ativados dentro dele (os serviços acompanham o sistema onde rodam).
 * Cada sistema expõe, na API do Ecossistema:
 *
 * - PUT empresas/{identificador}/demonstracao `{demonstracao}`: liga ou desliga a marca (a faixa,
 *   a marca-d'água e nada enviado de verdade), sem adotar a empresa ligada do jeito antigo;
 * - POST empresas/{identificador}/demonstracao/base: insere a base de demonstração junto com o
 *   que a empresa tem (só com a demonstração ligada);
 * - GET e POST empresas/{identificador}/zeramento: o que zerar apaga, e zerar (a empresa fica como
 *   nova; os administradores ficam);
 * - GET empresas/{identificador}/demonstracao: a marca e a última tarefa longa (a base e o zerar
 *   podem rodar depois da resposta; o passo espera a tarefa terminar).
 *
 * A ordem: para converter, primeiro a marca em cada sistema (dali em diante nada sai de verdade) e
 * depois a base; para tirar, primeiro zerar (ainda sem enviar nada) e por último desligar a marca.
 * A contratação acompanha cada sistema na hora (o selo "Demonstração"). Se um passo falha, para
 * ali (nada se desfaz) e "Tentar de novo" continua do passo que parou.
 */
class Conversor
{
    /**
     * O sistema principal e os subsistemas dentro dele que já existem no sistema (ativados ou
     * ligados do jeito antigo).
     *
     * @return Collection<int, Contratacao>
     */
    public static function alvos(Contratacao $principal): Collection
    {
        $principal->loadMissing(['sistema', 'empresa']);
        $dentro = Contratacao::query()->with(['sistema', 'empresa', 'dentroDe.sistema'])->where('dentro_de_id', $principal->id)->get()
            ->filter(fn (Contratacao $c) => $c->eSubsistema() && $c->identificador !== null && self::existeNoSistema($c))
            ->sortBy(fn (Contratacao $c) => $c->sistema->nome)->values();

        return collect([$principal])->merge($dentro)->values();
    }

    private static function existeNoSistema(Contratacao $c): bool
    {
        return in_array($c->situacao_da_ativacao, [SituacaoDaAtivacao::Ativada, SituacaoDaAtivacao::Antiga], true);
    }

    /** Por que a contratação não pode ser convertida (ou tirada da demonstração) agora; null: pode. */
    public static function recusa(Contratacao $c): ?string
    {
        $c->loadMissing(['sistema', 'dentroDe']);

        if ($c->dentro_de_id !== null) {
            return 'O subsistema e os serviços acompanham o sistema onde rodam: converta o sistema principal.';
        }

        if (! self::existeNoSistema($c) || $c->identificador === null) {
            return 'Só depois da ativação (ou no sistema ligado do jeito antigo). Antes, use a caixa "Demonstração" e Salvar.';
        }

        if (! $c->sistema->temApi()) {
            return "Preencha o endereço e o segredo da API de {$c->sistema->nome}.";
        }

        $ids = self::alvos($c)->pluck('id');

        if (Contratacao::query()->whereIn('id', $ids)->where('situacao_da_ativacao', SituacaoDaAtivacao::EmAndamento->value)->exists()) {
            return 'Há uma ativação em andamento: espere terminar.';
        }

        if (Exclusao::query()->where('empresa_id', $c->empresa_id)->where('situacao', 'em_andamento')->where('updated_at', '>=', now()->subMinutes(15))->exists()) {
            return 'Há uma exclusão em andamento nesta empresa.';
        }

        if (ConversaoDeDemonstracao::query()->where('contratacao_id', $c->id)->where('situacao', 'em_andamento')->where('updated_at', '>=', now()->subMinutes(30))->exists()) {
            return 'Já há uma conversão em andamento neste sistema.';
        }

        return null;
    }

    /**
     * Os passos (todos pendentes), na ordem em que rodam.
     *
     * @return list<array{chave: string, tipo: string, contratacao_id: int, sistema: string, nome: string, situacao: string, mensagem: null, em: null}>
     */
    public static function passos(Contratacao $principal, string $sentido, string $opcao): array
    {
        $alvos = self::alvos($principal);
        $passos = [];

        if ($sentido === 'converter') {
            foreach ($alvos as $c) {
                $passos[] = self::novoPasso('ligar', $c, 'Ligar a demonstração em '.self::onde($c));
            }

            if ($opcao === 'com_base') {
                foreach ($alvos as $c) {
                    $passos[] = self::novoPasso('base', $c, 'Inserir a base de demonstração em '.self::onde($c));
                }
            }

            return $passos;
        }

        // Tirar: zerar primeiro (os subsistemas antes do hospedeiro), ainda sem enviar nada.
        if ($opcao === 'zerar') {
            foreach ($alvos->reverse() as $c) {
                $passos[] = self::novoPasso('zerar', $c, 'Zerar a base em '.self::onde($c));
            }
        }

        foreach ($alvos as $c) {
            $passos[] = self::novoPasso('desligar', $c, 'Desligar a demonstração em '.self::onde($c));
        }

        return $passos;
    }

    private static function onde(Contratacao $c): string
    {
        return $c->dentroDe !== null ? "{$c->sistema->nome} (dentro de {$c->dentroDe->sistema->nome})" : $c->sistema->nome;
    }

    /**
     * @return array{chave: string, tipo: string, contratacao_id: int, sistema: string, nome: string, situacao: string, mensagem: null, em: null}
     */
    private static function novoPasso(string $tipo, Contratacao $c, string $nome): array
    {
        return ['chave' => "{$tipo}-{$c->id}", 'tipo' => $tipo, 'contratacao_id' => $c->id, 'sistema' => $c->sistema->nome, 'nome' => $nome, 'situacao' => SituacaoDoPasso::Pendente->value, 'mensagem' => null, 'em' => null];
    }

    /**
     * O que a janela mostra: os sistemas que mudam e, ao tirar, o que zerar a base apagaria em cada
     * um (o GET .../zeramento; só contagens). Um sistema que não responde aparece com o erro.
     *
     * @return array{sistemas: list<string>, zeramento: list<array{chave: string, sistema: string, itens: list<array{descricao: string, quantidade: int|null}>, erro: string|null}>}
     */
    public static function previa(Contratacao $principal, string $sentido): array
    {
        $alvos = self::alvos($principal);
        $zeramento = [];

        if ($sentido === 'tirar') {
            foreach ($alvos->reverse() as $c) {
                $itens = [];
                $erro = null;

                try {
                    $resposta = ClienteDoSistema::para($c->sistema)->get("empresas/{$c->identificador}/zeramento");

                    foreach (is_array($resposta['itens'] ?? null) ? $resposta['itens'] : [] as $item) {
                        if (is_array($item) && is_string($item['descricao'] ?? null)) {
                            $itens[] = ['descricao' => $item['descricao'], 'quantidade' => is_int($item['quantidade'] ?? null) ? $item['quantidade'] : null];
                        }
                    }
                } catch (FalhaNoSistema $e) {
                    $erro = $e->getMessage();
                }

                $zeramento[] = ['chave' => "zerar-{$c->id}", 'sistema' => self::onde($c), 'itens' => $itens, 'erro' => $erro];
            }
        }

        return ['sistemas' => array_values($alvos->map(fn (Contratacao $c) => self::onde($c))->all()), 'zeramento' => $zeramento];
    }

    /** Cria a rodada (os passos pendentes). A anterior que parou fica substituída. */
    public static function preparar(Contratacao $principal, string $sentido, string $opcao, ?Usuario $usuario): ConversaoDeDemonstracao
    {
        ConversaoDeDemonstracao::query()->where('contratacao_id', $principal->id)->whereIn('situacao', ['falhou', 'em_andamento'])
            ->update(['situacao' => 'substituida', 'terminada_em' => now()]);

        $empresa = $principal->empresa;
        $descricao = $sentido === 'converter'
            ? "Converter {$principal->sistema->nome} de {$empresa->nome} em demonstração (".ConversaoDeDemonstracao::OPCOES[$opcao].')'
            : "Tirar {$principal->sistema->nome} de {$empresa->nome} da demonstração (".ConversaoDeDemonstracao::OPCOES[$opcao].')';

        return ConversaoDeDemonstracao::query()->create([
            'empresa_id' => $empresa->id,
            'contratacao_id' => $principal->id,
            'usuario_id' => $usuario?->id,
            'sentido' => $sentido,
            'opcao' => $opcao,
            'descricao' => $descricao,
            'situacao' => 'em_andamento',
            'passos' => self::passos($principal, $sentido, $opcao),
        ]);
    }

    /** Recomeça do passo que parou (os feitos não se repetem). */
    public static function recomecar(ConversaoDeDemonstracao $conversao): void
    {
        $passos = array_map(fn (array $p) => $p['situacao'] === SituacaoDoPasso::Feito->value ? $p : [...$p, 'situacao' => SituacaoDoPasso::Pendente->value, 'mensagem' => null, 'em' => null], $conversao->passos);
        $conversao->update(['situacao' => 'em_andamento', 'terminada_em' => null, 'passos' => $passos]);
    }

    public function executar(ConversaoDeDemonstracao $conversao): void
    {
        $conversao->loadMissing(['empresa', 'usuario']);
        $empresa = $conversao->empresa;
        $autor = $conversao->usuario;
        $detalhes = ['conversao' => $conversao->id, 'sentido' => $conversao->sentido, 'opcao' => $conversao->opcao];

        Registros::registrar('demonstracao.iniciada', "Começou: {$conversao->descricao}.", $empresa, $detalhes, $autor);

        foreach ($conversao->passos as $passo) {
            if ($passo['situacao'] === SituacaoDoPasso::Feito->value) {
                continue;
            }

            $conversao->marcarPasso($passo['chave'], SituacaoDoPasso::EmAndamento);

            try {
                $c = Contratacao::query()->with(['sistema', 'empresa', 'dentroDe.sistema'])->find($passo['contratacao_id'])
                    ?? throw new FalhaNoSistema('A contratação deste passo não existe mais no Ecossistema.');
                $mensagem = $this->passo($passo['tipo'], $c);
            } catch (Throwable $e) {
                $mensagem = $e instanceof FalhaNoSistema ? $e->getMessage() : 'Erro inesperado: '.class_basename($e).'.';

                if (! $e instanceof FalhaNoSistema) {
                    report($e);
                }

                $conversao->marcarPasso($passo['chave'], SituacaoDoPasso::Falhou, $mensagem);
                $conversao->update(['situacao' => 'falhou', 'terminada_em' => now()]);
                Registros::registrar('demonstracao.falhou', "{$conversao->descricao}: parou em \"{$passo['nome']}\": {$mensagem} O que já foi feito fica; dá para tentar de novo.", $empresa, [...$detalhes, 'passo' => $passo['chave']], $autor);

                return;
            }

            $conversao->marcarPasso($passo['chave'], SituacaoDoPasso::Feito, $mensagem);
            Registros::registrar('demonstracao.passo_feito', "{$conversao->descricao}: {$passo['nome']}. {$mensagem}", $empresa, [...$detalhes, 'passo' => $passo['chave']], $autor);
        }

        $conversao->update(['situacao' => 'feita', 'terminada_em' => now()]);
        Registros::registrar(
            $conversao->sentido === 'converter' ? 'demonstracao.convertida' : 'demonstracao.tirada',
            ($conversao->sentido === 'converter' ? 'Converteu em demonstração' : 'Tirou da demonstração').' '.$conversao->contratacao->sistema->nome." de {$empresa->nome}, ".ConversaoDeDemonstracao::OPCOES[$conversao->opcao].'.',
            $empresa,
            $detalhes,
            $autor,
        );
    }

    /** Faz um passo e devolve a mensagem para a tela. */
    private function passo(string $tipo, Contratacao $c): string
    {
        $cliente = ClienteDoSistema::para($c->sistema);
        $caminho = "empresas/{$c->identificador}";
        $nome = $c->sistema->nome;

        if ($tipo === 'ligar' || $tipo === 'desligar') {
            $ligada = $tipo === 'ligar';
            $resposta = $cliente->put("{$caminho}/demonstracao", ['demonstracao' => $ligada]);

            if (($resposta['demonstracao'] ?? null) !== $ligada) {
                throw new FalhaNoSistema("{$nome} respondeu sem ".($ligada ? 'ligar' : 'desligar').' a demonstração.');
            }

            // O selo acompanha na hora (e o próximo envio ao sistema já leva a marca certa).
            $c->update(['demonstracao' => $ligada]);

            return $ligada
                ? "{$nome} ligou a demonstração: a faixa e a marca aparecem, e nada é enviado de verdade."
                : "{$nome} desligou a demonstração: o WhatsApp e o e-mail voltam a ser enviados de verdade.";
        }

        $resposta = $tipo === 'base'
            ? $cliente->post("{$caminho}/demonstracao/base")
            : $cliente->post("{$caminho}/zeramento", ['confirmar' => (string) $c->identificador]);

        return $this->esperarTarefa($c, $tipo, $resposta);
    }

    /**
     * A base e o zerar podem rodar no sistema depois da resposta: consulta até a tarefa terminar
     * (ou falhar), com limite de tempo.
     *
     * @param  array<string, mixed>  $resposta
     */
    private function esperarTarefa(Contratacao $c, string $tipo, array $resposta): string
    {
        $nome = $c->sistema->nome;
        $limite = now()->addSeconds((int) config('services.ecossistema.espera_da_tarefa', 840));
        $intervalo = max(1, (int) config('services.ecossistema.intervalo_da_espera', 3));

        while (true) {
            $tarefa = is_array($resposta['tarefa'] ?? null) ? $resposta['tarefa'] : null;

            if ($tarefa === null || ($tarefa['tipo'] ?? null) !== $tipo) {
                throw new FalhaNoSistema("{$nome} respondeu sem a tarefa pedida.");
            }

            $mensagem = is_string($tarefa['mensagem'] ?? null) ? $tarefa['mensagem'] : '';

            if (($tarefa['situacao'] ?? null) === 'feita') {
                return $mensagem !== '' ? "{$nome}: {$mensagem}" : "{$nome} terminou.";
            }

            if (($tarefa['situacao'] ?? null) === 'falhou') {
                throw new FalhaNoSistema("{$nome}: ".($mensagem !== '' ? $mensagem : 'a tarefa parou.'));
            }

            if (now()->gte($limite)) {
                throw new FalhaNoSistema("{$nome} ainda não terminou. Tente de novo daqui a pouco (a tarefa continua lá e não se repete).");
            }

            Sleep::for($intervalo)->seconds();
            $resposta = ClienteDoSistema::para($c->sistema)->get("empresas/{$c->identificador}/demonstracao");
        }
    }
}
