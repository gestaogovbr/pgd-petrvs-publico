import { Component, CUSTOM_ELEMENTS_SCHEMA, ElementRef, ViewChild } from '@angular/core';
import { TestBed, fakeAsync, flush } from '@angular/core/testing';

import { BrTableFillHeightDirective } from './br-table-fill-height.directive';

@Component({
  standalone: true,
  imports: [BrTableFillHeightDirective],
  template: `<br-table #tabela fill-height></br-table>`,
})
class HostComponent {
  @ViewChild('tabela', { static: true }) tabela!: ElementRef<HTMLBrTableElement>;
}

describe('BrTableFillHeightDirective', () => {
  type ShadowStyle = { textContent: string; getAttribute: (nome: string) => string | null };

  // Propriedades próprias: se outro spec registrou o componente real, a shadow tree não vaza para o stub.
  function stubar(elemento: HTMLBrTableElement, estilos: ShadowStyle[]): void {
    Object.defineProperty(elemento, 'componentOnReady', { configurable: true, value: () => Promise.resolve(elemento) });
    Object.defineProperty(elemento, 'shadowRoot', {
      configurable: true,
      value: {
        querySelector: (seletor: string) => (seletor === 'style[data-br-table-fill-height]' ? estilos[0] ?? null : null),
        appendChild: (no: Node) => {
          const estilo = no as unknown as ShadowStyle;
          Object.defineProperty(estilo, 'getAttribute', { value: (nome: string) => (nome === 'data-br-table-fill-height' ? '' : null) });
          estilos.push(estilo);
        },
      },
    });
  }

  beforeEach(async () => {
    await TestBed.configureTestingModule({ imports: [HostComponent], schemas: [CUSTOM_ELEMENTS_SCHEMA] }).compileComponents();
  });

  function obterEstilos(fixture: ReturnType<typeof TestBed.createComponent<HostComponent>>): ShadowStyle[] {
    const estilos: ShadowStyle[] = [];
    stubar(fixture.componentInstance.tabela.nativeElement, estilos);
    fixture.detectChanges();
    flush();
    return estilos;
  }

  it('injeta o estilo que libera a shell para crescer com o conteúdo, com teto via variável', fakeAsync(() => {
    const estilos = obterEstilos(TestBed.createComponent(HostComponent));

    expect(estilos.length).toBe(1);
    expect(estilos[0].getAttribute('data-br-table-fill-height')).toBe('');
    expect(estilos[0].textContent).toContain('.br-table-scroll-shell');
    expect(estilos[0].textContent).toContain('height: auto !important');
    expect(estilos[0].textContent).toContain('contain: none');
    expect(estilos[0].textContent).toContain('--br-table-fill-height');
  }));

  it('publica a altura real do host como teto em px', fakeAsync(() => {
    const fixture = TestBed.createComponent(HostComponent);
    const tabela = fixture.componentInstance.tabela.nativeElement;

    // Antes da detecção: a diretiva mede o host no afterNextRender.
    Object.defineProperty(tabela, 'clientHeight', { configurable: true, value: 480 });
    stubar(tabela, []);

    fixture.detectChanges();
    flush();

    expect(tabela.style.getPropertyValue('--br-table-fill-height')).toBe('480px');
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
    const tabela = fixture.componentInstance.tabela.nativeElement;
    Object.defineProperty(tabela, 'componentOnReady', { configurable: true, value: () => Promise.resolve(tabela) });
    Object.defineProperty(tabela, 'shadowRoot', {
      configurable: true,
      value: {
        querySelector: () => estilos[0] ?? null,
        appendChild: (no: Node) => {
          const estilo = no as unknown as ShadowStyle;
          Object.defineProperty(estilo, 'getAttribute', { value: () => '' });
          estilos.push(estilo);
        },
      },
    });

    fixture.detectChanges();
    flush();
    fixture.detectChanges();
    flush();

    expect(estilos.length).toBe(1);
  }));
});
