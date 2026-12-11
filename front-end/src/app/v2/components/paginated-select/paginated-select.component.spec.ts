import { ComponentFixture, TestBed, fakeAsync, tick } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA, SimpleChange } from '@angular/core';
import { of } from 'rxjs';

import { PaginatedSelectComponent } from './paginated-select.component';
import type { Page } from 'src/app/v2/domain/pagination';

interface ItemFake {
  id: string;
  nome: string;
}

/**
 * Testes do select paginado genérico. Foco em:
 *  - coerência entre texto exibido e valor lógico (bugs A/B);
 *  - ControlValueAccessor e separação id/rótulo;
 *  - opção "vazia" e navegação por teclado.
 *
 * Template substituído por vazio para isolar a lógica da classe (web components
 * gov.br exigem runtime real no DOM).
 */
describe('PaginatedSelectComponent', () => {
  let component: PaginatedSelectComponent<ItemFake>;
  let fixture: ComponentFixture<PaginatedSelectComponent<ItemFake>>;

  const paginaVazia: Page<ItemFake> = { items: [], total: 0, page: 1, perPage: 20, lastPage: 1 };

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [PaginatedSelectComponent],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    })
      .overrideComponent(PaginatedSelectComponent, { set: { template: '' } })
      .compileComponents();

    fixture = TestBed.createComponent(PaginatedSelectComponent<ItemFake>);
    component = fixture.componentInstance;
    component.searchFn = () => of(paginaVazia);
    component.displayFn = (item: ItemFake) => `${item.id} - ${item.nome}`;
    component.idOf = (item: ItemFake) => item.id;
  });

  function clicarFora(): void {
    component.onDocumentClick({ target: document.body } as unknown as MouseEvent);
  }

  it('cria o componente', () => {
    expect(component).toBeTruthy();
  });

  it('seleção interna preenche displayValue, selectedId e marca hasSelection', () => {
    component.onItemClick({ id: '1', nome: 'Unidade Um' });
    expect(component.displayValue()).toBe('1 - Unidade Um');
    expect(component.selectedId()).toBe('1');
    expect(component.hasSelection()).toBeTrue();
  });

  it('preserva o texto selecionado ao clicar fora (bug da 1ª seleção)', () => {
    component.value = '';
    component.onItemClick({ id: '1', nome: 'Unidade Um' });

    clicarFora();

    expect(component.isOpen()).toBeFalse();
    expect(component.displayValue()).toBe('1 - Unidade Um');
  });

  it('busca abandonada após uma seleção retorna ao rótulo efetivado (bug A)', () => {
    component.onItemClick({ id: '1', nome: 'Unidade Um' });
    expect(component.displayValue()).toBe('1 - Unidade Um');

    component.onInputChange('xyz');
    expect(component.displayValue()).toBe('xyz');

    clicarFora();

    expect(component.displayValue()).toBe('1 - Unidade Um');
    expect(component.hasSelection()).toBeTrue();
  });

  it('selectedLabel inicial é exibido (edição) — bug B na raiz', () => {
    component.selectedLabel = 'UN - Unidade Um';
    component.ngOnChanges({ selectedLabel: new SimpleChange('', 'UN - Unidade Um', false) });
    expect(component.displayValue()).toBe('UN - Unidade Um');
    expect(component.hasSelection()).toBeTrue();
  });

  it('ControlValueAccessor: onItemClick propaga o id via onChange', () => {
    let propagado = '';
    component.registerOnChange((v: string) => (propagado = v));
    component.onItemClick({ id: 'abc', nome: 'Alguma' });
    expect(propagado).toBe('abc');
  });

  it('ControlValueAccessor: writeValue vazio limpa exibição e seleção', () => {
    component.onItemClick({ id: '1', nome: 'Unidade Um' });
    component.writeValue('');
    expect(component.displayValue()).toBe('');
    expect(component.hasSelection()).toBeFalse();
    expect(component.selectedId()).toBe('');
  });

  it('opção vazia limpa a seleção e emite cleared + onChange vazio', () => {
    component.opcaoVaziaLabel = 'Nenhum';
    component.onItemClick({ id: '1', nome: 'Unidade Um' });

    let limpou = false;
    component.cleared.subscribe(() => (limpou = true));
    let propagado = 'x';
    component.registerOnChange((v: string) => (propagado = v));

    component.selecionarVazio();

    expect(limpou).toBeTrue();
    expect(propagado).toBe('');
    expect(component.displayValue()).toBe('');
    expect(component.selectedId()).toBe('');
  });

  it('totalOpcoes considera a opção vazia quando presente', () => {
    component.items.set([{ id: '1', nome: 'A' }, { id: '2', nome: 'B' }]);
    expect(component.totalOpcoes).toBe(2);
    component.opcaoVaziaLabel = 'Nenhum';
    expect(component.totalOpcoes).toBe(3);
  });

  it('emite touched ao fechar após abertura sem selecionar (blur)', () => {
    let tocou = false;
    component.touched.subscribe(() => (tocou = true));
    component.toggleDropdown(); // abre
    clicarFora();               // fecha sem selecionar
    expect(tocou).toBeTrue();
  });

  it('NÃO emite touched ao clicar fora sem ter aberto', () => {
    let tocou = false;
    component.touched.subscribe(() => (tocou = true));
    clicarFora();
    expect(tocou).toBeFalse();
  });

  it('emite touched ao selecionar um item', () => {
    let tocou = false;
    component.touched.subscribe(() => (tocou = true));
    component.onItemClick({ id: '1', nome: 'Unidade Um' });
    expect(tocou).toBeTrue();
  });

  it('segmentosDestaque marca o trecho que casa com o termo (case/acento-insensível)', fakeAsync(() => {
    component.items.set([{ id: '1', nome: 'Unidade Central' }]);
    // simula termo digitado; o termo de realce é definido após o debounce
    component.onInputChange('central');
    tick(300);
    const segs = component.segmentosDestaque({ id: '1', nome: 'Unidade Central' });
    const match = segs.find(s => s.match);
    expect(match?.texto.toLowerCase()).toContain('central');
  }));
});
