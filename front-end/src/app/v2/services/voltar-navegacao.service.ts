import { Injectable, inject } from '@angular/core';
import { Location } from '@angular/common';
import { Router, NavigationEnd } from '@angular/router';
import { filter } from 'rxjs';

/**
 * Padroniza o comportamento do botão "Voltar" (aparência GOV.BR).
 *
 * - Quando houve navegação interna no Petrvs (SPA), usa history.back(), retornando à
 *   página anterior real do usuário.
 * - Quando a página foi a primeira carregada (entrada por link direto/referência
 *   externa), history.back() sairia do Petrvs; nesse caso navega para a URL de fallback
 *   informada pela página (tipicamente o passo anterior do breadcrumb).
 *
 * É provido no root (singleton) e conta as navegações internas desde o carregamento da
 * aplicação — assim o histórico interno é rastreado de forma confiável, independentemente
 * de quando cada página é instanciada.
 */
@Injectable({ providedIn: 'root' })
export class VoltarNavegacaoService {
  private readonly router = inject(Router);
  private readonly location = inject(Location);

  /** Navegações internas (SPA) concluídas desde o carregamento da aplicação. */
  private navegacoesInternas = 0;

  constructor() {
    this.router.events
      .pipe(filter(e => e instanceof NavigationEnd))
      .subscribe(() => this.navegacoesInternas++);
  }

  /** Há histórico interno seguro para history.back() (não sai do Petrvs). */
  private get temHistoricoInterno(): boolean {
    // A 1ª NavigationEnd é a página de entrada; >1 significa que o usuário
    // navegou dentro do app antes de chegar à tela atual.
    return this.navegacoesInternas > 1;
  }

  /**
   * Volta para a página anterior. Usa history.back() quando seguro (navegação interna);
   * caso contrário, navega para a URL de fallback (passo anterior da própria tela).
   */
  voltar(fallbackUrl: string): void {
    if (this.temHistoricoInterno) {
      this.location.back();
      return;
    }

    this.router.navigateByUrl(fallbackUrl);
  }
}
