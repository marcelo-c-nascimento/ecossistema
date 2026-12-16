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

/** As espécies de item configurável. */
export type EspecieDoItem = 'termo' | 'texto' | 'lista' | 'liga_desliga';

export type Termo = { singular: string; plural: string };

export type ValorDoItem = Termo | string | string[] | boolean | null;

/** Um item que um sistema, subsistema ou serviço declara como configurável. */
export type ItemConfiguravel = {
    id: number;
    chave: string;
    rotulo: string;
    grupo: string | null;
    especie: EspecieDoItem;
    padrao: ValorDoItem;
    ajuda: string | null;
    empresaAjusta: boolean;
    ordem: number;
};

/** De onde vem o valor que vale (do mais geral ao mais específico). */
export type OrigemDoValor = 'padrao' | 'tipo' | 'area' | 'empresa';

/** Um item na tela de configuração de um nível (tipo, área ou empresa). */
export type ItemNaConfiguracao = ItemConfiguravel & {
    /** O valor gravado neste nível (null: herda). */
    proprio: ValorDoItem;
    temProprio: boolean;
    /** O que vale, considerando os níveis de cima. */
    vale: ValorDoItem;
    origem: OrigemDoValor;
    /** O nome da área de onde vem o valor, quando a origem é uma área. */
    origemNome: string | null;
    /** Neste nível dá para gravar (na empresa, só os itens que ela pode ajustar). */
    editavel: boolean;
};

/** Os itens de um sistema, para uma tela de configuração. */
export type ConfiguracaoDoSistema = {
    sistema: { id: number; nome: string; codigo: string };
    itens: ItemNaConfiguracao[];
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
