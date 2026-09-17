import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { PlanoEntregaApiClient, PlanoEntregaDetalhe, PlanoEntregaEntregaItem, PlanoEntregaEntregaResponse } from '../infra/plano-entrega-api.client';

@Component({
  selector: 'app-plano-entrega-v2-show-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, RouterLink, WebcomponentsAngularModule, BreadcrumbComponent, EntregaDadosModalComponent],
  templateUrl: './show.page.html',
})
export class PlanoEntregaV2ShowPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly router = inject(Router);

  readonly planoEntregaId: string = this.route.snapshot.params['id'] ?? '';

  readonly loading = signal(true);
  readonly erro = signal<string | null>(null);
  readonly detalhe = signal<PlanoEntregaDetalhe | null>(null);
  readonly entregas = signal<PlanoEntregaEntregaItem[]>([]);

  readonly modalAberto = signal(false);
  readonly entregaParaEdicao = signal<PlanoEntregaEntregaResponse | null>(null);

  private readonly statusLabels: Record<string, string> = {
    INCLUIDO: 'Rascunho',
    HOMOLOGANDO: 'Aguardando Homologação',
    ATIVO: 'Em Execução',
    CONCLUIDO: 'Concluído',
    AVALIADO: 'Avaliado',
    SUSPENSO: 'Suspenso',
    CANCELADO: 'Cancelado',
  };

  private readonly statusColors: Record<string, string> = {
    INCLUIDO: '#686868',
    HOMOLOGANDO: '#cac704',
    ATIVO: '#2a9c2a',
    CONCLUIDO: '#28128a',
    AVALIADO: '#1a6b5c',
    SUSPENSO: '#df8e32',
    CANCELADO: '#c92c2c',
  };

  ngOnInit(): void {
    this.carregar();
    this.carregarEntregas();
  }

  voltar(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2']);
  }

  statusLabel(status: string): string {
    return this.statusLabels[status] ?? status;
  }

  statusColor(status: string): string {
    return this.statusColors[status] ?? '#686868';
  }

  abrirModalNovaEntrega(): void {
    this.entregaParaEdicao.set(null);
    this.modalAberto.set(true);
  }

  onEntregaSalva(entrega: PlanoEntregaEntregaResponse): void {
    this.modalAberto.set(false);
    this.carregar();
    this.carregarEntregas();
  }

  fecharModal(): void {
    this.modalAberto.set(false);
  }

  private carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.api.getById(this.planoEntregaId)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: detalhe => this.detalhe.set(detalhe),
        error: () => this.erro.set('Não foi possível carregar o plano de entregas.'),
      });
  }

  private carregarEntregas(): void {
    this.api.listEntregas(this.planoEntregaId).subscribe({
      next: entregas => this.entregas.set(entregas),
      error: () => this.entregas.set([]),
    });
  }
}
