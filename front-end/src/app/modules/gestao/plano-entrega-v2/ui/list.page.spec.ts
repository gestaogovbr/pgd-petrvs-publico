import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { Overlay } from '@angular/cdk/overlay';
import { BrTableCustomEvent, TableActionClickDetail, TablePageChangeDetail, TableSortChangeDetail } from '@govbr-ds/webcomponents';
import { of, Subject, throwError } from 'rxjs';

import { PlanoEntregaV2ListPage } from './list.page';
import { PlanoEntregaApiClient, PlanoEntregaListItem, PlanoEntregaPage } from '../infra/plano-entrega-api.client';
import { AuthService } from 'src/app/services/auth.service';
import { GlobalsService } from 'src/app/services/globals.service';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { UnidadeService, UnidadeResumo } from 'src/app/v2/services/unidade.service';
import { TODOS_SENTINEL } from 'src/app/v2/domain/select-option';

const STORAGE_KEY = 'plano-entrega-v2:filters:user-1';

/** Evento `brTableSortChange` com um único critério de ordenação. */
function eventoSort(columnIndex: number, direction: 'asc' | 'desc'): BrTableCustomEvent<TableSortChangeDetail> {
  return { detail: { mode: 'single', sorting: [{ columnIndex, direction }], rows: [] } } as unknown as BrTableCustomEvent<TableSortChangeDetail>;
}

/** Evento `brTableSortChange` com a ordenação limpa (terceiro clique na coluna). */
function eventoSortLimpo(): BrTableCustomEvent<TableSortChangeDetail> {
  return { detail: { mode: 'single', sorting: [], rows: [] } } as unknown as BrTableCustomEvent<TableSortChangeDetail>;
}

/** Evento `brTablePageChange` do rodapé da tabela. */
function eventoPage(page: number): BrTableCustomEvent<TablePageChangeDetail> {
  return { detail: { page } } as unknown as BrTableCustomEvent<TablePageChangeDetail>;
}

/** Item de listagem mínimo para os testes de ação por linha. */
function plano(overrides: Partial<PlanoEntregaListItem> = {}): PlanoEntregaListItem {
  return {
    id: 'p-1',
    numero: 1,
    nome: 'Plano 1',
    unidade_id: 'u-1',
    unidade: { id: 'u-1', nome: 'Unidade', sigla: 'U1' },
    programa: null,
    data_inicio: '2026-01-01',
    data_fim: '2026-12-31',
    data_arquivamento: null,
    status: 'INCLUIDO',
    entregas_count: 0,
    planos_trabalho_count: 0,
    esforco_planejado: 0,
    esforco_realizado: 0,
    participantes_da_unidade: 0,
    participantes_de_outras_unidades: 0,
    ...overrides,
  };
}

/**
 * #2288: filtros da Tela Geral de Planos de Entregas V2 — filtro principal de
 * Unidade, toggle "Unidades subordinadas" desativado por padrão e semântica de
 * "todas as unidades do usuário" quando nenhuma unidade é selecionada.
 */
describe('PlanoEntregaV2ListPage (Filtros #2288)', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let unidadeSpy: jasmine.SpyObj<UnidadeService>;
  let authSpy: jasmine.SpyObj<AuthService>;
  let overlaySpy: jasmine.SpyObj<Overlay>;
  let routerSpy: jasmine.SpyObj<Router>;
  let store: Record<string, string>;
  let origem: string | null;

  const PAGE_VAZIA = { current_page: 1, data: [], last_page: 1, per_page: 15, total: 0 };

  function criar(): PlanoEntregaV2ListPage {
    return TestBed.runInInjectionContext(() => new PlanoEntregaV2ListPage());
  }

  /** Instancia a página e inicializa (fluxo normal, sem `?origem=`). */
  function criarEIniciar(): PlanoEntregaV2ListPage {
    const page = criar();
    page.ngOnInit();
    return page;
  }

  /** Estado persistido pela própria página, já parseado. */
  function estadoSalvo(key = STORAGE_KEY): any {
    return store[key] ? JSON.parse(store[key]) : null;
  }

  function gravarEstado(value: unknown, key = STORAGE_KEY): void {
    store[key] = JSON.stringify(value);
  }

  /** Resposta de listagem paginada. */
  function paginas(lastPage: number, currentPage = 1): PlanoEntregaPage {
    return { ...PAGE_VAZIA, current_page: currentPage, last_page: lastPage };
  }

  beforeEach(() => {
    origem = null;

    store = {};
    spyOn(localStorage, 'setItem').and.callFake((key: string, value: string) => {
      store[key] = value;
    });
    spyOn(localStorage, 'getItem').and.callFake((key: string) => store[key] ?? null);
    spyOn(localStorage, 'removeItem').and.callFake((key: string) => {
      delete store[key];
    });

    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', ['listagem', 'listagemPorOrigem']);
    apiSpy.listagem.and.returnValue(of(PAGE_VAZIA));
    apiSpy.listagemPorOrigem.and.returnValue(of(PAGE_VAZIA));

    unidadeSpy = jasmine.createSpyObj<UnidadeService>('UnidadeService', ['minhasUnidades']);
    unidadeSpy.minhasUnidades.and.returnValue(of<UnidadeResumo[]>([
      { id: 'u-1', sigla: 'XPTO', nome: 'Unidade XPTO' },
      { id: 'u-2', sigla: 'ZPTO', nome: 'Unidade ZPTO' },
    ]));

    authSpy = jasmine.createSpyObj<AuthService>('AuthService', [
      'isUsuarioConsulta',
      'isUsuarioParticipante',
      'isGestorAlgumaAreaTrabalho',
      'hasPermissionTo',
    ]);
    authSpy.isUsuarioConsulta.and.returnValue(false);
    authSpy.isUsuarioParticipante.and.returnValue(false);
    authSpy.isGestorAlgumaAreaTrabalho.and.returnValue(true);
    authSpy.hasPermissionTo.and.returnValue(false);
    // Chave do estado é escopada por usuário.
    authSpy.usuario = { id: 'user-1' } as AuthService['usuario'];

    // O modal de Logs é aberto via Overlay; o mock precisa da cadeia
    // create/attach para o handler de Logs não quebrar.
    const overlayRefStub = {
      attach: () => ({
        setInput: () => undefined,
        instance: { modalClosed: of(void 0) },
      }),
      dispose: () => undefined,
    };
    const globalPositionStub = {
      centerHorizontally: () => globalPositionStub,
      centerVertically: () => globalPositionStub,
    };
    overlaySpy = {
      create: jasmine.createSpy('create').and.returnValue(overlayRefStub),
      scrollStrategies: { block: () => ({}) },
      position: () => ({ global: () => globalPositionStub }),
    } as unknown as jasmine.SpyObj<Overlay>;

    routerSpy = jasmine.createSpyObj<Router>('Router', ['navigate']);

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2ListPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: UnidadeService, useValue: unidadeSpy },
        { provide: AuthService, useValue: authSpy },
        { provide: MessageService, useValue: jasmine.createSpyObj<MessageService>('MessageService', ['success', 'error']) },
        { provide: FilterStorageService, useValue: new FilterStorageService() },
        { provide: Overlay, useValue: overlaySpy },
        { provide: Router, useValue: routerSpy },
        { provide: ActivatedRoute, useValue: { snapshot: { queryParamMap: { get: (key: string) => (key === 'origem' ? origem : null) } } } },
        // O template renderiza app-breadcrumb, que depende destes services.
        { provide: BreadcrumbService, useValue: { crumbs: () => [] } },
        { provide: GlobalsService, useValue: { goHome: () => undefined } },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });
  });

  it('inicia com o toggle "Unidades subordinadas" desativado (RN do ajuste 3)', () => {
    const page = criarEIniciar();

    expect(page.filters.controls.subordinadas.value).toBeFalse();
  });

  it('inicia com o filtro de Unidade em "Todas" e carrega as unidades do usuário', () => {
    const page = criarEIniciar();

    expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
    expect(unidadeSpy.minhasUnidades).toHaveBeenCalledWith(false);
    expect(page.unidadeOptions().map(o => o.value)).toEqual([TODOS_SENTINEL, 'u-1', 'u-2']);
  });

  it('sem unidade selecionada e sem subordinadas não envia unidade_id (todas as minhas unidades)', () => {
    const page = criarEIniciar();
    apiSpy.listagem.calls.reset();

    page.onConsultar();

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['unidade_id']).toBeUndefined();
    expect(filtros['subordinadas']).toBeUndefined();
  });

  it('com subordinadas ativadas e sem unidade envia apenas subordinadas (todas + subordinadas)', () => {
    const page = criarEIniciar();
    apiSpy.listagem.calls.reset();

    page.onToggleChange('subordinadas', true);

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['subordinadas']).toBeTrue();
    expect(filtros['unidade_id']).toBeUndefined();
  });

  it('com unidade selecionada envia o unidade_id escolhido sem o sentinela', () => {
    const page = criarEIniciar();
    apiSpy.listagem.calls.reset();

    page.filters.controls.unidade_id.setValue('u-2');
    page.onConsultar();

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['unidade_id']).toBe('u-2');
  });

  it('com unidade selecionada e subordinadas ativadas envia ambos', () => {
    const page = criarEIniciar();
    apiSpy.listagem.calls.reset();

    page.filters.controls.unidade_id.setValue('u-1');
    page.onToggleChange('subordinadas', true);

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['unidade_id']).toBe('u-1');
    expect(filtros['subordinadas']).toBeTrue();
  });

  it('limpar filtros volta o toggle para desativado e a unidade para "Todas"', () => {
    const page = criarEIniciar();

    page.filters.controls.unidade_id.setValue('u-1');
    page.onToggleChange('subordinadas', true);

    page.limparFiltros();

    expect(page.filters.controls.subordinadas.value).toBeFalse();
    expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
  });

  it('perfil Participante continua vendo o filtro de Unidade', () => {
    authSpy.isUsuarioParticipante.and.returnValue(true);
    const page = criarEIniciar();

    expect(unidadeSpy.minhasUnidades).toHaveBeenCalledWith(false);
    expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
  });

  // ---------------------------------------------------------------------------
  // Task 1 — Persistência e restauração dos campos do formulário
  // ---------------------------------------------------------------------------

  describe('Task 1 — estado do formulário', () => {
    it('salva os filtros após onConsultar, na chave escopada por usuário', () => {
      const page = criarEIniciar();

      page.filters.patchValue({
        data_inicio: '2025-01-01',
        data_fim: '2025-12-31',
        nome: 'Plano X',
        numero: '42',
        status: 'ATIVO',
        subordinadas: true,
      });
      page.onConsultar();

      const salvo = estadoSalvo();
      expect(salvo.filters.nome).toBe('Plano X');
      expect(salvo.filters.numero).toBe('42');
      expect(salvo.filters.status).toBe('ATIVO');
      expect(salvo.filters.data_inicio).toBe('2025-01-01');
      expect(salvo.filters.data_fim).toBe('2025-12-31');
      expect(salvo.filters.subordinadas).toBeTrue();
    });

    it('restaura os filtros em uma nova instância da página e já carrega filtrado', () => {
      const primeira = criarEIniciar();
      primeira.filters.patchValue({
        data_inicio: '2025-03-01',
        data_fim: '2025-03-31',
        nome: 'Entrega Y',
        status: 'CONCLUIDO',
      });
      primeira.onConsultar();

      apiSpy.listagem.calls.reset();
      const segunda = criarEIniciar();

      expect(segunda.filters.controls.nome.value).toBe('Entrega Y');
      expect(segunda.filters.controls.status.value).toBe('CONCLUIDO');
      expect(segunda.filters.controls.data_inicio.value).toBe('2025-03-01');
      expect(segunda.filters.controls.data_fim.value).toBe('2025-03-31');

      const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
      expect(filtros['nome']).toBe('Entrega Y');
      expect(filtros['status']).toBe('CONCLUIDO');
    });

    // #2288 RN-id: com #ID preenchido, a busca despreza os demais filtros da tela
    // (o back-end mantém apenas o escopo de permissões do usuário).
    it('busca somente pelo #ID quando ele está preenchido, desprezando os demais filtros', () => {
      const page = criarEIniciar();
      page.filters.patchValue({
        data_inicio: '2025-01-01',
        data_fim: '2025-12-31',
        nome: 'Plano X',
        numero: '42',
        status: 'ATIVO',
        subordinadas: true,
        vigentes: true,
      });
      page.onConsultar();

      const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
      expect(filtros['numero']).toBe('42');
      expect(filtros['nome']).toBeUndefined();
      expect(filtros['status']).toBeUndefined();
      expect(filtros['data_inicio']).toBeUndefined();
      expect(filtros['data_fim']).toBeUndefined();
      expect(filtros['subordinadas']).toBeUndefined();
      expect(filtros['vigentes']).toBeUndefined();
      expect(filtros['unidade_id']).toBeUndefined();
      expect(Object.keys(filtros)).toEqual(['numero']);
    });

    it('volta a combinar os demais filtros quando o #ID é limpo', () => {
      const page = criarEIniciar();
      page.filters.patchValue({ numero: '42', nome: 'Plano X' });
      page.onConsultar();

      expect(apiSpy.listagem.calls.mostRecent().args[0].filters).toEqual({ numero: '42' });

      page.filters.patchValue({ numero: '' });
      page.onConsultar();

      const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
      expect(filtros['numero']).toBeUndefined();
      expect(filtros['nome']).toBe('Plano X');
    });

    it('não dispara carga duplicada ao restaurar nome/numero (emitEvent falso + assinatura depois)', () => {
      gravarEstado({
        filters: { nome: 'Sem recarga', numero: '1', status: '', vigentes: false, arquivados: false, subordinadas: false, unidade_id: TODOS_SENTINEL },
        advanced: false,
        orderDir: 'asc',
        page: 1,
      });

      criarEIniciar();

      // Apenas a carga inicial do ngOnInit; a restauração não reemite valueChanges.
      expect(apiSpy.listagem).toHaveBeenCalledTimes(1);
    });

    it('mantém chaves separadas por usuário', () => {
      const page = criarEIniciar();
      page.filters.controls.nome.setValue('Do user-1');
      page.onConsultar();

      authSpy.usuario = { id: 'user-2' } as AuthService['usuario'];
      const outro = criarEIniciar();

      // O usuário 2 tem a própria chave, que não herda o estado do usuário 1.
      expect(outro.filters.controls.nome.value).toBe('');
      expect(estadoSalvo('plano-entrega-v2:filters:user-2').filters.nome).toBe('');
      expect(estadoSalvo().filters.nome).toBe('Do user-1');
    });

    it('ignora JSON inválido', () => {
      store[STORAGE_KEY] = '{isso não é json';

      const page = criarEIniciar();

      expect(page.filters.controls.nome.value).toBe('');
      expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
    });

    it('ignora valores inesperados e aplica apenas as chaves conhecidas', () => {
      gravarEstado({
        filters: {
          nome: 123,
          numero: ['a'],
          status: null,
          data_inicio: { ano: 2025 },
          data_fim: '2025-02-02',
          subordinadas: 'sim',
          unidade_id: TODOS_SENTINEL,
          vigentes: false,
          arquivados: false,
          campo_desconhecido: 'x',
        },
        advanced: 'sim',
        orderBy: 42,
        orderDir: 'lateral',
        page: -3,
      });

      const page = criarEIniciar();

      expect(page.filters.controls.nome.value).toBe('');
      expect(page.filters.controls.numero.value).toBe('');
      expect(page.filters.controls.status.value).toBe('');
      expect(page.filters.controls.data_inicio.value).toBeNull();
      expect(page.filters.controls.data_fim.value).toBe('2025-02-02');
      expect(page.filters.controls.subordinadas.value).toBeFalse();
      expect(page.advanced()).toBeFalse();
      expect(page.orderBy()).toBeUndefined();
      expect(page.orderDir()).toBe('asc');
      expect(page.page()).toBe(1);
    });

    it('nunca restaura vigentes e arquivados simultaneamente verdadeiros', () => {
      gravarEstado({
        filters: { vigentes: true, arquivados: true, unidade_id: TODOS_SENTINEL },
        advanced: false,
        orderDir: 'asc',
        page: 1,
      });

      const page = criarEIniciar();

      expect(page.filters.controls.vigentes.value).toBeTrue();
      expect(page.filters.controls.arquivados.value).toBeFalse();
    });

    // O br-select deriva a exibição das options: sem `selected` na option do
    // valor atual, o filtro restaurado não aparece no select.
    it('marca a option do status restaurado como selected', () => {
      gravarEstado({
        filters: { status: 'CONCLUIDO', unidade_id: TODOS_SENTINEL, nome: '', numero: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: true,
        orderDir: 'asc',
        page: 1,
      });

      const page = criarEIniciar();

      expect(page.filters.controls.status.value).toBe('CONCLUIDO');
      expect(page.statusOptions.length).toBe(7);
      expect(page.statusOptions.filter(o => o.selected).map(o => o.value)).toEqual(['CONCLUIDO']);
      expect(page.statusOptions.find(o => o.value === '')?.selected).toBeFalse();
    });

    // #2288: o PE CONCLUIDO é o pseudo-status "Aguardando Avaliação" (RN95-97),
    // mesmo rótulo usado na tag de status da tela de detalhe.
    it('rotula CONCLUIDO como Aguardando Avaliação na option do filtro e na tag de status', () => {
      const page = criarEIniciar();

      expect(page.statusOptions.find(o => o.value === 'CONCLUIDO')?.label).toBe('Aguardando Avaliação');
      expect(page.statusLabel('CONCLUIDO')).toBe('Aguardando Avaliação');
    });

    it('statusOptions acompanha o valor atual do control', () => {
      const page = criarEIniciar();

      // Padrão: "Todos" selecionado.
      expect(page.statusOptions.filter(o => o.selected).map(o => o.value)).toEqual(['']);

      page.filters.controls.status.setValue('ATIVO');
      expect(page.statusOptions.filter(o => o.selected).map(o => o.value)).toEqual(['ATIVO']);

      page.filters.controls.status.setValue('');
      expect(page.statusOptions.filter(o => o.selected).map(o => o.value)).toEqual(['']);
    });
  });

  // ---------------------------------------------------------------------------
  // Task 2 — Restauração segura do filtro de Unidade
  // ---------------------------------------------------------------------------

  describe('Task 2 — filtro de Unidade restaurado', () => {
    it('mantém a unidade salva válida selecionada nas options', () => {
      gravarEstado({
        filters: { unidade_id: 'u-2', nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderDir: 'asc',
        page: 1,
      });

      const page = criarEIniciar();

      expect(page.filters.controls.unidade_id.value).toBe('u-2');
      const option = page.unidadeOptions().find(o => o.value === 'u-2');
      expect(option?.selected).toBeTrue();
      expect(page.unidadeOptions().find(o => o.value === TODOS_SENTINEL)?.selected).toBeFalse();
    });

    it('não sobrescreve a unidade restaurada com o sentinela', () => {
      gravarEstado({
        filters: { unidade_id: 'u-1', nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderDir: 'asc',
        page: 1,
      });

      const page = criarEIniciar();

      expect(page.filters.controls.unidade_id.value).toBe('u-1');
    });

    it('unidade salva inexistente cai para "Todas" e recarrega sem unidade_id', () => {
      gravarEstado({
        filters: { unidade_id: 'u-removida', nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderDir: 'asc',
        page: 1,
      });

      const page = criarEIniciar();

      expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
      const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
      expect(filtros['unidade_id']).toBeUndefined();
      // Uma carga com o valor inválido + a recarga corretiva.
      expect(apiSpy.listagem).toHaveBeenCalledTimes(2);
    });

    it('resposta fora de ordem não sobrescreve a listagem corrente', () => {
      gravarEstado({
        filters: { unidade_id: 'u-removida', nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderDir: 'asc',
        page: 1,
      });
      // 1ª requisição (unidade inválida) responde DEPOIS da recarga corretiva.
      const atrasada = new Subject<PlanoEntregaPage>();
      apiSpy.listagem.and.callFake((params) =>
        params.filters!['unidade_id'] === 'u-removida'
          ? atrasada.asObservable()
          : of({ ...PAGE_VAZIA, data: [{ id: 'atual' } as any], total: 1 }),
      );

      const page = criarEIniciar();
      expect(apiSpy.listagem).toHaveBeenCalledTimes(2);
      expect(page.items().map(i => i.id)).toEqual(['atual']);

      // A resposta antiga chega por último: deve ser ignorada.
      atrasada.next({ ...PAGE_VAZIA, data: [{ id: 'antiga' } as any], total: 1 });
      atrasada.complete();

      expect(page.items().map(i => i.id)).toEqual(['atual']);
      expect(page.loading()).toBeFalse();
    });

    it('erro em minhasUnidades cai para "Todas" preservando os demais filtros', () => {
      const unidades$ = new Subject<UnidadeResumo[]>();
      unidadeSpy.minhasUnidades.and.returnValue(unidades$.asObservable());
      gravarEstado({
        filters: { unidade_id: 'u-1', nome: 'Mantido', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderDir: 'asc',
        page: 1,
      });

      const page = criarEIniciar();
      // Carga inicial já saiu com a unidade restaurada; só então a consulta falha (fluxo assíncrono real).
      unidades$.error(new Error('falhou'));
      expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
      expect(page.unidadeOptions()).toEqual([]);
      expect(page.filters.controls.nome.value).toBe('Mantido');

      // Recarga corretiva: a 1ª carga foi com 'u-1'; a última não envia unidade.
      expect(apiSpy.listagem).toHaveBeenCalledTimes(2);
      expect(apiSpy.listagem.calls.first().args[0].filters!['unidade_id']).toBe('u-1');
      expect(apiSpy.listagem.calls.mostRecent().args[0].filters!['unidade_id']).toBeUndefined();
    });

    it('não recarrega no erro de minhasUnidades quando a unidade já era "Todas"', () => {
      unidadeSpy.minhasUnidades.and.returnValue(throwError(() => new Error('falhou')));

      const page = criarEIniciar();

      expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
      // A requisição inicial já valia: nenhuma recarga extra.
      expect(apiSpy.listagem).toHaveBeenCalledTimes(1);
    });
  });

  // ---------------------------------------------------------------------------
  // Task 3 — Ordenação, página e painel avançado
  // ---------------------------------------------------------------------------

  describe('Task 3 — ordenação, página e painel avançado', () => {
    it('onSortChange mapeia a coluna para o campo e persiste a ordenação', () => {
      const page = criarEIniciar();

      page.onSortChange(eventoSort(1, 'asc'));

      expect(page.orderBy()).toBe('nome');
      expect(page.orderDir()).toBe('asc');
      expect(apiSpy.listagem.calls.mostRecent().args[0].orderBy).toBe('nome');

      page.onSortChange(eventoSort(0, 'desc'));

      expect(page.orderBy()).toBe('numero');
      expect(page.orderDir()).toBe('desc');

      // A ordenação vai para o storage (o indicador é reaplicado ao recriar a tabela).
      expect(estadoSalvo().orderBy).toBe('numero');
      expect(estadoSalvo().orderDir).toBe('desc');
    });

    it('onSortChange zera a página, porque a nova ordem invalida a posição atual', () => {
      const page = criarEIniciar();
      page.onPageChange(eventoPage(3));
      apiSpy.listagem.calls.reset();

      page.onSortChange(eventoSort(0, 'asc'));

      expect(page.page()).toBe(1);
      expect(apiSpy.listagem.calls.mostRecent().args[0].page).toBe(1);
    });

    it('onSortChange com sorting vazio volta à ordem padrão do back-end', () => {
      const page = criarEIniciar();
      page.onSortChange(eventoSort(1, 'asc'));
      apiSpy.listagem.calls.reset();

      page.onSortChange(eventoSortLimpo());

      expect(page.orderBy()).toBeUndefined();
      expect(page.orderDir()).toBe('asc');
      expect(apiSpy.listagem.calls.mostRecent().args[0].orderBy).toBeUndefined();
    });

    it('onSortChange ignora coluna fora das ordenáveis', () => {
      const page = criarEIniciar();
      page.onSortChange(eventoSort(1, 'asc'));
      apiSpy.listagem.calls.reset();

      // Coluna 7 = Status: não é ordenável, então o critério não é mapeado.
      page.onSortChange(eventoSort(7, 'desc'));

      expect(page.orderBy()).toBeUndefined();
      expect(apiSpy.listagem.calls.mostRecent().args[0].orderBy).toBeUndefined();
    });

    it('onPageChange recebe { page } e carrega a página pedida', () => {
      const page = criarEIniciar();
      apiSpy.listagem.and.returnValue(of(paginas(5, 3)));
      apiSpy.listagem.calls.reset();

      page.onPageChange(eventoPage(3));

      expect(page.page()).toBe(3);
      expect(apiSpy.listagem.calls.mostRecent().args[0].page).toBe(3);
      expect(estadoSalvo().page).toBe(3);
    });

    it('onPageChange ignora página inválida', () => {
      const page = criarEIniciar();
      apiSpy.listagem.calls.reset();

      page.onPageChange(eventoPage(0));

      expect(page.page()).toBe(1);
      expect(apiSpy.listagem).not.toHaveBeenCalled();
    });

    it('restaura página e ordenação em uma nova instância', () => {
      gravarEstado({
        filters: { unidade_id: TODOS_SENTINEL, nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderBy: 'numero',
        orderDir: 'desc',
        page: 3,
      });
      apiSpy.listagem.and.returnValue(of(paginas(5, 3)));

      const page = criarEIniciar();

      expect(page.orderBy()).toBe('numero');
      expect(page.orderDir()).toBe('desc');
      expect(page.page()).toBe(3);

      const params = apiSpy.listagem.calls.mostRecent().args[0];
      expect(params.page).toBe(3);
      expect(params.orderBy).toBe('numero');
      expect(params.orderDir).toBe('desc');
    });

    it('ignora orderBy salvo que não é coluna ordenável', () => {
      gravarEstado({ orderBy: 'status', orderDir: 'desc', page: 1 });

      const page = criarEIniciar();

      expect(page.orderBy()).toBeUndefined();
      expect(page.orderDir()).toBe('asc');
      expect(apiSpy.listagem.calls.mostRecent().args[0].orderBy).toBeUndefined();
    });

    it('limparFiltros zera filtros, ordenação, página e o estado salvo', () => {
      const page = criarEIniciar();

      page.onSortChange(eventoSort(1, 'asc'));
      page.onPageChange(eventoPage(4));
      page.toggleAdvanced();
      page.filters.controls.nome.setValue('Antigo');

      page.limparFiltros();

      expect(page.advanced()).toBeFalse();
      expect(page.orderBy()).toBeUndefined();
      expect(page.orderDir()).toBe('asc');
      expect(page.page()).toBe(1);
      expect(page.filters.controls.nome.value).toBe('');

      const salvo = estadoSalvo();
      expect(salvo.filters.nome).toBe('');
      expect(salvo.orderBy).toBeUndefined();
      expect(salvo.orderDir).toBe('asc');
      expect(salvo.page).toBe(1);
      expect(salvo.advanced).toBeFalse();
    });

    it('toggleAdvanced persiste o painel avançado', () => {
      const page = criarEIniciar();

      page.toggleAdvanced();
      expect(estadoSalvo().advanced).toBeTrue();

      page.toggleAdvanced();
      expect(estadoSalvo().advanced).toBeFalse();
    });

    it('restaura o painel avançado aberto', () => {
      gravarEstado({
        filters: { unidade_id: TODOS_SENTINEL, nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: true,
        orderDir: 'asc',
        page: 1,
      });

      const page = criarEIniciar();

      expect(page.advanced()).toBeTrue();
    });

    it('corrige a página salva além do limite para a última página, sem loop', () => {
      gravarEstado({
        filters: { unidade_id: TODOS_SENTINEL, nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderDir: 'asc',
        page: 9,
      });
      // O back-end ecoa a página pedida quando ela existe e informa `last_page`.
      apiSpy.listagem.and.callFake((params) => of(paginas(3, params.page ?? 1)));

      const page = criarEIniciar();

      expect(page.page()).toBe(3);
      // 9 (inválida) → 3 (última). Exatamente duas chamadas, sem loop.
      expect(apiSpy.listagem).toHaveBeenCalledTimes(2);
      expect(apiSpy.listagem.calls.first().args[0].page).toBe(9);
      expect(apiSpy.listagem.calls.mostRecent().args[0].page).toBe(3);
    });

    it('página salva inexistente devolvida como página 1 é refeita em vez de exibir dados de outra página', () => {
      gravarEstado({
        filters: { unidade_id: TODOS_SENTINEL, nome: '', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: false,
        orderDir: 'asc',
        page: 7,
      });
      // O back-end normaliza uma página inexistente para a 1.
      apiSpy.listagem.and.returnValue(of(paginas(10, 1)));

      const page = criarEIniciar();

      expect(page.page()).toBe(1);
      expect(apiSpy.listagem).toHaveBeenCalledTimes(2);
    });

    it('não corrige a página quando a página atual é escolhida pelo usuário', () => {
      const page = criarEIniciar();
      apiSpy.listagem.and.returnValue(of(paginas(2, 1)));
      apiSpy.listagem.calls.reset();

      page.onPageChange(eventoPage(2));

      expect(apiSpy.listagem).toHaveBeenCalledTimes(1);
      expect(page.page()).toBe(1);
    });
  });

  // ---------------------------------------------------------------------------
  // Task 4 — Modo ?origem=
  // ---------------------------------------------------------------------------

  describe('Task 4 — modo ?origem=', () => {
    it('não grava nada no storage ao carregar por origem', () => {
      origem = 'vigentes';

      criarEIniciar();

      expect(apiSpy.listagemPorOrigem).toHaveBeenCalled();
      expect(apiSpy.listagem).not.toHaveBeenCalled();
      expect(estadoSalvo()).toBeNull();
    });

    it('preserva o estado salvo anteriormente e não o lê', () => {
      gravarEstado({
        filters: { unidade_id: 'u-1', nome: 'Salvo antes', numero: '', status: '', vigentes: false, arquivados: false, subordinadas: false },
        advanced: true,
        orderBy: 'nome',
        orderDir: 'desc',
        page: 3,
      });
      const antes = store[STORAGE_KEY];

      origem = 'vigentes';
      const page = criarEIniciar();

      // Filtros do formulário no padrão; nada foi lido nem sobrescrito.
      expect(page.filters.controls.nome.value).toBe('');
      expect(page.advanced()).toBeFalse();
      expect(page.orderBy()).toBeUndefined();
      expect(page.page()).toBe(1);
      expect(store[STORAGE_KEY]).toBe(antes);
    });

    it('handlers não gravam nada no modo por origem', () => {
      origem = 'homologacao-pendente';
      const page = criarEIniciar();

      page.onSortChange(eventoSort(1, 'asc'));
      page.onPageChange(eventoPage(2));
      page.toggleAdvanced();
      page.onToggleChange('vigentes', true);
      page.onConsultar();

      expect(estadoSalvo()).toBeNull();
      expect(apiSpy.listagem).not.toHaveBeenCalled();
    });
  });

  // ---------------------------------------------------------------------------
  // Task 5 — Ações da linha (brTableActionClick)
  // ---------------------------------------------------------------------------

  describe('Task 5 — ações da linha (brTableActionClick)', () => {
    /**
     * Estrutura do br-table com cabeçalho e linhas na ordem exibida (o rowIndex
     * conta só as linhas do corpo). O host é uma `div` para não montar o
     * br-table real quando ele estiver registrado por outro spec.
     */
    function montarTabela(ids: string[]): HTMLElement {
      const tabela = document.createElement('div');
      tabela.classList.add('tabela-falsa');

      const header = document.createElement('br-table-header');
      header.appendChild(document.createElement('br-table-row'));
      tabela.appendChild(header);

      const body = document.createElement('br-table-body');
      ids.forEach(id => {
        const row = document.createElement('br-table-row');
        row.setAttribute('data-plano-id', id);
        body.appendChild(row);
      });
      tabela.appendChild(body);

      document.body.appendChild(tabela);
      return tabela;
    }

    /** Evento como o br-table emite: o `target` é a própria tabela. */
    function evento(tabela: HTMLElement, label: string, rowIndex: number): BrTableCustomEvent<TableActionClickDetail> {
      const ev = new CustomEvent<TableActionClickDetail>('brTableActionClick', {
        detail: { type: 'row', label, rowIndex },
      });
      Object.defineProperty(ev, 'target', { value: tabela });
      return ev as BrTableCustomEvent<TableActionClickDetail>;
    }

    afterEach(() => {
      document.querySelectorAll('.tabela-falsa').forEach(t => t.remove());
    });

    it('resolve o PE pelo data-plano-id da linha exibida, e não pela ordem original', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criarEIniciar();
      page.items.set([plano({ id: 'a' }), plano({ id: 'b' })]);

      // A tabela exibe a ordem invertida (o servidor ordenou por nome desc).
      const tabela = montarTabela(['b', 'a']);
      page.onAcaoLinha(evento(tabela, 'Editar', 1));

      expect(router.navigate).toHaveBeenCalledWith(['gestao', 'plano-entrega-v2', 'editar', 'a']);
    });

    it('não sofre off-by-one: a primeira linha de dados age no primeiro PE', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criarEIniciar();
      page.items.set([plano({ id: 'a' }), plano({ id: 'b' }), plano({ id: 'c' })]);

      const tabela = montarTabela(['a', 'b', 'c']);
      page.onAcaoLinha(evento(tabela, 'Editar', 0));

      expect(router.navigate).toHaveBeenCalledWith(['gestao', 'plano-entrega-v2', 'editar', 'a']);
    });

    it('Clonar navega para a criação com o PE de origem', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criarEIniciar();
      page.items.set([plano({ id: 'a' })]);

      const tabela = montarTabela(['a']);
      page.onAcaoLinha(evento(tabela, 'Clonar', 0));

      expect(router.navigate).toHaveBeenCalledWith(
        ['gestao', 'plano-entrega-v2', 'novo'],
        { queryParams: { clone_de: 'a' } },
      );
    });

    it('Excluir/Homologar/Arquivar/Desarquivar abrem a confirmação do PE da linha', () => {
      const page = criarEIniciar();
      page.items.set([
        plano({ id: 'a', status: 'INCLUIDO' }),
        plano({ id: 'b', status: 'HOMOLOGANDO' }),
        plano({ id: 'c', status: 'CONCLUIDO' }),
        plano({ id: 'd', status: 'CONCLUIDO', data_arquivamento: '2026-05-01' }),
      ]);
      const tabela = montarTabela(['a', 'b', 'c', 'd']);

      page.onAcaoLinha(evento(tabela, 'Excluir', 0));
      expect(page.confirmacaoPendente()?.titulo).toContain('Excluir');

      page.onAcaoLinha(evento(tabela, 'Homologar', 1));
      expect(page.confirmacaoPendente()?.titulo).toContain('Homologar');

      page.onAcaoLinha(evento(tabela, 'Arquivar', 2));
      expect(page.confirmacaoPendente()?.titulo).toContain('Arquivar');

      page.onAcaoLinha(evento(tabela, 'Desarquivar', 3));
      expect(page.confirmacaoPendente()?.titulo).toContain('Desarquivar');
    });

    it('Logs abre o overlay do PE da linha quando há permissão', () => {
      authSpy.hasPermissionTo.and.returnValue(true);
      const page = criarEIniciar();
      page.items.set([plano({ id: 'a' })]);

      const tabela = montarTabela(['a']);
      page.onAcaoLinha(evento(tabela, 'Logs', 0));

      const overlay = TestBed.inject(Overlay) as jasmine.SpyObj<Overlay>;
      expect(overlay.create).toHaveBeenCalled();
    });

    it('label desconhecido é ignorado', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criarEIniciar();
      page.items.set([plano({ id: 'a' })]);

      const tabela = montarTabela(['a']);
      page.onAcaoLinha(evento(tabela, 'Visualizar', 0));

      expect(router.navigate).not.toHaveBeenCalled();
      expect(page.confirmacaoPendente()).toBeNull();
    });

    it('rowIndex inválido é ignorado', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criarEIniciar();
      page.items.set([plano({ id: 'a' })]);

      const tabela = montarTabela(['a']);
      page.onAcaoLinha(evento(tabela, 'Editar', 5));
      page.onAcaoLinha({ detail: { type: 'row', label: 'Editar' } } as unknown as BrTableCustomEvent<TableActionClickDetail>);

      expect(router.navigate).not.toHaveBeenCalled();
    });

    it('linha sem data-plano-id é ignorada', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criarEIniciar();
      page.items.set([plano({ id: 'a' })]);

      const tabela = montarTabela([]);
      page.onAcaoLinha(evento(tabela, 'Editar', 0));

      expect(router.navigate).not.toHaveBeenCalled();
    });

    describe('regras de disponibilidade por status', () => {
      it('Editar/Excluir só no rascunho (INCLUIDO)', () => {
        const page = criarEIniciar();

        expect(page.podeEditar(plano({ status: 'INCLUIDO' }))).toBeTrue();
        expect(page.podeEditar(plano({ status: 'ATIVO' }))).toBeFalse();
        expect(page.podeExcluir(plano({ status: 'INCLUIDO' }))).toBeTrue();
        expect(page.podeExcluir(plano({ status: 'HOMOLOGANDO' }))).toBeFalse();
      });

      it('Homologar só aguardando homologação', () => {
        const page = criarEIniciar();

        expect(page.podeHomologar(plano({ status: 'HOMOLOGANDO' }))).toBeTrue();
        expect(page.podeHomologar(plano({ status: 'INCLUIDO' }))).toBeFalse();
      });

      it('Arquivar só em Concluído/Avaliado e sem arquivamento; Desarquivar só arquivado', () => {
        const page = criarEIniciar();

        expect(page.isArquivavel(plano({ status: 'CONCLUIDO' }))).toBeTrue();
        expect(page.isArquivavel(plano({ status: 'AVALIADO' }))).toBeTrue();
        expect(page.isArquivavel(plano({ status: 'ATIVO' }))).toBeFalse();
        expect(page.isArquivavel(plano({ status: 'CONCLUIDO', data_arquivamento: '2026-05-01' }))).toBeFalse();

        expect(page.podeDesarquivar(plano({ data_arquivamento: '2026-05-01' }))).toBeTrue();
        expect(page.podeDesarquivar(plano())).toBeFalse();
      });

      it('Editar em PE não-rascunho não navega (guarda do handler)', () => {
        const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
        const page = criarEIniciar();

        page.editar(plano({ status: 'ATIVO' }));

        expect(router.navigate).not.toHaveBeenCalled();
      });
    });
  });

  // ---------------------------------------------------------------------------
  // Template — estrutura do br-table
  // ---------------------------------------------------------------------------

  describe('template — estrutura do br-table', () => {
    /**
     * Renderiza a página com o DOM real do template.
     *
     * A primeira detecção dispara o `ngOnInit`, que consulta a API e zera
     * `items`; por isso os dados são publicados DEPOIS, com um segundo
     * `detectChanges()` para materializar o ramo da tabela.
     */
    function renderizar(): { fixture: ReturnType<typeof TestBed.createComponent<PlanoEntregaV2ListPage>>; page: PlanoEntregaV2ListPage; html: HTMLElement } {
      const fixture = TestBed.createComponent(PlanoEntregaV2ListPage);
      const page = fixture.componentInstance;
      fixture.detectChanges();

      page.items.set([plano({ id: 'a', numero: 7, nome: 'Plano Alfa' })]);
      page.total.set(1);
      fixture.detectChanges();

      return { fixture, page, html: fixture.nativeElement as HTMLElement };
    }

    /**
     * O `FormValidityValidator` dos web components chama
     * `getValidationState()` no elemento durante a renderização dos filtros. Os
     * custom elements não são registrados no ambiente de teste (`test.ts` não
     * chama `defineCustomElements()`), então o método não existe e o erro
     * assíncrono derruba o Karma.
     *
     * Para este smoke — cujo alvo é o MARKUP gerado pelo template — basta marcar
     * os elementos de formulário com a interface do validador nas classes que o
     * `CUSTOM_ELEMENTS_SCHEMA` deixa passar como elementos desconhecidos.
     */
    beforeAll(() => {
      const state = { valid: true, validationMessage: '', willValidate: true };
      const tags = ['br-select', 'br-input', 'br-textarea', 'br-checkbox', 'br-switch', 'br-radio', 'br-radio-group', 'br-datetime-picker', 'br-upload', 'br-tag'];

      class ValidatableElement extends HTMLElement {
        getValidationState(): Promise<typeof state> { return Promise.resolve(state); }
      }

      for (const tag of tags) {
        if (!customElements.get(tag)) customElements.define(tag, class extends ValidatableElement {});
      }
    });

    it('usa br-table com as dez colunas esperadas, sem table nativa', () => {
      const { html } = renderizar();

      expect(html.querySelector('br-table')).not.toBeNull();
      expect(html.querySelector('table')).toBeNull();

      const cabecalhos = Array.from(html.querySelectorAll('br-table-header-cell'))
        .map(c => (c.querySelector('br-info-tooltip')?.parentElement?.firstChild ?? c).textContent?.trim());
      expect(cabecalhos).toEqual([
        'ID',
        'Plano de Entregas',
        'Unidade / Regramento',
        'Entregas',
        'Participantes',
        'Planos de Trabalho',
        'Esforço',
        'Status',
        'Vigência',
        'Ações',
      ]);
    });

    it('marca ID e Plano de Entregas como ordenáveis e apenas elas', () => {
      const { html } = renderizar();
      const cells = Array.from(html.querySelectorAll('br-table-header-cell'));

      // `[sortable]="true"` liga a PROPRIEDADE do custom element; a reflexão para
      // atributo depende do ciclo do stencil, então o teste olha a propriedade.
      const sortaveis = cells.filter(c => (c as unknown as { sortable?: boolean }).sortable === true)
        .map(c => c.textContent?.trim());
      expect(sortaveis).toEqual(['ID', 'Plano de Entregas']);
    });

    it('não renderiza mais app-v2-pagination nem a coluna de Visualizar', () => {
      const { html } = renderizar();

      expect(html.querySelector('app-v2-pagination')).toBeNull();
      const labels = Array.from(html.querySelectorAll('br-table-action')).map(a => a.getAttribute('label'));
      expect(labels).not.toContain('Visualizar');
    });

    it('propaga total e pageSize fixo para a paginação do br-table', () => {
      const { html, page } = renderizar();
      const tabela = html.querySelector('br-table') as HTMLElement & { totalItems?: number };

      expect(tabela.hasAttribute('has-pagination')).toBeTrue();
      expect(tabela.getAttribute('sort-strategy')).toBe('manual');
      expect(tabela.getAttribute('cell-actions-limit')).toBe('2');
      // page-size/visible-rows são atributos estáticos (o watcher dessas props
      // estoura num host recém-criado); currentPage é aplicado após a hidratação
      // por sincronizarTabela() — coberto em list.page.br-table.spec.ts.
      expect(tabela.getAttribute('page-size')).toBe(String(page.TAMANHO_PAGINA));
      expect(tabela.totalItems).toBe(1);
    });

    it('rotula a linha com data-plano-id para a resolução da ação', () => {
      const { html } = renderizar();
      const linha = html.querySelector('br-table-body br-table-row');

      expect(linha?.getAttribute('data-plano-id')).toBe('a');
    });

    it('renderiza as ações conforme o status (rascunho: Editar/Excluir/Clonar)', () => {
      const { html } = renderizar();
      const labels = Array.from(html.querySelectorAll('br-table-action'))
        .map(a => a.getAttribute('label'));

      expect(labels).toEqual(['Editar', 'Excluir', 'Clonar']);
    });

    it('mostra o "i" informativo dentro dos cabeçalhos não ordenáveis', () => {
      const { html } = renderizar();

      const cabecalhos = Array.from(html.querySelectorAll('br-table-header-cell'));
      const comInfo = cabecalhos
        .filter(c => c.querySelector('br-info-tooltip'))
        .map(c => c.querySelector('br-info-tooltip')?.parentElement?.firstChild?.textContent?.trim());

      expect(comInfo).toEqual(['Participantes', 'Planos de Trabalho', 'Esforço']);
      // Nenhuma coluna ordenável recebe tooltip: o texto entraria no aria-label do botão de ordenação.
      expect(cabecalhos.filter(c => c.hasAttribute('sortable') && c.querySelector('br-info-tooltip')).length).toBe(0);
    });
  });
});
