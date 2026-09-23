import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { PlanoEntregaApiClient, PlanoEntregaDetalhe, PlanoEntregaEntregaItem, PlanoEntregaEntregaResponse, PlanoEntregaHistoricoItem } from '../infra/plano-entrega-api.client';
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

  /** #2461 RN47-50 - ações por entrega */
  readonly menuEntregaAberto = signal<string | null>(null);
  readonly processandoEntrega = signal(false);
  readonly erroEntrega = signal<string | null>(null);
  readonly pausarEntregaId = signal<string | null>(null);
  readonly justificativaPausa = signal('');

  /** Índices das linhas do Histórico com a Especificação expandida (RN66/RN68). */
  readonly historicoExpandido = signal<Set<number>>(new Set());

  /** Bloco Histórico é carregado sob demanda (audits é volumoso): estado do bloco. */
  readonly historicoAberto = signal(false);
  readonly historicoCarregado = signal(false);
  readonly historicoCarregando = signal(false);
  readonly historicoErro = signal<string | null>(null);
  readonly historico = signal<PlanoEntregaHistoricoItem[]>([]);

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

  // --- #2461 RN43-50 Tabela de Entregas ---

  iniciais(nome: string): string {
    const p = (nome || '').trim().split(/\s+/);
    if (p.length === 1) return p[0].substring(0, 2).toUpperCase();
    return (p[0][0] + p[p.length - 1][0]).toUpperCase();
  }

  situacaoColor(situacao: string): string {
    switch (situacao) {
      case 'FINALIZADA': return '#168821';
      case 'PAUSADA': return '#e52207';
      case 'EM_ANDAMENTO': return '#155bcb';
      default: return '#686868';
    }
  }

  entregaPodeIniciar(e: PlanoEntregaEntregaItem): boolean { return e.situacao === 'INCLUIDO'; }
  entregaPodePausar(e: PlanoEntregaEntregaItem): boolean { return e.situacao === 'EM_ANDAMENTO'; }
  entregaPodeContinuar(e: PlanoEntregaEntregaItem): boolean { return e.situacao === 'PAUSADA'; }
  entregaPodeFinalizar(e: PlanoEntregaEntregaItem): boolean { return e.situacao === 'EM_ANDAMENTO' || e.situacao === 'PAUSADA'; }
  entregaPodeCancelarFinalizacao(e: PlanoEntregaEntregaItem): boolean { return e.situacao === 'FINALIZADA'; }

  toggleMenuEntrega(id: string): void {
    this.menuEntregaAberto.set(this.menuEntregaAberto() === id ? null : id);
  }

  historicoEstaExpandido(index: number): boolean {
    return this.historicoExpandido().has(index);
  }

  /** Abre/fecha o bloco Histórico; na primeira abertura, busca os dados (lazy). */
  toggleBlocoHistorico(): void {
    const abrindo = !this.historicoAberto();
    this.historicoAberto.set(abrindo);

    if (abrindo && !this.historicoCarregado() && !this.historicoCarregando()) {
      this.carregarHistorico();
    }
  }

  private carregarHistorico(): void {
    this.historicoCarregando.set(true);
    this.historicoErro.set(null);
    this.api.getHistorico(this.planoEntregaId)
      .pipe(finalize(() => this.historicoCarregando.set(false)))
      .subscribe({
        next: itens => {
          this.historico.set(itens);
          this.historicoCarregado.set(true);
        },
        error: () => this.historicoErro.set('Não foi possível carregar o histórico.'),
      });
  }

  toggleHistorico(index: number): void {
    const atual = new Set(this.historicoExpandido());
    atual.has(index) ? atual.delete(index) : atual.add(index);
    this.historicoExpandido.set(atual);
  }

  /**
   * Quebra a Especificação em linhas com rótulo (campo) e valor, para destacar o
   * campo em negrito. Cada linha tem o formato "Campo: anterior -> atual".
   */
  linhasEspecificacao(texto: string): { rotulo: string; valor: string }[] {
    if (!texto) {
      return [];
    }
    return texto.split('\n').map(linha => {
      const sep = linha.indexOf(': ');
      if (sep === -1) {
        return { rotulo: '', valor: linha };
      }
      return { rotulo: linha.slice(0, sep), valor: linha.slice(sep + 2) };
    });
  }

  /** Considera "grande" quando tem múltiplas linhas ou texto longo (RN68 com vários campos). */
  especificacaoEhLonga(texto: string): boolean {
    if (!texto) {
      return false;
    }
    return texto.includes('\n') || texto.length > 60;
  }

  editarEntrega(e: PlanoEntregaEntregaItem): void {
    this.menuEntregaAberto.set(null);
    this.router.navigate(['gestao', 'plano-entrega-v2', 'consultar', this.planoEntregaId, 'entrega', e.id]);
  }

  iniciarEntrega(e: PlanoEntregaEntregaItem): void {
    this.executarAcaoEntrega(this.api.iniciarEntrega(this.planoEntregaId, e.id));
  }

  continuarEntrega(e: PlanoEntregaEntregaItem): void {
    this.executarAcaoEntrega(this.api.continuarEntrega(this.planoEntregaId, e.id));
  }

  finalizarEntrega(e: PlanoEntregaEntregaItem): void {
    this.executarAcaoEntrega(this.api.finalizarEntrega(this.planoEntregaId, e.id));
  }

  cancelarFinalizacaoEntrega(e: PlanoEntregaEntregaItem): void {
    this.executarAcaoEntrega(this.api.cancelarFinalizacaoEntrega(this.planoEntregaId, e.id));
  }

  abrirPausarEntrega(e: PlanoEntregaEntregaItem): void {
    this.menuEntregaAberto.set(null);
    this.justificativaPausa.set('');
    this.pausarEntregaId.set(e.id);
  }

  fecharPausarEntrega(): void {
    this.pausarEntregaId.set(null);
  }

  onJustificativaPausa(event: any): void {
    this.justificativaPausa.set(event?.target?.value ?? event?.detail ?? '');
  }

  confirmarPausarEntrega(): void {
    const id = this.pausarEntregaId();
    const justificativa = this.justificativaPausa().trim();
    if (!id || !justificativa) return;
    this.pausarEntregaId.set(null);
    this.executarAcaoEntrega(this.api.pausarEntrega(this.planoEntregaId, id, justificativa));
  }

  private executarAcaoEntrega(obs: import('rxjs').Observable<void>): void {
    if (this.processandoEntrega()) return;
    this.menuEntregaAberto.set(null);
    this.processandoEntrega.set(true);
    this.erroEntrega.set(null);
    obs.pipe(finalize(() => this.processandoEntrega.set(false))).subscribe({
      next: () => { this.carregar(); this.carregarEntregas(); },
      error: () => this.erroEntrega.set('Não foi possível concluir a ação na Entrega. Verifique a situação atual.'),
    });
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
