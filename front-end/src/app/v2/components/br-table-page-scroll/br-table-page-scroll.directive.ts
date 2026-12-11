import { Directive, ElementRef, Injector, afterNextRender, inject } from '@angular/core';

/**
 * O `.br-table-scroll` interno da `br-table` tem `overflow: auto` e
 * `overscroll-behavior: contain`. Isso o torna contêiner de scroll mesmo sem excedente
 * vertical e prende o wheel da página enquanto o mouse está sobre a tabela.
 *
 * Use `page-scroll` em toda `br-table` que já exibe todas as linhas da página (altura
 * reservada por `[heightRows]` ou `visible-rows` igual ao total de linhas): o eixo
 * vertical é liberado para a página e o horizontal continua na própria tabela.
 *
 * Não use em tabela com scroll vertical interno intencional (altura fixa com muitas
 * linhas): ali o corte das linhas seria indevido.
 *
 * Reavaliar ao atualizar @govbr-ds/webcomponents (> 2.6.0) ou após correção upstream.
 */
@Directive({
  selector: 'br-table[page-scroll]',
  standalone: true,
})
export class BrTablePageScrollDirective {
  private readonly injector = inject(Injector);

  private readonly el = inject<ElementRef<HTMLBrTableElement>>(ElementRef);

  constructor() {
    afterNextRender(() => void this.aplicar(), { injector: this.injector });
  }

  private async aplicar(): Promise<void> {
    const tabela = this.el.nativeElement;

    // Em testes o host pode ser um stub sem `shadowRoot`.
    await tabela.componentOnReady?.();

    const raiz = tabela.shadowRoot;

    if (raiz === null || raiz.querySelector('style[data-br-table-page-scroll]') !== null) return;

    const estilo = document.createElement('style');
    estilo.setAttribute('data-br-table-page-scroll', '');
    estilo.textContent = `
      .br-table-scroll {
        overflow-y: hidden !important;
        overscroll-behavior-y: auto !important;
      }
    `;
    raiz.appendChild(estilo);
  }
}
