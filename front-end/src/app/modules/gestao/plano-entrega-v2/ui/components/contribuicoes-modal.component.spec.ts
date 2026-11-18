import { ComponentFixture, TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { of, throwError } from 'rxjs';

import { ContribuicoesModalComponent } from './contribuicoes-modal.component';
import { ContribuicaoMatriz, PlanoEntregaApiClient } from '../../infra/plano-entrega-api.client';

/**
 * Testes do salvamento do modal "Definir Contribuições dos Participantes"
 * com valores preenchidos incorretamente (#2494, RN12-1/RN22-2).
 */
describe('ContribuicoesModalComponent', () => {
  let component: ContribuicoesModalComponent;
  let fixture: ComponentFixture<ContribuicoesModalComponent>;
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;

  const matriz: ContribuicaoMatriz = {
    entregas: [{ id: 'e1', descricao: 'Entrega 1' }],
    participantes: [
      { id: 'u1', nome: 'Ana' },
      { id: 'u2', nome: 'Bruno' },
      { id: 'u3', nome: 'Carla' },
    ],
    contribuicoes: [],
  };

  function digitar(entregaId: string, usuarioId: string, valor: string): void {
    component.onCelulaInput(entregaId, usuarioId, { target: { value: valor } } as unknown as Event);
  }

  beforeEach(async () => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'getContribuicoes',
      'salvarContribuicoes',
    ]);
    apiSpy.getContribuicoes.and.returnValue(of(matriz));
    apiSpy.salvarContribuicoes.and.returnValue(of(void 0));

    await TestBed.configureTestingModule({
      imports: [ContribuicoesModalComponent],
      providers: [{ provide: PlanoEntregaApiClient, useValue: apiSpy }],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    }).compileComponents();

    fixture = TestBed.createComponent(ContribuicoesModalComponent);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('planoEntregaId', 'plano-1');
    fixture.detectChanges();
  });

  it('salva direto, sem confirmação, quando todos os valores são válidos', () => {
    const saved = jasmine.createSpy('saved');
    component.saved.subscribe(saved);
    digitar('e1', 'u1', '10,5');

    component.salvar();

    expect(component.confirmandoSalvar()).toBeFalse();
    expect(apiSpy.salvarContribuicoes).toHaveBeenCalledOnceWith('plano-1', [
      { plano_entrega_entrega_id: 'e1', usuario_id: 'u1', percentual: 10.5 },
    ]);
    expect(saved).toHaveBeenCalled();
  });

  it('marca como inválidas as células com negativo, letras ou símbolos', () => {
    digitar('e1', 'u1', '-5');
    digitar('e1', 'u2', 'abc');
    digitar('e1', 'u3', '10%');

    expect(component.celulaInvalida('e1', 'u1')).toBeTrue();
    expect(component.celulaInvalida('e1', 'u2')).toBeTrue();
    expect(component.celulaInvalida('e1', 'u3')).toBeTrue();
    expect(component.temValoresInvalidos()).toBeTrue();
  });

  it('pede confirmação ao salvar com valor inválido e não envia nada ainda', () => {
    digitar('e1', 'u1', '20');
    digitar('e1', 'u2', '-5');

    component.salvar();

    expect(component.confirmandoSalvar()).toBeTrue();
    expect(apiSpy.salvarContribuicoes).not.toHaveBeenCalled();
  });

  it('RN12-1: ao confirmar, salva só os valores válidos e emite saved (fecha o modal)', () => {
    const saved = jasmine.createSpy('saved');
    component.saved.subscribe(saved);
    digitar('e1', 'u1', '20');
    digitar('e1', 'u2', '-5');
    digitar('e1', 'u3', 'abc');

    component.salvar();
    component.confirmarSalvar();

    expect(component.confirmandoSalvar()).toBeFalse();
    expect(apiSpy.salvarContribuicoes).toHaveBeenCalledOnceWith('plano-1', [
      { plano_entrega_entrega_id: 'e1', usuario_id: 'u1', percentual: 20 },
    ]);
    expect(saved).toHaveBeenCalled();
  });

  it('RN22-2: ao cancelar, não salva e mantém os valores digitados', () => {
    const saved = jasmine.createSpy('saved');
    component.saved.subscribe(saved);
    digitar('e1', 'u1', '20');
    digitar('e1', 'u2', '-5');

    component.salvar();
    component.cancelarSalvar();

    expect(component.confirmandoSalvar()).toBeFalse();
    expect(apiSpy.salvarContribuicoes).not.toHaveBeenCalled();
    expect(saved).not.toHaveBeenCalled();
    expect(component.valorCelula('e1', 'u1')).toBe('20');
    expect(component.valorCelula('e1', 'u2')).toBe('-5');
  });

  it('mantém o modal aberto com mensagem de erro se o salvamento confirmado falhar', () => {
    apiSpy.salvarContribuicoes.and.returnValue(throwError(() => new Error('falha')));
    const saved = jasmine.createSpy('saved');
    component.saved.subscribe(saved);
    digitar('e1', 'u1', 'abc');

    component.salvar();
    component.confirmarSalvar();

    expect(saved).not.toHaveBeenCalled();
    expect(component.erro()).toBe('Não foi possível salvar as contribuições. Tente novamente.');
  });

  it('total da coluna ignora valores inválidos', () => {
    digitar('e1', 'u1', '-5');
    expect(component.totalParticipante('u1')).toBe(0);
  });
});
