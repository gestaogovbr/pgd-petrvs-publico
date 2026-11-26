import { ComponentFixture, TestBed, fakeAsync, tick } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA, LOCALE_ID } from '@angular/core';
import { registerLocaleData } from '@angular/common';
import localePt from '@angular/common/locales/pt';
import { of, throwError } from 'rxjs';

registerLocaleData(localePt);

import { EntregaExecucaoModalComponent } from './entrega-execucao-modal.component';
import { EntregaDetalhe, PlanoEntregaApiClient, RegistroExecucaoV2Item } from '../../infra/plano-entrega-api.client';

// O template é substituído por '' (web components govbr-ds não são renderizados); valida-se a lógica do componente.
describe('EntregaExecucaoModalComponent', () => {
  let component: EntregaExecucaoModalComponent;
  let fixture: ComponentFixture<EntregaExecucaoModalComponent>;
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;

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
      data_inicio: '2026-08-01',
      data_fim: '2026-12-31',
      tipo_meta: 'QUANTIDADE',
      meta_valor: 200,
      valor_atingido: 0,
      esforco_planejado: 0,
      esforco_realizado: 0,
      esforco_realizado_percentual: 0,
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

  const registro = (over: Partial<RegistroExecucaoV2Item> = {}): RegistroExecucaoV2Item => ({
    id: 'r1',
    periodo_inicio: '2026-09-01',
    periodo_fim: '2026-09-10',
    realizado_periodo: 50,
    acumulado: 50,
    detalhamento: '',
    registrado_em: '2026-09-10 10:00:00',
    responsavel: 'Ana',
    pode_gerir: true,
    ...over,
  });

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'listRegistrosExecucaoV2', 'storeRegistroExecucaoV2', 'updateRegistroExecucaoV2', 'deleteRegistroExecucaoV2',
    ]);
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([]));

    await TestBed.configureTestingModule({
      imports: [EntregaExecucaoModalComponent],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: LOCALE_ID, useValue: 'pt' },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    })
      .overrideComponent(EntregaExecucaoModalComponent, {
        set: { providers: [{ provide: PlanoEntregaApiClient, useValue: apiSpy }], template: '' },
      })
      .compileComponents();

    fixture = TestBed.createComponent(EntregaExecucaoModalComponent);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('planoEntregaId', 'plano-1');
    fixture.componentRef.setInput('entrega', entregaDetalhe());
  });

  it('cria o componente', () => {
    expect(component).toBeTruthy();
  });

  it('carrega o histórico via listRegistrosExecucaoV2 ao abrir', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([registro(), registro({ id: 'r2' })]));
    fixture.detectChanges();
    tick();

    expect(apiSpy.listRegistrosExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(component.registros().length).toBe(2);
  }));

  it('rótulos por tipo: Quantidade realizada/acumulada para QUANTIDADE', () => {
    expect(component.rotuloRealizadoPeriodo('QUANTIDADE')).toBe('Quantidade realizada no período');
    expect(component.rotuloAcumulado('QUANTIDADE')).toBe('Quantidade acumulada nesta entrega');
  });

  it('rótulos por tipo: Percentual realizado/acumulado para PORCENTAGEM', () => {
    fixture.componentRef.setInput('entrega', entregaDetalhe({ tipo_meta: 'PORCENTAGEM' }));
    expect(component.rotuloRealizadoPeriodo('PORCENTAGEM')).toBe('Percentual realizado no período');
    expect(component.rotuloAcumulado('PORCENTAGEM')).toBe('Percentual acumulado nesta entrega');
    expect(component.formatarValorExibicao(50)).toBe('50 %');
  });

  it('formatarValorExibicao: número com vírgula decimal para QUANTIDADE', () => {
    expect(component.formatarValorExibicao(50.5)).toBe('50,5');
  });

  it('controlesHabilitados: habilitado para quem pode gerir (inclui Ponto Focal)', () => {
    fixture.componentRef.setInput(
      'entrega',
      entregaDetalhe({ permissoes: { pode_gerir: false, pode_gerir_registro_execucao: true } }),
    );
    expect(component.controlesHabilitados()).toBeTrue();
  });

  it('controlesHabilitados: desabilitado sem permissão de gerir os registros', () => {
    fixture.componentRef.setInput(
      'entrega',
      entregaDetalhe({ permissoes: { pode_gerir: false, pode_gerir_registro_execucao: false } }),
    );
    expect(component.controlesHabilitados()).toBeFalse();
  });

  it('controlesHabilitados: desabilitado quando a Entrega está Finalizada', () => {
    fixture.componentRef.setInput('entrega', entregaDetalhe({ situacao: 'FINALIZADA' }));
    expect(component.controlesHabilitados()).toBeFalse();
    expect(component.finalizada()).toBeTrue();
  });

  it('cálculo automático: informar o realizado calcula o acumulado (sem registros anteriores)', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: null, end: new Date(2026, 8, 10) });
    component.onValorInput('realizado_periodo', { target: { value: '30' } } as unknown as Event);

    expect(component.form.controls.realizado_periodo.value).toBe('30');
    expect(component.form.controls.acumulado.value).toBe('30'); // 0 anterior + 30
  }));

  it('cálculo automático: informar o realizado soma ao acumulado anterior (último registro)', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([
      registro({ id: 'r1', periodo_fim: '2026-09-10', acumulado: 50 }),
    ]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: null, end: new Date(2026, 9, 10) }); // após r1
    component.onValorInput('realizado_periodo', { target: { value: '20' } } as unknown as Event);

    expect(component.form.controls.acumulado.value).toBe('70'); // 50 + 20
  }));

  it('cálculo automático: informar o acumulado deriva o realizado (anterior 50)', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([
      registro({ id: 'r1', periodo_fim: '2026-09-10', acumulado: 50 }),
    ]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: null, end: new Date(2026, 9, 10) });
    component.onValorInput('acumulado', { target: { value: '80' } } as unknown as Event);

    expect(component.form.controls.acumulado.value).toBe('80'); // preservado
    expect(component.form.controls.realizado_periodo.value).toBe('30'); // 80 - 50
  }));

  it('cálculo automático: acumulado menor que o anterior limpa o realizado (não escreve negativo) e mantém o erro', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([registro({ acumulado: 50 })]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: null, end: new Date(2026, 9, 10) });
    component.onValorInput('acumulado', { target: { value: '80' } } as unknown as Event);
    expect(component.form.controls.realizado_periodo.value).toBe('30');

    component.onValorInput('acumulado', { target: { value: '20' } } as unknown as Event);

    expect(component.form.controls.acumulado.value).toBe('20'); // preservado
    expect(component.form.controls.realizado_periodo.value).toBe(''); // limpo
    expect(component.erroAcumuladoMenorQueAnterior()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();

    component.onValorInput('acumulado', { target: { value: '50' } } as unknown as Event);
    expect(component.form.controls.realizado_periodo.value).toBe('0'); // igual ao anterior: 0, não limpo
  }));

  it('cálculo automático: entrada inválida não recalcula o outro campo', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.onValorInput('realizado_periodo', { target: { value: 'abc' } } as unknown as Event);

    expect(component.form.controls.acumulado.value).toBe('');
  }));

  it('cálculo automático: usa o acumulado do registro anterior ao período em edição', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([
      registro({ id: 'r1', periodo_fim: '2026-09-10', acumulado: 50 }),
      registro({ id: 'r2', periodo_inicio: '2026-09-11', periodo_fim: '2026-09-20', realizado_periodo: 30, acumulado: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    component.iniciarEdicao(component.registros()[1]); // r2 (acumulado anterior: r1 = 50)
    component.onValorInput('realizado_periodo', { target: { value: '10' } } as unknown as Event);

    expect(component.form.controls.acumulado.value).toBe('60'); // 50 + 10
  }));

  it('validação: período invertido (início > fim) desabilita Salvar', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 20), end: new Date(2026, 8, 10) });
    component.form.controls.realizado_periodo.setValue('10');
    component.form.controls.detalhamento.setValue('detalhe');

    expect(component.erroPeriodoInvertido()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();
  }));

  it('validação: período fora do prazo da Entrega desabilita Salvar', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 6, 1), end: new Date(2026, 8, 10) }); // antes da data_inicio
    component.form.controls.realizado_periodo.setValue('10');
    component.form.controls.detalhamento.setValue('detalhe');

    expect(component.erroPeriodoForaPrazo()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();
  }));

  it('validação: realizado 0 sem Detalhamento desabilita Salvar', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });
    component.form.controls.realizado_periodo.setValue('0');

    expect(component.erroRealizadoZeroSemDetalhamento()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();

    component.form.controls.detalhamento.setValue('mantendo o valor');
    expect(component.erroRealizadoZeroSemDetalhamento()).toBeFalse();
    expect(component.isSalvarDesabilitado).toBeFalse();
  }));

  it('validação: realizado 0 derivado do acumulado também exige Detalhamento', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([
      registro({ id: 'r1', periodo_fim: '2026-09-10', acumulado: 50 }),
    ]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: null, end: new Date(2026, 9, 10) });
    component.onValorInput('acumulado', { target: { value: '50' } } as unknown as Event); // realizado = 0

    expect(component.erroRealizadoZeroSemDetalhamento()).toBeTrue();
  }));

  it('validação: Salvar habilitado com formulário válido', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });
    component.form.controls.realizado_periodo.setValue('10');
    component.form.controls.detalhamento.setValue('primeiro registro');

    expect(component.isSalvarDesabilitado).toBeFalse();
  }));

  it('validação: Salvar desabilitado sem nenhuma entrada', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });

    expect(component.isSalvarDesabilitado).toBeTrue();
  }));

  it('payload: salva pelo realizado quando informado', fakeAsync(() => {
    apiSpy.storeRegistroExecucaoV2.and.returnValue(of([]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });
    component.form.controls.realizado_periodo.setValue('30');
    component.form.controls.detalhamento.setValue('novo');
    component.onSalvar();
    tick();

    expect(apiSpy.storeRegistroExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      periodo_inicio: '2026-09-01',
      periodo_fim: '2026-09-10',
      realizado_periodo: 30,
      detalhamento: 'novo',
    });
  }));

  it('payload: salva pelo acumulado quando só ele é informado', fakeAsync(() => {
    apiSpy.storeRegistroExecucaoV2.and.returnValue(of([]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });
    component.form.controls.acumulado.setValue('80');
    component.onSalvar();
    tick();

    expect(apiSpy.storeRegistroExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      periodo_inicio: '2026-09-01',
      periodo_fim: '2026-09-10',
      acumulado: 80,
      detalhamento: null,
    });
  }));

  it('payload: sem valor informado envia realizado 0 (back-end exige Detalhamento)', fakeAsync(() => {
    apiSpy.storeRegistroExecucaoV2.and.returnValue(of([]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });
    component.form.controls.detalhamento.setValue('mantendo o valor');
    component.onSalvar();
    tick();

    expect(apiSpy.storeRegistroExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      periodo_inicio: '2026-09-01',
      periodo_fim: '2026-09-10',
      realizado_periodo: 0,
      detalhamento: 'mantendo o valor',
    });
  }));

  it('edição: updateRegistroExecucaoV2 com o id do registro em edição', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([registro()]));
    apiSpy.updateRegistroExecucaoV2.and.returnValue(of([registro()]));
    fixture.detectChanges();
    tick();

    component.iniciarEdicao(component.registros()[0]);
    expect(component.editandoId()).toBe('r1');
    expect(component.form.controls.periodo.value?.start).toEqual(new Date(2026, 8, 1));
    expect(component.form.controls.realizado_periodo.value).toBe('50');

    component.form.controls.realizado_periodo.setValue('60');
    component.onSalvar();
    tick();

    expect(apiSpy.updateRegistroExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1', 'r1', jasmine.objectContaining({
      realizado_periodo: 60,
    }));
    expect(component.editandoId()).toBeNull(); // formulário resetado após salvar
  }));

  it('exibe a mensagem do back-end (período fora do prazo) em erro', fakeAsync(() => {
    apiSpy.storeRegistroExecucaoV2.and.returnValue(
      throwError(() => ({ error: { error: 'O período do registro deve estar dentro do período da Entrega.' } })),
    );
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });
    component.form.controls.realizado_periodo.setValue('10');
    component.form.controls.detalhamento.setValue('x');
    component.onSalvar();
    tick();

    expect(component.erro()).toBe('O período do registro deve estar dentro do período da Entrega.');
  }));

  it('exibe a mensagem do back-end (sobreposição, valor menor, detalhamento) em erro', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.exibirErroBackend(
      { error: { message: 'Já existe registro cadastrado para este período.' } },
      'fallback',
    );
    expect(component.erro()).toBe('Já existe registro cadastrado para este período.');

    component.exibirErroBackend({ error: { error: 'O valor inserido deve ser maior que o anterior.' } }, 'fallback');
    expect(component.erro()).toBe('O valor inserido deve ser maior que o anterior.');

    component.exibirErroBackend(
      { error: { error: 'O Detalhamento da Execução é obrigatório quando o realizado do período é 0.' } },
      'fallback',
    );
    expect(component.erro()).toBe('O Detalhamento da Execução é obrigatório quando o realizado do período é 0.');

    component.exibirErroBackend({}, 'Não foi possível salvar o Registro de Execução.');
    expect(component.erro()).toBe('Não foi possível salvar o Registro de Execução.');
  }));

  it('limpa o erro ao iniciar inclusão/edição/exclusão', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.erro.set('erro anterior');
    component.iniciarInclusao();
    expect(component.erro()).toBeNull();

    component.erro.set('erro anterior');
    component.iniciarEdicao(registro());
    expect(component.erro()).toBeNull();

    component.erro.set('erro anterior');
    component.pedirExclusao(registro());
    expect(component.erro()).toBeNull();
  }));

  it('exclusão: pede confirmação antes de chamar deleteRegistroExecucaoV2', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([registro()]));
    apiSpy.deleteRegistroExecucaoV2.and.returnValue(of([]));
    fixture.detectChanges();
    tick();

    component.pedirExclusao(component.registros()[0]);
    expect(component.confirmandoExclusao()).not.toBeNull();
    expect(apiSpy.deleteRegistroExecucaoV2).not.toHaveBeenCalled();

    component.confirmarExclusao();
    tick();

    expect(apiSpy.deleteRegistroExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1', 'r1');
    expect(component.confirmandoExclusao()).toBeNull();
  }));

  it('exclusão: cancelar não chama o back-end', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.pedirExclusao(registro());
    component.cancelarExclusao();

    expect(component.confirmandoExclusao()).toBeNull();
    expect(apiSpy.deleteRegistroExecucaoV2).not.toHaveBeenCalled();
  }));

  it('exclusão: erro do back-end é exibido em erro', fakeAsync(() => {
    apiSpy.deleteRegistroExecucaoV2.and.returnValue(
      throwError(() => ({ error: { error: 'Não é possível excluir Registros de Execução em uma Entrega Finalizada.' } })),
    );
    fixture.detectChanges();
    tick();

    component.pedirExclusao(registro());
    component.confirmarExclusao();
    tick();

    expect(component.erro()).toBe('Não é possível excluir Registros de Execução em uma Entrega Finalizada.');
  }));

  it('texto de confirmação de exclusão exato', () => {
    expect(component.textoExclusao).toBe(
      'Atenção! Após a exclusão deste Registro de Execução, os valores dos registros posteriores serão recalculados. Deseja confirmar?',
    );
  });

  it('RN10: texto de descarte exato', () => {
    expect(component.textoDescarte).toBe('As informações não salvas serão descartadas. Deseja continuar?');
  });

  it('RN10: fechar sem alterações emite modalClosed sem pedir confirmação', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    const spy = jasmine.createSpy('closed');
    component.modalClosed.subscribe(spy);

    component.onVoltar();

    expect(component.confirmandoVoltar()).toBeFalse();
    expect(spy).toHaveBeenCalledWith({ houveAlteracao: false });
  }));

  it('RN10: fechar com alteração não salva pede confirmação', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.detalhamento.setValue('rascunho');
    component.onVoltar();

    expect(component.confirmandoVoltar()).toBeTrue();
  }));

  it('RN10: fechar com edição em andamento pede confirmação', fakeAsync(() => {
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([registro()]));
    fixture.detectChanges();
    tick();

    component.iniciarEdicao(component.registros()[0]);
    component.onVoltar();

    expect(component.confirmandoVoltar()).toBeTrue();
  }));

  it('modalClosed informa houveAlteracao após salvar com sucesso', fakeAsync(() => {
    apiSpy.storeRegistroExecucaoV2.and.returnValue(of([registro()]));
    fixture.detectChanges();
    tick();

    component.iniciarInclusao();
    component.form.controls.periodo.setValue({ start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) });
    component.form.controls.realizado_periodo.setValue('10');
    component.form.controls.detalhamento.setValue('x');
    component.onSalvar();
    tick();

    const spy = jasmine.createSpy('closed');
    component.modalClosed.subscribe(spy);
    component.onVoltar();
    component.confirmarVoltar();

    expect(spy).toHaveBeenCalledWith({ houveAlteracao: true });
  }));
});
