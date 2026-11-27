import {
  ChangeDetectionStrategy,
  Component,
  LOCALE_ID,
  computed,
  inject,
  input,
} from '@angular/core';
import { CommonModule, formatDate } from '@angular/common';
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
  LegendItem,
  Plugin,
} from 'chart.js';
import annotationPlugin from 'chartjs-plugin-annotation';
import ChartDataLabels from 'chartjs-plugin-datalabels';
import type { Context } from 'chartjs-plugin-datalabels';
import { EntregaDetalhe, RegistroExecucaoV2Item } from '../../infra/plano-entrega-api.client';
import { MetaValorPipe } from '../meta-valor.pipe';
import { rotuloAcumulado, rotuloRealizadoPeriodo } from '../../application/registros-execucao-rotulos';

Chart.register(CategoryScale, LinearScale, LineController, LineElement, PointElement, Tooltip, Legend, annotationPlugin);

// O canvas não lê variáveis CSS: os tokens do govbr-ds são resolvidos em runtime, com fallback.
function valorToken(token: string, fallback: string): string {
  const valor = typeof document === 'undefined'
    ? ''
    : getComputedStyle(document.documentElement).getPropertyValue(token).trim();
  return valor || fallback;
}

// Tokens numéricos (ex.: '16.8px', '600'); valor não numérico cai no fallback.
function numeroToken(token: string, fallback: number): number {
  const valor = parseFloat(valorToken(token, ''));
  return Number.isNaN(valor) ? fallback : valor;
}

export const TRACEJADO = [6, 4];
const TRACEJADO_META = [2, 2];
// Sem token equivalente no @govbr-ds/core 3.7.0.
const COR_META = '#e52265';
// Espaço mínimo (px) entre o ponto e a borda do gráfico para caber o rótulo.
const ESPACO_ROTULO = 22;

interface PontoSerie {
  x: number; // timestamp (ms)
  y: number;
  registro: boolean; // fim de período com registro (recebe bolinha)
  lacuna: boolean; // segmento que chega a este ponto é tracejado
}

/**
 * Evolução da execução da meta: séries "realizado no período" e "acumulado", com
 * períodos registrados em linha contínua, lacunas tracejadas e a meta como teto.
 */
@Component({
  selector: 'app-entrega-execucao-grafico',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, BaseChartDirective],
  providers: [MetaValorPipe],
  templateUrl: './entrega-execucao-grafico.component.html',
  styleUrl: './entrega-execucao-grafico.component.scss',
})
export class EntregaExecucaoGraficoComponent {
  private readonly locale = inject(LOCALE_ID);
  private readonly metaValor = inject(MetaValorPipe);

  readonly cores = {
    realizado: valorToken('--blue-warm-vivid-70', '#1351b4'),
    acumulado: valorToken('--green-cool-vivid-50', '#168821'),
    periodo: valorToken('--gray-60', '#636363'),
    legenda: valorToken('--gray-80', '#333333'),
    meta: COR_META,
  };

  readonly fonteLegenda = {
    family: valorToken('--font-family-base', 'Rawline, Raleway, sans-serif'),
    size: numeroToken('--font-size-scale-down-01', 16.8),
    weight: numeroToken('--font-weight-light', 600),
  };

  // Registrado só neste gráfico (via `[plugins]`) para não afetar os demais.
  readonly chartPlugins: Plugin<'line'>[] = [ChartDataLabels as Plugin<'line'>];

  readonly entrega = input.required<EntregaDetalhe>();

  readonly registros = input<RegistroExecucaoV2Item[]>([]);

  readonly semRegistros = computed(() => this.registros().length === 0);

  readonly rotuloSerieRealizado = computed(() => rotuloRealizadoPeriodo(this.entrega().tipo_meta));

  readonly rotuloSerieAcumulado = computed(() => rotuloAcumulado(this.entrega().tipo_meta));

  private readonly registrosOrdenados = computed<RegistroExecucaoV2Item[]>(() =>
    [...this.registros()].sort(
      (a, b) => a.periodo_inicio.localeCompare(b.periodo_inicio) || a.periodo_fim.localeCompare(b.periodo_fim),
    ),
  );

  private readonly tsInicio = computed<number | null>(() => {
    const inicio = this.entrega().data_inicio;
    return inicio ? this.timestamp(inicio) : null;
  });

  private readonly tsFim = computed<number | null>(() => {
    const fim = this.entrega().data_fim;
    return fim ? this.timestamp(fim) : null;
  });

  // Ticks do eixo X: início/fim da entrega, fim de cada registro e fim de cada lacuna.
  readonly eixoX = computed<number[]>(() => {
    const xs = new Set<number>();
    const inicio = this.tsInicio();
    if (inicio !== null) xs.add(inicio);
    for (const p of this.serieRealizado()) {
      if (p.registro || p.lacuna) xs.add(p.x);
    }
    const fim = this.tsFim();
    if (fim !== null) xs.add(fim);
    return [...xs].sort((a, b) => a - b);
  });

  // Parte do valor do registro anterior no início do período: a variação fica dentro do período, não na lacuna.
  private readonly serieRealizado = computed<PontoSerie[]>(() =>
    this.construirSerie(
      (r) => r.realizado_periodo,
      (anterior) => anterior?.realizado_periodo ?? 0,
    ),
  );

  private readonly serieAcumulado = computed<PontoSerie[]>(() =>
    this.construirSerie(
      (r) => r.acumulado,
      (anterior) => anterior?.acumulado ?? 0,
    ),
  );

  /**
   * Percorre a vigência com o cursor `dataAtual`: registro que começa depois dele
   * gera uma lacuna tracejada antes do período; o cursor avança para o dia seguinte
   * ao fim (períodos inclusivos). Após o último registro, lacuna até o fim da entrega.
   */
  private construirSerie(
    valor: (r: RegistroExecucaoV2Item) => number,
    valorInicio: (anterior: RegistroExecucaoV2Item | null) => number,
  ): PontoSerie[] {
    const pontos: PontoSerie[] = [];
    const registros = this.registrosOrdenados();
    const fimEntrega = this.tsFim();
    let dataAtual: number | null = this.tsInicio();
    let anterior: RegistroExecucaoV2Item | null = null;

    for (const r of registros) {
      const xIni = this.timestamp(r.periodo_inicio);
      const xFim = this.timestamp(r.periodo_fim);
      const yIni = valorInicio(anterior);
      const ultimoX = pontos.length ? pontos[pontos.length - 1].x : null;
      const comecaEmDataAtual = dataAtual === null || xIni <= dataAtual;

      if (!comecaEmDataAtual && ultimoX === null) {
        pontos.push({ x: dataAtual as number, y: yIni, registro: false, lacuna: false });
      }

      // Sem ponto de início se coincidir com o fim ou sobrepor o anterior (X crescente).
      if (xIni < xFim && (ultimoX === null || xIni > ultimoX)) {
        pontos.push({ x: xIni, y: yIni, registro: false, lacuna: !comecaEmDataAtual });
        pontos.push({ x: xFim, y: valor(r), registro: true, lacuna: false });
      } else {
        pontos.push({ x: xFim, y: valor(r), registro: true, lacuna: !comecaEmDataAtual });
      }

      const proximoDia = this.diaSeguinte(xFim);
      dataAtual = dataAtual === null ? proximoDia : Math.max(dataAtual, proximoDia);
      anterior = r;
    }

    if (anterior && dataAtual !== null && fimEntrega !== null && dataAtual <= fimEntrega) {
      pontos.push({ x: fimEntrega, y: valor(anterior), registro: false, lacuna: true });
    }

    return pontos;
  }

  readonly chartData = computed<ChartConfiguration<'line'>['data']>(() => {
    const realizado = this.serieRealizado();
    const acumulado = this.serieAcumulado();
    const { realizado: corRealizado, acumulado: corAcumulado } = this.cores;

    return {
      datasets: [
        {
          label: this.rotuloSerieRealizado(),
          data: realizado.map((p) => ({ x: p.x, y: p.y })),
          borderColor: corRealizado,
          pointBackgroundColor: realizado.map((p) => (p.registro ? corRealizado : 'transparent')),
          pointBorderColor: realizado.map((p) => (p.registro ? corRealizado : 'transparent')),
          pointRadius: realizado.map((p) => (p.registro ? 4 : 0)),
          fill: false,
          tension: 0,
          segment: {
            borderDash: (ctx) => (realizado[ctx.p1DataIndex]?.lacuna ? TRACEJADO : undefined),
          },
        },
        {
          label: this.rotuloSerieAcumulado(),
          data: acumulado.map((p) => ({ x: p.x, y: p.y })),
          borderColor: corAcumulado,
          pointBackgroundColor: acumulado.map((p) => (p.registro ? corAcumulado : 'transparent')),
          pointBorderColor: acumulado.map((p) => (p.registro ? corAcumulado : 'transparent')),
          pointRadius: acumulado.map((p) => (p.registro ? 4 : 0)),
          fill: false,
          tension: 0,
          segment: {
            borderDash: (ctx) => (acumulado[ctx.p1DataIndex]?.lacuna ? TRACEJADO : undefined),
          },
        },
      ],
    };
  });

  readonly chartOptions = computed<ChartConfiguration<'line'>['options']>(() => {
    const series = [this.serieRealizado(), this.serieAcumulado()];
    const e = this.entrega();
    const tipo = e.tipo_meta;
    const meta = e.meta_valor;
    const inicio = this.tsInicio();
    const fim = this.tsFim();
    const xs = this.eixoX();
    const cores = this.cores;
    const itensLegenda = this.itensLegenda(meta > 0);

    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          display: true,
          position: 'top',
          align: 'start',
          // Itens fixos (séries, tipos de trecho e meta): o clique não oculta séries.
          onClick: () => undefined,
          labels: {
            usePointStyle: true,
            generateLabels: () => itensLegenda,
            color: cores.legenda,
            font: this.fonteLegenda,
          },
        },
        datalabels: {
          display: (ctx) => series[ctx.datasetIndex]?.[ctx.dataIndex]?.registro === true,
          formatter: (valor: { y: number }) => this.metaValor.transform(valor.y, tipo),
          align: (ctx) => this.alinharRotulo(ctx),
          anchor: 'center',
          offset: 6,
          color: (ctx) => (ctx.datasetIndex === 0 ? cores.realizado : cores.acumulado),
          font: { size: 11, weight: 'bold' },
        },
        annotation: {
          annotations: {
            ...(meta > 0
              ? {
                meta: {
                  type: 'line' as const,
                  yMin: meta,
                  yMax: meta,
                  borderColor: cores.meta,
                  borderWidth: 1,
                  borderDash: TRACEJADO_META,
                },
              }
              : {}),
          },
        },
        tooltip: {
          callbacks: {
            title: (itens) => this.rotuloData(Number(itens[0]?.parsed?.x)),
            label: (ctx) => `${ctx.dataset.label}: ${this.metaValor.transform(Number(ctx.parsed.y), tipo)}`,
          },
        },
      },
      scales: {
        x: {
          // Eixo linear de timestamps: posição pela data real, sem date-adapter.
          type: 'linear',
          min: inicio ?? undefined,
          max: fim ?? undefined,
          afterBuildTicks: (scale) => {
            scale.ticks = xs.map((value) => ({ value }));
          },
          ticks: {
            autoSkip: false,
            maxRotation: 45,
            minRotation: 0,
            callback: (value) => this.rotuloData(Number(value), 'dd/MM'),
          },
        },
        y: {
          beginAtZero: true,
          suggestedMax: meta > 0 ? meta : undefined,
          ticks: {
            callback: (value) => this.metaValor.transform(Number(value), tipo),
          },
        },
      },
    };
  });

  private itensLegenda(comMeta: boolean): LegendItem[] {
    const { realizado, acumulado, periodo, meta } = this.cores;
    const ponto = (text: string, cor: string): LegendItem => ({
      text, pointStyle: 'circle', fillStyle: cor, strokeStyle: cor, lineWidth: 1,
    });
    const linha = (text: string, cor: string, lineDash: number[] = []): LegendItem => ({
      text, pointStyle: 'line', strokeStyle: cor, lineWidth: 2, lineDash,
    });

    return [
      ponto(this.rotuloSerieRealizado(), realizado),
      ponto(this.rotuloSerieAcumulado(), acumulado),
      linha('Período com registro de execução', periodo),
      linha('Período sem registro de execução', periodo, TRACEJADO),
      ...(comMeta ? [linha('Meta', meta, TRACEJADO_META)] : []),
    ];
  }

  // Parse manual: `new Date('YYYY-MM-DD')` usa UTC e desloca o dia em fusos negativos.
  private paraData(valor: string): Date {
    const match = valor.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return new Date(valor);
    const [, ano, mes, dia] = match;
    return new Date(Number(ano), Number(mes) - 1, Number(dia));
  }

  private timestamp(valor: string): number {
    return this.paraData(valor).getTime();
  }

  // Via Date (não +24h) para ser imune a horário de verão.
  private diaSeguinte(ts: number): number {
    const d = new Date(ts);
    return new Date(d.getFullYear(), d.getMonth(), d.getDate() + 1).getTime();
  }

  // Realizado abaixo e acumulado acima do ponto; inverte quando não cabe até a borda.
  private alinharRotulo(ctx: Context): 'top' | 'bottom' {
    const preferido = ctx.datasetIndex === 0 ? 'bottom' : 'top';
    const escalaY = ctx.chart.scales['y'];
    const ponto = ctx.dataset.data[ctx.dataIndex] as { y: number } | undefined;
    if (!escalaY || !ponto) return preferido;
    const px = escalaY.getPixelForValue(ponto.y);
    if (preferido === 'bottom' && escalaY.bottom - px < ESPACO_ROTULO) return 'top';
    if (preferido === 'top' && px - escalaY.top < ESPACO_ROTULO) return 'bottom';
    return preferido;
  }

  private rotuloData(ts: number, formato = 'dd/MM/yyyy'): string {
    return Number.isFinite(ts) ? formatDate(ts, formato, this.locale) : '';
  }
}
