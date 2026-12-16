<?php

namespace App\Support\Importacao;

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDaEmpresa;
use App\Models\Contratacao;
use App\Models\DivergenciaDaImportacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Importacao;
use App\Models\Sistema;
use App\Models\Usuario;
use App\Support\Cadastros\Identificador;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\FalhaNoSistema;
use App\Support\Registros\Registros;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * A importação das empresas que já estão nos sistemas (GET empresas de cada um), repetível:
 *
 * - cada empresa de um sistema principal vira (ou casa com) uma empresa do Ecossistema, com a
 *   contratação daquele sistema (identificador = o que o sistema usa) e os serviços ligados;
 * - a conexão de um subsistema dentro dela (subsistemas.{codigo} no sistema hospedeiro) vira a
 *   contratação do subsistema dentro do sistema (identificador = o da empresa no subsistema);
 * - a empresa do subsistema que não é de nenhuma empresa do hospedeiro vira empresa com o
 *   subsistema como sistema principal (se ele é Sistema);
 * - nada duplica: casa pela contratação (sistema + identificador) e, sem ela, pelo nome
 *   (normalizado) de uma empresa já cadastrada sem identificador naquele sistema (o casamento
 *   pelo nome vai para as divergências, para conferir);
 * - toda contratação importada fica "ligada do jeito antigo" até ser ativada pelo Ecossistema.
 *
 * Roda tudo numa transação: na prévia, desfaz no fim (mostra exatamente o que gravaria).
 */
class Importador
{
    /** @var array<string, Sistema> */
    private array $sistemas = [];

    /** @var array<string, array<string, array<string, mixed>>> por código de sistema e identificador */
    private array $porSistema = [];

    /** @var list<array{tipo: string, descricao: string}> */
    private array $acoes = [];

    /** @var array<string, array{chave: string, tipo: string, sistema: string|null, identificador: string|null, empresa_id: int|null, descricao: string}> */
    private array $divergencias = [];

    /** @var array<string, int> */
    private array $contagens = [];

    private bool $gravar = false;

    private ?Usuario $autor = null;

    /**
     * O que cada sistema com API responde em GET empresas.
     *
     * @return array<string, array{ok: bool, mensagem?: string, empresas?: list<array<string, mixed>>}>
     */
    public static function buscar(): array
    {
        $respostas = [];
        $sistemas = Sistema::query()->where(fn ($q) => $q->where('e_sistema', true)->orWhere('e_subsistema', true))->orderBy('id')->get();

        foreach ($sistemas as $sistema) {
            try {
                $dados = ClienteDoSistema::para($sistema)->get('empresas');
                $empresas = is_array($dados['empresas'] ?? null) ? array_values(array_filter($dados['empresas'], 'is_array')) : null;

                $respostas[$sistema->codigo] = $empresas === null
                    ? ['ok' => false, 'mensagem' => "{$sistema->nome} respondeu sem a lista de empresas."]
                    : ['ok' => true, 'empresas' => $empresas];
            } catch (FalhaNoSistema $e) {
                $respostas[$sistema->codigo] = ['ok' => false, 'mensagem' => $e->getMessage()];
            }
        }

        return $respostas;
    }

    /**
     * Monta o plano e, com $gravar, grava. Sem gravar, nada muda no banco.
     *
     * @param  array<string, array{ok: bool, mensagem?: string, empresas?: list<array<string, mixed>>}>  $respostas
     * @return array{acoes: list<array{tipo: string, descricao: string}>, divergencias: list<array<string, mixed>>, contagens: array<string, int>}
     */
    public function executar(array $respostas, bool $gravar, ?Usuario $autor = null, ?Importacao $importacao = null): array
    {
        $this->gravar = $gravar;
        $this->autor = $autor;
        $this->acoes = [];
        $this->divergencias = [];
        $this->porSistema = [];
        $this->contagens = ['empresas_novas' => 0, 'contratacoes_novas' => 0, 'ja_existem' => 0, 'atualizadas' => 0, 'sistemas_lidos' => 0, 'sistemas_sem_resposta' => 0];
        $this->sistemas = Sistema::query()->get()->keyBy('codigo')->all();

        DB::beginTransaction();

        try {
            $this->ler($respostas);
            $reivindicadas = $this->reivindicadas();
            $this->principais($reivindicadas);
            $this->subsistemas();

            $plano = [
                'acoes' => $this->acoes,
                'divergencias' => array_values($this->divergencias),
                'contagens' => [...$this->contagens, 'divergencias' => count($this->divergencias)],
            ];

            if ($gravar) {
                $this->guardarDivergencias($importacao);
                Registros::registrar('importacao.gravada', 'Importou as empresas dos sistemas: '.$this->resumo($plano['contagens']).'.', $importacao, $plano['contagens'], $autor);
                DB::commit();
            } else {
                DB::rollBack();
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $plano;
    }

    /** @param  array<string, int>  $contagens */
    public function resumo(array $contagens): string
    {
        return "{$contagens['empresas_novas']} empresa(s) nova(s), {$contagens['contratacoes_novas']} ligação(ões) nova(s), {$contagens['ja_existem']} já existia(m), {$contagens['atualizadas']} atualizada(s), ".($contagens['divergencias'] ?? count($this->divergencias)).' divergência(s)';
    }

    public static function normalizar(string $nome): string
    {
        return (string) preg_replace('/\s+/', ' ', Str::lower(trim(Str::ascii($nome))));
    }

    /** @param  array<string, array{ok: bool, mensagem?: string, empresas?: list<array<string, mixed>>}>  $respostas */
    private function ler(array $respostas): void
    {
        foreach ($respostas as $codigo => $resposta) {
            $nome = isset($this->sistemas[$codigo]) ? $this->sistemas[$codigo]->nome : $codigo;

            if (! $resposta['ok']) {
                $this->contagens['sistemas_sem_resposta']++;
                $this->divergencia('sem_resposta', $codigo, null, null, "{$nome} não respondeu: ".($resposta['mensagem'] ?? 'sem detalhe').' As empresas dele ficaram de fora desta importação.');

                continue;
            }

            $this->contagens['sistemas_lidos']++;
            $this->porSistema[$codigo] = [];

            foreach ($resposta['empresas'] ?? [] as $e) {
                $id = is_string($e['identificador'] ?? null) ? $e['identificador'] : null;

                if ($id === null || $id === '') {
                    continue;
                }

                if (isset($this->porSistema[$codigo][$id])) {
                    $this->divergencia('identificador_repetido', $codigo, $id, null, "{$nome} mandou duas empresas com o identificador {$id}: só a primeira entrou.");

                    continue;
                }

                $this->porSistema[$codigo][$id] = $e;
            }
        }
    }

    /**
     * As empresas de um subsistema que são de alguma empresa do hospedeiro (pela conexão).
     *
     * @return array<string, array<string, array{0: string, 1: string}>>
     */
    private function reivindicadas(): array
    {
        $reivindicadas = [];

        foreach ($this->porSistema as $hospedeiro => $empresas) {
            foreach ($empresas as $id => $e) {
                foreach ($this->subsistemasDe($e) as $sub => $info) {
                    $empresaNoSub = is_string($info['empresa'] ?? null) ? $info['empresa'] : null;

                    if ($empresaNoSub !== null && $empresaNoSub !== '') {
                        $reivindicadas[$sub][$this->empresaNoSubsistema((string) $sub, (string) $hospedeiro, $empresaNoSub)] = [$hospedeiro, (string) $id];
                    }
                }
            }
        }

        return $reivindicadas;
    }

    /** @param  array<string, array<string, array{0: string, 1: string}>>  $reivindicadas */
    private function principais(array $reivindicadas): void
    {
        foreach ($this->porSistema as $codigo => $empresas) {
            $sistema = $this->sistemas[$codigo] ?? null;

            if ($sistema === null) {
                continue;
            }

            foreach ($empresas as $id => $e) {
                $id = (string) $id;
                $this->conferirLigacoes($sistema, $id, $e, $reivindicadas);

                if (isset($reivindicadas[$codigo][$id])) {
                    continue;
                }

                if (! $sistema->e_sistema) {
                    $this->divergencia('sem_sistema_principal', $codigo, $id, null, "{$sistema->nome} tem a empresa {$this->nomeDe($e)} ({$id}), que não está ligada a nenhum sistema: ficou de fora.");

                    continue;
                }

                $empresa = $this->acharOuCriar($sistema, $id, $e);
                $principal = $this->contratacao($empresa, $sistema, null, $id, $e, true);

                if ($principal === null) {
                    continue;
                }

                foreach ($this->servicosDe($e) as $servico => $ligado) {
                    if ($ligado !== true) {
                        continue;
                    }

                    $doServico = $this->sistemas[$servico] ?? null;

                    if ($doServico === null || ! $doServico->e_servico) {
                        $this->divergencia('servico_desconhecido', $codigo, $id, $empresa->id, "{$sistema->nome} diz que {$empresa->nome} tem o serviço \"{$servico}\", que não está cadastrado como Serviço.");

                        continue;
                    }

                    $this->contratacao($empresa, $doServico, $principal, null, [], true);
                }
            }
        }
    }

    private function subsistemas(): void
    {
        foreach ($this->porSistema as $codigoDoHospedeiro => $empresas) {
            $hospedeiro = $this->sistemas[$codigoDoHospedeiro] ?? null;

            if ($hospedeiro === null) {
                continue;
            }

            foreach ($empresas as $id => $e) {
                $id = (string) $id;

                foreach ($this->subsistemasDe($e) as $codigoDoSub => $info) {
                    if (($info['ligado'] ?? true) === false) {
                        continue;
                    }

                    $sub = $this->sistemas[$codigoDoSub] ?? null;

                    if ($sub === null) {
                        $this->divergencia('sistema_desconhecido', $codigoDoHospedeiro, $id, null, "{$hospedeiro->nome}: {$this->nomeDe($e)} tem a conexão de \"{$codigoDoSub}\", que não está cadastrado em Sistemas.");

                        continue;
                    }

                    $empresaNoSub = is_string($info['empresa'] ?? null) && $info['empresa'] !== '' ? $info['empresa'] : null;
                    $principal = Contratacao::query()->with('empresa')->where('sistema_id', $hospedeiro->id)->where('identificador', $id)->whereNull('dentro_de_id')->first();

                    if ($principal === null) {
                        continue;
                    }

                    if ($empresaNoSub === null) {
                        $this->divergencia('conexao_sem_empresa', $codigoDoHospedeiro, $id, $principal->empresa_id, "{$hospedeiro->nome}: {$principal->empresa->nome} tem a conexão de {$sub->nome} sem dizer a empresa no {$sub->nome}.");

                        continue;
                    }

                    $empresaNoSub = $this->empresaNoSubsistema($codigoDoSub, $codigoDoHospedeiro, $empresaNoSub);
                    $doSub = $this->porSistema[$codigoDoSub][$empresaNoSub] ?? null;

                    if (isset($this->porSistema[$codigoDoSub]) && $doSub === null) {
                        $this->divergencia('conexao_sem_empresa', $codigoDoHospedeiro, $id, $principal->empresa_id, "{$hospedeiro->nome}: {$principal->empresa->nome} tem a conexão de {$sub->nome} para a empresa {$empresaNoSub}, que o {$sub->nome} não tem.");
                    }

                    if ($doSub !== null && self::normalizar($this->nomeDe($doSub)) !== self::normalizar($this->nomeDe($e))) {
                        $this->divergencia('nome_diferente', $codigoDoSub, $empresaNoSub, $principal->empresa_id, "Nome diferente: \"{$this->nomeDe($e)}\" no {$hospedeiro->nome} e \"{$this->nomeDe($doSub)}\" no {$sub->nome} ({$empresaNoSub}).");
                    }

                    $ativa = ($info['ativa'] ?? true) !== false;

                    if (! $ativa) {
                        $this->divergencia('conexao_inativa', $codigoDoHospedeiro, $id, $principal->empresa_id, "{$hospedeiro->nome}: a conexão de {$sub->nome} de {$principal->empresa->nome} está inativa (entrou desligada).");
                    }

                    $this->contratacao($principal->empresa, $sub, $principal, $empresaNoSub, $doSub ?? [], $ativa);
                }
            }
        }
    }

    /**
     * A empresa do subsistema que a conexão do hospedeiro aponta. A conexão guarda o identificador
     * que o subsistema usa para o hospedeiro (o identificador externo da ligação), que pode ser
     * diferente do identificador da empresa no subsistema: vale a empresa com esse identificador
     * externo numa ligação (primeiro a que é com o próprio hospedeiro); sem nenhuma, o próprio
     * identificador.
     */
    private function empresaNoSubsistema(string $sub, string $hospedeiro, string $externo): string
    {
        $empresas = $this->porSistema[$sub] ?? [];

        if (isset($empresas[$externo])) {
            return $externo;
        }

        $achada = null;

        foreach ($empresas as $id => $e) {
            foreach (is_array($e['ligacoes'] ?? null) ? $e['ligacoes'] : [] as $ligacao) {
                if (! is_array($ligacao) || ($ligacao['identificador_externo'] ?? null) !== $externo) {
                    continue;
                }

                if (($ligacao['sistema'] ?? null) === $hospedeiro) {
                    return (string) $id;
                }

                $achada ??= (string) $id;
            }
        }

        return $achada ?? $externo;
    }

    /**
     * As ligações que a empresa do subsistema informa (o lado dele): a que aponta para uma
     * empresa que o outro sistema não tem vira divergência.
     *
     * @param  array<string, mixed>  $e
     * @param  array<string, array<string, array{0: string, 1: string}>>  $reivindicadas
     */
    private function conferirLigacoes(Sistema $sistema, string $id, array $e, array $reivindicadas): void
    {
        $ligacoes = is_array($e['ligacoes'] ?? null) ? $e['ligacoes'] : [];

        foreach ($ligacoes as $ligacao) {
            if (! is_array($ligacao) || ! is_string($ligacao['sistema'] ?? null) || ! is_string($ligacao['identificador_externo'] ?? null)) {
                continue;
            }

            $outro = $ligacao['sistema'];
            $externo = $ligacao['identificador_externo'];
            $nomeDoOutro = isset($this->sistemas[$outro]) ? $this->sistemas[$outro]->nome : $outro;

            if (! isset($this->sistemas[$outro])) {
                $this->divergencia('sistema_desconhecido', $sistema->codigo, $id, null, "{$sistema->nome}: {$this->nomeDe($e)} está ligada a \"{$outro}\", que não está cadastrado em Sistemas.");
            } elseif (isset($this->porSistema[$outro]) && ($reivindicadas[$sistema->codigo][$id][0] ?? null) !== $outro) {
                // O identificador externo é a chave combinada dos dois lados (a conexão do outro
                // sistema guarda a mesma): sem conexão de volta, ou o outro tem a empresa com esse
                // identificador e não se ligou, ou não a tem.
                isset($this->porSistema[$outro][$externo])
                    ? $this->divergencia('ligacao_de_um_lado', $sistema->codigo, $id, null, "{$sistema->nome}: {$this->nomeDe($e)} ({$id}) está ligada a {$nomeDoOutro} {$externo}, mas lá não há a conexão de volta.")
                    : $this->divergencia('ligacao_sem_empresa', $sistema->codigo, $id, null, "{$sistema->nome}: {$this->nomeDe($e)} ({$id}) está ligada a {$nomeDoOutro} {$externo}, que nenhuma empresa do {$nomeDoOutro} usa na conexão.");
            }

            if (($ligacao['ativa'] ?? true) === false) {
                $this->divergencia('conexao_inativa', $sistema->codigo, $id, null, "{$sistema->nome}: a ligação de {$this->nomeDe($e)} com {$nomeDoOutro} {$externo} está inativa.");
            }
        }
    }

    /** @param  array<string, mixed>  $e */
    private function acharOuCriar(Sistema $sistema, string $id, array $e): Empresa
    {
        $nome = $this->nomeDe($e);
        $existente = Contratacao::query()->with('empresa')->where('sistema_id', $sistema->id)->where('identificador', $id)->first();

        if ($existente !== null) {
            if (self::normalizar($existente->empresa->nome) !== self::normalizar($nome)) {
                $this->divergencia('nome_diferente', $sistema->codigo, $id, $existente->empresa_id, "Nome diferente: \"{$existente->empresa->nome}\" no Ecossistema e \"{$nome}\" no {$sistema->nome} ({$id}).");
            }

            return $existente->empresa;
        }

        $normalizado = self::normalizar($nome);
        $peloNome = Empresa::query()->whereDoesntHave('contratacoes', fn ($q) => $q->where('sistema_id', $sistema->id)->whereNotNull('identificador'))
            ->orderBy('id')->get()->first(fn (Empresa $x) => self::normalizar($x->nome) === $normalizado);

        if ($peloNome !== null) {
            $this->divergencia('casada_pelo_nome', $sistema->codigo, $id, $peloNome->id, "{$sistema->nome} {$id} foi casada pelo nome com a empresa {$peloNome->codigo} ({$peloNome->nome}), que não tinha identificador no {$sistema->nome}. Confira se é a mesma.");

            return $peloNome;
        }

        $grupo = is_string($e['grupo'] ?? null) && trim($e['grupo']) !== '' ? GrupoDeEmpresas::query()->firstOrCreate(['nome' => mb_substr(trim($e['grupo']), 0, 120)]) : null;
        $suspensa = ($e['situacao'] ?? null) === 'suspensa';
        $uf = is_string($e['uf'] ?? null) && preg_match('/^[A-Za-z]{2}$/', $e['uf']) ? Str::upper($e['uf']) : null;

        $empresa = Empresa::criarComCodigo([
            'nome' => mb_substr($nome, 0, 120),
            'documento' => is_string($e['documento'] ?? null) ? mb_substr($e['documento'], 0, 20) : null,
            'email' => is_string($e['email'] ?? null) && filter_var($e['email'], FILTER_VALIDATE_EMAIL) ? $e['email'] : null,
            'cidade' => is_string($e['cidade'] ?? null) ? mb_substr($e['cidade'], 0, 80) : null,
            'uf' => $uf,
            'grupo_id' => $grupo?->id,
            'situacao' => $suspensa ? SituacaoDaEmpresa::Suspensa : SituacaoDaEmpresa::Ativa,
            'suspensa_em' => $suspensa ? now() : null,
            'motivo_da_suspensao' => $suspensa ? "Suspensa no {$sistema->nome} (importação)." : null,
        ]);

        $this->contagens['empresas_novas']++;
        $this->acao('criar_empresa', "Cria a empresa {$empresa->codigo} {$empresa->nome}".($grupo ? " (grupo {$grupo->nome})" : '')." a partir de {$sistema->nome} {$id}.");

        if ($this->gravar) {
            Registros::registrar('importacao.empresa_criada', "Importação: cadastrou a empresa {$empresa->nome} (código {$empresa->codigo}) a partir de {$sistema->nome} {$id}.", $empresa, ['sistema' => $sistema->codigo, 'identificador' => $id], $this->autor);
        }

        return $empresa;
    }

    /**
     * A contratação importada (ligada do jeito antigo), ou a que já existe.
     *
     * @param  array<string, mixed>  $e
     */
    private function contratacao(Empresa $empresa, Sistema $sistema, ?Contratacao $dentroDe, ?string $identificador, array $e, bool $ligado): ?Contratacao
    {
        $onde = $dentroDe !== null ? "{$sistema->nome} dentro de {$dentroDe->sistema->nome}" : $sistema->nome;
        $existente = Contratacao::query()->where('empresa_id', $empresa->id)->where('sistema_id', $sistema->id)
            ->where('dentro_de_id', $dentroDe?->id)->first();

        if ($existente !== null) {
            if ($identificador === null || $existente->identificador === $identificador) {
                $this->contagens['ja_existem']++;
                $this->acao('ja_existe', "{$empresa->nome} já tem {$onde}".($identificador ? " ({$identificador})" : '').'.');

                return $existente;
            }

            if ($existente->identificador === null || $existente->situacao_da_ativacao === SituacaoDaAtivacao::NaoAtivada) {
                if (Identificador::emUso($identificador, $sistema->id, $existente->id)) {
                    $this->divergencia('identificador_repetido', $sistema->codigo, $identificador, $empresa->id, "O identificador {$identificador} no {$sistema->nome} já é de outra empresa no Ecossistema: {$empresa->nome} ficou sem ele.");

                    return $existente;
                }

                $existente->update(['identificador' => $identificador, 'situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);
                $this->contagens['atualizadas']++;
                $this->acao('atualizar', "{$empresa->nome}: {$onde} passa a usar o identificador {$identificador} (ligada do jeito antigo).");

                if ($this->gravar) {
                    Registros::registrar('importacao.contratacao_atualizada', "Importação: {$onde} de {$empresa->nome} passou a usar o identificador {$identificador}.", $empresa, ['sistema' => $sistema->codigo, 'identificador' => $identificador], $this->autor);
                }

                return $existente;
            }

            $this->divergencia('identificador_diferente', $sistema->codigo, $identificador, $empresa->id, "{$empresa->nome} já tem {$onde} com o identificador {$existente->identificador} no Ecossistema; o sistema tem {$identificador}.");

            return $existente;
        }

        if ($identificador !== null && Identificador::emUso($identificador, $sistema->id)) {
            $this->divergencia('identificador_repetido', $sistema->codigo, $identificador, $empresa->id, "O identificador {$identificador} no {$sistema->nome} já é de outra empresa no Ecossistema: {$empresa->nome} não ganhou {$onde}.");

            return null;
        }

        $nova = Contratacao::query()->create([
            'empresa_id' => $empresa->id,
            'sistema_id' => $sistema->id,
            'dentro_de_id' => $dentroDe?->id,
            'identificador' => $identificador,
            'ligado' => $ligado,
            'modulos' => $this->modulosDesligados($sistema, $e),
            'demonstracao' => ($e['demonstracao'] ?? false) === true,
            'situacao_da_ativacao' => SituacaoDaAtivacao::Antiga,
            'mudou_em' => now(),
        ]);
        $nova->setRelation('sistema', $sistema);

        $this->contagens['contratacoes_novas']++;
        $this->acao('ligar', "Liga {$onde} em {$empresa->nome}".($identificador ? " ({$identificador})" : '').($ligado ? '' : ', desligado').'.');

        if ($this->gravar) {
            Registros::registrar('importacao.contratacao_criada', "Importação: ligou {$onde} em {$empresa->nome}".($identificador ? " ({$identificador})" : '').' (do jeito antigo).', $empresa, ['sistema' => $sistema->codigo, 'identificador' => $identificador], $this->autor);
        }

        return $nova;
    }

    /**
     * @param  array<string, mixed>  $e
     * @return array<string, bool>
     */
    private function modulosDesligados(Sistema $sistema, array $e): array
    {
        $modulos = is_array($e['modulos'] ?? null) ? $e['modulos'] : [];
        $chaves = $sistema->modulos()->pluck('chave')->all();
        $desligados = [];

        foreach ($modulos as $chave => $ligado) {
            if ($ligado === false && in_array($chave, $chaves, true)) {
                $desligados[(string) $chave] = false;
            }
        }

        return $desligados;
    }

    /**
     * @param  array<string, mixed>  $e
     * @return array<string, array<string, mixed>>
     */
    private function subsistemasDe(array $e): array
    {
        $subsistemas = is_array($e['subsistemas'] ?? null) ? $e['subsistemas'] : [];

        return array_filter($subsistemas, 'is_array');
    }

    /**
     * @param  array<string, mixed>  $e
     * @return array<string, mixed>
     */
    private function servicosDe(array $e): array
    {
        return is_array($e['servicos'] ?? null) ? $e['servicos'] : [];
    }

    /** @param  array<string, mixed>  $e */
    private function nomeDe(array $e): string
    {
        return is_string($e['nome'] ?? null) && trim($e['nome']) !== '' ? trim($e['nome']) : (string) ($e['identificador'] ?? '?');
    }

    private function acao(string $tipo, string $descricao): void
    {
        $this->acoes[] = ['tipo' => $tipo, 'descricao' => $descricao];
    }

    private function divergencia(string $tipo, ?string $sistema, ?string $identificador, ?int $empresaId, string $descricao): void
    {
        $chave = sha1(implode('|', [$tipo, $sistema ?? '', $identificador ?? '', $descricao]));
        $this->divergencias[$chave] = [
            'chave' => $chave,
            'tipo' => $tipo,
            'sistema' => $sistema,
            'identificador' => $identificador,
            'empresa_id' => $empresaId,
            'descricao' => $descricao,
        ];
    }

    private function guardarDivergencias(?Importacao $importacao): void
    {
        foreach ($this->divergencias as $d) {
            $aberta = DivergenciaDaImportacao::query()->where('chave', $d['chave'])->whereNull('conferida_em')->first();
            $empresaId = $d['empresa_id'] !== null && Empresa::query()->whereKey($d['empresa_id'])->exists() ? $d['empresa_id'] : null;

            if ($aberta !== null) {
                $aberta->update(['importacao_id' => $importacao?->id, 'vista_em' => now(), 'empresa_id' => $empresaId]);

                continue;
            }

            // A já conferida que aparece de novo continua conferida (não volta para a lista).
            if (DivergenciaDaImportacao::query()->where('chave', $d['chave'])->exists()) {
                continue;
            }

            DivergenciaDaImportacao::query()->create([...$d, 'empresa_id' => $empresaId, 'importacao_id' => $importacao?->id, 'vista_em' => now()]);
        }
    }

    /**
     * Uma importação inteira: busca, monta o plano e guarda (prévia ou gravada).
     *
     * @param  array<string, array{ok: bool, mensagem?: string, empresas?: list<array<string, mixed>>}>|null  $respostas
     */
    public function previa(?array $respostas, ?Usuario $autor, string $quem): Importacao
    {
        $respostas ??= self::buscar();
        $plano = $this->executar($respostas, false, $autor);

        return Importacao::query()->create([
            'usuario_id' => $autor?->id,
            'quem' => $quem,
            'situacao' => 'previa',
            'respostas' => $respostas,
            'plano' => $plano,
            'contagens' => $plano['contagens'],
        ]);
    }

    /** Grava a prévia (com as mesmas respostas que foram mostradas). */
    public function gravar(Importacao $importacao, ?Usuario $autor): Importacao
    {
        /** @var array<string, array{ok: bool, mensagem?: string, empresas?: list<array<string, mixed>>}> $respostas */
        $respostas = $importacao->respostas;
        $plano = $this->executar($respostas, true, $autor, $importacao);
        $importacao->update(['situacao' => 'gravada', 'plano' => $plano, 'contagens' => $plano['contagens'], 'gravada_em' => now()]);

        return $importacao;
    }
}
