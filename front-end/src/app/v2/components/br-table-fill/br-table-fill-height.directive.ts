import { Directive, ElementRef, Injector, NgZone, OnDestroy, afterNextRender, inject } from '@angular/core';

/**
 * A `br-table` dimensiona a região rolável por `linhas colapsadas × altura estimada`
 * (linha expandida ≈ 240px até ser medida) e clipa o conteúdo real pela shell
 * (`height: <estimativa>px; contain: size`), que fica cortada mesmo havendo espaço
 * no contêiner (ex.: um modal em flex).
 *
 * `fill-height` resolve os dois problemas:
 * 1. libera a shell para crescer com o conteúdo (`height: auto; contain: none`);
 * 2. mede a altura REAL do host (definida pelo flex do contêiner) e publica esse
 *    teto em px no CSS injetado, fazendo a própria tabela o único contêiner de
 *    scroll — acima do teto a tabela rola.
 *
 * Requer um ancestral com altura restrita e flex (`min-height: 0` na cadeia).
 * Reavaliar ao atualizar @govbr-ds/webcomponents (> 2.6.0) ou após correção upstream.
 */
@Directive({
  selector: 'br-table[fill-height]',
  standalone: true,
})
export class BrTableFillHeightDirective implements OnDestroy {
  private static readonly ATRIBUTO_ESTILO = 'data-br-table-fill-height';
  private static readonly VARIAVEL_TETO = '--br-table-fill-height';

  private readonly el = inject<ElementRef<HTMLBrTableElement>>(ElementRef);
  private readonly injector = inject(Injector);
  private readonly zone = inject(NgZone);

  private observer?: ResizeObserver;

  constructor() {
    afterNextRender(() => void this.iniciar(), { injector: this.injector });
  }

  ngOnDestroy(): void {
    this.observer?.disconnect();
    this.observer = undefined;
  }

  private async iniciar(): Promise<void> {
    const tabela = this.el.nativeElement;

    // Em testes o host pode ser um stub sem `shadowRoot`.
    await tabela.componentOnReady?.();

    const raiz = tabela.shadowRoot;

    if (raiz === null) return;

    if (raiz.querySelector(`style[${BrTableFillHeightDirective.ATRIBUTO_ESTILO}]`) === null) {
      const estilo = document.createElement('style');
      estilo.setAttribute(BrTableFillHeightDirective.ATRIBUTO_ESTILO, '');
      estilo.textContent = `
        .br-table-scroll-shell {
          height: auto !important;
          max-height: var(${BrTableFillHeightDirective.VARIAVEL_TETO}, 100%);
          contain: none !important;
        }
        .br-table-scroll {
          position: static !important;
          height: auto !important;
          max-height: var(${BrTableFillHeightDirective.VARIAVEL_TETO}, 100%);
        }
      `;
      raiz.appendChild(estilo);
    }

    this.observar();
  }

  /** Publica a altura real do host (em px) como teto da região rolável. */
  private observar(): void {
    const host = this.el.nativeElement;

    const aplicar = () => {
      // Fora da zona: a medida não altera o estado do Angular, só CSS interno do shadow.
      const altura = host.clientHeight;
      if (altura > 0) {
        host.style.setProperty(BrTableFillHeightDirective.VARIAVEL_TETO, `${altura}px`);
      }
    };

    aplicar();

    if (typeof ResizeObserver === 'undefined') return;

    this.zone.runOutsideAngular(() => {
      this.observer = new ResizeObserver(() => aplicar());
      this.observer.observe(host);
    });
  }
}

