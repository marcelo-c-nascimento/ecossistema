<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    CalendarDays,
    Eye,
    EyeOff,
    ImageUp,
    Plus,
    Sparkles,
    Trash2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { updateTheme } from '@/composables/useAppearance';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela, classeDoSelect } from '@/lib/estilos';
import type { Appearance } from '@/types';

type Lugar =
    | 'topo'
    | 'lateral_esquerda'
    | 'lateral_direita'
    | 'rodape'
    | 'fundo';

/** Uma imagem enviada (como a API dos enfeites devolve aos sistemas), com o zoom da peça (≥ 1). */
interface Peca {
    formato: 'imagem' | 'svg' | 'animada';
    src: string;
    srcset: string | null;
    largura: number;
    altura: number;
    zoom: number;
    /** Os quadros da animação (só na animada). */
    quadros?: number;
}

type Pecas = Record<Lugar, Peca | null>;

/** Um período da comemoração (as datas em AAAA-MM-DD). */
interface Periodo {
    ano: number;
    dia: string;
    inicio: string;
    fim: string;
}

/** Um cruzamento com outra data ligada: os dias em comum e qual aparece neles. */
interface Conflito {
    id: number;
    nome: string;
    inicio: string;
    fim: string;
    /** O id da data que aparece nos dias em comum. */
    padrao: number;
}

interface Data {
    id: number;
    /** O identificador público ("data-7"), o mesmo que a API manda aos sistemas. */
    identificador: string;
    nome: string;
    tipo: string;
    tipo_nome: string;
    dia: number | null;
    mes: number | null;
    dias_antes: number;
    dias_depois: number;
    confete: boolean;
    ligada: boolean;
    criada_em: string | null;
    /** As imagens enviadas, por peça. */
    pecas: Pecas;
    /** A ordem das camadas, de baixo para cima. */
    camadas: Lugar[];
    /** Os períodos deste ano e do próximo. */
    periodos: Periodo[];
    /** O próximo período (o que ainda não acabou). */
    proximo: Periodo | null;
    conflitos: Conflito[];
}

/** Um tipo de data do catálogo (o dia é do sistema, menos no Livre). */
interface Tipo {
    chave: string;
    nome: string;
    livre: boolean;
    /** Como o dia é escolhido ("25 de dezembro", "2º domingo de maio"…). */
    dia: string;
    /** Os dias antes e depois sugeridos para uma data nova. */
    antes: number;
    depois: number;
}

/** Uma peça da moldura, com o formato e as medidas recomendadas. */
interface LugarDaPeca {
    chave: Lugar;
    nome: string;
    dica: string;
    largura: number;
    altura: number;
    proporcao: string;
    /** O texto das medidas (no topo, no rodapé e nas laterais, a recomendada é a espessura máxima). */
    medidas: string;
    /** A medida recomendada para a peça animada (menor, na mesma proporção). */
    animada: { largura: number; altura: number };
    /** A medida mínima de PNG e WebP (px): a largura ou, nas laterais, a altura. */
    minimo: number;
    minimo_em: 'largura' | 'altura';
}

interface Transparencia {
    enfeites: number;
    fundo: number;
}

const props = defineProps<{
    datas: Data[];
    tipos: Tipo[];
    /** O máximo de dias antes e depois. */
    diasMaximos: number;
    /** A data aberta (?data= na URL). */
    selecionada: number | null;
    pascoas: { ano: number; data: string }[];
    hoje: { id: number; nome: string; topo: boolean } | null;
    /** A transparência padrão (0 = opaco, 100 = invisível). */
    transparencia: Transparencia;
    /** A intensidade do efeito do mouse (0 = desligado, 100 = a peça some com o ponteiro em cima). */
    efeito_do_mouse: number;
    /** A URL do script da moldura servido aos sistemas (a pré-visualização usa o mesmo). */
    script: string;
    lugares: LugarDaPeca[];
    limites: {
        megabytes: number;
        megapixels: number;
        lado: number;
        /** Os limites da peça animada (vai inteira, sem versão reduzida). */
        animada: { megabytes: number; lado: number; quadros: number };
    };
    zoom: {
        peca: { minimo: number; maximo: number };
        multiplicador: { minimo: number; maximo: number };
    };
}>();

function limitar(
    valor: string | number | null,
    minimo: number,
    maximo: number,
): number {
    const numero = Math.round(Number(valor));

    return Number.isFinite(numero)
        ? Math.min(maximo, Math.max(minimo, numero))
        : minimo;
}

// A transparência padrão: salva à parte; a pré-visualização já usa o que está nos controles.
const pagina = usePage();
/** Gravar é do papel Administrador; o Suporte consulta e pré-visualiza. */
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);

const formDaTransparencia = useForm<Transparencia>({
    enfeites: props.transparencia.enfeites,
    fundo: props.transparencia.fundo,
});

const CONTROLES_DE_TRANSPARENCIA = [
    {
        campo: 'enfeites',
        rotulo: 'Transparência dos enfeites',
        ajuda: 'Topo, laterais e rodapé. 0% é opaco; 100%, invisível.',
    },
    {
        campo: 'fundo',
        rotulo: 'Transparência do fundo',
        ajuda: 'Só o fundo da página, que fica por cima das telas: deixe bem alta.',
    },
] as const;

function ajustarTransparencia(
    campo: keyof Transparencia,
    valor: string | number | null,
): void {
    formDaTransparencia[campo] = limitar(valor, 0, 100);
}

function salvarTransparencia(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        formDaTransparencia.put('/servicos/enfeites/transparencia', {
            preserveScroll: true,
            onSuccess: () => {
                gravou = true;
                formDaTransparencia.defaults();
            },
            onFinish: () => resolve(gravou),
        });
    });
}

// O efeito do mouse: a intensidade (0 = desligado), também à parte.
const formDoEfeito = useForm({ intensidade: props.efeito_do_mouse });
const EFEITO_PADRAO = 40;

function ajustarEfeito(valor: string | number | null): void {
    formDoEfeito.intensidade = limitar(valor, 0, 100);
}

function alternarEfeito(desligado: boolean | 'indeterminate'): void {
    formDoEfeito.intensidade = desligado === true ? 0 : EFEITO_PADRAO;
}

function salvarEfeito(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        formDoEfeito.put('/servicos/enfeites/efeito-do-mouse', {
            preserveScroll: true,
            onSuccess: () => {
                gravou = true;
                formDoEfeito.defaults();
            },
            onFinish: () => resolve(gravou),
        });
    });
}

const MESES = [
    'janeiro',
    'fevereiro',
    'março',
    'abril',
    'maio',
    'junho',
    'julho',
    'agosto',
    'setembro',
    'outubro',
    'novembro',
    'dezembro',
];

const DIAS_DO_MES = Array.from({ length: 31 }, (_, i) => i + 1);

/** "sex. 13/02/2026" a partir de "2026-02-13". */
function formatar(iso: string): string {
    const [ano, mes, dia] = iso.split('-').map(Number);
    const data = new Date(ano, mes - 1, dia);
    const semana = data.toLocaleDateString('pt-BR', { weekday: 'short' });

    return `${semana} ${String(dia).padStart(2, '0')}/${String(mes).padStart(2, '0')}/${ano}`;
}

/** "13/02/2026" a partir de "2026-02-13". */
function curta(iso: string): string {
    const [ano, mes, dia] = iso.split('-');

    return `${dia}/${mes}/${ano}`;
}

// ---------------------------------------------------------------------------------------------
// A lista das datas: ordena pelas colunas e pagina; o nome (ou a linha) abre a data abaixo.
// ---------------------------------------------------------------------------------------------

const lista = useListaNaMemoria(() => props.datas, {
    chave: 'ecossistema:enfeites:datas',
    valores: {
        nome: (d) => d.nome,
        tipo: (d) => d.tipo_nome,
        dia: (d) => d.proximo?.dia ?? null,
        periodo: (d) => d.proximo?.inicio ?? null,
        confete: (d) => (d.confete ? 1 : 0),
        ligada: (d) => (d.ligada ? 1 : 0),
        imagens: (d) => (d.pecas.topo ? 1 : 0),
        cruzamentos: (d) => d.conflitos.length,
    },
});

/** A data aberta: o id, "nova" (incluindo) ou nenhuma. */
const aberta = ref<number | 'nova' | null>(
    props.datas.some((d) => d.id === props.selecionada)
        ? props.selecionada
        : null,
);

watch(
    () => props.selecionada,
    (id) => {
        if (id !== null && props.datas.some((d) => d.id === id)) {
            aberta.value = id;
        } else if (id === null && aberta.value !== 'nova') {
            aberta.value = null;
        }
    },
);

const dataAberta = computed<Data | null>(() =>
    typeof aberta.value === 'number'
        ? (props.datas.find((d) => d.id === aberta.value) ?? null)
        : null,
);

function urlDaData(data: Data): string {
    return `/servicos/enfeites?data=${data.id}`;
}

function abrir(data: Data): void {
    aberta.value = data.id;
    router.get(
        '/servicos/enfeites',
        { data: data.id },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function incluir(): void {
    aberta.value = 'nova';
}

/** Os nomes das datas com que esta cruza (cada uma uma vez). */
function nomesDosCruzamentos(data: Data): string {
    return [...new Set(data.conflitos.map((c) => c.nome))].join(', ');
}

function tipoDa(chave: string): Tipo | undefined {
    return props.tipos.find((t) => t.chave === chave);
}

// ---------------------------------------------------------------------------------------------
// O formulário da data aberta (incluir ou editar)
// ---------------------------------------------------------------------------------------------

interface CamposDaData {
    nome: string;
    tipo: string;
    dia: number | null;
    mes: number | null;
    dias_antes: number;
    dias_depois: number;
    confete: boolean;
    ligada: boolean;
}

function camposDe(data: Data | null): CamposDaData {
    if (data) {
        return {
            nome: data.nome,
            tipo: data.tipo,
            dia: data.dia,
            mes: data.mes,
            dias_antes: data.dias_antes,
            dias_depois: data.dias_depois,
            confete: data.confete,
            ligada: data.ligada,
        };
    }

    const primeiro = props.tipos[0];

    return {
        nome: primeiro?.nome ?? '',
        tipo: primeiro?.chave ?? 'livre',
        dia: null,
        mes: null,
        dias_antes: primeiro?.antes ?? 7,
        dias_depois: primeiro?.depois ?? 0,
        confete: false,
        ligada: true,
    };
}

const form = useForm<CamposDaData>(camposDe(dataAberta.value));

function carregarOFormulario(): void {
    form.defaults(camposDe(dataAberta.value));
    form.reset();
    form.clearErrors();
}

watch(aberta, carregarOFormulario);
// Os dados mudaram no servidor (uma imagem, o zoom, outra data): o formulário acompanha, sem
// perder o que está sendo editado.
watch(
    () => props.datas,
    () => {
        if (dataAberta.value && !form.isDirty) {
            carregarOFormulario();
        }
    },
);

const tipoEscolhido = computed(() => tipoDa(form.tipo));

/** Na data nova, o tipo sugere o nome (se ainda for o do tipo anterior) e os dias. */
watch(
    () => form.tipo,
    (novo, anterior) => {
        if (aberta.value !== 'nova') {
            return;
        }

        const tipo = tipoDa(novo);
        const antigo = anterior ? tipoDa(anterior) : undefined;

        if (!tipo) {
            return;
        }

        if (form.nome.trim() === '' || form.nome === antigo?.nome) {
            form.nome = tipo.livre ? '' : tipo.nome;
        }

        form.dias_antes = tipo.antes;
        form.dias_depois = tipo.depois;
    },
);

function salvarData(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        const opcoes = {
            preserveScroll: true,
            onSuccess: () => {
                gravou = true;
                form.defaults();
            },
            onFinish: () => resolve(gravou),
        };

        if (aberta.value === 'nova') {
            form.post('/servicos/enfeites/datas', opcoes);
        } else if (dataAberta.value) {
            form.put(`/servicos/enfeites/datas/${dataAberta.value.id}`, opcoes);
        } else {
            resolve(false);
        }
    });
}

function fecharANova(): void {
    if (aberta.value === 'nova') {
        aberta.value = null;
    }
}

// Uma barra só na tela: a transparência, o efeito do mouse e a data aberta (incluir ou editar).
const dataAlterada = computed(() => aberta.value !== null && form.isDirty);
const alteradoNaTela = computed(
    () =>
        formDaTransparencia.isDirty ||
        formDoEfeito.isDirty ||
        dataAlterada.value,
);
const processandoNaTela = computed(
    () =>
        formDaTransparencia.processing ||
        formDoEfeito.processing ||
        form.processing,
);
/** Só a data nova alterada: a barra fala em criar. */
const criandoNaTela = computed(
    () =>
        aberta.value === 'nova' &&
        !formDaTransparencia.isDirty &&
        !formDoEfeito.isDirty,
);

async function salvarTudo(): Promise<void> {
    if (formDaTransparencia.isDirty && !(await salvarTransparencia())) {
        return;
    }

    if (formDoEfeito.isDirty && !(await salvarEfeito())) {
        return;
    }

    if (dataAlterada.value) {
        await salvarData();
    }
}

function descartarTudo(): void {
    formDaTransparencia.reset();
    formDaTransparencia.clearErrors();
    formDoEfeito.reset();
    formDoEfeito.clearErrors();

    if (aberta.value === 'nova') {
        fecharANova();
    } else if (aberta.value !== null) {
        carregarOFormulario();
    }
}

async function excluir(data: Data): Promise<void> {
    const sim = await confirmar({
        titulo: `Excluir ${data.nome}?`,
        descricao:
            'A data sai da lista e deixa de aparecer nos sistemas. As imagens enviadas para ela são apagadas; para usá-las de novo, envie outra vez.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (sim) {
        if (previa.value === data.id) {
            pararPrevia();
        }

        router.delete(`/servicos/enfeites/datas/${data.id}`, {
            preserveScroll: true,
        });
    }
}

/** Os cruzamentos da data agrupados pela outra data (os dias em comum de cada ano). */
function cruzamentosPorData(
    data: Data,
): { id: number; nome: string; padrao: number; dias: Conflito[] }[] {
    const grupos = new Map<
        number,
        { id: number; nome: string; padrao: number; dias: Conflito[] }
    >();

    for (const c of data.conflitos) {
        const grupo = grupos.get(c.id) ?? {
            id: c.id,
            nome: c.nome,
            padrao: c.padrao,
            dias: [],
        };
        grupo.dias.push(c);
        grupos.set(c.id, grupo);
    }

    return [...grupos.values()];
}

const salvandoPadrao = ref<number | null>(null);

/**
 * Quando a padrão do cruzamento não pode aparecer (sem Topo enviado), quem aparece nos dias em
 * comum é a outra: o aviso diz isso. (As desligadas nem entram nos cruzamentos.)
 */
function avisoDaPadrao(
    aberta: Data,
    grupo: { id: number; nome: string; padrao: number },
): string | null {
    const padrao =
        grupo.padrao === aberta.id
            ? aberta
            : props.datas.find((d) => d.id === grupo.id);
    const outra =
        grupo.padrao === aberta.id
            ? props.datas.find((d) => d.id === grupo.id)
            : aberta;

    if (!padrao || !outra || padrao.pecas.topo) {
        return null;
    }

    return outra.pecas.topo
        ? `${padrao.nome} não tem o Topo enviado: nos dias em comum aparece ${outra.nome}.`
        : `Nenhuma das duas tem o Topo enviado: nos dias em comum nada aparece.`;
}

/** Torna `padrao` a data que aparece nos dias em comum com `outra`. */
function definirPadrao(padrao: number, outra: number): void {
    router.put(
        `/servicos/enfeites/datas/${padrao}/padrao`,
        { frente_a: outra },
        {
            preserveScroll: true,
            onStart: () => (salvandoPadrao.value = outra),
            onFinish: () => (salvandoPadrao.value = null),
        },
    );
}

/** "Animada: recomendado 3840 × 480 px (mesma proporção)." */
function medidasAnimada(lugar: LugarDaPeca): string {
    return `Animada: recomendado ${lugar.animada.largura} × ${lugar.animada.altura} px (mesma proporção).`;
}

function descricaoDaPeca(peca: Peca): string {
    if (peca.formato === 'animada') {
        return `Animada · ${peca.largura} × ${peca.altura} px · ${peca.quadros ?? '?'} quadros · servida como foi enviada`;
    }

    return peca.formato === 'svg'
        ? `SVG · ${peca.largura} × ${peca.altura} (viewBox)`
        : `WebP otimizado · ${peca.largura} × ${peca.altura} px`;
}

function nomeDoLugar(lugar: Lugar): string {
    return props.lugares.find((l) => l.chave === lugar)?.nome ?? lugar;
}

// O zoom de cada peça (em %, 100 a 300): o controle mexe na hora (a pré-visualização acompanha) e
// salva ao soltar. A ordem das camadas de cada data: "Subir"/"Descer" salvam na hora. Os dois ficam
// em estado local (otimista), realinhado quando o servidor devolve os dados.
const zoomDasPecas = reactive<Record<string, number>>({});
const camadasDasDatas = reactive<Record<number, Lugar[]>>({});
const salvandoZoom = ref<string | null>(null);
const salvandoCamadas = ref<number | null>(null);
const erroDoZoom = ref<Record<string, string | undefined>>({});

function chaveDaPeca(id: number, lugar: Lugar): string {
    return `${id}.${lugar}`;
}

function alinharComOServidor(): void {
    for (const data of props.datas) {
        camadasDasDatas[data.id] = [...data.camadas];

        for (const lugar of Object.keys(data.pecas) as Lugar[]) {
            const peca = data.pecas[lugar];
            zoomDasPecas[chaveDaPeca(data.id, lugar)] = Math.round(
                (peca?.zoom ?? 1) * 100,
            );
        }
    }
}

alinharComOServidor();
watch(() => props.datas, alinharComOServidor);

const ZOOM_MINIMO = Math.round(props.zoom.peca.minimo * 100);
const ZOOM_MAXIMO = Math.round(props.zoom.peca.maximo * 100);

function ajustarZoom(
    id: number,
    lugar: Lugar,
    valor: string | number | null,
): void {
    zoomDasPecas[chaveDaPeca(id, lugar)] = limitar(
        valor,
        ZOOM_MINIMO,
        ZOOM_MAXIMO,
    );
}

function salvarZoom(id: number, lugar: Lugar): void {
    const chave = chaveDaPeca(id, lugar);
    const data = props.datas.find((d) => d.id === id);
    const zoom = zoomDasPecas[chave] / 100;

    if (!data?.pecas[lugar] || data.pecas[lugar].zoom === zoom) {
        return;
    }

    erroDoZoom.value[chave] = undefined;
    router.put(
        `/servicos/enfeites/datas/${id}/pecas/${lugar}/zoom`,
        { zoom },
        {
            preserveScroll: true,
            onStart: () => (salvandoZoom.value = chave),
            onFinish: () => (salvandoZoom.value = null),
            onError: (erros) => (erroDoZoom.value[chave] = erros.zoom),
        },
    );
}

/** Troca a peça de lugar na pilha (direção +1: sobe, por cima; -1: desce) e salva. */
function moverCamada(id: number, lugar: Lugar, direcao: 1 | -1): void {
    const camadas = [...(camadasDasDatas[id] ?? [])];
    const de = camadas.indexOf(lugar);
    const para = de + direcao;

    if (de < 0 || para < 0 || para >= camadas.length) {
        return;
    }

    [camadas[de], camadas[para]] = [camadas[para], camadas[de]];
    camadasDasDatas[id] = camadas;

    router.put(
        `/servicos/enfeites/datas/${id}/camadas`,
        { camadas },
        {
            preserveScroll: true,
            onStart: () => (salvandoCamadas.value = id),
            onFinish: () => (salvandoCamadas.value = null),
        },
    );
}

/** As camadas de cima para baixo (como a lista mostra: a primeira fica por cima de todas). */
function camadasDeCimaParaBaixo(id: number): Lugar[] {
    return [...(camadasDasDatas[id] ?? [])].reverse();
}

// Pré-visualizar: a moldura da data por cima da própria tela, na hora, sem salvar nada, com as
// imagens enviadas, o zoom de cada peça, as camadas, a transparência, o efeito do mouse e o tema
// escolhidos. Usa EXATAMENTE o script servido aos sistemas (/enfeites/moldura.js), carregado uma
// vez na página: o que se vê aqui é o que o sistema mostra (sem Topo, nada).
interface OpcoesDaMoldura {
    confete?: boolean;
    forcarConfete?: boolean;
    /** O multiplicador (o do usuário), simulado pelo "Multiplicador de teste". */
    zoom?: number;
    pecas?: Pecas | null;
    camadas?: Lugar[];
    transparencia?: { enfeites?: number; fundo?: number };
    efeitoDoMouse?: number;
    escuro?: boolean;
}

interface ApiDaMoldura {
    mostrar: (enfeite: string, opcoes?: OpcoesDaMoldura) => void;
    esconder: () => void;
}

/** O que o script servido pendura na janela (o tipo é declarado aqui para não depender do módulo). */
function apiDaMoldura(): ApiDaMoldura | undefined {
    return (window as unknown as { EnfeitesConectus?: ApiDaMoldura })
        .EnfeitesConectus;
}

let carregamento: Promise<ApiDaMoldura> | null = null;

function carregarScript(): Promise<ApiDaMoldura> {
    carregamento ??= new Promise<ApiDaMoldura>((resolve, reject) => {
        const pronta = apiDaMoldura();

        if (pronta) {
            resolve(pronta);

            return;
        }

        const elemento = document.createElement('script');
        elemento.src = props.script;
        elemento.async = true;
        elemento.dataset.previa = 'painel';
        elemento.onload = () => {
            const api = apiDaMoldura();

            if (api) {
                resolve(api);
            } else {
                reject(new Error('O script carregou sem EnfeitesConectus.'));
            }
        };
        elemento.onerror = () =>
            reject(new Error('O script da moldura não carregou.'));
        document.head.appendChild(elemento);
    }).catch((erro: Error) => {
        carregamento = null;
        throw erro;
    });

    return carregamento;
}

type TemaDaPrevia = 'claro' | 'escuro';

const previa = ref<number | null>(null);
const erroDaPrevia = ref<string | null>(null);
/** O multiplicador de teste (%, 50 a 200): simula a escolha da pessoa. */
const multiplicadorDeTeste = ref(100);
const MULTIPLICADOR_MINIMO = Math.round(props.zoom.multiplicador.minimo * 100);
const MULTIPLICADOR_MAXIMO = Math.round(props.zoom.multiplicador.maximo * 100);
const temaDaPrevia = ref<TemaDaPrevia>(
    typeof document !== 'undefined' &&
        document.documentElement.classList.contains('dark')
        ? 'escuro'
        : 'claro',
);

function ajustarMultiplicador(valor: string | number | null): void {
    multiplicadorDeTeste.value = limitar(
        valor,
        MULTIPLICADOR_MINIMO,
        MULTIPLICADOR_MAXIMO,
    );
}

/** As peças da data com o zoom dos controles (ainda não salvo), ou null sem topo. */
function pecasDaData(data: Data): Pecas | null {
    if (!data.pecas.topo) {
        return null;
    }

    return Object.fromEntries(
        (Object.keys(data.pecas) as Lugar[]).map((lugar) => {
            const peca = data.pecas[lugar];

            return [
                lugar,
                peca
                    ? {
                          ...peca,
                          zoom:
                              (zoomDasPecas[chaveDaPeca(data.id, lugar)] ??
                                  Math.round(peca.zoom * 100)) / 100,
                      }
                    : null,
            ];
        }),
    ) as Pecas;
}

/** A tela no tema da pré-visualização (volta ao escolhido ao parar). */
function aplicarTemaDaPrevia(): void {
    document.documentElement.classList.toggle(
        'dark',
        temaDaPrevia.value === 'escuro',
    );
}

function voltarTemaDoPainel(): void {
    const guardado = localStorage.getItem('appearance') as Appearance | null;
    updateTheme(guardado ?? 'system');
}

async function mostrarPrevia(
    id: number,
    confete: { confete: boolean; forcarConfete: boolean } | null,
): Promise<void> {
    const data = props.datas.find((d) => d.id === id);

    if (!data) {
        pararPrevia();

        return;
    }

    let moldura: ApiDaMoldura;

    try {
        moldura = await carregarScript();
        erroDaPrevia.value = null;
    } catch (erro) {
        erroDaPrevia.value = `${(erro as Error).message} Confira se o build dos enfeites foi feito (${props.script}).`;

        return;
    }

    if (!data.pecas.topo) {
        pararPrevia();
        erroDaPrevia.value = `${data.nome} não tem o Topo enviado: nada aparece. Envie o Topo para ver a moldura.`;

        return;
    }

    aplicarTemaDaPrevia();
    moldura.mostrar(data.identificador, {
        ...confete,
        zoom: multiplicadorDeTeste.value / 100,
        pecas: pecasDaData(data),
        camadas: camadasDasDatas[data.id],
        transparencia: {
            enfeites: formDaTransparencia.enfeites,
            fundo: formDaTransparencia.fundo,
        },
        efeitoDoMouse: formDoEfeito.intensidade,
        escuro: temaDaPrevia.value === 'escuro',
    });
    previa.value = data.id;
}

function previsualizar(data: Data): void {
    void mostrarPrevia(data.id, {
        confete: data.confete,
        forcarConfete: true,
    });
}

/** A data que está na tela agora (null: nenhuma). */
const dataDaPrevia = computed(
    () => props.datas.find((d) => d.id === previa.value) ?? null,
);

/** O botão da data: pré-visualiza ou, se é ela que está na tela, para. */
function alternarPrevia(data: Data): void {
    if (previa.value === data.id) {
        pararPrevia();
    } else {
        previsualizar(data);
    }
}

/** O seletor do cartão Pré-visualização: outra data ou nenhuma (para). */
function escolherDataDaPrevia(valor: string): void {
    const data = props.datas.find((d) => String(d.id) === valor);

    if (data) {
        previsualizar(data);
    } else {
        pararPrevia();
    }
}

// Mudou qualquer controle (zoom, camadas, transparência, efeito, multiplicador, tema ou uma
// imagem): a pré-visualização aberta acompanha na hora.
watch(
    [
        multiplicadorDeTeste,
        temaDaPrevia,
        () => formDaTransparencia.enfeites,
        () => formDaTransparencia.fundo,
        () => formDoEfeito.intensidade,
        () => props.datas,
        zoomDasPecas,
        camadasDasDatas,
    ],
    () => {
        if (previa.value !== null) {
            void mostrarPrevia(previa.value, null);
        }
    },
    { deep: true },
);

function pararPrevia(): void {
    apiDaMoldura()?.esconder();

    if (previa.value !== null) {
        voltarTemaDoPainel();
    }

    previa.value = null;
}

onBeforeUnmount(pararPrevia);

// As imagens da data: enviar, trocar e remover cada peça.
const enviando = ref<string | null>(null);
const progresso = ref<number | null>(null);
const erroDaPeca = ref<Record<string, string | undefined>>({});
const seletores: Record<string, HTMLInputElement | null> = {};

function escolherArquivo(id: number, lugar: Lugar): void {
    seletores[chaveDaPeca(id, lugar)]?.click();
}

function enviarPeca(id: number, lugar: Lugar, evento: Event): void {
    const campo = evento.target as HTMLInputElement;
    const arquivo = campo.files?.[0];
    const chave = chaveDaPeca(id, lugar);
    campo.value = '';

    if (!arquivo) {
        return;
    }

    if (arquivo.size > props.limites.megabytes * 1024 * 1024) {
        erroDaPeca.value[chave] =
            `O arquivo passa de ${props.limites.megabytes} MB.`;

        return;
    }

    erroDaPeca.value[chave] = undefined;
    router.post(
        `/servicos/enfeites/datas/${id}/pecas/${lugar}`,
        { arquivo },
        {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => {
                enviando.value = chave;
                progresso.value = 0;
            },
            onProgress: (evento) => {
                progresso.value = evento?.percentage ?? null;
            },
            onFinish: () => {
                enviando.value = null;
                progresso.value = null;
            },
            onError: (erros) => (erroDaPeca.value[chave] = erros.arquivo),
        },
    );
}

async function removerPeca(data: Data, lugar: LugarDaPeca): Promise<void> {
    const sim = await confirmar({
        titulo: `Remover ${lugar.nome.toLowerCase()} de ${data.nome}?`,
        descricao:
            lugar.chave === 'topo'
                ? 'Sem o topo, a data não mostra nada (as outras imagens dela também deixam de aparecer). O arquivo é apagado; para usá-lo de novo, envie outra vez.'
                : 'A imagem deixa de aparecer e o arquivo é apagado. Para usá-la de novo, envie outra vez.',
        confirmar: 'Remover',
        perigo: true,
    });

    if (sim) {
        router.delete(
            `/servicos/enfeites/datas/${data.id}/pecas/${lugar.chave}`,
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head title="Enfeites de datas especiais" />
    <CabecalhoDaPagina
        sobretitulo="Serviços"
        titulo="Enfeites de datas especiais"
        descricao="Uma moldura por cima da janela dos sistemas, nas datas ligadas, com as imagens enviadas aqui para cada data (topo, laterais, rodapé e fundo). Data sem o Topo não mostra nada. O clique sempre passa. Vale para todos os sistemas e empresas; cada pessoa pode desligar para si ou mudar o zoom e a transparência. Tudo o que é salvo aqui avisa os sistemas na hora."
    />

    <p
        v-if="!administrador"
        class="rounded-md border border-border bg-muted/40 px-3 py-2 text-sm text-muted-foreground"
        data-test="enfeites-somente-consulta"
    >
        Só consulta e pré-visualização: as mudanças são do papel Administrador.
    </p>

    <p class="text-sm text-muted-foreground" data-test="enfeite-de-hoje">
        <Sparkles class="mr-1 inline size-4" />
        <template v-if="hoje && hoje.topo"
            >Hoje aparece: <strong>{{ hoje.nome }}</strong>.</template
        >
        <template v-else-if="hoje"
            >Hoje é <strong>{{ hoje.nome }}</strong>, mas ela não tem o Topo
            enviado: nada aparece.</template
        >
        <template v-else>Hoje nenhum enfeite aparece.</template>
        Domingo de Páscoa:
        <span v-for="(p, i) in pascoas" :key="p.ano"
            >{{ i > 0 ? ' e ' : '' }}{{ formatar(p.data) }}</span
        >.
    </p>

    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <CardDeSecao
            titulo="Transparência padrão"
            descricao="Vale para quem não escolheu outra (cada pessoa ajusta a sua em Minha conta › Aparência)."
        >
            <form class="space-y-4" @submit.prevent="salvarTudo">
                <Campo
                    v-for="c in CONTROLES_DE_TRANSPARENCIA"
                    :key="c.campo"
                    :rotulo="c.rotulo"
                    :para="`transparencia-${c.campo}`"
                    :erro="formDaTransparencia.errors[c.campo]"
                    :ajuda="c.ajuda"
                >
                    <div class="flex items-center gap-3">
                        <input
                            :id="`transparencia-${c.campo}`"
                            type="range"
                            min="0"
                            max="100"
                            step="1"
                            :value="formDaTransparencia[c.campo]"
                            class="h-2 flex-1 cursor-pointer accent-primary"
                            :aria-label="c.rotulo"
                            :data-test="`transparencia-${c.campo}`"
                            @input="
                                ajustarTransparencia(
                                    c.campo,
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                        />
                        <div class="flex items-center gap-1">
                            <Input
                                type="number"
                                min="0"
                                max="100"
                                class="w-20"
                                :model-value="formDaTransparencia[c.campo]"
                                :aria-label="`${c.rotulo} (%)`"
                                :data-test="`transparencia-${c.campo}-numero`"
                                @update:model-value="
                                    ajustarTransparencia(c.campo, $event)
                                "
                            />
                            <span class="text-sm text-muted-foreground">%</span>
                        </div>
                    </div>
                </Campo>
            </form>
        </CardDeSecao>

        <CardDeSecao
            titulo="Efeito do mouse"
            descricao="Quando o ponteiro entra numa peça (topo, laterais ou rodapé; nunca o fundo), a peça inteira fica mais transparente, devagar, e volta ao sair. A intensidade é quanto ela some: 0% desliga o efeito; 100% a esconde por completo."
        >
            <form class="space-y-4" @submit.prevent="salvarTudo">
                <Campo
                    rotulo="Intensidade"
                    para="efeito-do-mouse"
                    :erro="formDoEfeito.errors.intensidade"
                >
                    <div class="flex items-center gap-3">
                        <input
                            id="efeito-do-mouse"
                            type="range"
                            min="0"
                            max="100"
                            step="1"
                            :value="formDoEfeito.intensidade"
                            class="h-2 flex-1 cursor-pointer accent-primary"
                            aria-label="Intensidade do efeito do mouse"
                            data-test="efeito-do-mouse"
                            @input="
                                ajustarEfeito(
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                        />
                        <div class="flex items-center gap-1">
                            <Input
                                type="number"
                                min="0"
                                max="100"
                                class="w-20"
                                :model-value="formDoEfeito.intensidade"
                                aria-label="Intensidade do efeito do mouse (%)"
                                data-test="efeito-do-mouse-numero"
                                @update:model-value="ajustarEfeito($event)"
                            />
                            <span class="text-sm text-muted-foreground">%</span>
                        </div>
                    </div>
                </Campo>
                <Label class="flex items-center gap-3">
                    <Checkbox
                        :model-value="formDoEfeito.intensidade === 0"
                        data-test="efeito-do-mouse-desligado"
                        @update:model-value="alternarEfeito($event)"
                    />
                    Desligado
                </Label>
            </form>
        </CardDeSecao>
    </div>

    <CardDeSecao
        titulo="Pré-visualização"
        descricao="“Pré-visualizar” (na linha de cada data ou aqui) mostra a moldura por cima desta tela com o mesmo script que os sistemas carregam, com as imagens enviadas, o zoom de cada peça, as camadas, a transparência e o efeito do mouse dos controles (mesmo sem salvar). Data sem o Topo não mostra nada."
        class="mb-6"
    >
        <div
            class="mb-4 flex flex-wrap items-end gap-3"
            data-test="data-da-previa"
        >
            <Campo
                rotulo="Data em pré-visualização"
                para="escolher-data-da-previa"
                class="w-64"
            >
                <select
                    id="escolher-data-da-previa"
                    :value="previa === null ? '' : String(previa)"
                    :class="classeDoSelect"
                    data-test="escolher-data-da-previa"
                    @change="
                        escolherDataDaPrevia(
                            ($event.target as HTMLSelectElement).value,
                        )
                    "
                >
                    <option value="">Nenhuma</option>
                    <option
                        v-for="d in datas"
                        :key="d.id"
                        :value="String(d.id)"
                        :disabled="!d.pecas.topo"
                    >
                        {{ d.nome }}{{ d.pecas.topo ? '' : ' (sem topo)' }}
                    </option>
                </select>
            </Campo>
            <p class="pb-2 text-sm" data-test="previa-atual">
                <template v-if="dataDaPrevia">
                    <Eye class="mr-1 inline size-4" /> Vendo agora:
                    <strong>{{ dataDaPrevia.nome }}</strong>
                </template>
                <span v-else class="text-muted-foreground"
                    >Nenhuma data em pré-visualização.</span
                >
            </p>
            <Button
                v-if="previa !== null"
                type="button"
                variant="outline"
                data-test="parar-previa"
                @click="pararPrevia"
            >
                <EyeOff /> Parar a pré-visualização
            </Button>
        </div>
        <div class="flex flex-wrap items-end gap-6">
            <Campo
                rotulo="Tema da pré-visualização"
                para="tema-da-previa"
                class="w-48"
            >
                <select
                    id="tema-da-previa"
                    v-model="temaDaPrevia"
                    :class="classeDoSelect"
                    data-test="tema-da-previa"
                >
                    <option value="claro">Claro</option>
                    <option value="escuro">Escuro</option>
                </select>
            </Campo>
            <Campo
                rotulo="Multiplicador de teste"
                para="multiplicador-de-teste"
                ajuda="Só para a prévia: simula o zoom que a pessoa escolheu (100% = segue o padrão). Multiplica o zoom de cada peça."
                class="min-w-72 flex-1"
            >
                <div class="flex items-center gap-3">
                    <input
                        id="multiplicador-de-teste"
                        type="range"
                        :min="MULTIPLICADOR_MINIMO"
                        :max="MULTIPLICADOR_MAXIMO"
                        step="5"
                        :value="multiplicadorDeTeste"
                        class="h-2 flex-1 cursor-pointer accent-primary"
                        aria-label="Multiplicador de teste"
                        data-test="multiplicador-de-teste"
                        @input="
                            ajustarMultiplicador(
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                    <div class="flex items-center gap-1">
                        <Input
                            type="number"
                            :min="MULTIPLICADOR_MINIMO"
                            :max="MULTIPLICADOR_MAXIMO"
                            class="w-20"
                            :model-value="multiplicadorDeTeste"
                            aria-label="Multiplicador de teste (%)"
                            data-test="multiplicador-de-teste-numero"
                            @update:model-value="ajustarMultiplicador($event)"
                        />
                        <span class="text-sm text-muted-foreground">%</span>
                    </div>
                </div>
            </Campo>
        </div>
        <p
            v-if="erroDaPrevia"
            class="mt-3 text-sm text-destructive"
            data-test="erro-da-previa"
        >
            {{ erroDaPrevia }}
        </p>
    </CardDeSecao>

    <CardDeSecao
        titulo="Datas"
        descricao="Clique no nome (ou na linha) para abrir as configurações da data abaixo. Quando duas datas ligadas se cruzam, nos dias em comum aparece a padrão (escolha na data)."
        sem-padding
        class="mb-6"
    >
        <template #acao>
            <Button type="button" data-test="incluir-data" @click="incluir">
                <Plus /> Incluir data
            </Button>
        </template>
        <template v-if="datas.length">
            <table :class="classeDaTabela" data-test="lista-das-datas">
                <thead>
                    <tr>
                        <TituloDaColuna coluna="nome" :lista="lista.controle"
                            >Nome</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="tipo"
                            class="max-sm:hidden"
                            :lista="lista.controle"
                            >Tipo da data</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="dia"
                            class="max-sm:hidden"
                            :lista="lista.controle"
                            >Dia da comemoração</TituloDaColuna
                        >
                        <TituloDaColuna coluna="periodo" :lista="lista.controle"
                            >Próximo período</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="ligada"
                            class="max-sm:hidden"
                            :lista="lista.controle"
                            >Ligada</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="confete"
                            class="max-sm:hidden"
                            :lista="lista.controle"
                            >Confete</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="imagens"
                            class="max-sm:hidden"
                            :lista="lista.controle"
                            >Topo</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="cruzamentos"
                            class="max-sm:hidden"
                            :lista="lista.controle"
                            >Cruza com</TituloDaColuna
                        >
                        <th><span class="sr-only">Pré-visualização</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in lista.pagina.value.data"
                        :key="d.id"
                        class="cursor-pointer hover:bg-muted/50"
                        :class="{ 'bg-muted': aberta === d.id }"
                        :data-test="`linha-da-data-${d.id}`"
                        @click="abrir(d)"
                    >
                        <td>
                            <a
                                :href="urlDaData(d)"
                                class="font-medium hover:text-primary"
                                :data-test="`abrir-data-${d.id}`"
                                @click.stop.prevent="abrir(d)"
                                >{{ d.nome }}</a
                            >
                            <Badge
                                v-if="hoje?.id === d.id"
                                class="ml-2"
                                variant="secondary"
                                >Hoje</Badge
                            >
                        </td>
                        <td class="max-sm:hidden">{{ d.tipo_nome }}</td>
                        <td class="tabular-nums max-sm:hidden">
                            {{ d.proximo ? formatar(d.proximo.dia) : '—' }}
                        </td>
                        <td class="tabular-nums">
                            {{
                                d.proximo
                                    ? `${curta(d.proximo.inicio)} a ${curta(d.proximo.fim)}`
                                    : '—'
                            }}
                        </td>
                        <td class="max-sm:hidden">
                            {{ d.ligada ? 'Sim' : 'Não' }}
                        </td>
                        <td class="max-sm:hidden">
                            {{ d.confete ? 'Sim' : 'Não' }}
                        </td>
                        <td class="max-sm:hidden">
                            {{ d.pecas.topo ? 'Enviado' : 'Sem topo' }}
                        </td>
                        <td class="max-sm:hidden" :data-test="`cruza-${d.id}`">
                            <span
                                v-if="d.conflitos.length"
                                class="inline-flex items-center gap-1 text-amber-700 dark:text-amber-400"
                            >
                                <AlertTriangle class="size-4" />
                                {{ nomesDosCruzamentos(d) }}
                            </span>
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td class="text-right">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :data-test="`alternar-previa-${d.id}`"
                                class="h-auto max-w-full whitespace-normal"
                                @click.stop="alternarPrevia(d)"
                            >
                                <template v-if="previa === d.id">
                                    <EyeOff /> Parar a pré-visualização
                                </template>
                                <template v-else>
                                    <Eye /> Pré-visualizar
                                </template>
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <RodapeDaLista
                :pagina="lista.pagina.value"
                :lista="lista.controle"
            />
        </template>
        <EstadoVazio
            v-else
            :icone="CalendarDays"
            titulo="Nenhuma data"
            descricao="Inclua a primeira data para os enfeites."
        />
    </CardDeSecao>

    <CardDeSecao
        v-if="aberta !== null"
        :titulo="dataAberta ? dataAberta.nome : 'Nova data'"
        :descricao="
            dataAberta
                ? `Identificador para os sistemas: ${dataAberta.identificador}`
                : 'Depois de incluir, envie as imagens (o Topo é obrigatório: sem ele, nada aparece).'
        "
        data-test="data-aberta"
    >
        <template v-if="aberta === 'nova'" #acao>
            <Button
                type="button"
                variant="outline"
                size="sm"
                data-test="fechar-data-nova"
                @click="fecharANova"
            >
                Fechar
            </Button>
        </template>
        <template v-else-if="dataAberta" #acao>
            <Badge v-if="hoje?.id === dataAberta.id">Hoje</Badge>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :data-test="`previa-${dataAberta.id}`"
                @click="alternarPrevia(dataAberta)"
            >
                <template v-if="previa === dataAberta.id">
                    <EyeOff /> Parar a pré-visualização
                </template>
                <template v-else> <Eye /> Pré-visualizar </template>
            </Button>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :data-test="`excluir-data-${dataAberta.id}`"
                @click="excluir(dataAberta)"
            >
                <Trash2 /> Excluir data
            </Button>
        </template>

        <div class="space-y-6">
            <form class="space-y-4" @submit.prevent="salvarTudo">
                <div class="grid gap-4 md:grid-cols-2">
                    <Campo
                        rotulo="Nome"
                        para="data-nome"
                        :erro="form.errors.nome"
                    >
                        <Input
                            id="data-nome"
                            v-model="form.nome"
                            maxlength="60"
                            data-test="data-nome"
                        />
                    </Campo>
                    <Campo
                        rotulo="Tipo da data"
                        para="data-tipo"
                        :erro="form.errors.tipo"
                    >
                        <select
                            id="data-tipo"
                            v-model="form.tipo"
                            :class="classeDoSelect"
                            data-test="data-tipo"
                        >
                            <option
                                v-for="t in tipos"
                                :key="t.chave"
                                :value="t.chave"
                            >
                                {{ t.nome }}
                            </option>
                        </select>
                    </Campo>
                </div>

                <div
                    v-if="tipoEscolhido?.livre"
                    class="grid grid-cols-[7rem_1fr] gap-4 md:max-w-md"
                >
                    <Campo rotulo="Dia" para="data-dia" :erro="form.errors.dia">
                        <select
                            id="data-dia"
                            v-model.number="form.dia"
                            :class="classeDoSelect"
                            data-test="data-dia"
                        >
                            <option :value="null" disabled>—</option>
                            <option
                                v-for="n in DIAS_DO_MES"
                                :key="n"
                                :value="n"
                            >
                                {{ n }}
                            </option>
                        </select>
                    </Campo>
                    <Campo rotulo="Mês" para="data-mes" :erro="form.errors.mes">
                        <select
                            id="data-mes"
                            v-model.number="form.mes"
                            :class="classeDoSelect"
                            data-test="data-mes"
                        >
                            <option :value="null" disabled>—</option>
                            <option
                                v-for="(mes, i) in MESES"
                                :key="mes"
                                :value="i + 1"
                            >
                                {{ mes }}
                            </option>
                        </select>
                    </Campo>
                </div>
                <p
                    v-else-if="tipoEscolhido"
                    class="text-sm"
                    data-test="data-dia-do-sistema"
                >
                    <span class="text-muted-foreground"
                        >Dia da comemoração (definido pelo sistema):</span
                    >
                    {{ tipoEscolhido.dia }}
                </p>

                <div class="grid gap-4 md:grid-cols-2">
                    <Campo
                        rotulo="Começa quantos dias antes"
                        para="data-dias-antes"
                        :erro="form.errors.dias_antes"
                        :ajuda="`Do dia da comemoração; 0 a ${diasMaximos}.`"
                    >
                        <Input
                            id="data-dias-antes"
                            v-model.number="form.dias_antes"
                            type="number"
                            min="0"
                            :max="diasMaximos"
                            data-test="data-dias-antes"
                        />
                    </Campo>
                    <Campo
                        rotulo="Termina quantos dias depois"
                        para="data-dias-depois"
                        :erro="form.errors.dias_depois"
                        :ajuda="`Do dia da comemoração; 0 a ${diasMaximos} (0: termina no próprio dia).`"
                    >
                        <Input
                            id="data-dias-depois"
                            v-model.number="form.dias_depois"
                            type="number"
                            min="0"
                            :max="diasMaximos"
                            data-test="data-dias-depois"
                        />
                    </Campo>
                </div>

                <div class="flex flex-wrap gap-6">
                    <Label class="flex items-center gap-3">
                        <Checkbox
                            v-model="form.confete"
                            data-test="data-confete"
                        />
                        Confete (uma chuva curta no primeiro acesso do dia)
                    </Label>
                    <Label class="flex items-center gap-3">
                        <Checkbox
                            v-model="form.ligada"
                            data-test="data-ligada"
                        />
                        Ligada
                    </Label>
                </div>
            </form>

            <template v-if="dataAberta">
                <p class="text-sm" :data-test="`periodos-${dataAberta.id}`">
                    <span class="text-muted-foreground"
                        >Com o que está salvo:</span
                    >
                    <span
                        v-for="p in dataAberta.periodos"
                        :key="p.ano"
                        class="ml-3 inline-block"
                    >
                        <strong>{{ p.ano }}:</strong> dia {{ formatar(p.dia) }};
                        aparece de {{ formatar(p.inicio) }} a
                        {{ formatar(p.fim) }}
                    </span>
                    <span
                        v-if="!dataAberta.periodos.length"
                        class="ml-3 text-destructive"
                        >escolha o dia e o mês.</span
                    >
                </p>

                <div
                    v-if="dataAberta.conflitos.length"
                    class="space-y-3 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-700 dark:bg-amber-950/40"
                    :data-test="`cruzamentos-${dataAberta.id}`"
                >
                    <p class="flex items-center gap-2 font-medium">
                        <AlertTriangle class="size-4" /> Períodos que se cruzam
                    </p>
                    <div
                        v-for="g in cruzamentosPorData(dataAberta)"
                        :key="g.id"
                        class="space-y-2"
                        :data-test="`cruzamento-${dataAberta.id}-${g.id}`"
                    >
                        <p>
                            Cruza com <strong>{{ g.nome }}</strong>
                            <span v-for="(c, i) in g.dias" :key="c.inicio"
                                >{{ i > 0 ? ' e' : '' }} de
                                {{ curta(c.inicio) }} a {{ curta(c.fim) }}</span
                            >.
                        </p>
                        <fieldset class="flex flex-wrap items-center gap-4">
                            <legend class="mb-1 text-xs text-muted-foreground">
                                Padrão nos dias em comum (vale se estiver ligada
                                e com o Topo enviado; senão, aparece a outra)
                            </legend>
                            <label class="flex items-center gap-2">
                                <input
                                    type="radio"
                                    :name="`padrao-${dataAberta.id}-${g.id}`"
                                    :checked="g.padrao === dataAberta.id"
                                    :disabled="salvandoPadrao === g.id"
                                    class="accent-primary"
                                    :data-test="`padrao-${dataAberta.id}-frente-a-${g.id}`"
                                    @change="definirPadrao(dataAberta.id, g.id)"
                                />
                                {{ dataAberta.nome }}
                            </label>
                            <label class="flex items-center gap-2">
                                <input
                                    type="radio"
                                    :name="`padrao-${dataAberta.id}-${g.id}`"
                                    :checked="g.padrao === g.id"
                                    :disabled="salvandoPadrao === g.id"
                                    class="accent-primary"
                                    :data-test="`padrao-${g.id}-frente-a-${dataAberta.id}`"
                                    @change="definirPadrao(g.id, dataAberta.id)"
                                />
                                {{ g.nome }}
                            </label>
                            <Spinner v-if="salvandoPadrao === g.id" />
                        </fieldset>
                        <p
                            v-if="avisoDaPadrao(dataAberta, g)"
                            class="text-xs text-muted-foreground"
                            :data-test="`aviso-da-padrao-${dataAberta.id}-${g.id}`"
                        >
                            {{ avisoDaPadrao(dataAberta, g) }}
                        </p>
                    </div>
                </div>

                <template v-for="data in [dataAberta]" :key="data.id">
                    <div
                        class="space-y-3 rounded-md border p-4"
                        :data-test="`imagens-${data.id}`"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-medium">Imagens da data</p>
                            <Badge
                                v-if="!data.pecas.topo"
                                variant="secondary"
                                :data-test="`imagens-estado-${data.id}`"
                            >
                                Sem o Topo: nada aparece
                            </Badge>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Formatos aceitos: PNG, WebP (com fundo transparente)
                            ou SVG. Até {{ limites.megabytes }} MB,
                            {{ limites.megapixels }} megapixels e
                            {{ limites.lado }} px por lado em cada arquivo:
                            imagens de 8K ou mais são bem-vindas, para o zoom
                            ficar nítido. O topo é a peça principal e a única
                            obrigatória: sem ele, a data não mostra nada.
                        </p>
                        <p
                            class="text-xs text-muted-foreground"
                            :data-test="`limites-da-animacao-${data.id}`"
                        >
                            Peça animada: GIF, WebP animado ou APNG, com fundo
                            transparente. Até
                            {{ limites.animada.megabytes }} MB,
                            {{ limites.animada.lado }} px por lado e
                            {{ limites.animada.quadros }} quadros. A animação
                            vai inteira a cada página, como foi enviada (sem
                            versão reduzida), por isso as medidas recomendadas
                            são menores. Quem usa "reduzir movimento" vê só o
                            primeiro quadro.
                        </p>
                        <p
                            class="text-xs text-muted-foreground"
                            :data-test="`observacao-do-zoom-${data.id}`"
                        >
                            Com zoom, a imagem cresce para dentro a partir da
                            borda da janela; o excesso no sentido do comprimento
                            fica centralizado (topo e rodapé) ou para baixo
                            (laterais). O zoom de cada peça é multiplicado pelo
                            que a pessoa escolher (50% a 200%), nunca abaixo de
                            100%.
                        </p>

                        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            <div
                                v-for="lugar in lugares"
                                :key="lugar.chave"
                                class="flex flex-col gap-2 rounded-md border p-3"
                                :data-test="`peca-${data.id}-${lugar.chave}`"
                            >
                                <div class="flex items-center gap-2">
                                    <p class="text-sm font-medium">
                                        {{ lugar.nome }}
                                    </p>
                                    <Badge
                                        v-if="lugar.chave === 'topo'"
                                        variant="outline"
                                        >Obrigatória</Badge
                                    >
                                    <Badge
                                        v-if="
                                            data.pecas[lugar.chave]?.formato ===
                                            'animada'
                                        "
                                        variant="secondary"
                                        :data-test="`peca-animada-${data.id}-${lugar.chave}`"
                                        >Animada</Badge
                                    >
                                </div>
                                <p
                                    class="text-xs text-muted-foreground"
                                    :data-test="`peca-medidas-${data.id}-${lugar.chave}`"
                                >
                                    {{ lugar.medidas }}
                                </p>
                                <p
                                    class="text-xs text-muted-foreground"
                                    :data-test="`peca-medidas-animada-${data.id}-${lugar.chave}`"
                                >
                                    {{ medidasAnimada(lugar) }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ lugar.dica }}
                                </p>

                                <template v-if="data.pecas[lugar.chave]">
                                    <img
                                        :src="data.pecas[lugar.chave]!.src"
                                        :srcset="
                                            data.pecas[lugar.chave]!.srcset ??
                                            undefined
                                        "
                                        sizes="320px"
                                        :alt="`${lugar.nome}: ${data.nome}`"
                                        loading="lazy"
                                        decoding="async"
                                        class="h-28 w-full rounded border bg-[repeating-conic-gradient(#e5e7eb_0%_25%,transparent_0%_50%)] bg-[length:16px_16px] object-contain"
                                        :data-test="`peca-miniatura-${data.id}-${lugar.chave}`"
                                    />
                                    <p class="text-xs">
                                        {{
                                            descricaoDaPeca(
                                                data.pecas[lugar.chave]!,
                                            )
                                        }}
                                    </p>
                                    <Campo
                                        rotulo="Zoom"
                                        :para="`zoom-${data.id}-${lugar.chave}`"
                                        :erro="
                                            erroDoZoom[
                                                chaveDaPeca(
                                                    data.id,
                                                    lugar.chave,
                                                )
                                            ]
                                        "
                                    >
                                        <div class="flex items-center gap-2">
                                            <input
                                                :id="`zoom-${data.id}-${lugar.chave}`"
                                                type="range"
                                                :min="ZOOM_MINIMO"
                                                :max="ZOOM_MAXIMO"
                                                step="5"
                                                :value="
                                                    zoomDasPecas[
                                                        chaveDaPeca(
                                                            data.id,
                                                            lugar.chave,
                                                        )
                                                    ]
                                                "
                                                class="h-2 flex-1 cursor-pointer accent-primary"
                                                :aria-label="`Zoom de ${lugar.nome} de ${data.nome}`"
                                                :disabled="
                                                    salvandoZoom ===
                                                    chaveDaPeca(
                                                        data.id,
                                                        lugar.chave,
                                                    )
                                                "
                                                :data-test="`zoom-${data.id}-${lugar.chave}`"
                                                @input="
                                                    ajustarZoom(
                                                        data.id,
                                                        lugar.chave,
                                                        (
                                                            $event.target as HTMLInputElement
                                                        ).value,
                                                    )
                                                "
                                                @change="
                                                    salvarZoom(
                                                        data.id,
                                                        lugar.chave,
                                                    )
                                                "
                                            />
                                            <div
                                                class="flex items-center gap-1"
                                            >
                                                <Input
                                                    type="number"
                                                    :min="ZOOM_MINIMO"
                                                    :max="ZOOM_MAXIMO"
                                                    step="5"
                                                    class="w-20"
                                                    :model-value="
                                                        zoomDasPecas[
                                                            chaveDaPeca(
                                                                data.id,
                                                                lugar.chave,
                                                            )
                                                        ]
                                                    "
                                                    :aria-label="`Zoom de ${lugar.nome} de ${data.nome} (%)`"
                                                    :data-test="`zoom-${data.id}-${lugar.chave}-numero`"
                                                    @update:model-value="
                                                        ajustarZoom(
                                                            data.id,
                                                            lugar.chave,
                                                            $event,
                                                        )
                                                    "
                                                    @change="
                                                        salvarZoom(
                                                            data.id,
                                                            lugar.chave,
                                                        )
                                                    "
                                                />
                                                <span
                                                    class="text-sm text-muted-foreground"
                                                    >%</span
                                                >
                                                <Spinner
                                                    v-if="
                                                        salvandoZoom ===
                                                        chaveDaPeca(
                                                            data.id,
                                                            lugar.chave,
                                                        )
                                                    "
                                                />
                                            </div>
                                        </div>
                                    </Campo>
                                </template>
                                <p v-else class="text-xs text-muted-foreground">
                                    Nenhuma imagem enviada.
                                </p>

                                <div class="mt-auto flex flex-wrap gap-2">
                                    <input
                                        :ref="
                                            (el) =>
                                                (seletores[
                                                    chaveDaPeca(
                                                        data.id,
                                                        lugar.chave,
                                                    )
                                                ] =
                                                    el as HTMLInputElement | null)
                                        "
                                        type="file"
                                        accept=".png,.webp,.gif,.svg,image/png,image/webp,image/gif,image/svg+xml"
                                        class="hidden"
                                        :data-test="`peca-arquivo-${data.id}-${lugar.chave}`"
                                        @change="
                                            enviarPeca(
                                                data.id,
                                                lugar.chave,
                                                $event,
                                            )
                                        "
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :disabled="enviando !== null"
                                        :data-test="`peca-enviar-${data.id}-${lugar.chave}`"
                                        @click="
                                            escolherArquivo(
                                                data.id,
                                                lugar.chave,
                                            )
                                        "
                                    >
                                        <template
                                            v-if="
                                                enviando ===
                                                chaveDaPeca(
                                                    data.id,
                                                    lugar.chave,
                                                )
                                            "
                                        >
                                            <Spinner />
                                            {{
                                                progresso !== null &&
                                                progresso < 100
                                                    ? `Enviando… ${progresso}%`
                                                    : 'Gerando as versões…'
                                            }}
                                        </template>
                                        <template v-else>
                                            <ImageUp />
                                            {{
                                                data.pecas[lugar.chave]
                                                    ? 'Trocar'
                                                    : 'Enviar'
                                            }}
                                        </template>
                                    </Button>
                                    <Button
                                        v-if="data.pecas[lugar.chave]"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :disabled="enviando !== null"
                                        :data-test="`peca-remover-${data.id}-${lugar.chave}`"
                                        @click="removerPeca(data, lugar)"
                                    >
                                        <Trash2 /> Remover
                                    </Button>
                                </div>
                                <p
                                    v-if="
                                        erroDaPeca[
                                            chaveDaPeca(data.id, lugar.chave)
                                        ]
                                    "
                                    class="text-sm text-destructive"
                                    :data-test="`peca-erro-${data.id}-${lugar.chave}`"
                                >
                                    {{
                                        erroDaPeca[
                                            chaveDaPeca(data.id, lugar.chave)
                                        ]
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        class="space-y-3 rounded-md border p-4"
                        :data-test="`camadas-${data.id}`"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-medium">Ordem das camadas</p>
                            <Spinner v-if="salvandoCamadas === data.id" />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Qual peça fica por cima de qual onde elas se
                            encontram. A primeira da lista fica por cima de
                            todas; a última, embaixo. Salva na hora.
                        </p>
                        <ol class="divide-y rounded-md border">
                            <li
                                v-for="(lugar, i) in camadasDeCimaParaBaixo(
                                    data.id,
                                )"
                                :key="lugar"
                                class="flex items-center gap-3 px-3 py-2 text-sm"
                                :data-test="`camada-${data.id}-${lugar}`"
                            >
                                <span
                                    class="w-5 text-right text-xs text-muted-foreground"
                                    >{{ i + 1 }}</span
                                >
                                <span class="flex-1">{{
                                    nomeDoLugar(lugar)
                                }}</span>
                                <Badge
                                    v-if="!data.pecas[lugar]"
                                    variant="secondary"
                                    >Sem imagem</Badge
                                >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="
                                        i === 0 || salvandoCamadas === data.id
                                    "
                                    :aria-label="`Subir ${nomeDoLugar(lugar)}`"
                                    :data-test="`camada-subir-${data.id}-${lugar}`"
                                    @click="moverCamada(data.id, lugar, 1)"
                                >
                                    <ArrowUp /> Subir
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="
                                        i ===
                                            camadasDeCimaParaBaixo(data.id)
                                                .length -
                                                1 || salvandoCamadas === data.id
                                    "
                                    :aria-label="`Descer ${nomeDoLugar(lugar)}`"
                                    :data-test="`camada-descer-${data.id}-${lugar}`"
                                    @click="moverCamada(data.id, lugar, -1)"
                                >
                                    <ArrowDown /> Descer
                                </Button>
                            </li>
                        </ol>
                    </div>
                </template>
            </template>
        </div>
    </CardDeSecao>

    <BarraDeAcoes
        v-if="administrador"
        :registro="criandoNaTela ? 'data de enfeite' : 'enfeites'"
        :criando="criandoNaTela"
        :alterado="alteradoNaTela"
        :processando="processandoNaTela"
        enviar="clique"
        @salvar="salvarTudo"
        @descartar="descartarTudo"
    />
</template>
