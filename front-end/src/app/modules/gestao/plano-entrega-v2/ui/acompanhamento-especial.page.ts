import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { AcompanhamentoEspecialItem, PlanoEntregaApiClient } from '../infra/plano-entrega-api.client';

/**
 * #2461 RN46-A: Tela de Acompanhamento Especial — lista as Entregas que o
 * usuário logado marcou (visão individual). Permite abrir a Tela da Entrega e
 * desmarcar diretamente.
 */
@Component({
  selector: 'app-plano-entrega-v2-acompanhamento-especial-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, RouterLink, WebcomponentsAngularModule, BreadcrumbComponent],
  templateUrl: './acompanhamento-especial.page.html',
})
export class PlanoEntregaV2AcompanhamentoEspecialPage implements OnInit {
  private readonly api = inject(PlanoEntregaApiClient);

  readonly loading = signal(true);
  readonly erro = signal<string | null>(null);
  readonly itens = signal<AcompanhamentoEspecialItem[]>([]);

  private readonly situacaoLabels: Record<string, string> = {
    INCLUIDO: 'Incluída',
    EM_ANDAMENTO: 'Em andamento',
    PAUSADA: 'Pausada',
    FINALIZADA: 'Finalizada',
  };

  ngOnInit(): void {
    this.carregar();
  }

  situacaoLabel(situacao: string): string {
    return this.situacaoLabels[situacao] ?? situacao;
  }

  desmarcar(item: AcompanhamentoEspecialItem): void {
    this.api.toggleAcompanhamentoEspecial(item.plano_entrega_id, item.id).subscribe({
      next: () => this.itens.update(lista => lista.filter(i => i.id !== item.id)),
      error: () => this.erro.set('Não foi possível atualizar o Acompanhamento Especial.'),
    });
  }

  private carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.api.listarAcompanhamentoEspecial()
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: itens => this.itens.set(itens),
        error: () => this.erro.set('Não foi possível carregar o Acompanhamento Especial.'),
      });
  }
}
