import { ComponentFixture, TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { of } from 'rxjs';

import { AgentePublicoSelectComponent, AgentePublicoSelectEvent } from './agente-publico-select.component';
import type { Page } from 'src/app/v2/domain/pagination';

/**
 * Testes do wrapper fino de seleção de agente público. A mecânica (exibição,
 * teclado, CVA, id/rótulo, opção vazia) é testada em paginated-select; aqui
 * cobrimos apenas o domínio:
 *  - rótulo derivado do nome (edição / controlado por inputs);
 *  - seleção propaga id (onChange) e emite agenteSelected;
 *  - opção vazia limpa (onChange '') e emite cleared;
 *  - writeValue vazio limpa o rótulo.
 */
describe('AgentePublicoSelectComponent', () => {
  let component: AgentePublicoSelectComponent;
  let fixture: ComponentFixture<AgentePublicoSelectComponent>;

  const paginaVazia: Page<AgentePublicoSelectEvent> = { items: [], total: 0, page: 1, perPage: 20, lastPage: 1 };

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AgentePublicoSelectComponent],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    })
      .overrideComponent(AgentePublicoSelectComponent, { set: { template: '' } })
      .compileComponents();

    fixture = TestBed.createComponent(AgentePublicoSelectComponent);
    component = fixture.componentInstance;
    component.searchFn = () => of(paginaVazia);
  });

  it('cria o componente', () => {
    expect(component).toBeTruthy();
  });

  it('deriva selectedLabel do nome (rótulo em edição)', () => {
    component.agenteNome = 'Ana Silva';
    expect(component.selectedLabel()).toBe('Ana Silva');
  });

  it('seleção emite agenteSelected, propaga o id e atualiza o rótulo', () => {
    const emitido: AgentePublicoSelectEvent[] = [];
    component.agenteSelected.subscribe(e => emitido.push(e));
    let idPropagado = '';
    component.registerOnChange((v: string) => (idPropagado = v));

    component.onSelected({ id: 'a9', nome: 'Bruno' });

    expect(component.selectedLabel()).toBe('Bruno');
    expect(idPropagado).toBe('a9');
    expect(emitido).toEqual([{ id: 'a9', nome: 'Bruno' }]);
  });

  it('opção vazia emite cleared, propaga id vazio e limpa o rótulo', () => {
    component.onSelected({ id: 'a9', nome: 'Bruno' });

    let limpou = false;
    component.cleared.subscribe(() => (limpou = true));
    let idPropagado = 'x';
    component.registerOnChange((v: string) => (idPropagado = v));

    component.onCleared();

    expect(limpou).toBeTrue();
    expect(idPropagado).toBe('');
    expect(component.selectedLabel()).toBe('');
  });

  it('writeValue vazio limpa o rótulo', () => {
    component.agenteNome = 'Ana';
    component.writeValue('');
    expect(component.selectedLabel()).toBe('');
  });

  it('onTouchedRelay propaga o touched ao form (CVA)', () => {
    let tocou = false;
    component.registerOnTouched(() => (tocou = true));
    component.onTouchedRelay();
    expect(tocou).toBeTrue();
  });

  it('displayFn e idOf refletem o contrato de domínio', () => {
    const agente = { id: 'a1', nome: 'Carla' };
    expect(component.displayFn(agente)).toBe('Carla');
    expect(component.idOf(agente)).toBe('a1');
  });
});
