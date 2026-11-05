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

/**
 * Testes da Modal Consolidação dos Registros de Execução Individuais (#2676 RN01-RN21).
 */
describe('EntregaRegistrosIndividuaisModalComponent', () => {
  let component: EntregaRegistrosIndividuaisModalComponent;
  let fixture: ComponentFixture<EntregaRegistrosIndividuaisModalComponent>;
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;

  function entregaDetalhe(overrides: Partial<EntregaDetalhe> = {}): EntregaDetalhe {
    return {
      id: 'entrega-1',
      numero: 7,
      plano_entrega_id: 'plano-1',
      plano_entrega_numero: 1,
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
      permissoes: { pode_gerir: true },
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

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'listRegistrosExecucaoIndividuais',
    ]);
    apiSpy.listRegistrosExecucaoIndividuais.and.returnValue(of(resposta()));

    await TestBed.configureTestingModule({
      imports: [EntregaRegistrosIndividuaisModalComponent],
      providers: [
        provideRouter([]),
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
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

  it('filtro por participante recarrega enviando o participante_id (RN08/RN11)', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.onParticipante({ target: { value: 'user-9' } } as unknown as Event);
    tick();

    expect(apiSpy.listRegistrosExecucaoIndividuais).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      participante_id: 'user-9',
      periodo_inicio: null,
      periodo_fim: null,
    });
  }));

  it('filtro por período recarrega enviando as datas (RN06/RN10)', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.onPeriodoInicio('2025-01-01');
    tick();
    component.onPeriodoFim('2025-12-31');
    tick();

    expect(apiSpy.listRegistrosExecucaoIndividuais).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      participante_id: null,
      periodo_inicio: '2025-01-01',
      periodo_fim: '2025-12-31',
    });
  }));

  it('limparFiltros zera os filtros e recarrega', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.onParticipante({ target: { value: 'user-9' } } as unknown as Event);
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
    component.onParticipante({ target: { value: 'user-9' } } as unknown as Event);
    tick();

    expect(component.participantes().length).toBe(1);
  }));

  it('fechar emite modalClosed', () => {
    const spy = jasmine.createSpy('closed');
    component.modalClosed.subscribe(spy);
    component.fechar();
    expect(spy).toHaveBeenCalled();
  });

  // O template passa estes getters ao br-info-tooltip; devem seguir espelhando
  // as constantes TOOLTIP_*.
  describe('tooltips informativos (br-info-tooltip)', () => {
    it('expõe as constantes TOOLTIP_* com os valores esperados', () => {
      expect(EntregaRegistrosIndividuaisModalComponent.TOOLTIP_PERIODO).toBe(
        'Filtre os Registros de Execução Individuais de acordo com o período de vigência do respectivo Plano de Trabalho.'
      );
      expect(EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_PLANEJADO).toBe(
        'Apresenta o percentual de contribuição atribuído para a Entrega no planejamento do Plano de Trabalho multiplicado pela Carga Horária Bruta Disponível para o Plano.'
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
