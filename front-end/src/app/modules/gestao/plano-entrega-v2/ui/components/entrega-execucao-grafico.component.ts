import {
  ChangeDetectionStrategy,
  Component,
  LOCALE_ID,
  computed,
  inject,
  input,
  signal,
} from '@angular/core';
import { CommonModule, formatDate, formatNumber } from '@angular/common';
import { BaseChartDirective } from 'ng2-charts';
import {
  Chart,
  ChartConfiguration,
  CategoryScale,
  LinearScale,
  LineController,
  LineElement,
  PointElement,
  Tooltip,
  Legend,
} from 'chart.js';
import annotationPlugin, { AnnotationOptions } from 'chartjs-plugin-annotation';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { EntregaDetalhe, RegistroExecucaoItem, RepeticaoUnidade, TipoMeta } from '../../infra/plano-entrega-api.client';
import { RepeticaoMetaPolicy } from '../../application/repeticao-meta.policy';
import { MetaValorPipe } from '../meta-valor.pipe';

Chart.register(CategoryScale, LinearScale, LineController, LineElement, PointElement, Tooltip, Legend, annotationPlugin);

/** Modo de visualização do gráfico (RN52). */
export type ModoGrafico = 'TODOS' | 'MENSAL';

/**
 * Ponto plotado no gráfico. O eixo X é temporal (timestamp em ms), de modo que a
 * posição horizontal reflita a data real da atualização (RN53), e não apenas a
 * ordem dos registros.
 */
interface PontoGrafico {
  /** Timestamp (ms) usado como coordenada X — espaçamento temporal real. */
  x: number;
  /** Valor Atingido (coordenada Y). null representa uma quebra de linha (início de repetição). */
  y: number | null;
  /** true quando o ponto representa o progresso inicial (baseline), não um registro (RN49/RN68). */
  inicial: boolean;
}

/** Nomes abreviados dos meses (pt-BR), para o modo "Agrupar por mês". */
const MESES_ABREVIADOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

/** Cor do ponto/baseline do progresso inicial (distinta da série de execução). */
const COR_PROGRESSO_INICIAL = '#FF9800';
/** Cor da série de Valores Atingidos. */
const COR_SERIE = '#1351b4';
/** Cor dos marcadores de repetição (RN56). */
const COR_MARCADOR_REPETICAO = '#9C27B0';

/** Raio (px) da área sensível ao hover das linhas de repetição, além da espessura. */
const HIT_TOLERANCE_PX = 8;

/**
 * Gráfico de Evolução da Execução da Meta (RN49-RN58).
 *
 * Exibe a evolução dos Valores Atingidos ao longo da execução da Entrega. O
 * progresso ao início do plano é plotado como ponto especial (cor distinta), e a
 * meta aparece como teto sugerido. O percentual de alcance NÃO é exibido — o
 * conceito foi removido do fluxo v2 (tipo de meta percentual + progresso inicial).
 *
 * O eixo X é linear por timestamp, garantindo o espaçamento temporal correto
 * (RN53). Modos (RN52): Todos os registros (data exata) e Agrupar por mês (um
 * ponto por mês, o último valor registrado no mês — RN54/RN55).
 */
@Component({
  selector: 'app-entrega-execucao-grafico',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, BaseChartDirective, WebcomponentsAngularModule, MetaValorPipe],
  templateUrl: './entrega-execucao-grafico.component.html',
  styleUrl: './entrega-execucao-grafico.component.scss',
})
export class EntregaExecucaoGraficoComponent {
  private readonly locale = inject(LOCALE_ID);

  /** Detalhe da entrega (meta, progresso inicial, tipo de meta, repetição, datas). */
  readonly entrega = input.required<EntregaDetalhe>();

  /** Registros de execução da entrega (ordem arbitrária; o componente ordena por data). */
  readonly registros = input<RegistroExecucaoItem[]>([]);

  /** Modo de visualização corrente (RN52). */
  readonly modo = signal<ModoGrafico>('TODOS');

  /** true quando não há registro de execução (apenas o baseline do progresso inicial). */
  readonly semRegistros = computed(() => this.registros().length === 0);

  /** Baseline: progresso ao início do plano, plotado na data_inicio da Entrega (RN49). */
  private readonly pontoInicial = computed<PontoGrafico | null>(() => {
    const e = this.entrega();
    if (!e.data_inicio) return null;
    return { x: this.timestamp(e.data_inicio), y: e.progresso_inicio ?? 0, inicial: true };
  });

  /** Pontos de execução ordenados por data de referência (crescente — RN53). */
  private readonly pontosExecucao = computed<PontoGrafico[]>(() =>
    this.registros()
      .map((r) => ({ x: this.timestamp(r.data_referencia), y: r.valor_atingido, inicial: false }))
      .sort((a, b) => a.x - b.x),
  );

  /**
   * Pontos do modo "Todos os registros": baseline do progresso inicial (RN49) +
   * registros, no eixo temporal linear (espaçamento por data real — RN53).
   */
  private readonly pontos = computed<PontoGrafico[]>(() => {
    const inicial = this.pontoInicial();
    const execucao = this.pontosExecucao();
    return inicial ? [inicial, ...execucao] : execucao;
  });

  /**
   * Série do modo "Agrupar por mês": um ponto por mês (eixo categórico, meses
   * igualmente espaçados), com o último Valor Atingido registrado no mês (RN54/RN55).
   * O progresso inicial NÃO é considerado neste modo.
   */
  private readonly pontosMensais = computed<{ labels: string[]; valores: number[] }>(() => {
    const porMes = new Map<string, number>();
    for (const p of this.pontosExecucao()) {
      if (p.y === null) continue; // pontos de execução sempre têm valor; guarda de tipo
      porMes.set(this.chaveMes(p.x), p.y); // pontos já ordenados: o último do mês prevalece
    }
    const chaves = [...porMes.keys()].sort();
    return {
      labels: chaves.map((c) => this.rotuloMesChave(c)),
      valores: chaves.map((c) => porMes.get(c)!),
    };
  });

  /** Timestamps programados para cada repetição da meta, como marcadores no eixo X (RN56). */
  private readonly marcadoresRepeticao = computed<number[]>(() => {
    const e = this.entrega();
    if (!e.repeticao_ativa || !e.data_inicio || !e.repeticao_valor || !e.repeticao_unidade) {
      return [];
    }
    return this.calcularTimestampsRepeticao(e.data_inicio, e.data_fim, e.repeticao_valor, e.repeticao_unidade as RepeticaoUnidade);
  });

  readonly chartData = computed<ChartConfiguration<'line'>['data']>(() => {
    return this.modo() === 'MENSAL' ? this.chartDataMensal() : this.chartDataTodos();
  });

  /** Dados do modo "Todos os registros": eixo temporal com baseline destacado. */
  private chartDataTodos(): ChartConfiguration<'line'>['data'] {
    // RN57/RN58: cada repetição ocupa uma seção própria do gráfico. Inserir um
    // ponto {x: inicioRepeticao, y: null} entre os registros interrompe a linha no
    // exato início do ciclo (spanGaps:false) — sem desenhar queda a zero.
    const itens = this.pontosComQuebras();

    return {
      datasets: [
        {
          label: 'Valor Atingido',
          data: itens.map((p) => ({ x: p.x, y: p.y })),
          borderColor: COR_SERIE,
          backgroundColor: COR_SERIE + '33',
          pointBackgroundColor: itens.map((p) => (p.inicial ? COR_PROGRESSO_INICIAL : COR_SERIE)),
          pointBorderColor: itens.map((p) => (p.inicial ? COR_PROGRESSO_INICIAL : COR_SERIE)),
          pointRadius: itens.map((p) => (p.y === null ? 0 : p.inicial ? 6 : 4)),
          fill: false,
          tension: 0,
          spanGaps: false,
        },
      ],
    };
  }

  /**
   * Pontos do modo "Todos os registros" acrescidos de um ponto nulo em cada início
   * de repetição (RN57/RN58), tudo ordenado por data. O ponto nulo quebra a linha,
   * isolando cada repetição em sua própria seção. Memoizado (lido no dataset e no
   * tooltip de cada ponto).
   */
  private readonly pontosComQuebras = computed<PontoGrafico[]>(() => {
    const quebras: PontoGrafico[] = this.marcadoresRepeticao().map((x) => ({ x, y: null, inicial: false }));
    return [...this.pontos(), ...quebras].sort((a, b) => {
      if (a.x !== b.x) return a.x - b.x;
      // Mesma data: a quebra (y nulo) vem antes do registro, para que um registro no
      // dia do início da repetição inicie a NOVA seção, não a anterior.
      return this.ordemQuebra(a) - this.ordemQuebra(b);
    });
  });

  /** Prioridade de ordenação em empate de data: quebra (0) antes de ponto com valor (1). */
  private ordemQuebra(p: PontoGrafico): number {
    return p.y === null ? 0 : 1;
  }

  /** Dados do modo "Agrupar por mês": eixo categórico, um ponto por mês (sem baseline). */
  private chartDataMensal(): ChartConfiguration<'line'>['data'] {
    const { labels, valores } = this.pontosMensais();

    return {
      labels,
      datasets: [
        {
          label: 'Valor Atingido',
          data: valores,
          borderColor: COR_SERIE,
          backgroundColor: COR_SERIE + '33',
          pointBackgroundColor: COR_SERIE,
          pointBorderColor: COR_SERIE,
          pointRadius: 4,
          fill: false,
          tension: 0,
        },
      ],
    };
  }

  readonly chartOptions = computed<ChartConfiguration<'line'>['options']>(() => {
    const e = this.entrega();
    const tipo = e.tipo_meta;
    const meta = e.meta_valor;
    const mensal = this.modo() === 'MENSAL';

    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        // RN56/RN58: linhas verticais de início de repetição (somente no eixo
        // temporal). O label aparece no hover da linha — recurso nativo do plugin.
        annotation: {
          annotations: mensal ? {} : this.anotacoesRepeticao(),
        },
        tooltip: {
          callbacks: {
            // Título do tooltip: no modo mensal, o rótulo da categoria (mês); no
            // modo "todos", a data exata do ponto.
            title: (itens) => {
              if (mensal) return String(itens[0]?.label ?? '');
              return this.rotuloData(Number(itens[0]?.parsed?.x));
            },
            // RN50/RN51: "Valor Atingido / Meta" (sem percentual de alcance).
            label: (ctx) => {
              const valor = this.formatarValor(Number(ctx.parsed.y), tipo);
              if (!mensal && this.pontosComQuebras()[ctx.dataIndex]?.inicial) {
                return `Progresso inicial: ${valor}`;
              }
              return `Valor Atingido: ${valor} / Meta: ${this.formatarValor(meta, tipo)}`;
            },
          },
        },
      },
      scales: {
        x: mensal
          ? {
              // RN54: eixo categórico — um ponto por mês, meses igualmente espaçados.
              type: 'category',
              ticks: { maxRotation: 45, minRotation: 0 },
            }
          : {
              // RN53: eixo temporal linear — a posição reflete a data real. Evita a
              // dependência de um date-adapter mantendo os ticks como timestamps.
              type: 'linear',
              ticks: {
                autoSkip: true,
                maxRotation: 45,
                minRotation: 0,
                callback: (value) => this.rotuloData(Number(value)),
              },
            },
        y: {
          // RN49: escala por valores absolutos (não fixa 0-100). Começa em 0 e
          // sugere a meta como teto para dar contexto ao progresso.
          beginAtZero: true,
          suggestedMax: meta > 0 ? meta : undefined,
          ticks: {
            callback: (value) => this.formatarValor(Number(value), tipo),
          },
        },
      },
    };
  });

  definirModo(modo: ModoGrafico): void {
    this.modo.set(modo);
  }

  /**
   * Anotações de linha vertical para cada início de repetição (RN56/RN58). O plugin
   * chartjs-plugin-annotation desenha a linha e exibe o label (data) no hover —
   * substitui o desenho manual e a detecção de mouse feitos antes.
   */
  private anotacoesRepeticao(): Record<string, AnnotationOptions> {
    const anotacoes: Record<string, AnnotationOptions> = {};
    this.marcadoresRepeticao().forEach((ts, i) => {
      anotacoes[`repeticao-${i}`] = {
        type: 'line',
        scaleID: 'x',
        value: ts,
        borderColor: COR_MARCADOR_REPETICAO,
        borderWidth: 1,
        borderDash: [4, 4],
        // Amplia a área sensível ao hover além da espessura da linha (RN56).
        hitTolerance: HIT_TOLERANCE_PX,
        label: {
          display: false,
          content: `Repetição: ${this.rotuloData(ts)}`,
          position: 'start',
          backgroundColor: COR_MARCADOR_REPETICAO,
          color: '#fff',
          font: { size: 11 },
          padding: 4,
        },
        enter: ({ element }) => {
          element.label!.options.display = true;
          return true; // solicita re-render para exibir o label
        },
        leave: ({ element }) => {
          element.label!.options.display = false;
          return true;
        },
      };
    });
    return anotacoes;
  }

  // ── Agrupamento mensal ────────────────────────────────────────────

  /** Chave de mês ("YYYY-MM") a partir de um timestamp, para agrupamento/ordenação. */
  private chaveMes(ts: number): string {
    const d = new Date(ts);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
  }

  /** Rótulo de mês ("mmm/aaaa") a partir de uma chave "YYYY-MM" (eixo categórico). */
  private rotuloMesChave(chave: string): string {
    const [ano, mes] = chave.split('-').map(Number);
    return `${MESES_ABREVIADOS[mes - 1]}/${ano}`;
  }

  // ── Datas de repetição ────────────────────────────────────────────

  /**
   * Timestamps dos inícios de cada nova repetição (RN56/RN58). Reusa a
   * RepeticaoMetaPolicy — a mesma regra do cadastro/edição (RN36): a conversão de
   * unidade é em dias (DIA=1, SEMANA=7, MES=30) e cada ciclo tem `valor×dias` dias.
   * O 1º ciclo começa na data_inicio (sem marcador); os marcadores correspondem ao
   * início dos ciclos seguintes: data_inicio + k×diasPorPeriodo, k=1..numeroPeriodos-1.
   */
  private calcularTimestampsRepeticao(
    dataInicio: string,
    dataFim: string | null,
    valor: number,
    unidade: RepeticaoUnidade,
  ): number[] {
    if (!dataFim) return []; // sem vigência definida não há como projetar os ciclos

    const inicio = this.paraData(dataInicio);
    const calc = RepeticaoMetaPolicy.calcular(valor, unidade, inicio, this.paraData(dataFim));
    if (calc === null) return [];

    const datas: number[] = [];
    for (let ciclo = 1; ciclo < calc.numeroPeriodos; ciclo++) {
      const data = new Date(inicio);
      data.setDate(data.getDate() + ciclo * calc.diasPorPeriodo);
      datas.push(data.getTime());
    }
    return datas;
  }

  // ── Helpers de data/valor ─────────────────────────────────────────

  /**
   * Converte uma data ISO (YYYY-MM-DD...) para um Date no fuso local, à meia-noite.
   * Faz o parse manual para evitar o `new Date('YYYY-MM-DD')`, que interpreta a
   * string como UTC e desloca o dia em fusos negativos.
   */
  private paraData(valor: string): Date {
    const match = valor.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return new Date(valor);
    const [, ano, mes, dia] = match;
    return new Date(Number(ano), Number(mes) - 1, Number(dia));
  }

  /** Timestamp (ms) de uma data ISO, à meia-noite no fuso local. */
  private timestamp(valor: string): number {
    return this.paraData(valor).getTime();
  }

  /** Rótulo de data exata (dd/MM/yyyy) a partir de um timestamp. */
  private rotuloData(ts: number): string {
    return Number.isFinite(ts) ? formatDate(ts, 'dd/MM/yyyy', this.locale) : '';
  }

  /** Formata o valor com até uma casa decimal e "%" quando a meta é percentual. */
  private formatarValor(valor: number, tipo: TipoMeta): string {
    const formatado = formatNumber(valor, this.locale, '1.0-1');
    return tipo === 'PORCENTAGEM' ? `${formatado}\u00A0%` : formatado;
  }
}
