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

  const registro = (over: Partial<RegistroExecucaoItem> = {}): RegistroExecucaoItem => ({
    id: 'r1',
    data_referencia: '2026-09-01',
    valor_atingido: 50,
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

  it('Valor anterior: usa o progresso inicial quando não há registro anterior', () => {
    fixture.componentRef.setInput('entrega', entregaDetalhe({ progresso_inicio: 15 }));
    // sem registros carregados e sem data definida → progresso inicial
    expect(component.valorAnterior()).toBe(15);
  });

  it('Valor anterior: usa o último registro anterior à data de referência', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-10', valor_atingido: 80 }),
    ]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ progresso_inicio: 15 }));
    fixture.detectChanges();
    tick();

    // data entre r1 e r2 → anterior é r1 (50)
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 5));
    expect(component.valorAnterior()).toBe(50);

    // data após r2 → anterior é r2 (80)
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 20));
    expect(component.valorAnterior()).toBe(80);

    // data antes de r1 → sem anterior → progresso inicial (15)
    component.form.controls.data_referencia.setValue(new Date(2026, 7, 1));
    expect(component.valorAnterior()).toBe(15);
  }));

  // ── Registro seguinte / Valor seguinte ───────────────────────────

  it('registroSeguinte: null quando a data é igual ou posterior ao último registro', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    // data igual à do último → não há seguinte
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 20));
    expect(component.registroSeguinte()).toBeNull();
    expect(component.valorSeguinte()).toBeNull();

    // data posterior ao último → não há seguinte
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 25));
    expect(component.registroSeguinte()).toBeNull();
  }));

  it('registroSeguinte: devolve o próximo registro entre dois registros', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    // data entre r1 e r2 → seguinte é r2
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.registroSeguinte()?.id).toBe('r2');
    expect(component.valorSeguinte()).toBe(80);
  }));

  it('registroSeguinte: devolve o primeiro registro quando a data é anterior a todos', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 7, 1)); // antes de r1
    expect(component.registroSeguinte()?.id).toBe('r1');
    expect(component.valorSeguinte()).toBe(50);
  }));

  it('registroSeguinte: escolhe a menor data posterior quando o histórico não está ordenado', fakeAsync(() => {
    // registros fora de ordem: o "seguinte" de 10/09 deve ser 15/09, não 25/09
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r3', data_referencia: '2026-09-25', valor_atingido: 90 }),
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-15', valor_atingido: 70 }),
    ]));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.registroSeguinte()?.id).toBe('r2');
    expect(component.valorSeguinte()).toBe(70);
  }));

  it('dataValorAnterior: usa a data do registro vizinho anterior', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ data_inicio: '2026-08-01' }));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.dataValorAnterior()).toBe('2026-09-01');

    // depois de r2 → anterior é r2
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 25));
    expect(component.dataValorAnterior()).toBe('2026-09-20');
  }));

  it('dataValorAnterior: cai para a data de início da Entrega quando não há anterior', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
    ]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ data_inicio: '2026-08-01', progresso_inicio: 15 }));
    fixture.detectChanges();
    tick();

    // data antes do único registro → sem anterior → progresso inicial, rotulado pela data_inicio
    component.form.controls.data_referencia.setValue(new Date(2026, 7, 1));
    expect(component.registroAnterior()).toBeNull();
    expect(component.valorAnterior()).toBe(15);
    expect(component.dataValorAnterior()).toBe('2026-08-01');
  }));

  it('dataValorAnterior: null quando não há anterior nem data de início da Entrega', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ data_inicio: null }));
    fixture.detectChanges();
    tick();

    expect(component.dataValorAnterior()).toBeNull();
  }));

  it('dataValorSeguinte: usa a data do registro vizinho seguinte', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.dataValorSeguinte()).toBe('2026-09-20');

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 25));
    expect(component.dataValorSeguinte()).toBeNull();
  }));

  // ── Validação: Valor Atingido ≤ Valor seguinte ───────────────────

  it('cumulativa: Valor Atingido maior que o Valor seguinte gera erro e desabilita Salvar', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    // data retroativa (entre r1 e r2) com valor acima do seguinte (80)
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    component.form.controls.valor_atingido.setValue('90');

    expect(component.valorSeguinte()).toBe(80);
    expect(component.erroValorMaiorQueSeguinte()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();
    expect(component.getErroValor()).toBe('O Valor Atingido deve ser menor ou igual ao Valor seguinte.');
  }));

  it('cumulativa: Valor Atingido igual ou menor que o Valor seguinte não gera erro', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));

    // igual ao seguinte (80) é permitido
    component.form.controls.valor_atingido.setValue('80');
    expect(component.erroValorMaiorQueSeguinte()).toBeFalse();
    expect(component.getErroValor()).toBe('');

    // menor que o seguinte é permitido
    component.form.controls.valor_atingido.setValue('60');
    expect(component.erroValorMaiorQueSeguinte()).toBeFalse();
    expect(component.getErroValor()).toBe('');

    // e o Salvar fica habilitado (o valor mudou em relação ao anterior)
    expect(component.isSalvarDesabilitado).toBeFalse();
  }));

  it('cumulativa: com repeticao_ativa a validação contra o Valor seguinte é ignorada', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ repeticao_ativa: true }));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    component.form.controls.valor_atingido.setValue('90'); // > seguinte (80), mas repetição é livre

    expect(component.valorSeguinte()).toBe(80); // o vizinho continua sendo exibido
    expect(component.erroValorMaiorQueSeguinte()).toBeFalse();
    expect(component.getErroValor()).toBe('');
  }));

  it('cumulativa: sem Valor seguinte não há erro de valor maior que o seguinte', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
    ]));
    fixture.detectChanges();
    tick();

    // data posterior ao único registro (o default é hoje) → sem seguinte
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 25));
    component.form.controls.valor_atingido.setValue('999');

    expect(component.valorSeguinte()).toBeNull();
    expect(component.erroValorMaiorQueSeguinte()).toBeFalse();
    expect(component.getErroValor()).toBe('');
  }));

  it('cumulativa: Valor Atingido vazio (igual ao anterior) não gera erro contra o seguinte', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    component.form.controls.valor_atingido.setValue(''); // vazio = igual ao anterior (50)

    expect(component.erroValorMaiorQueSeguinte()).toBeFalse();
    expect(component.getErroValor()).toBe('');
  }));

  it('cumulativa: ao mudar a data para retroativa, o erro acompanha a nova vizinhança', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue('90');

    // data depois do último registro → sem seguinte → sem erro
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 25));
    expect(component.erroValorMaiorQueSeguinte()).toBeFalse();
    expect(component.isSalvarDesabilitado).toBeFalse();

    // data retroativa (entre r1 e r2) → seguinte = 80 → 90 passa a ser inválido
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.erroValorMaiorQueSeguinte()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();
  }));

  it('abre com o Valor Atingido vazio (sem default)', fakeAsync(() => {    apiSpy.listRegistrosExecucao.and.returnValue(of([registro({ valor_atingido: 50 })]));
    fixture.detectChanges();
    tick();

    expect(component.form.controls.valor_atingido.value).toBe('');
  }));

  it('ao mudar a data, mantém o Valor Atingido informado', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro({ valor_atingido: 50 })]));
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue('80'); // usuário informou
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 20));

    expect(component.form.controls.valor_atingido.value).toBe('80'); // preservado
  }));

  it('cumulativa: Valor Atingido menor que o Valor anterior desabilita Salvar', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ progresso_inicio: 30 }));
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue('20'); // < progresso inicial (30)
    expect(component.erroValorMenorQueAnterior()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();

    component.form.controls.valor_atingido.setValue('30'); // igual é permitido
    expect(component.erroValorMenorQueAnterior()).toBeFalse();
  }));

  it('repetição: não valida o Valor Atingido contra o anterior (valor livre)', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ repeticao_ativa: true, progresso_inicio: 30 }));
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue('20'); // < inicial, mas repetição é livre
    expect(component.erroValorMenorQueAnterior()).toBeFalse();
  }));

  it('RN14/RN31: valor igual ao anterior exige Detalhamento', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ progresso_inicio: 30 }));
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue('30'); // igual ao Valor anterior (30)
    expect(component.erroValorIgualSemDetalhamento()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();

    // o erro só aparece depois que o Detalhamento é tocado (padrão dos demais campos)
    expect(component.getErroDetalhamento()).toBe('');
    component.form.controls.detalhamento.markAsTouched();
    expect(component.getErroDetalhamento()).toContain('Detalhamento da Execução é obrigatório');
    expect(component.getErroValor()).toBe(''); // o erro não aparece mais no Valor Atingido

    component.form.controls.detalhamento.setValue('justificativa'); // agrega informação
    expect(component.erroValorIgualSemDetalhamento()).toBeFalse();
    expect(component.getErroDetalhamento()).toBe('');
    expect(component.isSalvarDesabilitado).toBeFalse();
  }));

  it('RN14/RN31: Valor Atingido vazio comporta-se como igual ao Valor anterior', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 30 }),
    ]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ progresso_inicio: 10 }));
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue(''); // vazio
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 20)); // anterior é r1 (30)

    // vazio = igual ao anterior → sem Detalhamento, inválido
    expect(component.erroValorIgualSemDetalhamento()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();

    component.form.controls.detalhamento.setValue('mantendo o valor corrente'); // agrega informação
    expect(component.erroValorIgualSemDetalhamento()).toBeFalse();
    expect(component.getErroValor()).toBe('');
    expect(component.isSalvarDesabilitado).toBeFalse();

    // ao salvar, o Valor anterior (30) é enviado — o Valor Atingido não muda
    apiSpy.storeRegistroExecucao.and.returnValue(of([]));
    component.onSalvar();
    component.confirmarInclusao();
    tick();

    expect(apiSpy.storeRegistroExecucao).toHaveBeenCalledWith('plano-1', 'entrega-1', {
      valor_atingido: 30,
      data_referencia: '2026-09-20',
      detalhamento: 'mantendo o valor corrente',
    });
  }));

  it('RN44-47: editar com Valor Atingido vazio preserva o valor atual', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro({ valor_atingido: 50 })]));
    fixture.detectChanges();
    tick();

    component.iniciarEdicao(component.registros()[0]);
    component.editValor.set(''); // usuário limpa o campo
    apiSpy.updateRegistroExecucao.and.returnValue(of([registro({ valor_atingido: 50 })]));
    component.salvarEdicao(component.registros()[0]);
    tick();

    expect(apiSpy.updateRegistroExecucao).toHaveBeenCalledWith('plano-1', 'entrega-1', 'r1', {
      valor_atingido: 50,
      detalhamento: null,
    });
  }));

  it('RN31: Salvar desabilitado sem alteração de valor nem detalhamento', fakeAsync(() => {
    fixture.detectChanges();
    tick();

    expect(component.isSalvarDesabilitado).toBeTrue();

    // Valor Atingido é obrigatório: habilita o Salvar ao informar um valor válido.
    component.form.controls.valor_atingido.setValue('10');
    expect(component.isSalvarDesabilitado).toBeFalse();
  }));

  it('RN33-34: inclusão com registros existentes pede confirmação prévia', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro()]));
    fixture.detectChanges();
    tick();

    component.form.controls.valor_atingido.setValue('60'); // > último (50)
    component.form.controls.detalhamento.setValue('novo');
    component.onSalvar();

    expect(component.confirmandoInclusao()).toBeTrue();
    expect(apiSpy.storeRegistroExecucao).not.toHaveBeenCalled();

    apiSpy.storeRegistroExecucao.and.returnValue(of([registro()]));
    component.confirmarInclusao();
    tick();

    expect(apiSpy.storeRegistroExecucao).toHaveBeenCalled();
  }));

  it('erro de data duplicada só aparece após interação do usuário com o campo', fakeAsync(() => {
    const hoje = new Date();
    const mesmoDiaISO = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`;
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ data_referencia: mesmoDiaISO }),
    ]));
    fixture.detectChanges();
    tick();

    // Data duplicada, porém untouched (estado do form recém-resetado): a
    // mensagem NÃO aparece — evita dar a impressão de falha logo após salvar.
    component.form.controls.data_referencia.setValue(new Date(hoje));
    expect(component.erroDataDuplicada()).toBeTrue();
    expect(component.mostrarErroDataDuplicada()).toBeFalse();

    component.form.controls.data_referencia.markAsTouched();

    expect(component.mostrarErroDataDuplicada()).toBeTrue();
  }));

  it('não permite dois registros para o mesmo dia', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro({ data_referencia: '2026-09-10', valor_atingido: 50 })]));
    fixture.detectChanges();
    tick();

    // mesma data de um registro existente → bloqueia
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.erroDataDuplicada()).toBeTrue();
    expect(component.isSalvarDesabilitado).toBeTrue();

    // outra data → liberado
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 11));
    expect(component.erroDataDuplicada()).toBeFalse();
  }));

  it('RN11: texto de descarte exato', () => {
    expect(component.textoDescarte).toBe('As informações não salvas serão descartadas. Deseja continuar?');
  });

  it('RN34: texto de confirmação de inclusão exato', () => {
    expect(component.textoPreInclusao).toBe(
      'Atenção! Após a inclusão deste Registro de Execução, o Registro anterior não poderá mais ter o Valor Atingido alterado. Deseja confirmar?',
    );
  });

  it('RN04: sem permissão de gerir os registros de execução, os controles ficam desabilitados', () => {
    fixture.componentRef.setInput(
      'entrega',
      entregaDetalhe({ permissoes: { pode_gerir: false, pode_gerir_registro_execucao: false } }),
    );
    expect(component.controlesHabilitados()).toBeFalse();
  });

  it('RN01-04: Ponto Focal (pode_gerir_registro_execucao sem pode_gerir) tem os controles habilitados', () => {
    fixture.componentRef.setInput(
      'entrega',
      entregaDetalhe({ permissoes: { pode_gerir: false, pode_gerir_registro_execucao: true } }),
    );
    expect(component.controlesHabilitados()).toBeTrue();
  });

  it('RN51: Entrega Finalizada desabilita os controles', () => {
    fixture.componentRef.setInput('entrega', entregaDetalhe({ situacao: 'FINALIZADA' }));
    expect(component.controlesHabilitados()).toBeFalse();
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

    component.form.controls.detalhamento.setValue('rascunho');
    component.onVoltar();

    expect(component.confirmandoVoltar()).toBeTrue();
  }));

  it('carrega o histórico ao abrir (RN37)', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([registro(), registro({ id: 'r2' })]));
    fixture.detectChanges();
    tick();

    expect(apiSpy.listRegistrosExecucao).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(component.registros().length).toBe(2);
  }));

  // ── Exibição do bloco "Valor anterior | Valor Atingido | Valor seguinte" ──
  //
  // A UI é validada pela lógica que a alimenta (os `computed` do componente),
  // seguindo a convenção do módulo de não renderizar os web components govbr-ds
  // no Karma (o template é substituído por '' no beforeEach). A formatação
  // visual (data dd/MM/yyyy e MetaValorPipe) é exercitada nos pipes/HTML.

  it('exibição: em data retroativa, há "Valor seguinte" e o "Valor anterior" aponta o vizinho', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
      registro({ id: 'r2', data_referencia: '2026-09-20', valor_atingido: 80 }),
    ]));
    fixture.detectChanges();
    tick();

    // data retroativa (entre r1 e r2) → o bloco "Valor seguinte" é exibido
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.registroSeguinte()).not.toBeNull();
    expect(component.valorAnterior()).toBe(50);
    expect(component.dataValorAnterior()).toBe('2026-09-01');
    expect(component.valorSeguinte()).toBe(80);
    expect(component.dataValorSeguinte()).toBe('2026-09-20');

    // data posterior ao último registro → o bloco "Valor seguinte" some
    component.form.controls.data_referencia.setValue(new Date(2026, 8, 25));
    expect(component.registroSeguinte()).toBeNull();
    expect(component.valorSeguinte()).toBeNull();
    expect(component.dataValorSeguinte()).toBeNull();
    expect(component.valorAnterior()).toBe(80);
    expect(component.dataValorAnterior()).toBe('2026-09-20');
  }));

  it('exibição: o "Valor anterior" é rotulado pela data de início quando não há registro anterior', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([
      registro({ id: 'r1', data_referencia: '2026-09-01', valor_atingido: 50 }),
    ]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ data_inicio: '2026-08-01', progresso_inicio: 15 }));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 7, 1)); // antes do único registro
    expect(component.registroAnterior()).toBeNull();
    expect(component.valorAnterior()).toBe(15);
    expect(component.dataValorAnterior()).toBe('2026-08-01');
  }));

  it('exibição: sem registro anterior e sem data de início, o rótulo fica sem data', fakeAsync(() => {
    apiSpy.listRegistrosExecucao.and.returnValue(of([]));
    fixture.componentRef.setInput('entrega', entregaDetalhe({ data_inicio: null, progresso_inicio: 15 }));
    fixture.detectChanges();
    tick();

    component.form.controls.data_referencia.setValue(new Date(2026, 8, 10));
    expect(component.valorAnterior()).toBe(15);
    expect(component.dataValorAnterior()).toBeNull(); // template omite os parênteses
  }));
});
