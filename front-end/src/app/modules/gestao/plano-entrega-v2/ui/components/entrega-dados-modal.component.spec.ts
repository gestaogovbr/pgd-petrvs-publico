import { ComponentFixture, TestBed, fakeAsync, tick } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { of, throwError } from 'rxjs';

import { EntregaDadosModalComponent } from './entrega-dados-modal.component';
import { PlanoEntregaApiClient, PlanoEntregaEntregaPayload, PlanoEntregaEntregaResponse } from '../../infra/plano-entrega-api.client';
import { UnidadeService } from 'src/app/v2/services/unidade.service';

/**
 * Testes da Modal Dados da Entrega (RN01-RN60).
 *
 * Escritos exclusivamente a partir das Regras de Negócio, para revelar
 * eventuais desacordos com a implementação. NÃO alteram o componente.
 */
describe('EntregaDadosModalComponent (Modal Dados da Entrega)', () => {
  let component: EntregaDadosModalComponent;
  let fixture: ComponentFixture<EntregaDadosModalComponent>;
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let unidadeServiceStub: Partial<UnidadeService>;

  const respostaEntrega: PlanoEntregaEntregaResponse = {
    id: 'entrega-1',
    plano_entrega_id: 'plano-1',
    descricao: 'Relatório elaborado',
    descricao_entrega: 'Descrição existente',
    data_inicio: '2026-01-01',
    data_fim: '2026-06-30',
    iniciar_automaticamente: false,
    tipo_meta: 'QUANTIDADE',
    meta: { quantitativo: 20 },
    progresso_inicio: { quantitativo: 5 },
    descricao_meta: 'Descrição da meta',
    repeticao_ativa: false,
    repeticao_valor: null,
    repeticao_unidade: null,
    unidade_id: 'unidade-1',
    unidade: { id: 'unidade-1', sigla: 'UN', nome: 'Unidade Um' },
    destinatario: 'Diretoria',
  };

  function preencherFormValido(): void {
    component.form.patchValue({
      descricao: 'Relatório elaborado',
      descricao_entrega: 'Elaboração do relatório trimestral',
      data_inicio: new Date(2026, 0, 1),
      data_fim: new Date(2026, 5, 30),
      iniciar_automaticamente: false,
      tipo_meta: 'QUANTIDADE',
      meta_valor: 20,
      progresso_inicio: 5,
      descricao_meta: 'Percentual de servidores capacitados',
      repeticao_ativa: false,
      demandante_id: 'unidade-1',
      destinatario: 'Diretoria',
    });
    component.form.updateValueAndValidity();
  }

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', ['storeEntrega', 'updateEntrega']);
    unidadeServiceStub = { index: () => of({ items: [], total: 0, page: 1, perPage: 20, lastPage: 1 }) };

    await TestBed.configureTestingModule({
      imports: [EntregaDadosModalComponent],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: UnidadeService, useValue: unidadeServiceStub },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    })
      .overrideComponent(EntregaDadosModalComponent, {
        set: {
          providers: [{ provide: PlanoEntregaApiClient, useValue: apiSpy }],
          // Testamos a lógica da classe (form, getters, handlers). O template usa
          // web components gov.br que exigem custom elements reais no DOM; substituí-lo
          // por um template vazio isola a lógica sem depender do runtime do gov.br.
          template: '',
        },
      })
      .compileComponents();

    fixture = TestBed.createComponent(EntregaDadosModalComponent);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('planoEntregaId', 'plano-1');
  });

  it('cria o componente', () => {
    expect(component).toBeTruthy();
  });

  // ── RN23-RN27: mensagem 422 do back-end nas validações de datas vs PTs ──
  describe('RN23-RN27 - erro 422 do back-end na alteração de datas', () => {
    it('não emite saved quando updateEntrega falha (erro exibido pelo errorInterceptor)', () => {
      const salvou: PlanoEntregaEntregaResponse[] = [];
      component.saved.subscribe(salvou.push.bind(salvou));
      fixture.componentRef.setInput('entrega', respostaEntrega);
      preencherFormValido();

      // RN24: back-end responde 422 (PT concluído / período avaliativo enviado).
      apiSpy.updateEntrega.and.returnValue(throwError(() => new Error('422')));

      component.onSalvar();

      expect(apiSpy.updateEntrega).toHaveBeenCalled();
      expect(salvou.length).toBe(0);
    });
  });

  // ── RN03: ordem/presença dos campos ─────────────────────────────────
  describe('RN03/RN04 - campos da modal', () => {
    it('RN03 - possui todos os campos estruturantes', () => {
      const controls = Object.keys(component.form.controls);
      expect(controls).toEqual(jasmine.arrayContaining([
        'descricao_entrega', 'descricao', 'data_inicio', 'data_fim',
        'iniciar_automaticamente', 'tipo_meta', 'meta_valor', 'progresso_inicio', 'descricao_meta',
        'repeticao_ativa', 'repeticao_valor', 'repeticao_unidade',
        'demandante_id', 'destinatario',
      ]));
    });

    it('RN04.I - Iniciar Automaticamente não é obrigatório', () => {
      const control = component.form.controls.iniciar_automaticamente;
      control.setValue(false);
      expect(control.valid).toBeTrue();
    });

    it('RN17 - Iniciar Automaticamente inicia habilitado (true) por padrão', () => {
      expect(component.form.controls.iniciar_automaticamente.value).toBeTrue();
    });

    it('RN29 - Repetir Periodicamente inicia desabilitado (false)', () => {
      expect(component.form.controls.repeticao_ativa.value).toBeFalse();
    });
  });

  // ── RN05: Nome da Entrega ───────────────────────────────────────────
  describe('RN05 - Nome da Entrega', () => {
    it('é obrigatório', () => {
      component.form.controls.descricao.setValue('');
      expect(component.form.controls.descricao.hasError('required')).toBeTrue();
    });

    it('aceita 200 caracteres', () => {
      component.form.controls.descricao.setValue('a'.repeat(200));
      expect(component.form.controls.descricao.valid).toBeTrue();
    });

    it('rejeita 201 caracteres', () => {
      component.form.controls.descricao.setValue('a'.repeat(201));
      expect(component.form.controls.descricao.hasError('maxlength')).toBeTrue();
    });
  });

  // ── RN07: Descrição da Entrega ──────────────────────────────────────
  describe('RN07 - Descrição da Entrega', () => {
    it('é obrigatória', () => {
      component.form.controls.descricao_entrega.setValue('');
      expect(component.form.controls.descricao_entrega.hasError('required')).toBeTrue();
    });

    it('aceita 500 caracteres', () => {
      component.form.controls.descricao_entrega.setValue('a'.repeat(500));
      expect(component.form.controls.descricao_entrega.valid).toBeTrue();
    });

    it('rejeita 501 caracteres', () => {
      component.form.controls.descricao_entrega.setValue('a'.repeat(501));
      expect(component.form.controls.descricao_entrega.hasError('maxlength')).toBeTrue();
    });
  });

  // ── RN24-A: Tipo de meta ────────────────────────────────────────────
  describe('RN24-A - Tipo de meta', () => {
    it('inicia como QUANTIDADE', () => {
      expect(component.form.controls.tipo_meta.value).toBe('QUANTIDADE');
    });

    it('opções restritas a Quantidade e Percentual', () => {
      const valores = component.tipoMetaSelectOptions.map(o => o.value);
      expect(valores).toEqual(['QUANTIDADE', 'PORCENTAGEM']);
    });

    it('labels são Quantitativa e Percentual', () => {
      const labels = component.tipoMetaSelectOptions.map(o => o.label);
      expect(labels).toEqual(['Quantitativa', 'Percentual']);
    });

    it('RN24-B - isMetaPercentual reflete o tipo selecionado', () => {
      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      expect(component.isMetaPercentual).toBeTrue();
      component.form.controls.tipo_meta.setValue('QUANTIDADE');
      expect(component.isMetaPercentual).toBeFalse();
    });
  });

  // ── RN22/RN23: Meta ─────────────────────────────────────────────────
  describe('RN22/RN23 - Meta', () => {
    it('aceita inteiro positivo', () => {
      component.form.controls.meta_valor.setValue(20);
      expect(component.form.controls.meta_valor.valid).toBeTrue();
    });

    it('RN22 - aceita uma casa decimal', () => {
      component.form.controls.meta_valor.setValue(20.5);
      expect(component.form.controls.meta_valor.valid).toBeTrue();
    });

    // ── RN24: validação conforme o tipo de meta ───────────────────────

    it('meta quantitativa aceita até 999999', () => {
      component.form.controls.tipo_meta.setValue('QUANTIDADE');
      component.form.controls.meta_valor.setValue(999999);
      expect(component.form.controls.meta_valor.valid).toBeTrue();
    });

    it('meta quantitativa aceita valores com 2 casas decimais (até 2 casas)', () => {
      component.form.controls.tipo_meta.setValue('QUANTIDADE');
      component.form.controls.meta_valor.setValue(150.25);
      expect(component.form.controls.meta_valor.valid).toBeTrue();
    });

    it('meta quantitativa rejeita valores acima de 999999', () => {
      component.form.controls.tipo_meta.setValue('QUANTIDADE');
      component.form.controls.meta_valor.setValue(999999.01);
      expect(component.form.controls.meta_valor.hasError('metaValorAcimaDoTeto')).toBeTrue();
    });

    it('meta percentual aceita valores com 2 casas decimais (até 2 casas)', () => {
      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      component.form.controls.meta_valor.setValue(20.55);
      expect(component.form.controls.meta_valor.valid).toBeTrue();
    });

    it('meta percentual rejeita valores maiores ou iguais a 1000', () => {
      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      component.form.controls.meta_valor.setValue(1000);
      expect(component.form.controls.meta_valor.hasError('metaValorForaDoIntervalo')).toBeTrue();
    });

    it('meta percentual rejeita valores menores ou iguais a 0', () => {
      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      component.form.controls.meta_valor.setValue(0);
      expect(component.form.controls.meta_valor.hasError('metaValorForaDoIntervalo')).toBeTrue();
    });

    it('meta percentual rejeita mais de 2 casas decimais quando fora dos limites (sanitização não mascara)', () => {
      // Fora dos limites (≥ 1000), a sanitização NÃO roda — o erro permanece
      // para o usuário corrigir (arredondar não pode mascarar a violação).
      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      component.form.controls.meta_valor.setValue(1000.001);
      expect(component.form.controls.meta_valor.hasError('metaValorForaDoIntervalo')).toBeTrue();
    });

    it('revalida o valor informado ao trocar o tipo de meta', () => {
      // Valor válido como quantitativo, inválido como percentual.
      component.form.controls.tipo_meta.setValue('QUANTIDADE');
      component.form.controls.meta_valor.setValue(1500);
      expect(component.form.controls.meta_valor.valid).toBeTrue();

      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      expect(component.form.controls.meta_valor.hasError('metaValorForaDoIntervalo')).toBeTrue();
    });

    // #2495 RN24: o front sanitiza a entrada para o formato esperado pelo tipo.
    it('sanitiza o valor digitado para o formato do tipo (percentual → 2 casas)', () => {
      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      // Nota: 20.555 em ponto flutuante é ligeiramente abaixo do decimal exato,
      // então o arredondamento do JS resulta em 20.55 (2 casas).
      component.form.controls.meta_valor.setValue(20.555);
      expect(component.form.controls.meta_valor.value).toBe(20.55);
      expect(component.form.controls.meta_valor.valid).toBeTrue();
    });

    it('sanitiza o valor digitado para o formato do tipo (quantitativo → 2 casas)', () => {
      component.form.controls.tipo_meta.setValue('QUANTIDADE');
      component.form.controls.meta_valor.setValue(150.255);
      expect(component.form.controls.meta_valor.value).toBe(150.25);
      expect(component.form.controls.meta_valor.valid).toBeTrue();
    });

    it('é um campo numérico (não aceita texto/símbolo %)', () => {
      // O control é FormControl<number>; a entrada é type="number", que impede
      // digitar o símbolo %. Valor nulo (campo vazio) é inválido por required.
      component.form.controls.meta_valor.setValue(null);
      expect(component.form.controls.meta_valor.hasError('required')).toBeTrue();
    });
  });

  // ── RN24-C/D: Progresso ao início ───────────────────────────────────
  describe('RN24-C/D - Progresso ao início', () => {
    it('RN24-C - inicia com valor padrão 0 (válido)', () => {
      expect(component.form.controls.progresso_inicio.value).toBe(0);
      expect(component.form.controls.progresso_inicio.valid).toBeTrue();
    });

    it('RN24-D - aceita zero', () => {
      component.form.controls.progresso_inicio.setValue(0);
      expect(component.form.controls.progresso_inicio.valid).toBeTrue();
    });

    it('RN24-D - aceita uma casa decimal', () => {
      component.form.controls.progresso_inicio.setValue(12.5);
      expect(component.form.controls.progresso_inicio.valid).toBeTrue();
    });

    it('RN24-D - rejeita duas casas decimais', () => {
      component.form.controls.progresso_inicio.setValue(12.55);
      expect(component.form.controls.progresso_inicio.hasError('umaCasaDecimal')).toBeTrue();
    });
  });

  // ── RN25: Descrição da Meta ─────────────────────────────────────────
  describe('RN25 - Descrição da Meta (máx 200)', () => {
    it('aceita 200 caracteres', () => {
      component.form.controls.descricao_meta.setValue('a'.repeat(200));
      expect(component.form.controls.descricao_meta.valid).toBeTrue();
    });

    it('rejeita 201 caracteres', () => {
      component.form.controls.descricao_meta.setValue('a'.repeat(201));
      expect(component.form.controls.descricao_meta.hasError('maxlength')).toBeTrue();
    });
  });

  // ── RN31-34: Repetição condicional ──────────────────────────────────
  describe('RN31-34 - Repetição da Meta', () => {
    it('RN32 - valor e unidade obrigatórios quando toggle ativo', () => {
      component.form.controls.repeticao_ativa.setValue(true);
      fixture.detectChanges();
      expect(component.form.controls.repeticao_valor.hasError('required')).toBeTrue();
      expect(component.form.controls.repeticao_unidade.hasError('required')).toBeTrue();
    });

    it('RN33 - valor de repetição rejeita zero', () => {
      component.form.controls.repeticao_ativa.setValue(true);
      component.form.controls.repeticao_valor.setValue('0');
      expect(component.form.controls.repeticao_valor.hasError('min')).toBeTrue();
    });

    it('RN33 - valor de repetição rejeita decimal', () => {
      component.form.controls.repeticao_ativa.setValue(true);
      component.form.controls.repeticao_valor.setValue('1.5');
      expect(component.form.controls.repeticao_valor.hasError('pattern')).toBeTrue();
    });

    it('RN34 - lista de unidades contém Dia, Semana e Mês', () => {
      const valores = component.repeticaoUnidadeSelectOptions.map(o => o.value);
      expect(valores).toEqual(['DIA', 'SEMANA', 'MES']);
    });

    it('RN29 - desativar repetição limpa valor e unidade', () => {
      component.form.controls.repeticao_ativa.setValue(true);
      component.form.controls.repeticao_valor.setValue('2');
      component.form.controls.repeticao_unidade.setValue('MES');
      component.form.controls.repeticao_ativa.setValue(false);
      expect(component.form.controls.repeticao_valor.value).toBe('');
      expect(component.form.controls.repeticao_unidade.value).toBe('');
    });
  });

  // ── RN35-A / RN36-43: delegação à RepeticaoMetaPolicy ───────────────
  // Os casos exaustivos de cálculo/validação vivem em repeticao-meta.policy.spec.ts.
  // Aqui verificamos apenas a integração do componente com a policy.
  describe('RN35-A / RN36-43 - integração com a policy', () => {
    beforeEach(() => {
      preencherFormValido();
      component.form.controls.repeticao_ativa.setValue(true);
    });

    it('config válida (01/01 a 29/06/2026, 1+MES) não produz erro', () => {
      component.form.controls.data_fim.setValue(new Date(2026, 5, 29));
      component.form.controls.repeticao_valor.setValue('1');
      component.form.controls.repeticao_unidade.setValue('MES');
      expect(component.erroRepeticao).toBeNull();
    });

    it('RN35-A - expõe a data da última repetição calculada pela policy (29/06/2026)', () => {
      component.form.controls.data_fim.setValue(new Date(2026, 5, 29));
      component.form.controls.repeticao_valor.setValue('1');
      component.form.controls.repeticao_unidade.setValue('MES');
      expect(component.dataUltimaRepeticao).toBe('29/06/2026');
    });

    it('config inválida (4+MES) produz erro e desabilita Salvar', () => {
      component.form.controls.repeticao_valor.setValue('4');
      component.form.controls.repeticao_unidade.setValue('MES');
      expect(component.erroRepeticao).not.toBeNull();
      expect(component.isSalvarDesabilitado).toBeTrue();
    });
  });

  // ── RN47: Destinatário ──────────────────────────────────────────────
  describe('RN47 - Destinatário (máx 100)', () => {
    it('aceita 100 caracteres', () => {
      component.form.controls.destinatario.setValue('a'.repeat(100));
      expect(component.form.controls.destinatario.valid).toBeTrue();
    });

    it('rejeita 101 caracteres', () => {
      component.form.controls.destinatario.setValue('a'.repeat(101));
      expect(component.form.controls.destinatario.hasError('maxlength')).toBeTrue();
    });
  });

  // ── RN53/RN54: botão Salvar ─────────────────────────────────────────
  describe('RN53/RN54 - botão Salvar', () => {
    it('RN53 - desabilitado com formulário incompleto', () => {
      expect(component.isSalvarDesabilitado).toBeTrue();
    });

    it('RN54 - habilitado quando todos os campos obrigatórios são válidos', () => {
      preencherFormValido();
      expect(component.isSalvarDesabilitado).toBeFalse();
    });

    it('habilita após seleção do demandante quando os demais campos já são válidos', () => {
      // Preenche tudo menos o demandante → botão desabilitado
      preencherFormValido();
      component.form.controls.demandante_id.setValue('');
      expect(component.isSalvarDesabilitado).toBeTrue();

      // Simula a seleção da unidade via unidade-select (CVA atualiza o control)
      component.form.controls.demandante_id.setValue('unidade-9');
      component.onDemandanteSelected({ id: 'unidade-9', sigla: 'UN9', nome: 'Unidade Nove' });

      expect(component.form.controls.demandante_id.valid).toBeTrue();
      expect(component.isSalvarDesabilitado).toBeFalse();
    });
  });

  // ── RN55: cadastro inicial ──────────────────────────────────────────
  describe('RN55 - cadastro inicial (Salvar)', () => {
    it('chama storeEntrega e emite saved', () => {
      apiSpy.storeEntrega.and.returnValue(of(respostaEntrega));
      const savedSpy = jasmine.createSpy('saved');
      component.saved.subscribe(savedSpy);

      preencherFormValido();
      component.onSalvar();

      expect(apiSpy.storeEntrega).toHaveBeenCalledWith('plano-1', jasmine.any(Object));
      expect(apiSpy.updateEntrega).not.toHaveBeenCalled();
      expect(savedSpy).toHaveBeenCalledWith(respostaEntrega);
    });

    it('RN22/RN24 - envia tipo_meta, meta_valor e progresso_inicio como números', () => {
      apiSpy.storeEntrega.and.returnValue(of(respostaEntrega));
      preencherFormValido();
      component.form.controls.tipo_meta.setValue('PORCENTAGEM');
      component.form.controls.meta_valor.setValue(20.5);
      component.form.controls.progresso_inicio.setValue(7.5);
      component.onSalvar();

      const payload = apiSpy.storeEntrega.calls.mostRecent().args[1] as PlanoEntregaEntregaPayload;
      expect(payload.tipo_meta).toBe('PORCENTAGEM');
      expect(payload.meta_valor).toBe(20.5);
      expect(payload.progresso_inicio).toBe(7.5);
    });
  });

  // ── RN56: edição ────────────────────────────────────────────────────
  describe('RN50/RN56 - edição', () => {
    /**
     * O componente é criado sob demanda pelo pai (`@if`) já com a entrega
     * definida; por isso o fixture é recriado com os inputs antes do primeiro
     * ciclo — é o que acontece em produção.
     */
    function abrirEmEdicao(): void {
      fixture = TestBed.createComponent(EntregaDadosModalComponent);
      component = fixture.componentInstance;
      fixture.componentRef.setInput('planoEntregaId', 'plano-1');
      fixture.componentRef.setInput('entrega', respostaEntrega);
      fixture.detectChanges();
    }

    it('RN50 - abre com os campos preenchidos', fakeAsync(() => {
      abrirEmEdicao();
      tick(); // executa o setTimeout do constructor que preenche o formulário em modo edição
      expect(component.isEdicao).toBeTrue();
      expect(component.form.controls.descricao.value).toBe('Relatório elaborado');
      expect(component.form.controls.tipo_meta.value).toBe('QUANTIDADE');
      expect(component.form.controls.meta_valor.value).toBe(20);
      expect(component.form.controls.progresso_inicio.value).toBe(5);
      expect(component.form.controls.demandante_id.value).toBe('unidade-1');
    }));

    it('RN56 - Salvar chama updateEntrega', fakeAsync(() => {
      abrirEmEdicao();
      tick(); // aguarda o preenchimento do formulário antes de salvar
      apiSpy.updateEntrega.and.returnValue(of(respostaEntrega));
      component.onSalvar();
      expect(apiSpy.updateEntrega).toHaveBeenCalledWith('plano-1', 'entrega-1', jasmine.any(Object));
      expect(apiSpy.storeEntrega).not.toHaveBeenCalled();
    }));
  });

  // ── RN57-60: botão Voltar ───────────────────────────────────────────
  describe('RN57-60 - botão Voltar', () => {
    it('RN57 - sem alterações fecha imediatamente (emite modalClosed)', () => {
      const closedSpy = jasmine.createSpy('closed');
      component.modalClosed.subscribe(closedSpy);
      component.form.markAsPristine();
      component.onVoltar();
      expect(component.confirmandoVoltar()).toBeFalse();
      expect(closedSpy).toHaveBeenCalled();
    });

    it('RN58 - com alterações abre confirmação (não fecha ainda)', () => {
      const closedSpy = jasmine.createSpy('closed');
      component.modalClosed.subscribe(closedSpy);
      component.form.controls.descricao_entrega.setValue('Algo');
      component.form.markAsDirty();
      component.onVoltar();
      expect(component.confirmandoVoltar()).toBeTrue();
      expect(closedSpy).not.toHaveBeenCalled();
    });

    it('RN59 - confirmar descarta e fecha', () => {
      const closedSpy = jasmine.createSpy('closed');
      component.modalClosed.subscribe(closedSpy);
      component.form.controls.descricao_entrega.setValue('Relatório descartado');
      component.form.controls.destinatario.setValue('Destinatário descartado');
      component.demandanteSigla.set('UN');
      component.demandanteNome.set('Unidade Um');
      component.form.markAsDirty();
      component.onVoltar();
      component.confirmarVoltar();

      expect(component.confirmandoVoltar()).toBeFalse();
      expect(closedSpy).toHaveBeenCalled();
      // RN59: as informações não salvas devem ser descartadas
      expect(component.form.controls.descricao_entrega.value).toBe('');
      expect(component.form.controls.destinatario.value).toBe('');
      expect(component.form.controls.demandante_id.value).toBe('');
      expect(component.demandanteSigla()).toBe('');
      expect(component.demandanteNome()).toBe('');
      // defaults explícitos preservados
      expect(component.form.controls.tipo_meta.value).toBe('QUANTIDADE');
      expect(component.form.controls.progresso_inicio.value).toBe(0);
      expect(component.form.controls.iniciar_automaticamente.value).toBeTrue();
      expect(component.form.pristine).toBeTrue();
    });

    it('RN57/RN59 - voltar sem alterações também descarta dados remanescentes', () => {
      const closedSpy = jasmine.createSpy('closed');
      component.modalClosed.subscribe(closedSpy);
      component.form.controls.descricao_entrega.setValue('Resíduo');
      component.form.markAsPristine();
      component.onVoltar();

      expect(closedSpy).toHaveBeenCalled();
      expect(component.form.controls.descricao_entrega.value).toBe('');
    });

    it('RN60 - cancelar mantém a modal aberta e preserva dados', () => {
      const closedSpy = jasmine.createSpy('closed');
      component.modalClosed.subscribe(closedSpy);
      component.form.controls.descricao_entrega.setValue('Preservar');
      component.form.markAsDirty();
      component.onVoltar();
      component.cancelarVoltar();
      expect(component.confirmandoVoltar()).toBeFalse();
      expect(closedSpy).not.toHaveBeenCalled();
      expect(component.form.controls.descricao_entrega.value).toBe('Preservar');
    });

    /**
     * Regressão: "campos limpos no modelo, mas preenchidos na tela".
     *
     * O reset do form reativo não limpa a exibição dos br-input (o `writeValue`
     * do Angular não reescreve o shadow DOM do web component). A correção aciona
     * `reset()` no `<form>` nativo, que dispara o `formResetCallback` dos
     * elementos form-associated e reescreve o valor exibido.
     *
     * O ambiente de teste não carrega o runtime do Stencil, então não há shadow
     * DOM para inspecionar — verificamos o contrato: o form nativo é resetado.
     */
    it('RN59 - aciona o reset do form nativo ao descartar (correção do fantasma visual)', () => {
      const formNativo = { reset: jasmine.createSpy('reset') } as unknown as HTMLFormElement;
      spyOn(component as unknown as { formRef: () => { nativeElement: HTMLFormElement } | undefined }, 'formRef')
        .and.returnValue({ nativeElement: formNativo });
      component.form.controls.descricao_entrega.setValue('Descartar');
      component.form.markAsDirty();

      component.onVoltar();
      component.confirmarVoltar();

      expect(formNativo.reset).toHaveBeenCalled();
    });
  });

  // ── RN06/RN08/RN11/RN14/RN18/RN24/RN26/RN30/RN46/RN48: tooltips ─────
  describe('RN06-RN48 - tooltips exatos', () => {
    it('RN06 - tooltip do Nome da Entrega', () => {
      expect(component.tooltips.descricao).toBe(
        'Informe o nome da entrega no formato OBJETO + VERBO NO PARTICÍPIO. Exemplo: Relatório elaborado.'
      );
    });

    it('RN08 - tooltip da Descrição da Entrega', () => {
      expect(component.tooltips.descricao_entrega).toBe(
        'Descreva de forma objetiva no que consiste a entrega, apresentando suas principais características e o resultado que será disponibilizado.'
      );
    });

    it('RN11 - tooltip do Início previsto', () => {
      expect(component.tooltips.data_inicio).toBe('Informe a data prevista para o início da Entrega.');
    });

    it('RN14 - tooltip do Fim previsto', () => {
      expect(component.tooltips.data_fim).toBe('Informe a data prevista para o fim da Entrega.');
    });

    it('RN18 - tooltip do Iniciar Automaticamente', () => {
      expect(component.tooltips.iniciar_automaticamente).toBe(
        'Desabilite esta opção para que a entrega não seja iniciada automaticamente na data prevista.'
      );
    });

    it('RN24 - tooltip da Meta', () => {
      expect(component.tooltips.meta_valor).toBe(
        'Informe o valor da meta que deverá ser alcançado ao final deste Plano de Entregas.'
      );
    });

    it('RN24-E - tooltip do Progresso ao início', () => {
      expect(component.tooltips.progresso_inicio).toBe(
        'Registre o progresso acumulado ao longo do(s) plano(s) de entregas anterior(es)'
      );
    });

    it('RN26 - tooltip da Descrição da Meta', () => {
      expect(component.tooltips.descricao_meta).toBe(
        'Descreva o que representa a meta e como o valor informado deverá ser interpretado. Quando a meta representar um percentual, informe a referência utilizada para o cálculo.'
      );
    });

    it('RN30 - tooltip do Repetir Periodicamente', () => {
      expect(component.tooltips.repeticao_ativa).toBe(
        'Habilite esta opção quando a meta precisar ser alcançada de forma periódica durante o período de execução da Entrega. O prazo da primeira repetição será calculado a partir da data prevista para o início da Entrega. O prazo da última repetição deverá coincidir com a data prevista para o fim da Entrega.'
      );
    });

    it('RN46 - tooltip do Demandante', () => {
      expect(component.tooltips.demandante).toBe(
        'Selecione a unidade que demandou ou solicitou a realização da Entrega.'
      );
    });

    it('RN48 - tooltip do Destinatário', () => {
      expect(component.tooltips.destinatario).toBe(
        'Informe a pessoa, unidade, órgão ou público ao qual a Entrega se destina.'
      );
    });
  });

  // ── RN53: erro no salvamento não propaga exceção ────────────────────
  describe('estado de salvamento', () => {
    it('reseta saving após erro da API', () => {
      apiSpy.storeEntrega.and.returnValue(throwError(() => new Error('falha')));
      preencherFormValido();
      component.onSalvar();
      expect(component.saving()).toBeFalse();
    });
  });
});
