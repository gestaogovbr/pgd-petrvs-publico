import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute } from '@angular/router';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { PlanoEntregaEntregaResponse } from '../infra/plano-entrega-api.client';

@Component({
  selector: 'app-plano-entrega-v2-show-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule, BreadcrumbComponent, EntregaDadosModalComponent],
  template: `
    <div class="br-mainpanel">
      <app-breadcrumb />
      <div class="br-card mt-3">
        <div class="card-content">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Plano de Entregas — Visualização</h3>
            <div class="d-flex gap-2">
              <!-- TODO: botão temporário de teste do modo edição; remover ao criar a Tela da Entrega (RN02-II) -->
              @if (ultimaEntrega()) {
                <br-button emphasis="secondary" (click)="editarUltimaEntrega()">
                  <i class="fas fa-pen mr-1"></i> Editar última entrega (teste)
                </br-button>
              }
              <br-button emphasis="primary" (click)="abrirModalNovaEntrega()">
                <i class="fas fa-plus mr-1"></i> Nova Entrega
              </br-button>
            </div>
          </div>

          <p class="text-muted">Esta tela está em construção (WIP). Use o botão acima para cadastrar uma nova Entrega.</p>
        </div>
      </div>
    </div>

    <app-entrega-dados-modal
      [visivel]="modalAberto()"
      [planoEntregaId]="planoEntregaId"
      [entrega]="entregaParaEdicao()"
      (saved)="onEntregaSalva($event)"
      (modalClosed)="fecharModal()"
    />
  `,
})
export class PlanoEntregaV2ShowPage {
  private readonly route = inject(ActivatedRoute);

  readonly planoEntregaId: string = this.route.snapshot.params['id'] ?? '';
  readonly modalAberto = signal(false);
  readonly entregaParaEdicao = signal<PlanoEntregaEntregaResponse | null>(null);

  /** TODO: temporário para testar o modo edição; remover ao criar a Tela da Entrega (RN02-II) */
  readonly ultimaEntrega = signal<PlanoEntregaEntregaResponse | null>(null);

  abrirModalNovaEntrega(): void {
    this.entregaParaEdicao.set(null);
    this.modalAberto.set(true);
  }

  /** TODO: temporário para testar o modo edição */
  editarUltimaEntrega(): void {
    this.entregaParaEdicao.set(this.ultimaEntrega());
    this.modalAberto.set(true);
  }

  onEntregaSalva(entrega: PlanoEntregaEntregaResponse): void {
    this.modalAberto.set(false);
    this.ultimaEntrega.set(entrega);
    // TODO: Navegar para a Tela da Entrega (RN55-V) ou atualizar listagem
    console.log('Entrega salva:', entrega.id);
  }

  fecharModal(): void {
    this.modalAberto.set(false);
  }
}
