import { ComponentFixture, TestBed, fakeAsync, tick } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { of } from 'rxjs';

import { EntregaVinculosModalComponent } from './entrega-vinculos-modal.component';
import {
  EntregaDetalhe,
  PlanoEntregaApiClient,
  VinculoNavegacaoNode,
  VinculosCadastrados,
} from '../../infra/plano-entrega-api.client';

/**
 * Testes da Modal de Gerenciamento de Vínculos (#2495 RN01-56).
 * Escritos a partir das Regras de Negócio; não alteram o componente.
 */
describe('EntregaVinculosModalComponent', () => {
  let component: EntregaVinculosModalComponent;
  let fixture: ComponentFixture<EntregaVinculosModalComponent>;
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;

  const vazio: VinculosCadastrados = {
    PLANEJAMENTO: [],
    CADEIA_VALOR: [],
    ENTREGA_SUPERIOR: [],
    ENTREGA_SUBORDINADA: [],
  };

  function entregaDetalhe(): EntregaDetalhe {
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
    };
  }

  function abrir(cadastrados: VinculosCadastrados = vazio): void {
    apiSpy.getVinculos.and.returnValue(of(cadastrados));
    fixture.componentRef.setInput('planoEntregaId', 'plano-1');
    fixture.componentRef.setInput('entrega', entregaDetalhe());
    fixture.detectChanges();
  }

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'getVinculos',
      'navegarVinculos',
      'sincronizarVinculosPlanejamento',
      'sincronizarVinculosCadeiaValor',
      'sincronizarVinculosEntregas',
    ]);
    // A navegação é disparada por selecionarTipo(); sem retorno definido, o
    // subscribe falharia nos testes que não configuram uma árvore específica.
    apiSpy.navegarVinculos.and.returnValue(of([]));

    await TestBed.configureTestingModule({
      imports: [EntregaVinculosModalComponent],
      providers: [{ provide: PlanoEntregaApiClient, useValue: apiSpy }],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    }).compileComponents();

    fixture = TestBed.createComponent(EntregaVinculosModalComponent);
    component = fixture.componentInstance;
  });

  it('usa entrega().id nas chamadas à API (sem input entregaId)', () => {
    abrir();
    expect(component.entregaId()).toBe('entrega-1');
    expect(apiSpy.getVinculos).toHaveBeenCalledWith('plano-1', 'entrega-1');
  });

  it('exibe o cabeçalho com numero, nome e meta da entrega (#2681)', () => {
    abrir();
    expect(component.cabecalho()).toEqual({
      numero: 7, nome: 'Entrega X', meta_valor: 200,
      tipo_meta: 'QUANTIDADE', data_inicio: null, data_fim: null,
    });
  });

  it('carrega as 4 seções ao abrir (RN45/RN46)', () => {
    abrir({
      ...vazio,
      PLANEJAMENTO: [{ id: 'v1', elemento_id: 'obj-1', tipo: 'PLANEJAMENTO', nome: 'Objetivo A', cadeia: ['Plano', 'Objetivo A'], etiqueta: null }],
    });

    expect(component.secaoPorTipo('PLANEJAMENTO').length).toBe(1);
    expect(component.secaoPorTipo('CADEIA_VALOR').length).toBe(0);
    expect(component.totalVinculos()).toBe(1);
  });

  it('não há alterações logo após carregar (RN12)', () => {
    abrir();
    expect(component.temAlteracoes()).toBeFalse();
  });

  it('incluir adiciona localmente e marca alteração (RN10/RN20)', () => {
    abrir();
    component.selecionarTipo('PLANEJAMENTO');

    const no: VinculoNavegacaoNode = { id: 'obj-1', nome: 'Objetivo A', tem_filhos: false, selecionavel: true, ja_vinculado: false };
    component.incluir(no);

    expect(component.secaoPorTipo('PLANEJAMENTO').length).toBe(1);
    expect(component.temAlteracoes()).toBeTrue();
  });

  it('não inclui elemento já vinculado (RN21/RN22)', () => {
    abrir({
      ...vazio,
      PLANEJAMENTO: [{ id: 'v1', elemento_id: 'obj-1', tipo: 'PLANEJAMENTO', nome: 'Objetivo A', cadeia: ['Plano', 'Objetivo A'], etiqueta: null }],
    });
    component.selecionarTipo('PLANEJAMENTO');

    const no: VinculoNavegacaoNode = { id: 'obj-1', nome: 'Objetivo A', tem_filhos: false, selecionavel: true, ja_vinculado: true };
    component.incluir(no);

    expect(component.secaoPorTipo('PLANEJAMENTO').length).toBe(1);
    expect(component.jaVinculado(no)).toBeTrue();
  });

  it('remover retira o vínculo local e marca alteração (RN54-56)', () => {
    abrir({
      ...vazio,
      CADEIA_VALOR: [{ id: 'v1', elemento_id: 'proc-1', tipo: 'CADEIA_VALOR', nome: 'Processo A', cadeia: ['Cadeia', 'Processo A'], etiqueta: null }],
    });

    component.remover('CADEIA_VALOR', 'proc-1');

    expect(component.secaoPorTipo('CADEIA_VALOR').length).toBe(0);
    expect(component.temAlteracoes()).toBeTrue();
  });

  it('remover um vínculo persistido reabilita o Incluir do mesmo elemento (RN23)', () => {
    abrir({
      ...vazio,
      PLANEJAMENTO: [{ id: 'v1', elemento_id: 'obj-1', tipo: 'PLANEJAMENTO', nome: 'Objetivo A', cadeia: ['Plano', 'Objetivo A'], etiqueta: null }],
    });
    component.selecionarTipo('PLANEJAMENTO');

    // Nó vindo da navegação com a flag do servidor marcada (persistido).
    const no: VinculoNavegacaoNode = { id: 'obj-1', nome: 'Objetivo A', tem_filhos: false, selecionavel: true, ja_vinculado: true };
    expect(component.jaVinculado(no)).toBeTrue();

    // Após remover na coluna direita, o Incluir deve voltar a ficar disponível.
    component.remover('PLANEJAMENTO', 'obj-1');
    expect(component.jaVinculado(no)).toBeFalse();

    // E incluir novamente deve funcionar.
    component.incluir(no);
    expect(component.secaoPorTipo('PLANEJAMENTO').length).toBe(1);
  });

  it('salvar dispara apenas a seção alterada (RN11)', () => {
    abrir();
    apiSpy.sincronizarVinculosPlanejamento.and.returnValue(of({ incluidos: 1, removidos: 0 }));

    component.selecionarTipo('PLANEJAMENTO');
    component.incluir({ id: 'obj-1', nome: 'Objetivo A', tem_filhos: false, selecionavel: true, ja_vinculado: false });
    component.salvar();

    expect(apiSpy.sincronizarVinculosPlanejamento).toHaveBeenCalledWith('plano-1', 'entrega-1', ['obj-1']);
    expect(apiSpy.sincronizarVinculosCadeiaValor).not.toHaveBeenCalled();
    expect(apiSpy.sincronizarVinculosEntregas).not.toHaveBeenCalled();
  });

  it('salvar combina entrega superior e subordinada em uma única chamada', () => {
    abrir({
      ...vazio,
      ENTREGA_SUPERIOR: [{ id: 'v1', elemento_id: 'ent-pai', tipo: 'ENTREGA_SUPERIOR', nome: 'Entrega Pai', cadeia: ['PAI', 'PE', 'Entrega Pai'], etiqueta: null }],
    });
    apiSpy.sincronizarVinculosEntregas.and.returnValue(of({ incluidos: 0, removidos: 1 }));

    component.remover('ENTREGA_SUPERIOR', 'ent-pai');
    component.salvar();

    expect(apiSpy.sincronizarVinculosEntregas).toHaveBeenCalledWith('plano-1', 'entrega-1', []);
  });

  it('voltar com alterações pede confirmação (RN13); confirmar fecha (RN14)', () => {
    abrir();
    const emitSpy = spyOn(component.modalClosed, 'emit');

    component.selecionarTipo('PLANEJAMENTO');
    component.incluir({ id: 'obj-1', nome: 'Objetivo A', tem_filhos: false, selecionavel: true, ja_vinculado: false });

    component.voltar();
    expect(component.confirmandoVoltar()).toBeTrue();
    expect(emitSpy).not.toHaveBeenCalled();

    component.confirmarVoltar();
    expect(emitSpy).toHaveBeenCalledWith({ houveAlteracao: false });
  });

  it('voltar sem alterações fecha imediatamente (RN12)', () => {
    abrir();
    const emitSpy = spyOn(component.modalClosed, 'emit');

    component.voltar();

    expect(component.confirmandoVoltar()).toBeFalse();
    expect(emitSpy).toHaveBeenCalledWith({ houveAlteracao: false });
  });

  it('navegar progressivamente empilha a trilha (RN25/RN26)', () => {
    abrir();
    const nivel1: VinculoNavegacaoNode[] = [{ id: 'pl-1', nome: 'Planejamento 2026', tem_filhos: true, selecionavel: false, ja_vinculado: false }];
    const nivel2: VinculoNavegacaoNode[] = [{ id: 'obj-1', nome: 'Objetivo A', tem_filhos: false, selecionavel: true, ja_vinculado: false }];

    apiSpy.navegarVinculos.and.returnValues(of(nivel1), of(nivel2));

    component.selecionarTipo('PLANEJAMENTO');
    expect(component.nosNavegacao().length).toBe(1);

    component.entrar(nivel1[0]);
    expect(component.trilha().length).toBe(1);
    expect(component.nosNavegacao()[0].id).toBe('obj-1');
  });
});
