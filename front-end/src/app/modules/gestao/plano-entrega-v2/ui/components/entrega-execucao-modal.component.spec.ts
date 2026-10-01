import { ComponentFixture, TestBed, fakeAsync, tick } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { of } from 'rxjs';

import { EntregaExecucaoModalComponent } from './entrega-execucao-modal.component';
import { EntregaDetalhe, PlanoEntregaApiClient, RegistroExecucaoItem } from '../../infra/plano-entrega-api.client';

/**
 * Testes da Modal Execução da Entrega (RN05-52), escritos a partir das RNs.
 */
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
      nome: 'Entrega X',
      descricao: null,
      descricao_meta: null,
      data_inicio: null,
      data_fim: null,
      tipo_meta: 'QUANTIDADE',
      meta_valor: 200,
      progresso_inicio: 0,
      valor_atingido: 0,
      percentual_alcance: 0,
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

  const registro = (over: Partial<RegistroExecucaoItem> = {}): RegistroExecucaoItem => ({
    id: 'r1',
    data_referencia: '2026-09-01',
    valor_atingido: 50,
    percentual_alcance: 25,
    detalhamento: '',
    registrado_em: '2026-09-01 10:00:00',
    responsavel: 'Ana',
    pode_editar_valor: true,
    pode_editar_detalhamento: true,
    ...over,
  });

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'listRegistrosExecucao', 'storeRegistroExecucao', 'updateRegistroExecucao',
    ]);
    apiSpy.listRegistrosExecucao.and.returnValue(of([]));

    await TestBed.configureTestingModule({
      imports: [EntregaExecucaoModalComponent],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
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

  it('RN13/RN26-28: calcula o Alcance da Meta do valor informado', () => {
    component.form.controls.valor_atingido.setValue('50');
    expect(component.alcancePreview()).toBe(25); // 50/200*100
  });

  it('RN13/RN19/RN29: preview reage a mudanças e aceita vírgula decimal', () => {
    expect(component.alcancePreview()).toBeNull(); // vazio → sem preview

    component.form.controls.valor_atingido.setValue('50,5');
    expect(component.alcancePreview()).toBe(25.3); // 50.5/200*100 = 25.25 → 25.3

    component.form.controls.valor_atingido.setValue('');
    expect(component.alcancePreview()).toBeNull();
  });

  it('ao mudar a data, limpa o Valor Atingido default (não tocado)', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro({ valor_atingido: 50 })]));
    fixture.componentRef.setInput('visivel', true);
    fixture.detectChanges();
    tick(); // prepararFormulario define o default = '50'

    expect(component.form.controls.valor_atingido.value).toBe('50');

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 20));

    expect(component.form.controls.valor_atingido.value).toBe(''); // default removido
  }));

  it('ao mudar a data, mantém o Valor Atingido alterado manualmente', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro({ valor_atingido: 50 })]));
    fixture.componentRef.setInput('visivel', true);
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue('80'); // usuário alterou
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 20));

    expect(component.form.controls.valor_atingido.value).toBe('80'); // preservado
  }));

  it('RN31: Salvar desabilitado sem alteração de valor nem detalhamento', fakeAsync(() => {
    fixture.componentRef.setInput('visivel', true);
    fixture.detectChanges();
    tick();

    expect(component.isSalvarDesabilitado).toBeTrue();

    component.form.controls.detalhamento.setValue('algum detalhe');
    expect(component.isSalvarDesabilitado).toBeFalse();
  }));

  it('RN33-34: inclusão com registros existentes pede confirmação prévia', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro()]));
    fixture.componentRef.setInput('visivel', true);
    fixture.detectChanges();
    tick();

    component.form.controls.detalhamento.setValue('novo');
    component.onSalvar();

    expect(component.confirmandoInclusao()).toBeTrue();
    expect(apiSpy.storeRegistroExecucao).not.toHaveBeenCalled();

    apiSpy.storeRegistroExecucao.and.returnValue(of([registro()]));
    component.confirmarInclusao();
    tick();

    expect(apiSpy.storeRegistroExecucao).toHaveBeenCalled();
  }));

  it('RN11: texto de descarte exato', () => {
    expect(component.textoDescarte).toBe('As informações não salvas serão descartadas. Deseja continuar?');
  });

  it('RN34: texto de confirmação de inclusão exato', () => {
    expect(component.textoPreInclusao).toBe(
      'Atenção! Após a inclusão deste Registro de Execução, o Registro anterior não poderá mais ter o Valor Atingido alterado. Deseja confirmar?',
    );
  });

  it('RN04: sem permissão de gerir, os controles ficam desabilitados', () => {
    fixture.componentRef.setInput('entrega', entregaDetalhe({ permissoes: { pode_gerir: false } }));
    expect(component.controlesHabilitados()).toBeFalse();
  });

  it('RN51: Entrega Finalizada desabilita os controles', () => {
    fixture.componentRef.setInput('entrega', entregaDetalhe({ situacao: 'FINALIZADA' }));
    expect(component.controlesHabilitados()).toBeFalse();
  });

  it('RN10: fechar sem alterações emite modalClosed sem pedir confirmação', fakeAsync(() => {
    fixture.componentRef.setInput('visivel', true);
    fixture.detectChanges();
    tick();

    const spy = jasmine.createSpy('closed');
    component.modalClosed.subscribe(spy);

    component.onVoltar();

    expect(component.confirmandoVoltar()).toBeFalse();
    expect(spy).toHaveBeenCalledWith({ houveAlteracao: false });
  }));

  it('RN10: fechar com alteração não salva pede confirmação', fakeAsync(() => {
    fixture.componentRef.setInput('visivel', true);
    fixture.detectChanges();
    tick();

    component.form.controls.detalhamento.setValue('rascunho');
    component.onVoltar();

    expect(component.confirmandoVoltar()).toBeTrue();
  }));

  it('carrega o histórico ao abrir (RN37)', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro(), registro({ id: 'r2' })]));
    fixture.componentRef.setInput('visivel', true);
    fixture.detectChanges();
    tick();

    expect(apiSpy.listRegistrosExecucao).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(component.registros().length).toBe(2);
  }));
});
