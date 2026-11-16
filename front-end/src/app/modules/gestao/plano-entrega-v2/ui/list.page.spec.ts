import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { Overlay } from '@angular/cdk/overlay';
import { of, Subject, throwError } from 'rxjs';

import { PlanoEntregaV2ListPage } from './list.page';
import { PlanoEntregaApiClient, PlanoEntregaPage } from '../infra/plano-entrega-api.client';
import { AuthService } from 'src/app/services/auth.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { UnidadeService, UnidadeResumo } from 'src/app/v2/services/unidade.service';
import { TODOS_SENTINEL } from 'src/app/v2/domain/select-option';

const STORAGE_KEY = 'plano-entrega-v2:filters:user-1';

/**
 * #2288: filtros da Tela Geral de Planos de Entregas V2 — filtro principal de
 * Unidade, toggle "Unidades subordinadas" desativado por padrão e semântica de
 * "todas as unidades do usuário" quando nenhuma unidade é selecionada.
 */
describe('PlanoEntregaV2ListPage (Filtros #2288)', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let unidadeSpy: jasmine.SpyObj<UnidadeService>;
  let authSpy: jasmine.SpyObj<AuthService>;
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

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2ListPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: UnidadeService, useValue: unidadeSpy },
        { provide: AuthService, useValue: authSpy },
        { provide: MessageService, useValue: jasmine.createSpyObj<MessageService>('MessageService', ['success', 'error']) },
        { provide: FilterStorageService, useValue: new FilterStorageService() },
        { provide: Overlay, useValue: {} },
        { provide: Router, useValue: jasmine.createSpyObj<Router>('Router', ['navigate']) },
        { provide: ActivatedRoute, useValue: { snapshot: { queryParamMap: { get: (key: string) => (key === 'origem' ? origem : null) } } } },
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
        numero: '7',
        status: 'CONCLUIDO',
      });
      primeira.onConsultar();

      apiSpy.listagem.calls.reset();
      const segunda = criarEIniciar();

      expect(segunda.filters.controls.nome.value).toBe('Entrega Y');
      expect(segunda.filters.controls.numero.value).toBe('7');
      expect(segunda.filters.controls.status.value).toBe('CONCLUIDO');
      expect(segunda.filters.controls.data_inicio.value).toBe('2025-03-01');
      expect(segunda.filters.controls.data_fim.value).toBe('2025-03-31');

      const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
      expect(filtros['nome']).toBe('Entrega Y');
      expect(filtros['numero']).toBe('7');
      expect(filtros['status']).toBe('CONCLUIDO');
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
    it('onSort persiste a ordenação e onPageChange persiste a página', () => {
      const page = criarEIniciar();

      page.onSort('nome');
      expect(estadoSalvo().orderBy).toBe('nome');
      expect(estadoSalvo().orderDir).toBe('asc');

      page.onSort('nome');
      expect(estadoSalvo().orderDir).toBe('desc');

      page.onPageChange(3);
      expect(estadoSalvo().page).toBe(3);
    });

    it('restaura ordenação e página em uma nova instância', () => {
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

    it('limparFiltros zera filtros, ordenação, página e o estado salvo', () => {
      const page = criarEIniciar();

      page.onSort('nome');
      page.onPageChange(4);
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

      page.onPageChange(2);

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

      page.onSort('nome');
      page.onPageChange(2);
      page.toggleAdvanced();
      page.onToggleChange('vigentes', true);
      page.onConsultar();

      expect(estadoSalvo()).toBeNull();
      expect(apiSpy.listagem).not.toHaveBeenCalled();
    });
  });
});
