import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { EntregaDetalhe, PlanoEntregaApiClient, PlanoEntregaEntregaResponse, RepeticaoUnidade } from '../infra/plano-entrega-api.client';

@Component({
  selector: 'app-plano-entrega-v2-entrega-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, RouterLink, WebcomponentsAngularModule, BreadcrumbComponent, EntregaDadosModalComponent],
  templateUrl: './entrega.page.html',
})
export class PlanoEntregaV2EntregaPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly breadcrumb = inject(BreadcrumbService);
  private readonly router = inject(Router);

  readonly planoEntregaId: string = this.route.snapshot.params['peId'] ?? this.route.snapshot.params['id'] ?? '';
  readonly entregaId: string = this.route.snapshot.params['entregaId'] ?? '';

  readonly loading = signal(true);
  readonly erro = signal<string | null>(null);
  readonly entrega = signal<EntregaDetalhe | null>(null);

  readonly dadosExpandido = signal(true);
  readonly organizacaoExpandido = signal(false);
  readonly modalAberto = signal(false);

  /** Percentual visual da barra de progresso, limitado a 100% (RN14). */
  readonly progressoVisual = computed(() => Math.min(this.entrega()?.percentual_alcance ?? 0, 100));

  /** Mapeia o detalhe carregado para o formato esperado pelo modal de dados (edição). */
  readonly entregaParaModal = computed<PlanoEntregaEntregaResponse | null>(() => {
    const e = this.entrega();
    if (!e) return null;

    return {
      id: e.id,
      plano_entrega_id: e.plano_entrega_id,
      descricao_entrega: e.nome,
      descricao: e.descricao ?? '',
      data_inicio: e.data_inicio ?? '',
      data_fim: e.data_fim ?? '',
      iniciar_automaticamente: e.iniciar_automaticamente,
      meta: { quantitativo: e.meta_valor },
      descricao_meta: e.descricao_meta ?? '',
      repeticao_ativa: e.repeticao_ativa,
      repeticao_valor: e.repeticao_valor,
      repeticao_unidade: (e.repeticao_unidade as RepeticaoUnidade | null),
      unidade_id: e.unidade_id ?? '',
      unidade: e.unidade_id
        ? { id: e.unidade_id, sigla: e.unidade_sigla ?? '', nome: e.unidade_nome ?? '' }
        : null,
      destinatario: e.destinatario ?? '',
    };
  });

  private readonly statusLabels: Record<string, string> = {
    INCLUIDO: 'Rascunho',
    AGUARDANDO_ASSINATURA: 'Aguardando Assinatura',
    ATIVO: 'Em Execução',
    CONCLUIDO: 'Concluído',
    AVALIADO: 'Avaliado',
    SUSPENSO: 'Suspenso',
    CANCELADO: 'Cancelado',
  };

  ngOnInit(): void {
    this.carregar();
  }

  voltar(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'consultar', this.planoEntregaId]);
  }

  statusLabel(status: string): string {
    return this.statusLabels[status] ?? status;
  }

  /** Rótulo da repetição da meta: "A cada N dia(s)/semana(s)/mês(es)". */
  repeticaoLabel(valor: number | null, unidade: string | null): string {
    if (!valor || !unidade) return '-';
    const plural = valor > 1;
    const unidades: Record<string, [string, string]> = {
      DIA: ['dia', 'dias'],
      SEMANA: ['semana', 'semanas'],
      MES: ['mês', 'meses'],
    };
    const par = unidades[unidade];
    const texto = par ? (plural ? par[1] : par[0]) : unidade.toLowerCase();
    return `A cada ${valor} ${texto}`;
  }

  iniciais(nome: string): string {
    const partes = nome.trim().split(/\s+/);
    if (partes.length === 1) return partes[0].substring(0, 2).toUpperCase();
    return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
  }

  /**
   * Normaliza a classe do ícone da etiqueta. Os dados misturam Bootstrap Icons
   * (`bi bi-*`) e Font Awesome (`fa-solid *`/`fas fa-*`). Se não houver prefixo
   * reconhecido, assume Font Awesome solid.
   */
  iconeEtiqueta(icon: string | undefined | null): string | null {
    if (!icon) return null;
    const normalizado = icon.trim();
    if (normalizado.includes('bi-') || normalizado.includes('fa-') || normalizado.startsWith('fas') || normalizado.startsWith('far')) {
      return normalizado;
    }
    return `fas fa-${normalizado}`;
  }

  toggleDados(): void {
    this.dadosExpandido.set(!this.dadosExpandido());
  }

  toggleOrganizacao(): void {
    this.organizacaoExpandido.set(!this.organizacaoExpandido());
  }

  editarDados(): void {
    this.modalAberto.set(true);
  }

  onEntregaSalva(): void {
    this.modalAberto.set(false);
    this.carregar();
  }

  fecharModal(): void {
    this.modalAberto.set(false);
  }

  private carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.api.getEntregaDetalhe(this.planoEntregaId, this.entregaId)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: entrega => {
          this.entrega.set(entrega);
          this.atualizarBreadcrumb(entrega);
        },
        error: () => this.erro.set('Não foi possível carregar a entrega.'),
      });
  }

  private atualizarBreadcrumb(entrega: EntregaDetalhe): void {
    const numero = entrega.plano_entrega_numero;
    this.breadcrumb.setDynamicParents([
      {
        label: numero != null ? `Plano de Entregas #${numero}` : 'Plano de Entregas',
        url: `/gestao/plano-entrega-v2/consultar/${this.planoEntregaId}`,
      },
    ]);
    this.breadcrumb.setLastLabel(`Entrega ${entrega.id}`);
  }
}
