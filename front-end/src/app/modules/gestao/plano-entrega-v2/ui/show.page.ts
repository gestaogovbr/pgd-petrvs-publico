import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { PlanoEntregaApiClient, PlanoEntregaDetalhe, PlanoEntregaEntregaItem, PlanoEntregaEntregaResponse } from '../infra/plano-entrega-api.client';
import { PlanoEntregaAcao, PlanoEntregaAcoesPolicy } from '../application/plano-entrega-acoes.policy';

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

  /** Ação de ciclo de vida aguardando confirmação (null = sem modal). */
  readonly acaoPendente = signal<PlanoEntregaAcao | null>(null);
  readonly processandoAcao = signal(false);
  readonly erroAcao = signal<string | null>(null);

  /** Mensagens de confirmação por ação (ciclo-de-vida.md). */
  private readonly mensagensAcao: Record<PlanoEntregaAcao, string> = {
    'editar': '',
    'excluir': 'Ao excluir este Plano de Entregas, ele será removido definitivamente do sistema. Essa ação é irreversível. Deseja confirmar?',
    'enviar-homologacao': 'O Plano de Entregas será encaminhado para apreciação do nível hierárquico superior e não poderá mais ser excluído. Deseja confirmar?',
    'cancelar-homologacao': 'O Plano de Entregas retornará à etapa de planejamento e será necessário novo encaminhamento à apreciação do nível hierárquico superior. Deseja confirmar?',
    'homologar': 'O Plano de Entregas passará à fase de execução e ficará disponível para vinculação de Planos de Trabalho. Deseja confirmar?',
    'enviar-avaliacao': 'O Plano de Entregas será encaminhado para avaliação do nível hierárquico superior. Após o envio, não será possível realizar alterações. Deseja confirmar?',
    'cancelar-avaliacao': 'O Plano de Entregas retornará à fase de execução, permitindo a realização de novos ajustes. Será necessário novo encaminhamento para avaliação. Deseja confirmar?',
    'arquivar': 'Ao arquivar este Plano de Entregas, ele deixará de ser apresentado nas consultas padrão, ficando disponível quando incluída a consulta de Planos de Entregas arquivados. Deseja confirmar?',
    'desarquivar': 'Ao desarquivar este Plano de Entregas, ele voltará a ser apresentado normalmente nas consultas do sistema. Deseja confirmar?',
  };

  private readonly statusLabels: Record<string, string> = {
    INCLUIDO: 'Rascunho',
    HOMOLOGANDO: 'Aguardando Homologação',
    ATIVO: 'Em Execução',
    CONCLUIDO: 'Aguardando Avaliação',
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

  private arquivado(): boolean {
    return this.detalhe()?.plano.data_arquivamento != null;
  }

  private status(): string {
    return this.detalhe()?.plano.status ?? '';
  }

  private podeGerir(): boolean {
    return this.detalhe()?.permissoes.pode_gerir ?? false;
  }

  private podeHomologarAvaliar(): boolean {
    return this.detalhe()?.permissoes.pode_homologar_avaliar ?? false;
  }

  podeEditar(): boolean { return PlanoEntregaAcoesPolicy.podeEditar(this.status(), this.podeGerir()); }
  podeExcluir(): boolean { return PlanoEntregaAcoesPolicy.podeExcluir(this.status(), this.podeGerir()); }
  podeEnviarHomologacao(): boolean { return PlanoEntregaAcoesPolicy.podeEnviarHomologacao(this.status(), this.podeGerir()); }
  podeCancelarHomologacao(): boolean { return PlanoEntregaAcoesPolicy.podeCancelarHomologacao(this.status(), this.podeGerir()); }
  podeHomologar(): boolean { return PlanoEntregaAcoesPolicy.podeHomologar(this.status(), this.podeHomologarAvaliar()); }
  podeEnviarAvaliacao(): boolean { return PlanoEntregaAcoesPolicy.podeEnviarAvaliacao(this.status(), this.podeGerir()); }
  podeCancelarAvaliacao(): boolean { return PlanoEntregaAcoesPolicy.podeCancelarAvaliacao(this.status(), this.podeGerir()); }
  podeArquivar(): boolean { return PlanoEntregaAcoesPolicy.podeArquivar(this.status(), this.arquivado(), this.podeGerir()); }
  podeDesarquivar(): boolean { return PlanoEntregaAcoesPolicy.podeDesarquivar(this.arquivado(), this.podeGerir()); }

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

  // --- Ações de ciclo de vida ---

  editar(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'editar', this.planoEntregaId]);
  }

  solicitarAcao(acao: PlanoEntregaAcao): void {
    this.erroAcao.set(null);
    this.acaoPendente.set(acao);
  }

  cancelarAcao(): void {
    this.acaoPendente.set(null);
  }

  mensagemAcao(): string {
    const acao = this.acaoPendente();
    return acao ? this.mensagensAcao[acao] : '';
  }

  confirmarAcao(): void {
    const acao = this.acaoPendente();
    if (!acao) return;

    this.processandoAcao.set(true);
    this.erroAcao.set(null);

    const chamada = this.chamadaAcao(acao);
    chamada.pipe(finalize(() => this.processandoAcao.set(false))).subscribe({
      next: () => {
        this.acaoPendente.set(null);
        if (acao === 'excluir') {
          this.router.navigate(['gestao', 'plano-entrega-v2']);
          return;
        }
        this.carregar();
        this.carregarEntregas();
      },
      error: () => this.erroAcao.set('Não foi possível concluir a ação. Verifique se você tem permissão e se o plano atende aos requisitos.'),
    });
  }

  private chamadaAcao(acao: PlanoEntregaAcao) {
    const id = this.planoEntregaId;
    switch (acao) {
      case 'excluir': return this.api.excluir(id);
      case 'enviar-homologacao': return this.api.enviarHomologacao(id);
      case 'cancelar-homologacao': return this.api.cancelarHomologacao(id);
      case 'homologar': return this.api.homologar(id);
      case 'enviar-avaliacao': return this.api.enviarAvaliacao(id);
      case 'cancelar-avaliacao': return this.api.cancelarAvaliacao(id);
      case 'arquivar': return this.api.arquivar(id);
      default: return this.api.desarquivar(id);
    }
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
