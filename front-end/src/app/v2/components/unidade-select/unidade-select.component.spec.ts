import { ComponentFixture, TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { of } from 'rxjs';

import { UnidadeSelectComponent } from './unidade-select.component';
import { UnidadeService } from 'src/app/v2/services/unidade.service';
import { Unidade } from 'src/app/models/unidade.model';

/**
 * Testes do wrapper fino de seleção de unidades. A mecânica (exibição, teclado,
 * CVA, id/rótulo) é testada em paginated-select; aqui cobrimos apenas o domínio:
 *  - rótulo em modo edição derivado de sigla/nome;
 *  - seleção propaga id (onChange) e emite unidadeSelected;
 *  - writeValue vazio limpa o rótulo.
 *
 * Template substituído por vazio para isolar a lógica da classe.
 */
describe('UnidadeSelectComponent', () => {
  let component: UnidadeSelectComponent;
  let fixture: ComponentFixture<UnidadeSelectComponent>;

  const unidadeServiceStub: Partial<UnidadeService> = {
    index: () => of({ items: [], total: 0, page: 1, perPage: 20, lastPage: 1 }),
  };

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [UnidadeSelectComponent],
      providers: [{ provide: UnidadeService, useValue: unidadeServiceStub }],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    })
      .overrideComponent(UnidadeSelectComponent, { set: { template: '' } })
      .compileComponents();

    fixture = TestBed.createComponent(UnidadeSelectComponent);
    component = fixture.componentInstance;
  });

  it('cria o componente', () => {
    expect(component).toBeTruthy();
  });

  it('deriva selectedLabel como codigo - sigla - nome (rótulo em edição)', () => {
    component.writeValue('unidade-1'); // id via CVA (não limpa sigla/nome)
    component.unidadeCodigo = '26101';
    component.unidadeSigla = 'UN';
    component.unidadeNome = 'Unidade Um';
    expect(component.selectedLabel()).toBe('26101 - UN - Unidade Um');
  });

  it('selectedLabel omite o código quando ausente (sigla - nome)', () => {
    component.unidadeSigla = 'UN';
    component.unidadeNome = 'Unidade Um';
    expect(component.selectedLabel()).toBe('UN - Unidade Um');
  });

  it('selectedLabel é vazio quando falta sigla ou nome', () => {
    component.unidadeSigla = 'UN';
    component.unidadeNome = '';
    expect(component.selectedLabel()).toBe('');
  });

  it('writeValue vazio limpa o rótulo', () => {
    component.unidadeCodigo = '26101';
    component.unidadeSigla = 'UN';
    component.unidadeNome = 'Unidade Um';
    component.writeValue('');
    expect(component.selectedLabel()).toBe('');
  });

  it('seleção emite unidadeSelected, propaga o id e atualiza o rótulo com código', () => {
    const emitido: unknown[] = [];
    component.unidadeSelected.subscribe(e => emitido.push(e));
    let idPropagado = '';
    component.registerOnChange((v: string) => (idPropagado = v));

    const unidade = { id: 'u9', codigo: '99999', sigla: 'UN9', nome: 'Unidade Nove' } as Unidade;
    component.onSelected(unidade);

    expect(component.selectedLabel()).toBe('99999 - UN9 - Unidade Nove');
    expect(idPropagado).toBe('u9');
    expect(emitido).toEqual([{ id: 'u9', sigla: 'UN9', nome: 'Unidade Nove' }]);
  });

  it('onTouchedRelay propaga o touched ao form (CVA)', () => {
    let tocou = false;
    component.registerOnTouched(() => (tocou = true));
    component.onTouchedRelay();
    expect(tocou).toBeTrue();
  });

  it('displayFn formata codigo - sigla - nome; idOf retorna o id', () => {
    const unidade = { id: 'u1', codigo: '26101', sigla: 'UN', nome: 'Unidade Um' } as Unidade;
    expect(component.displayFn(unidade)).toBe('26101 - UN - Unidade Um');
    expect(component.idOf(unidade)).toBe('u1');
  });

  it('displayFn omite o código quando ausente', () => {
    const unidade = { id: 'u1', sigla: 'UN', nome: 'Unidade Um' } as Unidade;
    expect(component.displayFn(unidade)).toBe('UN - Unidade Um');
  });
});
