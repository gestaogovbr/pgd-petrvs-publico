import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';

import { EntregaExecucaoGraficoComponent } from './entrega-execucao-grafico.component';
import { EntregaDetalhe, RegistroExecucaoItem } from '../../infra/plano-entrega-api.client';

/**
 * Testes do Gráfico de Evolução da Execução da Meta (RN49-RN58):
 * baseline do progresso inicial, eixo temporal, modos de visualização e marcadores.
 */
describe('EntregaExecucaoGraficoComponent', () => {
  function entregaBase(over: Partial<EntregaDetalhe> = {}): EntregaDetalhe {
    return {
      id: 'e1',
      data_inicio: '2026-01-01',
      data_fim: '2026-12-31',
      tipo_meta: 'QUANTIDADE',
      meta_valor: 100,
      progresso_inicio: 10,
      valor_atingido: 0,
      repeticao_ativa: false,
      repeticao_valor: null,
      repeticao_unidade: null,
      ...over,
    } as unknown as EntregaDetalhe;
  }

  function registro(data: string, valor: number): RegistroExecucaoItem {
    return {
      id: `r-${data}`,
      data_referencia: data,
      valor_atingido: valor,
      detalhamento: '',
      registrado_em: `${data} 10:00:00`,
      responsavel: 'Fulano',
      pode_editar_valor: false,
      pode_editar_detalhamento: false,
    };
  }

  /** Extrai os valores Y (coordenada vertical) da série plotada. */
  function valoresY(page: EntregaExecucaoGraficoComponent): number[] {
    const pontos = page.chartData().datasets[0].data as { x: number; y: number }[];
    return pontos.map((p) => p.y);
  }

  function timestamp(data: string): number {
    const [ano, mes, dia] = data.split('-').map(Number);
    return new Date(ano, mes - 1, dia).getTime();
  }

  function criar(entrega: EntregaDetalhe, registros: RegistroExecucaoItem[] = []): EntregaExecucaoGraficoComponent {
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

  it('plota o progresso inicial como primeiro ponto na data_inicio (RN49)', () => {
    const page = criar(entregaBase(), [registro('2026-02-01', 30)]);
    const pontos = page.chartData().datasets[0].data as { x: number; y: number }[];
    expect(pontos[0].x).toBe(timestamp('2026-01-01'));
    expect(pontos[0].y).toBe(10);
  });

  it('usa eixo X temporal: posição reflete a data real, não a ordem (RN53)', () => {
    const page = criar(entregaBase(), [registro('2026-02-01', 30), registro('2026-06-01', 50)]);
    const pontos = page.chartData().datasets[0].data as { x: number; y: number }[];
    expect(pontos.map((p) => p.x)).toEqual([
      timestamp('2026-01-01'),
      timestamp('2026-02-01'),
      timestamp('2026-06-01'),
    ]);
  });

  it('ordena os registros por data crescente (RN53)', () => {
    const page = criar(entregaBase(), [registro('2026-03-01', 50), registro('2026-02-01', 30)]);
    expect(valoresY(page)).toEqual([10, 30, 50]);
  });

  it('semRegistros é verdadeiro quando não há registros de execução (RN68)', () => {
    const page = criar(entregaBase(), []);
    expect(page.semRegistros()).toBeTrue();
    // Mesmo sem registros, o baseline do progresso inicial é plotado.
    expect(valoresY(page)).toEqual([10]);
  });

  it('modo mensal mantém o último valor de cada mês, sem o progresso inicial (RN54/RN55)', () => {
    const page = criar(entregaBase(), [
      registro('2026-02-05', 20),
      registro('2026-02-20', 40), // último de fevereiro
      registro('2026-03-10', 60),
    ]);
    page.definirModo('MENSAL');
    // Sem baseline: apenas fev (40) e mar (60).
    expect(page.chartData().datasets[0].data).toEqual([40, 60]);
  });

  it('modo mensal usa eixo categórico com rótulos de mês (RN54)', () => {
    const page = criar(entregaBase(), [registro('2026-02-20', 40), registro('2026-03-10', 60)]);
    page.definirModo('MENSAL');
    expect(page.chartData().labels).toEqual(['fev/2026', 'mar/2026']);
    const x = page.chartOptions()?.scales?.['x'] as { type?: string } | undefined;
    expect(x?.type).toBe('category');
  });

  it('não plota baseline quando não há data_inicio', () => {
    const page = criar(entregaBase({ data_inicio: null }), [registro('2026-02-01', 30)]);
    expect(valoresY(page)).toEqual([30]);
  });

  it('escala Y sugere a meta como teto (RN49)', () => {
    const page = criar(entregaBase({ meta_valor: 250 }));
    const options = page.chartOptions();
    const y = options?.scales?.['y'] as { suggestedMax?: number } | undefined;
    expect(y?.suggestedMax).toBe(250);
  });

  it('eixo X é do tipo linear no modo "todos" (temporal, sem date-adapter)', () => {
    const page = criar(entregaBase());
    const options = page.chartOptions();
    const x = options?.scales?.['x'] as { type?: string } | undefined;
    expect(x?.type).toBe('linear');
  });

  it('definirModo alterna o modo de visualização', () => {
    const page = criar(entregaBase());
    expect(page.modo()).toBe('TODOS');
    page.definirModo('MENSAL');
    expect(page.modo()).toBe('MENSAL');
  });

  // ── Seções por repetição: quebra de linha nos limites (RN57/RN58) ──
  //
  // Conversão de unidade em dias (RN36 / RepeticaoMetaPolicy): DIA=1, SEMANA=7, MES=30.
  // Ex.: início 01/01, valor 10, unidade DIA, fim 30/01 → ciclos de 10 dias,
  // numeroPeriodos = floor(30/10) = 3, marcadores (início dos ciclos 2 e 3): 11/01 e 21/01.

  it('interrompe a linha (ponto y nulo) no início de cada repetição (RN57/RN58)', () => {
    const page = criar(
      entregaBase({
        data_inicio: '2026-01-01',
        data_fim: '2026-01-30',
        repeticao_ativa: true,
        repeticao_valor: 10,
        repeticao_unidade: 'DIA',
      }),
      [registro('2026-01-05', 20), registro('2026-01-15', 40)],
    );
    const data = page.chartData().datasets[0].data as { x: number; y: number | null }[];
    // Marcadores em 11/01 e 21/01; o registro de 15/01 fica na 2ª seção.
    expect(data.find((d) => d.x === timestamp('2026-01-11'))?.y).toBeNull();
    expect(data.find((d) => d.x === timestamp('2026-01-21'))?.y).toBeNull();
    expect(data.find((d) => d.x === timestamp('2026-01-05'))?.y).toBe(20);
    expect(data.find((d) => d.x === timestamp('2026-01-15'))?.y).toBe(40);
  });

  it('mantém os pontos ordenados por data ao inserir as quebras', () => {
    const page = criar(
      entregaBase({
        data_inicio: '2026-01-01',
        data_fim: '2026-01-30',
        repeticao_ativa: true,
        repeticao_valor: 10,
        repeticao_unidade: 'DIA',
      }),
      [registro('2026-01-05', 20), registro('2026-01-15', 40)],
    );
    const xs = (page.chartData().datasets[0].data as { x: number }[]).map((d) => d.x);
    const ordenado = [...xs].sort((a, b) => a - b);
    expect(xs).toEqual(ordenado);
  });

  it('registro no dia do início da repetição inicia a nova seção (quebra antes dele)', () => {
    const page = criar(
      entregaBase({
        data_inicio: '2026-01-01',
        data_fim: '2026-01-30',
        repeticao_ativa: true,
        repeticao_valor: 10,
        repeticao_unidade: 'DIA', // marcador em 11/01
      }),
      [registro('2026-01-05', 20), registro('2026-01-11', 40)], // registro no dia do marcador
    );
    const data = page.chartData().datasets[0].data as { x: number; y: number | null }[];
    const tsMarcador = timestamp('2026-01-11');
    const idxQuebra = data.findIndex((d) => d.x === tsMarcador && d.y === null);
    const idxRegistro = data.findIndex((d) => d.x === tsMarcador && d.y === 40);
    // A quebra precede o registro de mesma data: ele inicia a nova seção.
    expect(idxQuebra).toBeGreaterThanOrEqual(0);
    expect(idxRegistro).toBeGreaterThan(idxQuebra);
  });

  it('entrega sem repetição não insere quebras (nenhum y nulo)', () => {
    const page = criar(entregaBase({ repeticao_ativa: false }), [
      registro('2026-02-01', 20),
      registro('2026-06-01', 40),
    ]);
    const data = page.chartData().datasets[0].data as { y: number | null }[];
    expect(data.some((d) => d.y === null)).toBeFalse();
  });

  // ── Anotações de repetição (RN56/RN58) ────────────────────────────

  function entregaComRepeticao(): EntregaDetalhe {
    return entregaBase({
      data_inicio: '2026-01-01',
      data_fim: '2026-01-30',
      repeticao_ativa: true,
      repeticao_valor: 10,
      repeticao_unidade: 'DIA', // marcadores em 11/01 e 21/01
    });
  }

  /** Lê o mapa de anotações configurado no plugin annotation. */
  function anotacoes(page: EntregaExecucaoGraficoComponent): Record<string, { value?: number; hitTolerance?: number; label?: { content?: string } }> {
    const plugins = page.chartOptions()?.plugins as {
      annotation?: { annotations?: Record<string, { value?: number; hitTolerance?: number; label?: { content?: string } }> };
    };
    return plugins?.annotation?.annotations ?? {};
  }

  it('cria uma anotação de linha por início de repetição, com a data no label (RN56)', () => {
    const page = criar(entregaComRepeticao());
    const mapa = anotacoes(page);
    const itens = Object.values(mapa);
    // Marcadores em 11/01 e 21/01.
    expect(itens.length).toBe(2);
    expect(itens.map((a) => a.value)).toEqual([
      new Date(2026, 0, 11).getTime(),
      new Date(2026, 0, 21).getTime(),
    ]);
    expect(itens[0].label?.content).toBe('Repetição: 11/01/2026');
  });

  it('configura área de hover ampliada (hitTolerance) nas linhas de repetição', () => {
    const page = criar(entregaComRepeticao());
    const itens = Object.values(anotacoes(page));
    expect(itens.every((a) => (a.hitTolerance ?? 0) > 0)).toBeTrue();
  });

  it('não cria anotações no modo "Agrupar por mês"', () => {
    const page = criar(entregaComRepeticao());
    page.definirModo('MENSAL');
    expect(Object.keys(anotacoes(page)).length).toBe(0);
  });

  it('não cria anotações quando a entrega não tem repetição', () => {
    const page = criar(entregaBase({ repeticao_ativa: false }));
    expect(Object.keys(anotacoes(page)).length).toBe(0);
  });
});
