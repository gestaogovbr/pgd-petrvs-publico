import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';

import type { LegendItem } from 'chart.js';

import { EntregaExecucaoGraficoComponent, TRACEJADO } from './entrega-execucao-grafico.component';
import { EntregaDetalhe, RegistroExecucaoV2Item } from '../../infra/plano-entrega-api.client';
import { MetaValorPipe } from '../meta-valor.pipe';

describe('EntregaExecucaoGraficoComponent', () => {
  function entregaBase(over: Partial<EntregaDetalhe> = {}): EntregaDetalhe {
    return {
      id: 'e1',
      data_inicio: '2026-01-01',
      data_fim: '2026-12-31',
      tipo_meta: 'QUANTIDADE',
      meta_valor: 100,
      valor_atingido: 0,
      ...over,
    } as unknown as EntregaDetalhe;
  }

  function registro(
    id: string,
    periodo_inicio: string,
    periodo_fim: string,
    realizado: number,
    acumulado: number,
  ): RegistroExecucaoV2Item {
    return {
      id,
      periodo_inicio,
      periodo_fim,
      realizado_periodo: realizado,
      acumulado,
      detalhamento: null,
      registrado_em: `${periodo_fim} 10:00:00`,
      responsavel: 'Fulano',
      pode_gerir: false,
    };
  }

  function timestamp(data: string): number {
    const [ano, mes, dia] = data.split('-').map(Number);
    return new Date(ano, mes - 1, dia).getTime();
  }

  type PontoDataset = { x: number; y: number }[];
  type SegmentFn = (ctx: { p1DataIndex: number }) => number[] | undefined;

  function pontos(page: EntregaExecucaoGraficoComponent, serie = 0): PontoDataset {
    return page.chartData().datasets[serie].data as PontoDataset;
  }

  function segmentFn(page: EntregaExecucaoGraficoComponent, serie = 0): SegmentFn {
    const seg = (page.chartData().datasets[serie] as { segment?: { borderDash?: SegmentFn } }).segment;
    return seg?.borderDash as SegmentFn;
  }

  function criar(entrega: EntregaDetalhe, registros: RegistroExecucaoV2Item[] = []): EntregaExecucaoGraficoComponent {
    TestBed.configureTestingModule({
      imports: [EntregaExecucaoGraficoComponent],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });
    const fixture = TestBed.createComponent(EntregaExecucaoGraficoComponent);
    fixture.componentRef.setInput('entrega', entrega);
    fixture.componentRef.setInput('registros', registros);
    fixture.detectChanges();
    return fixture.componentInstance;
  }

  it('tem duas séries com os rótulos por tipo de meta (quantidade)', () => {
    const page = criar(entregaBase(), [registro('r1', '2026-01-01', '2026-01-31', 30, 30)]);
    const datasets = page.chartData().datasets;
    expect(datasets.length).toBe(2);
    expect(datasets[0].label).toBe('Quantidade realizada no período');
    expect(datasets[1].label).toBe('Quantidade acumulada nesta entrega');
  });

  it('tem duas séries com os rótulos por tipo de meta (percentual)', () => {
    const page = criar(
      entregaBase({ tipo_meta: 'PORCENTAGEM' }),
      [registro('r1', '2026-01-01', '2026-01-31', 10, 10)],
    );
    expect(page.chartData().datasets[0].label).toBe('Percentual realizado no período');
    expect(page.chartData().datasets[1].label).toBe('Percentual acumulado nesta entrega');
  });

  it('série realizado cobre cada período (início e fim) e inclui a lacuna inicial e final', () => {
    const page = criar(
      entregaBase({ data_fim: '2026-06-30' }),
      [
        registro('r1', '2026-01-05', '2026-01-31', 30, 30),
        registro('r2', '2026-03-01', '2026-03-31', 20, 50),
      ],
    );
    const serie = pontos(page, 0);
    expect(serie.map((p) => p.x)).toEqual([
      timestamp('2026-01-01'),
      timestamp('2026-01-05'),
      timestamp('2026-01-31'),
      timestamp('2026-03-01'),
      timestamp('2026-03-31'),
      timestamp('2026-06-30'),
    ]);
    // Lacunas mantêm o valor anterior (0 antes do 1º registro); a variação
    // acontece dentro do período de cada registro.
    expect(serie.map((p) => p.y)).toEqual([0, 0, 30, 30, 20, 20]);
  });

  it('série acumulado parte do acumulado anterior no início do período', () => {
    const page = criar(
      entregaBase({ data_fim: '2026-06-30' }),
      [
        registro('r1', '2026-01-01', '2026-01-31', 30, 30),
        registro('r2', '2026-03-01', '2026-03-31', 20, 50),
      ],
    );
    const acumulado = pontos(page, 1);
    expect(acumulado.map((p) => p.x)).toEqual([
      timestamp('2026-01-01'),
      timestamp('2026-01-31'),
      timestamp('2026-03-01'),
      timestamp('2026-03-31'),
      timestamp('2026-06-30'),
    ]);
    expect(acumulado.map((p) => p.y)).toEqual([0, 30, 30, 50, 50]);
  });

  it('tracejado apenas fora dos períodos: antes do 1º registro, entre registros e após o último', () => {
    const page = criar(
      entregaBase({ data_fim: '2026-06-30' }),
      [
        registro('r1', '2026-01-05', '2026-01-31', 30, 30),
        registro('r2', '2026-03-01', '2026-03-31', 20, 50),
      ],
    );
    const dash = segmentFn(page, 0);
    expect(dash({ p1DataIndex: 1 })).toEqual([6, 4]); // início da entrega → início de r1
    expect(dash({ p1DataIndex: 2 })).toBeUndefined(); // período r1
    expect(dash({ p1DataIndex: 3 })).toEqual([6, 4]); // lacuna r1 → r2
    expect(dash({ p1DataIndex: 4 })).toBeUndefined(); // período r2
    expect(dash({ p1DataIndex: 5 })).toEqual([6, 4]); // r2 → fim da entrega
  });

  it('registro começando no dia seguinte ao fim do anterior não gera lacuna', () => {
    const page = criar(
      entregaBase({ data_inicio: '2026-01-01', data_fim: '2026-02-28' }),
      [
        registro('r1', '2026-01-01', '2026-01-31', 30, 30),
        registro('r2', '2026-02-01', '2026-02-28', 20, 50),
      ],
    );
    const dash = segmentFn(page, 0);
    const total = pontos(page, 0).length;
    expect(total).toBe(4);
    for (let i = 0; i < total; i++) {
      expect(dash({ p1DataIndex: i })).toBeUndefined();
    }
  });

  it('entrega totalmente coberta por registros não tem segmentos tracejados', () => {
    const page = criar(
      entregaBase({ data_inicio: '2026-01-01', data_fim: '2026-01-31' }),
      [registro('r1', '2026-01-01', '2026-01-31', 30, 30)],
    );
    const dash = segmentFn(page, 0);
    expect(dash({ p1DataIndex: 0 })).toBeUndefined();
  });

  it('estado sem registros: séries vazias e eixo X limitado às duas datas da entrega', () => {
    const page = criar(entregaBase({ data_inicio: '2026-01-01', data_fim: '2026-12-31' }), []);
    expect(page.semRegistros()).toBeTrue();
    expect(pontos(page, 0)).toEqual([]);
    expect(pontos(page, 1)).toEqual([]);
    const x = page.chartOptions()?.scales?.['x'] as { min?: number; max?: number } | undefined;
    expect(x?.min).toBe(timestamp('2026-01-01'));
    expect(x?.max).toBe(timestamp('2026-12-31'));
  });

  it('linha da meta pontilhada presente (annotation), inclusive sem registros', () => {
    const page = criar(entregaBase({ meta_valor: 100 }), []);
    const plugins = page.chartOptions()?.plugins as {
      annotation?: { annotations?: Record<string, { yMin?: number; borderDash?: number[] }> };
    };
    const meta = plugins?.annotation?.annotations?.['meta'];
    expect(meta?.yMin).toBe(100);
    expect(meta?.borderDash).toEqual([2, 2]);
  });

  it('sem a linha da meta quando meta_valor não é positivo', () => {
    const page = criar(entregaBase({ meta_valor: 0 }), []);
    const plugins = page.chartOptions()?.plugins as {
      annotation?: { annotations?: Record<string, unknown> };
    };
    expect(plugins?.annotation?.annotations?.['meta']).toBeUndefined();
  });

  it('eixo X é linear (temporal) e a escala Y sugere a meta como teto', () => {
    const page = criar(entregaBase({ meta_valor: 250 }), []);
    const options = page.chartOptions();
    const x = options?.scales?.['x'] as { type?: string } | undefined;
    const y = options?.scales?.['y'] as { suggestedMax?: number } | undefined;
    expect(x?.type).toBe('linear');
    expect(y?.suggestedMax).toBe(250);
  });

  it('ordena os registros por início de período (crescente)', () => {
    const page = criar(
      entregaBase({ data_fim: '2026-12-31' }),
      [
        registro('r2', '2026-06-01', '2026-06-30', 20, 50),
        registro('r1', '2026-01-01', '2026-01-31', 30, 30),
      ],
    );
    const serie = pontos(page, 0);
    expect(serie[0].x).toBe(timestamp('2026-01-01'));
    expect(serie[1].x).toBe(timestamp('2026-01-31'));
    expect(serie[1].y).toBe(30);
  });

  it('eixo X exibe início/fim da entrega, fim dos registros e fim das lacunas', () => {
    const page = criar(
      entregaBase({ data_inicio: '2026-01-01', data_fim: '2026-06-30' }),
      [
        registro('r1', '2026-01-05', '2026-01-31', 30, 30),
        registro('r2', '2026-03-01', '2026-03-31', 20, 50),
      ],
    );
    expect(page.eixoX()).toEqual([
      timestamp('2026-01-01'),
      timestamp('2026-01-05'), // fim da lacuna inicial
      timestamp('2026-01-31'), // fim de r1
      timestamp('2026-03-01'), // fim da lacuna r1 → r2
      timestamp('2026-03-31'), // fim de r2
      timestamp('2026-06-30'), // fim da lacuna final / fim da entrega
    ]);
  });

  it('eixo X não inclui o início de um registro que não encerra lacuna', () => {
    const page = criar(
      entregaBase({ data_inicio: '2026-01-01', data_fim: '2026-02-28' }),
      [
        registro('r1', '2026-01-01', '2026-01-31', 30, 30),
        registro('r2', '2026-02-01', '2026-02-28', 20, 50),
      ],
    );
    expect(page.eixoX()).toEqual([timestamp('2026-01-01'), timestamp('2026-01-31'), timestamp('2026-02-28')]);
  });

  describe('legenda (Chart.js)', () => {
    type Legenda = { display?: boolean; labels?: { usePointStyle?: boolean; generateLabels?: () => LegendItem[] } };
    const legenda = (page: EntregaExecucaoGraficoComponent) => page.chartOptions()?.plugins?.legend as Legenda;
    const itens = (page: EntregaExecucaoGraficoComponent) => legenda(page).labels?.generateLabels?.() ?? [];

    it('está ativa e usa pointStyle', () => {
      const page = criar(entregaBase(), []);
      expect(legenda(page).display).toBeTrue();
      expect(legenda(page).labels?.usePointStyle).toBeTrue();
    });

    it('lista as séries, os tipos de trecho (sólido/tracejado) e a meta', () => {
      const page = criar(entregaBase({ meta_valor: 100 }), []);
      expect(itens(page).map((i) => i.text)).toEqual([
        'Quantidade realizada no período',
        'Quantidade acumulada nesta entrega',
        'Período com registro de execução',
        'Período sem registro de execução',
        'Meta',
      ]);
      const [realizado, acumulado, solido, tracejado, meta] = itens(page);
      expect(realizado.pointStyle).toBe('circle');
      expect(acumulado.pointStyle).toBe('circle');
      expect(solido.pointStyle).toBe('line');
      expect(solido.lineDash).toEqual([]);
      expect(tracejado.lineDash).toEqual(TRACEJADO);
      expect(meta.lineDash).toEqual([2, 2]);
    });

    it('sem a meta na legenda quando meta_valor não é positivo', () => {
      const page = criar(entregaBase({ meta_valor: 0 }), []);
      expect(itens(page).map((i) => i.text)).not.toContain('Meta');
    });

    it('cores dos itens iguais às das séries e da linha da meta', () => {
      const page = criar(entregaBase({ meta_valor: 100 }), [registro('r1', '2026-01-01', '2026-01-31', 30, 30)]);
      const [realizado, acumulado, , , meta] = itens(page);
      const datasets = page.chartData().datasets;
      expect(realizado.strokeStyle).toBe(datasets[0].borderColor as string);
      expect(acumulado.strokeStyle).toBe(datasets[1].borderColor as string);
      const anotacoes = (page.chartOptions()?.plugins as { annotation?: { annotations?: Record<string, { borderColor?: string }> } })
        .annotation?.annotations;
      expect(meta.strokeStyle).toBe(anotacoes?.['meta']?.borderColor as string);
    });

    it('cores lidas dos tokens do govbr-ds (fallback para os hex)', () => {
      const page = criar(entregaBase(), []);
      const raiz = getComputedStyle(document.documentElement);
      const esperado = (token: string, fallback: string) => raiz.getPropertyValue(token).trim() || fallback;
      expect(page.cores.realizado).toBe(esperado('--blue-warm-vivid-70', '#1351b4'));
      expect(page.cores.acumulado).toBe(esperado('--green-cool-vivid-50', '#168821'));
      expect(page.cores.meta).toBe('#e52265');
    });

    it('fonte e cor do texto lidas dos tokens do govbr-ds', () => {
      const page = criar(entregaBase(), []);
      const raiz = getComputedStyle(document.documentElement);
      const numero = (token: string, fallback: number) => {
        const valor = parseFloat(raiz.getPropertyValue(token));
        return Number.isNaN(valor) ? fallback : valor;
      };
      const labels = (page.chartOptions()?.plugins?.legend as { labels?: { color?: string; font?: unknown } }).labels;
      expect(labels?.font).toEqual({
        family: raiz.getPropertyValue('--font-family-base').trim() || 'Rawline, Raleway, sans-serif',
        size: numero('--font-size-scale-up-01', 16.8),
        weight: numero('--font-weight-semi-bold', 600),
      });
      expect(labels?.color).toBe(raiz.getPropertyValue('--gray-80').trim() || '#333333');
    });
  });

  describe('rótulos dos pontos (datalabels)', () => {
    type CtxLabel = { datasetIndex: number; dataIndex: number };
    function datalabels(page: EntregaExecucaoGraficoComponent) {
      return (page.chartOptions()?.plugins as unknown as {
        datalabels: {
          display: (ctx: CtxLabel) => boolean;
          formatter: (valor: { y: number }) => string;
        };
      }).datalabels;
    }

    it('exibe o valor só nos pontos de fim de registro', () => {
      const page = criar(
        entregaBase({ data_fim: '2026-06-30' }),
        [registro('r1', '2026-01-05', '2026-01-31', 30, 30)],
      );
      // Pontos: início da entrega, início de r1, fim de r1, fim da entrega.
      const dl = datalabels(page);
      expect([0, 1, 2, 3].map((i) => dl.display({ datasetIndex: 0, dataIndex: i }))).toEqual([false, false, true, false]);
      expect(dl.display({ datasetIndex: 1, dataIndex: 2 })).toBeTrue();
    });

    it('inverte o lado do rótulo quando o ponto está perto do eixo X ou do topo', () => {
      const page = criar(entregaBase(), [registro('r1', '2026-01-01', '2026-01-31', 30, 30)]);
      const align = (page.chartOptions()?.plugins as unknown as {
        datalabels: { align: (ctx: unknown) => string };
      }).datalabels.align;
      // Área do gráfico de 0 (topo) a 200 px (eixo X); pixel = 200 - y.
      const ctx = (datasetIndex: number, y: number) => ({
        datasetIndex,
        dataIndex: 0,
        dataset: { data: [{ x: 0, y }] },
        chart: { scales: { y: { top: 0, bottom: 200, getPixelForValue: (v: number) => 200 - v } } },
      });
      expect(align(ctx(0, 100))).toBe('bottom'); // realizado com espaço: abaixo
      expect(align(ctx(0, 5))).toBe('top'); // realizado perto do eixo X: acima
      expect(align(ctx(1, 100))).toBe('top'); // acumulado com espaço: acima
      expect(align(ctx(1, 195))).toBe('bottom'); // acumulado perto do topo: abaixo
    });

    it('formata o valor com o MetaValorPipe (com % em meta percentual)', () => {
      const page = criar(entregaBase({ tipo_meta: 'PORCENTAGEM' }), [registro('r1', '2026-01-01', '2026-01-31', 12.5, 12.5)]);
      expect(datalabels(page).formatter({ y: 12.5 })).toBe(
        TestBed.runInInjectionContext(() => new MetaValorPipe()).transform(12.5, 'PORCENTAGEM'),
      );
    });
  });
});
