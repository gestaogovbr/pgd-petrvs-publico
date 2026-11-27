import { Directive, ElementRef, Injector, afterNextRender, inject } from '@angular/core';

/**
 * A `br-table` dimensiona a região rolável por `linhas colapsadas × altura estimada` e
 * ignora a altura real do conteúdo expandido (`resolveScrollViewportHeight`), que fica
 * clipado pela shell (`overflow: hidden; contain: size`) mesmo havendo espaço na tela.
 * Quando o conteúdo expandido importa (formulários como linha expandida), a diretiva
 * libera a shell para crescer com o conteúdo, com teto ajustável via
 * `--br-table-expanded-fix-max-height` (padrão 100%): acima do teto o scroll
 * próprio da tabela volta a valer. Reavaliar ao atualizar
 * @govbr-ds/webcomponents (> 2.6.0) ou após correção upstream.
 */
@Directive({
  selector: 'br-table[expanded-height-fix]',
  standalone: true,
})
export class BrTableExpandedHeightFixDirective {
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

    if (raiz === null || raiz.querySelector('style[data-br-table-expanded-height-fix]') !== null) return;

    const estilo = document.createElement('style');
    estilo.setAttribute('data-br-table-expanded-height-fix', '');
    estilo.textContent = `
      .br-table-scroll-shell {
        height: auto !important;
        max-height: var(--br-table-expanded-fix-max-height, 100%);
        contain: none !important;
      }
      .br-table-scroll {
        position: static !important;
        height: auto !important;
        max-height: var(--br-table-expanded-fix-max-height, 100%);
      }
    `;
    raiz.appendChild(estilo);
  }
}
