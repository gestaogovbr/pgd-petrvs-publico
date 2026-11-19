import { ComponentFixture, TestBed, fakeAsync, tick } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';

import { EntregaRegistrosIndividuaisModalComponent } from './entrega-registros-individuais-modal.component';
import {
  EntregaDetalhe,
  PlanoEntregaApiClient,
  RegistroExecucaoIndividual,
  RegistrosExecucaoIndividuaisResponse,
} from '../../infra/plano-entrega-api.client';
import { AuthService } from 'src/app/services/auth.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { TODOS_SENTINEL } from 'src/app/v2/domain/select-option';
import {
  REGISTROS_INDIVIDUAIS_KEY_PREFIX,
  RegistrosIndividuaisEstado,
  carregarRegistrosIndividuaisEstado,
} from '../../application/registros-individuais-estado';

const STORAGE_KEY = `${REGISTROS_INDIVIDUAIS_KEY_PREFIX}:plano-1:entrega-1:user-1`;

/**
 * Testes da Modal Consolidação dos Registros de Execução Individuais (#2676 RN01-RN21).
 *
 * Desde a migração para Reactive Forms, os filtros são exercitados via
 * `form.patchValue`/`form.get` (o CVA dos web components faz a ponte em runtime,
 * mas o form reativo é o contrato testável).
 *
 * Os filtros de período trafegam como `Date | null` em todo o fluxo — picker,
 * control, signal, API e estado persistido —, sem conversão intermediária para
 * string `YYYY-MM-DD` (a formatação para a query string acontece só no
 * `PlanoEntregaApiClient`, já a partir de `Date`).
 */
describe('EntregaRegistrosIndividuaisModalComponent', () => {
  let component: EntregaRegistrosIndividuaisModalComponent;
  let fixture: ComponentFixture<EntregaRegistrosIndividuaisModalComponent>;
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let filterStorage: FilterStorageService;
  let store: Record<string, string>;

  function entregaDetalhe(overrides: Partial<EntregaDetalhe> = {}): EntregaDetalhe {
    return {
      id: 'entrega-1',
      numero: 7,
      plano_entrega_id: 'plano-1',
      plano_entrega_numero: 1,
      plano_versao_tela: 2,
      nome: 'Entrega X',
      descricao: null,
      descricao_meta: null,
      data_inicio: null,
      data_fim: null,
      tipo_meta: 'QUANTIDADE',
      meta_valor: 200,
      progresso_inicio: 0,
      valor_atingido: 0,
      esforco_planejado: 0,
      esforco_realizado: 0,
      esforco_realizado_percentual: 0,
      repeticao_ativa: false,
      repeticao_valor: null,
      repeticao_unidade: null,
      iniciar_automaticamente: false,
      destinatario: null,
      unidade_id: 'unidade-1',
      unidade_sigla: null,
      unidade_nome: null,
      ponto_focal_id: null,
      ponto_focal_nome: null,
      situacao: 'EM_ANDAMENTO',
      situacao_label: 'Em andamento',
      situacao_complementar: null,
      etiquetas: [],
      vinculo_planejamento: false,
      vinculo_cadeia_valor: false,
      participantes: [],
      contribuicoes: [],
      historico: [],
      permissoes: { pode_gerir: true, pode_gerir_registro_execucao: true },
      ...overrides,
    };
  }

  const registro = (over: Partial<RegistroExecucaoIndividual> = {}): RegistroExecucaoIndividual => ({
    id: 'ptcc-1',
    participante: 'Ana',
    plano_trabalho_id: 'pt-1',
    plano_trabalho_numero: 3,
    plano_trabalho_inicio: '2025-01-01 00:00:00',
    plano_trabalho_fim: '2025-06-30 00:00:00',
    periodo_inicio: '2025-01-01',
    periodo_fim: '2025-01-31',
    esforco_planejado: 4,
    esforco_realizado: 2,
    conteudo: 'Fiz X',
    registrado_at: '2025-02-01 10:00:00',
    ...over,
  });

  const resposta = (over: Partial<RegistrosExecucaoIndividuaisResponse> = {}): RegistrosExecucaoIndividuaisResponse => ({
    entrega: { id: 'entrega-1', numero: 7, nome: 'Entrega X' },
    registros: [registro()],
    participantes: [{ usuario_id: 'user-9', nome: 'Ana' }],
    ...over,
  });

  /** Simula a alteração de um campo do filtro (o que o CVA faz ao interagir na UI). */
  function alterarFiltros(valores: {
    participante_id?: string;
    periodo_inicio?: Date | null;
    periodo_fim?: Date | null;
  }): void {
    component.form.patchValue(valores);
  }

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'listRegistrosExecucaoIndividuais',
    ]);
    apiSpy.listRegistrosExecucaoIndividuais.and.returnValue(of(resposta()));

    store = {};
    spyOn(localStorage, 'setItem').and.callFake((key: string, value: string) => {
      store[key] = value;
    });
    spyOn(localStorage, 'getItem').and.callFake((key: string) => store[key] ?? null);
    spyOn(localStorage, 'removeItem').and.callFake((key: string) => {
      delete store[key];
    });
    filterStorage = new FilterStorageService();

    await TestBed.configureTestingModule({
      imports: [EntregaRegistrosIndividuaisModalComponent],
      providers: [
        provideRouter([]),
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: FilterStorageService, useValue: filterStorage },
        { provide: AuthService, useValue: { usuario: { id: 'user-1' } } },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    })
      .overrideComponent(EntregaRegistrosIndividuaisModalComponent, {
        set: { providers: [{ provide: PlanoEntregaApiClient, useValue: apiSpy }], template: '' },
      })
      .compileComponents();

    fixture = TestBed.createComponent(EntregaRegistrosIndividuaisModalComponent);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('planoEntregaId', 'plano-1');
    fixture.componentRef.setInput('entrega', entregaDetalhe());
  });

  it('cria o componente', () => {
    expect(component).toBeTruthy();
  });

  it('ao abrir, carrega registros e participantes sem filtros (RN04/RN09)', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    expect(apiSpy.listRegistrosExecucaoIndividuais).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      participante_id: null,
      periodo_inicio: null,
      periodo_fim: null,
    });
    expect(component.registros().length).toBe(1);
    expect(component.participantes().length).toBe(1);
    expect(component.semDados()).toBeFalse();
  }));

  it('RN12: semDados é verdadeiro quando não há registros', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoIndividuais.and.returnValue(of(resposta({ registros: [] })));
    fixture.detectChanges();
    tick();

    expect(component.semDados()).toBeTrue();
  }));

  it('alterar o participante NÃO consulta; só atualiza o filtro (botão Filtrar)', fakeAsync(() => {
    fixture.detectChanges();
    tick();
    apiSpy.listRegistrosExecucaoIndividuais.calls.reset();

    alterarFiltros({ participante_id: 'user-9' });
    tick();

    expect(component.participanteId()).toBe('user-9');
    expect(apiSpy.listRegistrosExecucaoIndividuais).not.toHaveBeenCalled();
  }));

  it('alterar o período NÃO consulta; só atualiza os filtros (botão Filtrar)', fakeAsync(() => {
    fixture.detectChanges();
    tick();
    apiSpy.listRegistrosExecucaoIndividuais.calls.reset();

    alterarFiltros({ periodo_inicio: new Date(2025, 0, 1), periodo_fim: new Date(2025, 11, 31) });
    tick();

    expect(component.periodoInicio()).toEqual(new Date(2025, 0, 1));
    expect(component.periodoFim()).toEqual(new Date(2025, 11, 31));
    expect(apiSpy.listRegistrosExecucaoIndividuais).not.toHaveBeenCalled();
  }));

  it('filtrar aplica os três filtros e recarrega (RN06-RN11)', fakeAsync(() => {
    fixture.detectChanges();
    tick();
    apiSpy.listRegistrosExecucaoIndividuais.calls.reset();

    alterarFiltros({
      participante_id: 'user-9',
      periodo_inicio: new Date(2025, 0, 1),
      periodo_fim: new Date(2025, 11, 31),
    });
    tick();

    component.filtrar();
    tick();

    expect(apiSpy.listRegistrosExecucaoIndividuais).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      participante_id: 'user-9',
      periodo_inicio: new Date(2025, 0, 1),
      periodo_fim: new Date(2025, 11, 31),
    });
  }));

  it('filtrar persiste o estado para a navegação ao PT (#2676)', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    alterarFiltros({ participante_id: 'user-9' });
    component.filtrar();
    tick();

    expect(filterStorage.load<RegistrosIndividuaisEstado>(STORAGE_KEY)).toEqual({
      aberto: true,
      participanteId: 'user-9',
      periodoInicio: null,
      periodoFim: null,
    });
  }));

  it('limparFiltros zera os filtros e recarrega', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    alterarFiltros({ participante_id: 'user-9' });
    tick();
    component.limparFiltros();
    tick();

    expect(component.participanteId()).toBe('');
    expect(apiSpy.listRegistrosExecucaoIndividuais).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      participante_id: null,
      periodo_inicio: null,
      periodo_fim: null,
    });
  }));

  it('mantém a lista de participantes ao filtrar (não "some" opções)', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    // resposta filtrada traz participantes vazio; o componente deve preservar os já carregados
    apiSpy.listRegistrosExecucaoIndividuais.and.returnValue(of(resposta({ participantes: [] })));
    alterarFiltros({ participante_id: 'user-9' });
    component.filtrar();
    tick();

    expect(component.participantes().length).toBe(1);
  }));

  it('fechar emite modalClosed', () => {
    const spy = jasmine.createSpy('closed');
    component.modalClosed.subscribe(spy);
    component.fechar();
    expect(spy).toHaveBeenCalled();
  });

  // --- #2676: persistência do estado da modal (navegação para o PT e volta) ---

  describe('estado persistido (navegação para o PT — #2676)', () => {
    const estadoSalvo = (over: Partial<RegistrosIndividuaisEstado> = {}): RegistrosIndividuaisEstado => ({
      aberto: true,
      participanteId: 'user-9',
      periodoInicio: new Date(2025, 0, 1),
      periodoFim: new Date(2025, 11, 31),
      ...over,
    });

    it('ngOnInit sem estado persistido reseta os filtros e carrega sem filtros', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      expect(component.participanteId()).toBe('');
      expect(component.periodoInicio()).toBeNull();
      expect(component.periodoFim()).toBeNull();
      expect(apiSpy.listRegistrosExecucaoIndividuais).toHaveBeenCalledWith('plano-1', 'entrega-1', {
        participante_id: null,
        periodo_inicio: null,
        periodo_fim: null,
      });
    }));

    it('ngOnInit com estado persistido restaura os filtros e carrega com eles', fakeAsync(() => {
      filterStorage.save(STORAGE_KEY, estadoSalvo());

      fixture.detectChanges();
      tick();

      expect(component.participanteId()).toBe('user-9');
      expect(component.periodoInicio()).toEqual(new Date(2025, 0, 1));
      expect(component.periodoFim()).toEqual(new Date(2025, 11, 31));
      expect(apiSpy.listRegistrosExecucaoIndividuais).toHaveBeenCalledWith('plano-1', 'entrega-1', {
        participante_id: 'user-9',
        periodo_inicio: new Date(2025, 0, 1),
        periodo_fim: new Date(2025, 11, 31),
      });
    }));

    it('onPtLinkClick persiste o estado aberto com os filtros atuais', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({
        participante_id: 'user-9',
        periodo_inicio: new Date(2025, 2, 1),
        periodo_fim: new Date(2025, 2, 31),
      });
      tick();

      component.onPtLinkClick();

      // Leitura pelo contrato público: o `load` cru devolveria as datas como
      // string ISO (JSON), então a comparação usa `carregar...`, que reconstrói
      // as `Date` — exatamente o que a página/modal fazem ao reabrir.
      const lido = carregarRegistrosIndividuaisEstado(filterStorage, STORAGE_KEY);
      expect(lido).toEqual({
        aberto: true,
        participanteId: 'user-9',
        periodoInicio: new Date(2025, 2, 1),
        periodoFim: new Date(2025, 2, 31),
      });
    }));

    it('fechar limpa o estado persistido e emite modalClosed', fakeAsync(() => {
      filterStorage.save(STORAGE_KEY, estadoSalvo());
      fixture.detectChanges();
      tick();

      const spy = jasmine.createSpy('closed');
      component.modalClosed.subscribe(spy);
      component.fechar();

      expect(spy).toHaveBeenCalled();
      expect(filterStorage.load(STORAGE_KEY)).toBeNull();
    }));

    it('limparFiltros zera os filtros e atualiza o estado persistido (coerência)', fakeAsync(() => {
      filterStorage.save(STORAGE_KEY, estadoSalvo());
      fixture.detectChanges();
      tick();

      component.limparFiltros();
      tick();

      const lido = filterStorage.load<RegistrosIndividuaisEstado>(STORAGE_KEY);
      expect(lido).toEqual({
        aberto: true,
        participanteId: '',
        periodoInicio: null,
        periodoFim: null,
      });
    }));

    it('fluxo: clicar no PT, simular recriação do componente e reabrir com filtros restaurados', fakeAsync(() => {
      // 1) Abre a modal, aplica filtros e clica no PT (estado salvo).
      fixture.detectChanges();
      tick();
      alterarFiltros({ participante_id: 'user-9' });
      tick();
      component.onPtLinkClick();

      // 2) Simula a recriação do componente ao voltar (history.back()).
      const novoFixture = TestBed.createComponent(EntregaRegistrosIndividuaisModalComponent);
      novoFixture.componentRef.setInput('planoEntregaId', 'plano-1');
      novoFixture.componentRef.setInput('entrega', entregaDetalhe());
      const novoComponent = novoFixture.componentInstance;
      novoFixture.detectChanges();
      tick();

      expect(novoComponent.participanteId()).toBe('user-9');
    }));
  });

  // --- Filtros migrados para Reactive Forms + br-select / br-datetime-picker (#2676) ---

  describe('form reativo dos filtros', () => {
    it('inicia com participante no sentinela e datas nulas', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      expect(component.form.get('participante_id')?.value).toBe(TODOS_SENTINEL);
      expect(component.form.get('periodo_inicio')?.value).toBeNull();
      expect(component.form.get('periodo_fim')?.value).toBeNull();
    }));

    it('patchValue de Date reflete o signal (mesmo Date)', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({ periodo_inicio: new Date(2025, 0, 1) });
      tick();

      expect(component.periodoInicio()).toEqual(new Date(2025, 0, 1));
    }));

    it('patchValue de participante reflete o signal', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({ participante_id: 'user-9' });
      tick();

      expect(component.participanteId()).toBe('user-9');
    }));

    it('participante = TODOS_SENTINEL mapeia para "" (sem filtro)', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({ participante_id: 'user-9' });
      tick();
      alterarFiltros({ participante_id: TODOS_SENTINEL });
      tick();

      expect(component.participanteId()).toBe('');
    }));

    it('limpar a data (null) volta o filtro para null', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({ periodo_inicio: new Date(2025, 0, 1) });
      tick();
      alterarFiltros({ periodo_inicio: null });
      tick();

      expect(component.periodoInicio()).toBeNull();
    }));

    it('deriva os valores (Date) dos pickers a partir do filtro restaurado', fakeAsync(() => {
      filterStorage.save(STORAGE_KEY, {
        aberto: true,
        participanteId: '',
        periodoInicio: new Date(2025, 2, 10),
        periodoFim: new Date(2025, 3, 20),
      });

      fixture.detectChanges();
      tick();

      expect(component.form.get('periodo_inicio')?.value).toEqual(new Date(2025, 2, 10));
      expect(component.form.get('periodo_fim')?.value).toEqual(new Date(2025, 3, 20));
    }));

    it('restaura o participante persistido no control', fakeAsync(() => {
      filterStorage.save(STORAGE_KEY, {
        aberto: true,
        participanteId: 'user-9',
        periodoInicio: null,
        periodoFim: null,
      });

      fixture.detectChanges();
      tick();

      expect(component.form.get('participante_id')?.value).toBe('user-9');
    }));

    it('sem filtro, os controls de data permanecem null', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      expect(component.form.get('periodo_inicio')?.value).toBeNull();
      expect(component.form.get('periodo_fim')?.value).toBeNull();
    }));

    it('limparFiltros zera também os values dos controls de data', fakeAsync(() => {
      filterStorage.save(STORAGE_KEY, {
        aberto: true,
        participanteId: '',
        periodoInicio: new Date(2025, 2, 10),
        periodoFim: new Date(2025, 3, 20),
      });

      fixture.detectChanges();
      tick();
      component.limparFiltros();
      tick();

      expect(component.form.get('periodo_inicio')?.value).toBeNull();
      expect(component.form.get('periodo_fim')?.value).toBeNull();
      expect(component.form.get('participante_id')?.value).toBe(TODOS_SENTINEL);
    }));

    it('alterar a data NÃO recarrega a lista (só o botão Filtrar consulta)', fakeAsync(() => {
      fixture.detectChanges();
      tick();
      apiSpy.listRegistrosExecucaoIndividuais.calls.reset();

      alterarFiltros({ periodo_inicio: new Date(2025, 0, 15) });
      alterarFiltros({ periodo_inicio: new Date(2025, 0, 20) });
      tick();

      expect(apiSpy.listRegistrosExecucaoIndividuais).not.toHaveBeenCalled();
      expect(component.periodoInicio()).toEqual(new Date(2025, 0, 20));
    }));

    it('limpar a data também não recarrega', fakeAsync(() => {
      fixture.detectChanges();
      tick();
      apiSpy.listRegistrosExecucaoIndividuais.calls.reset();

      alterarFiltros({ periodo_fim: null });
      tick();

      expect(apiSpy.listRegistrosExecucaoIndividuais).not.toHaveBeenCalled();
      expect(component.periodoFim()).toBeNull();
    }));
  });

  describe('participanteOptions (br-select)', () => {
    it('marca "Todos" (sentinel) como selecionado quando não há filtro', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      const opcoes = component.participanteOptions;
      expect(opcoes[0].value).toBe(TODOS_SENTINEL);
      expect(opcoes[0].label).toBe('Todos');
      expect(opcoes[0].selected).toBeTrue();
      // Nenhuma outra opção selecionada.
      expect(opcoes.slice(1).every(o => !o.selected)).toBeTrue();
    }));

    it('marca a opção do participante como selecionada quando o filtro está aplicado', fakeAsync(() => {
      fixture.detectChanges();
      tick();
      apiSpy.listRegistrosExecucaoIndividuais.and.returnValue(of(resposta()));
      alterarFiltros({ participante_id: 'user-9' });
      tick();
      fixture.detectChanges();

      const opcoes = component.participanteOptions;
      const todos = opcoes.find(o => o.value === TODOS_SENTINEL);
      const ana = opcoes.find(o => o.value === 'user-9');

      // Regressão do bug relatado: o select deve refletir o participante
      // filtrado, não permanecer exibindo "Todos".
      expect(todos?.selected).toBeFalse();
      expect(ana?.selected).toBeTrue();
    }));

    it('lê o valor do control de participante (o CVA lê o evento nativo change)', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({ participante_id: 'user-9' });
      tick();

      expect(component.participanteId()).toBe('user-9');
    }));

    it('mapeia o sentinel "Todos" para "" (sem filtro) na API', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({ participante_id: 'user-9' });
      tick();
      alterarFiltros({ participante_id: TODOS_SENTINEL });
      tick();

      expect(component.participanteId()).toBe('');
    }));
  });

  describe('datas (Date) dos br-datetime-picker', () => {
    it('preserva o Date entregue pelo CVA no signal (sem conversão para string)', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      const data = new Date(2025, 0, 1);
      alterarFiltros({ periodo_inicio: data });
      tick();

      expect(component.periodoInicio()).toEqual(data);
      expect(component.periodoInicio() instanceof Date).toBeTrue();
    }));

    it('preserva o componente local (ano/mês/dia) do Date, sem deslocamento de timezone', fakeAsync(() => {
      fixture.detectChanges();
      tick();

      alterarFiltros({ periodo_inicio: new Date(2025, 0, 1) });
      tick();

      expect(component.periodoInicio()?.getFullYear()).toBe(2025);
      expect(component.periodoInicio()?.getMonth()).toBe(0);
      expect(component.periodoInicio()?.getDate()).toBe(1);
    }));
  });

  // O template passa estes getters ao br-info-tooltip; devem seguir espelhando
  // as constantes TOOLTIP_*.
  describe('tooltips informativos (br-info-tooltip)', () => {
    it('expõe as constantes TOOLTIP_* com os valores esperados', () => {
      expect(EntregaRegistrosIndividuaisModalComponent.TOOLTIP_PERIODO).toBe(
        'Filtre os Registros de Execução Individuais de acordo com o período de vigência do respectivo Plano de Trabalho.'
      );
      expect(EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_PLANEJADO).toBe(
        'Apresenta o percentual de contribuição atribuído para a Entrega no planejamento do Plano de Trabalho multiplicado pela Carga Horária Bruta Disponível no Período Avaliativo.'
      );
      expect(EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_REALIZADO).toContain(
        'Apresenta o percentual de contribuição atribuído para a Entrega na execução do Plano de Trabalho'
      );
    });

    it('os campos de tooltip do componente espelham as constantes (sem duplicar strings)', () => {
      expect(component.tooltipPeriodo).toBe(EntregaRegistrosIndividuaisModalComponent.TOOLTIP_PERIODO);
      expect(component.tooltipEsforcoPlanejado).toBe(
        EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_PLANEJADO
      );
      expect(component.tooltipEsforcoRealizado).toBe(
        EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_REALIZADO
      );
    });
  });
});
