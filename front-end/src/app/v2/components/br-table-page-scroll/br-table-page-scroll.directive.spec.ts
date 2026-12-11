import { Component, CUSTOM_ELEMENTS_SCHEMA, ElementRef, ViewChild } from '@angular/core';
import { TestBed, fakeAsync, flush } from '@angular/core/testing';

import { BrTablePageScrollDirective } from './br-table-page-scroll.directive';

@Component({
  standalone: true,
  imports: [BrTablePageScrollDirective],
  template: `<br-table #tabela page-scroll></br-table>`,
})
class HostComponent {
  @ViewChild('tabela', { static: true }) tabela!: ElementRef<HTMLBrTableElement>;
}

describe('BrTablePageScrollDirective', () => {
  type ShadowStyle = { textContent: string; getAttribute: (nome: string) => string | null };

  function stubar(elemento: HTMLBrTableElement, estilos: ShadowStyle[]): void {
    Object.defineProperty(elemento, 'componentOnReady', { configurable: true, value: () => Promise.resolve(elemento) });
    Object.defineProperty(elemento, 'shadowRoot', {
      configurable: true,
      value: {
        querySelector: () => estilos[0] ?? null,
        appendChild: (no: Node) => {
          const estilo = no as unknown as ShadowStyle;
          Object.defineProperty(estilo, 'getAttribute', { value: (nome: string) => (nome === 'data-br-table-page-scroll' ? '' : null) });
          estilos.push(estilo);
        },
      },
    });
  }

  beforeEach(async () => {
    await TestBed.configureTestingModule({ imports: [HostComponent], schemas: [CUSTOM_ELEMENTS_SCHEMA] }).compileComponents();
  });

  it('libera o scroll vertical para a página e mantém o horizontal na tabela', fakeAsync(() => {
    const fixture = TestBed.createComponent(HostComponent);
    const estilos: ShadowStyle[] = [];
    stubar(fixture.componentInstance.tabela.nativeElement, estilos);

    fixture.detectChanges();
    flush();

    expect(estilos.length).toBe(1);
    expect(estilos[0].getAttribute('data-br-table-page-scroll')).toBe('');
    expect(estilos[0].textContent).toContain('.br-table-scroll');
    expect(estilos[0].textContent).toContain('overflow-y: hidden');
    expect(estilos[0].textContent).toContain('overscroll-behavior-y: auto');
    expect(estilos[0].textContent).not.toContain('overflow-x');
  }));

  it('sem shadow root (stub), não escreve', fakeAsync(() => {
    const fixture = TestBed.createComponent(HostComponent);
    const tabela = fixture.componentInstance.tabela.nativeElement;
    Object.defineProperty(tabela, 'componentOnReady', { configurable: true, value: () => Promise.resolve(tabela) });
    Object.defineProperty(tabela, 'shadowRoot', { configurable: true, value: null });

    fixture.detectChanges();
    flush();

    expect(tabela.shadowRoot).toBeNull();
  }));

  it('não injeta duas vezes', fakeAsync(() => {
    const fixture = TestBed.createComponent(HostComponent);
    const estilos: ShadowStyle[] = [];
    stubar(fixture.componentInstance.tabela.nativeElement, estilos);

    fixture.detectChanges();
    flush();
    fixture.detectChanges();
    flush();

    expect(estilos.length).toBe(1);
  }));
});
