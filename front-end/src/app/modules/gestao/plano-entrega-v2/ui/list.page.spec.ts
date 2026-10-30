import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { Overlay } from '@angular/cdk/overlay';
import { of } from 'rxjs';

import { PlanoEntregaV2ListPage } from './list.page';
import { PlanoEntregaApiClient } from '../infra/plano-entrega-api.client';
import { AuthService } from 'src/app/services/auth.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { UnidadeService, UnidadeResumo } from 'src/app/v2/services/unidade.service';
import { TODOS_SENTINEL } from 'src/app/v2/domain/select-option';

/**
 * #2288: filtros da Tela Geral de Planos de Entregas V2 — filtro principal de
 * Unidade, toggle "Unidades subordinadas" desativado por padrão e semântica de
 * "todas as unidades do usuário" quando nenhuma unidade é selecionada.
 */
describe('PlanoEntregaV2ListPage (Filtros #2288)', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let unidadeSpy: jasmine.SpyObj<UnidadeService>;
  let authSpy: jasmine.SpyObj<AuthService>;

  const PAGE_VAZIA = { current_page: 1, data: [], last_page: 1, per_page: 15, total: 0 };

  function criar(): PlanoEntregaV2ListPage {
    return TestBed.runInInjectionContext(() => new PlanoEntregaV2ListPage());
  }

  beforeEach(() => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', ['listagem', 'listagemPorOrigem']);
    apiSpy.listagem.and.returnValue(of(PAGE_VAZIA));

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

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2ListPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: UnidadeService, useValue: unidadeSpy },
        { provide: AuthService, useValue: authSpy },
        { provide: MessageService, useValue: jasmine.createSpyObj<MessageService>('MessageService', ['success', 'error']) },
        { provide: Overlay, useValue: {} },
        { provide: Router, useValue: jasmine.createSpyObj<Router>('Router', ['navigate']) },
        { provide: ActivatedRoute, useValue: { snapshot: { queryParamMap: { get: () => null } } } },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });
  });

  it('inicia com o toggle "Unidades subordinadas" desativado (RN do ajuste 3)', () => {
    const page = criar();
    page.ngOnInit();

    expect(page.filters.controls.subordinadas.value).toBeFalse();
  });

  it('inicia com o filtro de Unidade em "Todas" e carrega as unidades do usuário', () => {
    const page = criar();
    page.ngOnInit();

    expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
    expect(unidadeSpy.minhasUnidades).toHaveBeenCalledWith(false);
    expect(page.unidadeOptions().map(o => o.value)).toEqual([TODOS_SENTINEL, 'u-1', 'u-2']);
  });

  it('sem unidade selecionada e sem subordinadas não envia unidade_id (todas as minhas unidades)', () => {
    const page = criar();
    page.ngOnInit();
    apiSpy.listagem.calls.reset();

    page.onConsultar();

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['unidade_id']).toBeUndefined();
    expect(filtros['subordinadas']).toBeUndefined();
  });

  it('com subordinadas ativadas e sem unidade envia apenas subordinadas (todas + subordinadas)', () => {
    const page = criar();
    page.ngOnInit();
    apiSpy.listagem.calls.reset();

    page.onToggleChange('subordinadas', true);

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['subordinadas']).toBeTrue();
    expect(filtros['unidade_id']).toBeUndefined();
  });

  it('com unidade selecionada envia o unidade_id escolhido sem o sentinela', () => {
    const page = criar();
    page.ngOnInit();
    apiSpy.listagem.calls.reset();

    page.filters.controls.unidade_id.setValue('u-2');
    page.onConsultar();

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['unidade_id']).toBe('u-2');
  });

  it('com unidade selecionada e subordinadas ativadas envia ambos', () => {
    const page = criar();
    page.ngOnInit();
    apiSpy.listagem.calls.reset();

    page.filters.controls.unidade_id.setValue('u-1');
    page.onToggleChange('subordinadas', true);

    const filtros = apiSpy.listagem.calls.mostRecent().args[0].filters!;
    expect(filtros['unidade_id']).toBe('u-1');
    expect(filtros['subordinadas']).toBeTrue();
  });

  it('limpar filtros volta o toggle para desativado e a unidade para "Todas"', () => {
    const page = criar();
    page.ngOnInit();

    page.filters.controls.unidade_id.setValue('u-1');
    page.onToggleChange('subordinadas', true);

    page.limparFiltros();

    expect(page.filters.controls.subordinadas.value).toBeFalse();
    expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
  });

  it('perfil Participante continua vendo o filtro de Unidade', () => {
    authSpy.isUsuarioParticipante.and.returnValue(true);
    const page = criar();
    page.ngOnInit();

    expect(unidadeSpy.minhasUnidades).toHaveBeenCalledWith(false);
    expect(page.filters.controls.unidade_id.value).toBe(TODOS_SENTINEL);
  });
});
