/**
 * Modal de Registros de Execução com o `<br-table>` real registrado. Cobre o que o
 * CUSTOM_ELEMENTS_SCHEMA não exercita: edição na própria linha (sem recriar o host),
 * expansão da linha em edição e ações por `br-table-action`.
 */
import { CUSTOM_ELEMENTS_SCHEMA, LOCALE_ID } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { registerLocaleData } from '@angular/common';
import localePt from '@angular/common/locales/pt';
import { of } from 'rxjs';
import { defineCustomElements } from '@govbr-ds/webcomponents/loader';

import { EntregaExecucaoModalComponent } from './entrega-execucao-modal.component';
import { EntregaDetalhe, PlanoEntregaApiClient, RegistroExecucaoV2Item } from '../../infra/plano-entrega-api.client';

registerLocaleData(localePt);

// O br-table e o br-table-row re-renderizam (linhas, expansão) depois do componentOnReady, sem evento ou
// promessa pública que sinalize o fim; componentOnReady()/whenStable() sozinhos deixam os specs intermitentes.
const ESPERA_RENDER_DS_MS = 80;
// Reescrita do <input> nativo do br-input (escreverDerivado) após o componentOnReady.
const ESPERA_REESCRITA_INPUT_MS = 300;
const esperar = (ms: number) => new Promise<void>(resolve => setTimeout(resolve, ms));

const registro = (id: string, inicio: string, fim: string, over: Partial<RegistroExecucaoV2Item> = {}): RegistroExecucaoV2Item => ({
  id,
  periodo_inicio: inicio,
  periodo_fim: fim,
  realizado_periodo: 10,
  acumulado: 10,
  detalhamento: `detalhe ${id}`,
  registrado_em: '2026-09-10 10:00:00',
  responsavel: 'Ana',
  pode_gerir: true,
  ...over,
});

describe('EntregaExecucaoModalComponent com br-table real', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let fixture: ComponentFixture<EntregaExecucaoModalComponent>;
  let component: EntregaExecucaoModalComponent;

  // O loader só oferece `exclude` (não há registro por tag) e o registro de custom elements é global ao
  // navegador do Karma, onde outros specs já registram todos; por isso registra-se o conjunto completo.
  beforeAll(async () => {
    defineCustomElements();
    await customElements.whenDefined('br-table');
  });

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'listRegistrosExecucaoV2', 'storeRegistroExecucaoV2', 'updateRegistroExecucaoV2', 'deleteRegistroExecucaoV2',
    ]);
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([
      registro('r1', '2026-09-01', '2026-09-10'),
      registro('r2', '2026-09-11', '2026-09-20', { acumulado: 20, pode_gerir: false }),
    ]));

    await TestBed.configureTestingModule({
      imports: [EntregaExecucaoModalComponent],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: LOCALE_ID, useValue: 'pt' },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    })
      .overrideComponent(EntregaExecucaoModalComponent, {
        set: { providers: [{ provide: PlanoEntregaApiClient, useValue: apiSpy }] },
      })
      .compileComponents();

    fixture = TestBed.createComponent(EntregaExecucaoModalComponent);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('planoEntregaId', 'plano-1');
    fixture.componentRef.setInput('entrega', {
      id: 'entrega-1', numero: 7, nome: 'Entrega X', descricao: null,
      data_inicio: '2026-08-01', data_fim: '2026-12-31', tipo_meta: 'QUANTIDADE', meta_valor: 200,
      situacao: 'EM_ANDAMENTO',
      permissoes: { pode_gerir: true, pode_gerir_registro_execucao: true },
    } as unknown as EntregaDetalhe);
  });

  const raiz = () => fixture.nativeElement as HTMLElement;
  const tabela = () => raiz().querySelector('br-table') as HTMLBrTableElement;
  const linhasDoCorpo = () => Array.from(raiz().querySelectorAll('br-table-body br-table-row')) as HTMLBrTableRowElement[];
  /** Linhas do corpo seguem a ordem de `registros()`; a de inclusão vem por último. */
  const linha = (id: string) => linhasDoCorpo()[component.registros().findIndex(r => r.id === id)];
  const linhaInclusao = () => linhasDoCorpo()[component.registros().length];

  /** Ações de linha (Editar/Excluir); a coluna de expansão do br-table injeta a sua própria ação. */
  const acoesDaLinha = (id: string) => Array.from(linha(id).querySelectorAll('br-table-action'))
    .filter(a => ['Editar', 'Excluir'].includes(a.getAttribute('label') ?? ''));

  async function estabilizar(): Promise<void> {
    fixture.detectChanges();
    await fixture.whenStable();
    await tabela()?.componentOnReady();
    await esperar(ESPERA_RENDER_DS_MS);
    fixture.detectChanges();
  }

  it('renderiza um único host com as linhas e as ações por br-table-action', async () => {
    await estabilizar();

    expect(raiz().querySelectorAll('br-table').length).toBe(1);
    expect(raiz().querySelectorAll('br-table-body br-table-row').length).toBe(2);
    const rotulos = (id: string) => acoesDaLinha(id).map(a => a.getAttribute('label'));
    expect(rotulos('r1')).toEqual(['Editar', 'Excluir']);
    expect(rotulos('r2')).toEqual([]);
  });

  it('editar troca o conteúdo da própria linha e a expande, sem recriar o host', async () => {
    await estabilizar();
    const host = tabela();
    const linhaR1 = linha('r1');

    component.iniciarEdicao(component.registros()[0]);
    await estabilizar();

    expect(tabela()).withContext('mesmo host de br-table').toBe(host);
    expect(linha('r1')).withContext('mesma linha').toBe(linhaR1);
    expect(linha('r1').expanded).toBeTrue();
    expect(linha('r1').querySelector('br-datetime-picker')).not.toBeNull();
    expect(linha('r1').querySelectorAll('br-input').length).toBe(2);
    expect(linha('r1').querySelector('br-textarea')).not.toBeNull();
    expect(acoesDaLinha('r1').length).toBe(0);
    expect(linha('r2').expanded).toBeFalse();
  });

  it('cancelar a edição devolve a linha ao modo de leitura', async () => {
    await estabilizar();
    component.iniciarEdicao(component.registros()[0]);
    await estabilizar();

    component.cancelarEdicao();
    await estabilizar();

    expect(linha('r1').querySelector('br-input')).toBeNull();
    expect(linha('r1').textContent).toContain('10');
    expect(acoesDaLinha('r1').length).toBe(2);
  });

  it('o conteúdo expandido mostra o detalhamento e o responsável', async () => {
    await estabilizar();
    const texto = linha('r1').textContent ?? '';
    expect(texto).toContain('detalhe r1');
    expect(texto).toContain('Ana');

    const normalizado = texto.replace(/\s+/g, ' ');
    expect(normalizado).toContain('01/09/2026 – 10/09/2026');
    expect(normalizado).toContain('Registrado em 10/09/2026 às 10:00 por Ana');
  });

  it('o conteúdo expandido exibe "-" quando registrado_em é null', async () => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([
      registro('r1', '2026-09-01', '2026-09-10', { registrado_em: null }),
    ]));
    await estabilizar();

    const texto = (linha('r1').textContent ?? '').replace(/\s+/g, ' ');
    expect(texto).toContain('Registrado em - por Ana');
    expect(texto).not.toContain('às');
  });

  it('evento brTableActionClick (Editar) inicia a edição da linha indicada por rowIndex', async () => {
    await estabilizar();

    tabela().dispatchEvent(new CustomEvent('brTableActionClick', { detail: { type: 'row', label: 'Editar', rowIndex: 0 } }));
    await estabilizar();

    expect(component.editandoId()).toBe('r1');
    expect(linha('r1').expanded).toBeTrue();
  });

  it('evento brTableActionClick (Excluir) pede confirmação do registro da linha', async () => {
    await estabilizar();

    tabela().dispatchEvent(new CustomEvent('brTableActionClick', { detail: { type: 'row', label: 'Excluir', rowIndex: 0 } }));

    expect(component.confirmandoExclusao()?.id).toBe('r1');
  });

  it('clique real no botão da ação emite o evento com o rowIndex do corpo', async () => {
    await estabilizar();
    const detalhes: unknown[] = [];
    tabela().addEventListener('brTableActionClick', (e) => detalhes.push((e as CustomEvent).detail));

    const acao = acoesDaLinha('r1')[0] as HTMLBrTableActionElement;
    await acao.componentOnReady();
    const brButton = acao.shadowRoot?.querySelector('br-button') as HTMLBrButtonElement;
    await brButton.componentOnReady();
    (brButton.shadowRoot?.querySelector('button') as HTMLButtonElement | null)?.click();
    await estabilizar();

    expect(detalhes.length).toBeGreaterThan(0);
    expect(detalhes[0]).toEqual(jasmine.objectContaining({ label: 'Editar', rowIndex: 0 }));
    expect(component.editandoId()).toBe('r1');
  });

  /** Texto das br-message do slot feedback dentro de um campo da linha de inclusão. */
  const feedbackDe = (campo: string) =>
    Array.from(raiz().querySelectorAll(`${campo} > br-message[slot="feedback"]`)).map(m => (m.textContent ?? '').trim());

  const digitar = (campo: 'realizado_periodo' | 'acumulado', valor: string) =>
    component.onValorInput(campo, { target: { value: valor } } as unknown as Event);

  it('sem erros, nenhum campo tem mensagem de validação avulsa ou no slot', async () => {
    await estabilizar();
    component.iniciarInclusao();
    await estabilizar();

    expect(feedbackDe('br-datetime-picker')).toEqual([]);
    expect(feedbackDe('br-textarea')).toEqual([]);
    expect(raiz().querySelectorAll('br-message:not([slot="feedback"])').length).toBe(0);
  });

  it('período fora do prazo: mensagem no slot feedback do picker', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 6, 1), end: new Date(2026, 8, 1) });
    await estabilizar();

    expect(feedbackDe('br-datetime-picker')).toEqual(['O período do registro deve estar dentro do período da Entrega.']);
    expect(raiz().querySelectorAll('br-message:not([slot="feedback"])').length).toBe(0);
  });

  it('período invertido: mensagem no slot feedback do picker', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 9, 10), end: new Date(2026, 9, 1) });
    await estabilizar();

    expect(feedbackDe('br-datetime-picker')).toEqual(['A data de início do período não pode ser posterior à data de fim.']);
  });

  it('acumulado menor que o anterior: mensagem no slot feedback do input Acumulado, com state danger', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 21), end: new Date(2026, 8, 25) });
    digitar('acumulado', '5');
    await estabilizar();

    const inputs = Array.from(raiz().querySelectorAll('br-input'));
    const acumulado = inputs[1];
    expect(acumulado.getAttribute('state')).toBe('danger');
    expect(Array.from(acumulado.querySelectorAll(':scope > br-message[slot="feedback"]')).map(m => (m.textContent ?? '').trim()))
      .toEqual(['O valor inserido deve ser maior que o anterior.']);
    expect(inputs[0].getAttribute('state')).withContext('Realizado sem erro').toBeNull();
  });

  it('realizado 0 sem detalhamento: mensagem no slot feedback do textarea, com state danger', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 21), end: new Date(2026, 8, 25) });
    digitar('realizado_periodo', '0');
    await estabilizar();

    expect(raiz().querySelector('br-textarea')?.getAttribute('state')).toBe('danger');
    expect(feedbackDe('br-textarea')).toEqual(['O Detalhamento da Execução é obrigatório quando o realizado do período é 0.']);

    component.form.controls.detalhamento.setValue('feito');
    await estabilizar();
    expect(feedbackDe('br-textarea')).toEqual([]);
    expect(raiz().querySelector('br-textarea')?.getAttribute('state')).toBeNull();
  });

  it('acumulado menor que o anterior limpa o que o input Realizado exibe', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 21), end: new Date(2026, 8, 25) });
    await estabilizar();

    const exibido = async () => {
      const el = Array.from(raiz().querySelectorAll('br-input'))[0] as HTMLBrInputElement;
      await el.componentOnReady();
      return { prop: el.value, nativo: (el.shadowRoot?.querySelector('input') as HTMLInputElement | null)?.value };
    };

    digitar('acumulado', '80');
    await estabilizar();
    expect(await exibido()).toEqual({ prop: '60', nativo: '60' });

    digitar('acumulado', '5');
    await estabilizar();
    expect(component.form.controls.realizado_periodo.value).toBe('');
    expect(await exibido()).toEqual({ prop: '', nativo: '' });
  });

  it('digitação real no Acumulado (menor que o anterior) limpa o input Realizado exibido', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 21), end: new Date(2026, 8, 25) });
    await estabilizar();

    const [realizado, acumulado] = Array.from(raiz().querySelectorAll('br-input')) as HTMLBrInputElement[];
    await realizado.componentOnReady();
    await acumulado.componentOnReady();
    const nativo = (el: HTMLBrInputElement) => el.shadowRoot?.querySelector('input') as HTMLInputElement;

    async function digitarReal(texto: string) {
      const campo = nativo(acumulado);
      campo.value = texto;
      campo.dispatchEvent(new Event('input', { bubbles: true, composed: true }));
      await estabilizar();
    }

    for (const t of ['8', '80']) await digitarReal(t);
    expect(nativo(realizado).value).toBe('60');

    for (const t of ['8', '1', '']) await digitarReal(t); // apaga até esvaziar
    for (const t of ['1', '10']) await digitarReal(t);    // 10 < 20: negativo
    expect(component.form.controls.realizado_periodo.value).toBe('');
    expect(realizado.value).withContext('prop do br-input').toBe('');
    expect(nativo(realizado).value).withContext('input nativo').toBe('');
  });

  it('digita no Realizado e depois no Acumulado (menor que o anterior): Realizado fica vazio', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 21), end: new Date(2026, 8, 25) });
    await estabilizar();

    const [realizado, acumulado] = Array.from(raiz().querySelectorAll('br-input')) as HTMLBrInputElement[];
    await realizado.componentOnReady();
    await acumulado.componentOnReady();
    const nativo = (el: HTMLBrInputElement) => el.shadowRoot?.querySelector('input') as HTMLInputElement;

    async function digitarEm(el: HTMLBrInputElement, texto: string) {
      const campo = nativo(el);
      campo.value = texto;
      campo.dispatchEvent(new Event('input', { bubbles: true, composed: true }));
      await estabilizar();
    }

    await digitarEm(realizado, '10');
    expect(nativo(acumulado).value).toBe('30'); // 20 anterior + 10

    await digitarEm(acumulado, '5'); // menor que o anterior (20)
    await esperar(ESPERA_REESCRITA_INPUT_MS);
    expect(component.form.controls.realizado_periodo.value).toBe('');
    expect(realizado.value).withContext('prop do br-input').toBe('');
    expect(nativo(realizado).value).withContext('input nativo').toBe('');
  });

  it('digita no Realizado e depois no Acumulado (maior que o anterior): Realizado exibe o valor recalculado', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 21), end: new Date(2026, 8, 25) });
    await estabilizar();

    const [realizado, acumulado] = Array.from(raiz().querySelectorAll('br-input')) as HTMLBrInputElement[];
    await realizado.componentOnReady();
    await acumulado.componentOnReady();
    const nativo = (el: HTMLBrInputElement) => el.shadowRoot?.querySelector('input') as HTMLInputElement;
    const digitarEm = async (el: HTMLBrInputElement, texto: string) => {
      nativo(el).value = texto;
      nativo(el).dispatchEvent(new Event('input', { bubbles: true, composed: true }));
      await estabilizar();
    };

    await digitarEm(realizado, '10');
    await digitarEm(acumulado, '50'); // 50 - 20 anterior = 30

    expect(component.form.controls.realizado_periodo.value).toBe('30');
    expect(nativo(realizado).value).toBe('30');
  });

  it('cancelar a inclusão e reabrir mostra o picker sem o intervalo anterior', async () => {
    await estabilizar();
    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 21), end: new Date(2026, 8, 25) });
    await estabilizar();

    component.cancelarFormulario();
    await estabilizar();
    component.iniciarInclusao();
    await estabilizar();

    const picker = raiz().querySelector('br-datetime-picker') as HTMLBrDatetimePickerElement;
    await picker.componentOnReady();
    const range = await picker.getRange();
    // O início sugerido (dia seguinte ao último registro) é o único valor esperado; o fim está vazio.
    expect(range?.end ?? null).toBeNull();
  });

  /** O conteúdo expandido só existe de fato quando o br-table-row o desenha no shadow DOM. */
  const conteudoExpandidoRenderizado = (row: Element | null) =>
    !!row?.shadowRoot?.querySelector('.br-table-row-expanded-content');

  it('Incluir Registro: a linha nova já abre com o Detalhamento renderizado', async () => {
    await estabilizar();
    component.iniciarInclusao();
    await estabilizar();

    const nova = linhaInclusao();
    await nova.componentOnReady();
    expect(nova.expanded).toBeTrue();
    expect(conteudoExpandidoRenderizado(nova)).withContext('expanded-content no shadow DOM').toBeTrue();
  });

  it('Incluir Registro sem registros anteriores: a linha nova abre com o Detalhamento renderizado', async () => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([]));
    await estabilizar();
    component.iniciarInclusao();
    await estabilizar();

    const nova = linhaInclusao();
    await nova.componentOnReady();
    expect(conteudoExpandidoRenderizado(nova)).toBeTrue();
  });

  it('Editar: a linha em edição abre com o Detalhamento renderizado', async () => {
    await estabilizar();
    component.iniciarEdicao(component.registros()[0]);
    await estabilizar();

    expect(conteudoExpandidoRenderizado(linha('r1'))).toBeTrue();
    expect(conteudoExpandidoRenderizado(linha('r2'))).toBeFalse();
  });
});
