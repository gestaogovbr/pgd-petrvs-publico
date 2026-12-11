import { Injectable, inject } from '@angular/core';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs/operators';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';

/** Chave (e prefixo das chaves por usuário) dos filtros da listagem de Planos de Trabalho. */
export const PLANO_TRABALHO_FILTROS_PREFIX = 'plano-trabalho-v2:filters';

/**
 * A listagem, o cadastro, a consulta, a edição, o TCR e os modais dessas telas
 * ficam sob estes caminhos. Qualquer outra rota encerra a sessão de filtros.
 */
const ROTAS_PLANO_TRABALHO = /^\/(gestao|avaliacao)\/plano-trabalho(-v2)?(\/|$)/;

export function urlMantemFiltrosPlanoTrabalho(url: string): boolean {
  const path = url.split(/[?#]/)[0];
  return ROTAS_PLANO_TRABALHO.test(path);
}

export function chaveFiltrosPlanoTrabalho(usuarioId?: string | null): string {
  return usuarioId ? `${PLANO_TRABALHO_FILTROS_PREFIX}:${usuarioId}` : PLANO_TRABALHO_FILTROS_PREFIX;
}

/**
 * Mantém os filtros enquanto a navegação permanece nas telas de Plano de Trabalho
 * e apaga o que foi guardado assim que o usuário abre qualquer outra tela.
 * O clique da home grava os filtros antes de entrar na listagem, então essa
 * entrada continua valendo.
 */
@Injectable({ providedIn: 'root' })
export class PlanoTrabalhoFiltrosSessaoService {
  private readonly router = inject(Router);
  private readonly storage = inject(FilterStorageService);

  constructor() {
    this.router.events.pipe(
      filter((event): event is NavigationEnd => event instanceof NavigationEnd)
    ).subscribe(event => this.encerrarSeSaiu(event.urlAfterRedirects));

    if (this.router.navigated) {
      this.encerrarSeSaiu(this.router.url);
    }
  }

  private encerrarSeSaiu(url: string): void {
    if (!urlMantemFiltrosPlanoTrabalho(url)) {
      this.storage.clearByPrefix(PLANO_TRABALHO_FILTROS_PREFIX);
    }
  }
}
