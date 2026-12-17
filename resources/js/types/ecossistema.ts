/** Quem está logado no Ecossistema (a equipe da MarkCel). */
export type UsuarioLogado = {
    id: number;
    nome: string;
    email: string;
    papel: 'administrador' | 'suporte';
    /** Pode incluir, editar e excluir (o papel Suporte só consulta). */
    administrador: boolean;
};

export type Paginado<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type Opcao = { id: number; nome: string };

/** Uma entrada do grupo "Serviços" do menu (um item marcado como Serviço). */
export type ServicoNoMenu = { codigo: string; nome: string };

/** Um passo da ativação de uma contratação. */
export type PassoDaAtivacao = {
    chave: string;
    nome: string;
    situacao: 'pendente' | 'em_andamento' | 'feito' | 'falhou' | 'desfeito';
    rotulo: string;
    mensagem: string | null;
    em: string | null;
};

export type Ativacao = {
    id: number;
    situacao: 'em_andamento' | 'feita' | 'falhou';
    iniciadaEm: string;
    terminadaEm: string | null;
    passos: PassoDaAtivacao[];
};

export type SituacaoDaAtivacao =
    | 'nao_ativada'
    | 'antiga'
    | 'em_andamento'
    | 'ativada'
    | 'falhou';

export type ModuloNaContratacao = {
    chave: string;
    nome: string;
    descricao: string | null;
    ligado: boolean;
};

/** O que a empresa tem num sistema (ou dentro dele), como a tela mostra. */
export type ContratacaoNaTela = {
    id: number;
    ligado: boolean;
    mudouEm: string | null;
    identificador: string | null;
    sugestao: string | null;
    demonstracao: boolean;
    situacao: SituacaoDaAtivacao;
    situacaoRotulo: string;
    antesDaAtivacao: boolean;
    ativadaEm: string | null;
    enviadaEm: string | null;
    erroNoEnvio: string | null;
    temCredenciais: boolean;
    modulos: ModuloNaContratacao[];
    ativacao: Ativacao | null;
    /** Falhou, ou parou no meio há mais de 15 minutos. */
    podeTentarDeNovo: boolean;
    /** O primeiro administrador salvo (só antes da ativação). */
    administrador: { nome: string; email: string } | null;
    /** O endereço de acesso da empresa no sistema (enderecos.principal). */
    endereco: string | null;
    /** O painel do sistema nesta empresa (o do Conectus), quando já está ligado lá. */
    painel: string | null;
    /** Dá para converter em demonstração (ou tirar): sistema principal ativado ou ligado do jeito antigo. */
    podeConverter: boolean;
    /** A última conversão (em andamento, parada ou terminada há pouco), com os passos. */
    conversao: ConversaoDeDemonstracao | null;
};

/** Uma conversão em demonstração (ou a volta), com os passos por sistema. */
export type ConversaoDeDemonstracao = {
    id: number;
    sentido: 'converter' | 'tirar';
    opcao: 'com_base' | 'sem_base' | 'manter' | 'zerar';
    descricao: string;
    situacao: 'em_andamento' | 'feita' | 'falhou' | 'substituida';
    iniciadaEm: string;
    terminadaEm: string | null;
    podeTentarDeNovo: boolean;
    passos: (Omit<PassoDaAtivacao, 'situacao'> & {
        sistema: string;
        situacao: PassoDaAtivacao['situacao'];
    })[];
};

/** O que a janela da demonstração mostra antes de confirmar. */
export type PreviaDaDemonstracao = {
    empresa: { nome: string; codigo: string };
    sistema: string;
    sentido: 'converter' | 'tirar';
    /** Por que não dá agora (null: dá). */
    recusa: string | null;
    sistemas: string[];
    zeramento: {
        chave: string;
        sistema: string;
        itens: { descricao: string; quantidade: number | null }[];
        erro: string | null;
    }[];
};

/** Um administrador da empresa dentro de um sistema (lido do sistema). */
export type AdministradorDaEmpresa = {
    id: number;
    nome: string;
    email: string;
    situacao: 'convidado' | 'ativo' | 'inativo';
    ultimo_acesso_em: string | null;
};

export type SistemaNaTela = {
    id: number;
    nome: string;
    codigo: string;
    papeis: string[];
    temApi: boolean;
    pedeAdministrador: boolean;
    /** O sistema tem administradores por empresa (estado.caracteristicas.administradores). */
    temAdministradores: boolean;
};

/** O resultado do envio a um sistema (suspender, reativar, módulos, desligar). */
export type ResultadoDoEnvio = {
    ok: boolean;
    sistema: string;
    mensagem: string;
};

export type Registro = {
    id: number;
    quando: string;
    autor: string;
    acao: string;
    descricao: string;
    alvo: string | null;
    ip: string | null;
};
