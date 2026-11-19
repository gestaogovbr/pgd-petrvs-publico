import { ChangeDetectionStrategy, Component, DestroyRef, ElementRef, Injector, OnInit, afterNextRender, inject, signal, viewChild } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BrTableCustomEvent, TableActionClickDetail } from '@govbr-ds/webcomponents';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { VoltarNavegacaoService } from 'src/app/v2/services/voltar-navegacao.service';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { ContribuicoesModalComponent } from './components/contribuicoes-modal.component';
import { MetaValorPipe } from './meta-valor.pipe';
import { PlanoEntregaApiClient, PlanoEntregaDetalhe, PlanoEntregaEntregaItem, PlanoEntregaLegado, PlanoEntregaEntregaResponse, PlanoEntregaNotaAvaliacao } from '../infra/plano-entrega-api.client';
import { PlanoEntregaAcao, PlanoEntregaAcoesPolicy } from '../application/plano-entrega-acoes.policy';
import { mensagemAcao as mensagemAcaoDe } from '../application/plano-entrega-acoes.messages';
import { iconeEtiqueta } from '../application/etiqueta-icone';
import { AvatarIniciaisComponent } from './components/avatar-iniciais.component';
import { CollapseChevronComponent } from './components/collapse-chevron.component';
import { AcompanhamentoEspecialApiClient } from '../../acompanhamento-especial/infra/acompanhamento-especial-api.client';

/** Grupo de erros exibido no modal de ação: um título (ex.: a Entrega) e seus itens. */
interface ErroAcaoGrupo {
  titulo: string | null;
  itens: string[];
}

@Component({
  selector: 'app-plano-entrega-v2-show-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, RouterLink, WebcomponentsAngularModule, BreadcrumbComponent, EntregaDadosModalComponent, ContribuicoesModalComponent, MetaValorPipe, AvatarIniciaisComponent, CollapseChevronComponent],
  templateUrl: './show.page.html',
  styleUrls: ['./show.page.scss'],
})
export class PlanoEntregaV2ShowPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly injector = inject(Injector);
  private readonly destroyRef = inject(DestroyRef);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly router = inject(Router);
  private readonly voltarNav = inject(VoltarNavegacaoService);
  private readonly acompanhamentoApi = inject(AcompanhamentoEspecialApiClient);

  readonly planoEntregaId: string = this.route.snapshot.params['id'] ?? '';

  private readonly tabela = viewChild<string, ElementRef<HTMLBrTableElement>>('tabela', { read: ElementRef<HTMLBrTableElement> });

  /** Loading do detalhe do plano (getById). */
  readonly loading = signal(true);
  /** Loading exclusivo da tabela de Entregas (listEntregas). */
  readonly loadingEntregas = signal(true);
  readonly erro = signal<string | null>(null);
  readonly detalhe = signal<PlanoEntregaDetalhe | null>(null);
  readonly entregas = signal<PlanoEntregaEntregaItem[]>([]);

  /** Seção "Dados legado" (planos criados na v1): recolhida e carregada sob demanda na 1ª abertura. */
  readonly legadoExpandido = signal(false);
  readonly legado = signal<PlanoEntregaLegado | null>(null);
  readonly loadingLegado = signal(false);
  readonly erroLegado = signal<string | null>(null);

  /** Helper compartilhado com a Tela da Entrega. */
  readonly iconeEtiqueta = iconeEtiqueta;

  readonly modalAberto = signal(false);
  readonly entregaParaEdicao = signal<PlanoEntregaEntregaResponse | null>(null);

  /** #2461: estado do modal "Definir Contribuições dos Participantes". */
  readonly contribuicoesModalAberto = signal(false);

  /** Ação de ciclo de vida aguardando confirmação (null = sem modal). */
  readonly acaoPendente = signal<PlanoEntregaAcao | null>(null);
  readonly processandoAcao = signal(false);
  readonly erroAcao = signal<string | null>(null);

  /**
   * #2498: erros de integridade agrupados por Entrega, derivados do payload
   * estruturado `{"errors": { <id da Entrega>: [<mensagens>] }}` do back-end.
   * Renderizados como lista `<li>` no modal, sem parsing de string.
   */
  readonly erroAcaoGrupos = signal<ErroAcaoGrupo[]>([]);

  /** #2498 RN66: justificativa obrigatória no cancelamento da avaliação (ação cancelar-avaliacao). */
  readonly justificativaCancelamento = signal('');

  /** #2461 RN47-50 - ações por entrega */
  readonly processandoEntrega = signal(false);
  readonly erroEntrega = signal<string | null>(null);
  readonly pausarEntregaId = signal<string | null>(null);
  readonly justificativaPausa = signal('');

  /** RN70: entrega aguardando confirmação de exclusão (null = sem modal). */
  readonly excluirEntregaId = signal<string | null>(null);

  /** #2461 RN64/RN65 + #2498 RN57-62 - avaliação do PE (inline, modelo do PT). */
  readonly notasAvaliacao = signal<PlanoEntregaNotaAvaliacao[]>([]);
  readonly carregandoNotas = signal(false);
  readonly notaSelecionada = signal<string>('');
  readonly justificativaAvaliacao = signal('');
  readonly salvandoAvaliacao = signal(false);
  readonly erroAvaliacao = signal<string | null>(null);
  readonly confirmandoAvaliacao = signal(false);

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

  /** Agenda a reativação dos tooltips das ações depois que o br-table hidrata. */
  private reativarTooltipsDasAcoes(): void {
    if (this.destroyRef.destroyed) return;
    afterNextRender(() => { void this.sincronizarTooltipsDasAcoes(); }, { injector: this.injector });
  }

  /**
   * Os tooltips das ações vivem no shadow DOM de cada `br-table-action` e só abrem
   * no hover depois que `setTriggerElement` registra o gatilho (host da ação).
   */
  private async sincronizarTooltipsDasAcoes(): Promise<void> {
    if (this.destroyRef.destroyed) return;
    const tabela = this.tabela()?.nativeElement;
    if (!tabela) return;

    await tabela.componentOnReady();
    // A página pode ter sido destruída, ou a tabela recriada, nesse meio-tempo.
    if (this.destroyRef.destroyed || !tabela.isConnected || tabela !== this.tabela()?.nativeElement) return;

    const acoes = tabela.querySelectorAll<HTMLBrTableActionElement>('br-table-cell br-table-action');
    await Promise.all(Array.from(acoes).map(async acao => {
      await acao.componentOnReady();
      if (!acao.isConnected || this.destroyRef.destroyed) return;
      const tooltip = acao.shadowRoot?.querySelector<HTMLBrTooltipElement>('br-tooltip');
      if (!tooltip || !tooltip.isConnected) return;
      await tooltip.componentOnReady();
      if (!tooltip.isConnected || this.destroyRef.destroyed) return;
      await tooltip.setTriggerElement(acao);
    }));
  }

  toggleLegado(): void {
    const abrindo = !this.legadoExpandido();
    this.legadoExpandido.set(abrindo);
    if (abrindo && this.legado() === null && !this.loadingLegado()) {
      this.carregarLegado();
    }
  }

  private carregarLegado(): void {
    this.loadingLegado.set(true);
    this.erroLegado.set(null);
    this.api.getLegado(this.planoEntregaId)
      .pipe(finalize(() => this.loadingLegado.set(false)))
      .subscribe({
        next: legado => this.legado.set(legado),
        error: () => this.erroLegado.set('Não foi possível carregar os dados legado.'),
      });
  }

  voltar(): void {
    this.voltarNav.voltar('/gestao/plano-entrega-v2');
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

  /** RN29/37/47/52: tramitação exclusiva de chefia titular/substituta (delegado não). */
  private podeTramitar(): boolean {
    return this.detalhe()?.permissoes.pode_tramitar ?? false;
  }

  private podeHomologarAvaliar(): boolean {
    return this.detalhe()?.permissoes.pode_homologar_avaliar ?? false;
  }

  private podeCancelarAvaliacaoPerm(): boolean {
    return this.detalhe()?.permissoes.pode_cancelar_avaliacao ?? false;
  }

  podeEditar(): boolean { return PlanoEntregaAcoesPolicy.podeEditar(this.status(), this.podeGerir()); }
  /** RN25: botão Definir Contribuições — chefia ou participante, em Rascunho/Em execução. */
  podeDefinirContribuicoes(): boolean { return PlanoEntregaAcoesPolicy.podeDefinirContribuicoes(this.status(), this.detalhe()?.permissoes.pode_definir_contribuicoes ?? false); }
  podeExcluir(): boolean { return PlanoEntregaAcoesPolicy.podeExcluir(this.status(), this.podeGerir()); }
  podeIncluirEntrega(): boolean { return PlanoEntregaAcoesPolicy.podeIncluirEntrega(this.status(), this.podeGerir()); }
  podeEnviarHomologacao(): boolean { return PlanoEntregaAcoesPolicy.podeEnviarHomologacao(this.status(), this.podeTramitar()); }
  podeCancelarHomologacao(): boolean { return PlanoEntregaAcoesPolicy.podeCancelarHomologacao(this.status(), this.podeTramitar()); }
  podeHomologar(): boolean { return PlanoEntregaAcoesPolicy.podeHomologar(this.status(), this.podeHomologarAvaliar()); }
  podeAvaliar(): boolean { return PlanoEntregaAcoesPolicy.podeAvaliar(this.status(), this.podeHomologarAvaliar()); }
  podeEnviarAvaliacao(): boolean { return PlanoEntregaAcoesPolicy.podeEnviarAvaliacao(this.status(), this.podeTramitar()); }
  podeCancelarEnvioAvaliacao(): boolean { return PlanoEntregaAcoesPolicy.podeCancelarEnvioAvaliacao(this.status(), this.podeTramitar()); }
  podeCancelarAvaliacao(): boolean { return PlanoEntregaAcoesPolicy.podeCancelarAvaliacao(this.status(), this.podeCancelarAvaliacaoPerm()); }
  podeArquivar(): boolean { return PlanoEntregaAcoesPolicy.podeArquivar(this.status(), this.arquivado(), this.podeGerir()); }
  podeDesarquivar(): boolean { return PlanoEntregaAcoesPolicy.podeDesarquivar(this.arquivado(), this.podeGerir()); }

  /**
   * Preenchimento (%) da barra de progresso da meta: avanço de `progresso_inicio`
   * até `valor_atingido` relativo ao intervalo [progresso_inicio, meta]. Limitado a 0–100%.
   */
  preenchimentoBarra(e: PlanoEntregaEntregaItem): number {
    const intervalo = e.meta_valor - e.progresso_inicio;
    if (intervalo <= 0) return 0;
    const avanco = e.valor_atingido - e.progresso_inicio;
    return Math.min(Math.max((avanco / intervalo) * 100, 0), 100);
  }

  // --- Ordenação (br-table, sort-strategy="local") ---

  /** Sentinelas de ordenação para valores ausentes: sempre no fim da ordem asc. */
  private static readonly SORT_VAZIO_TEXTO = '\uffff';
  private static readonly SORT_VAZIO_DATA = Number.MAX_SAFE_INTEGER;

  /**
   * Valor de ordenação da coluna "Entrega": nome normalizado para minúsculas, sem
   * acentos, para coincidir com a collation do back-end (utf8mb4_unicode_ci, que é
   * insensível a caixa e a acentos na comparação).
   */
  sortValueNome(e: PlanoEntregaEntregaItem): string {
    const nome = (e.nome ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    return nome || PlanoEntregaV2ShowPage.SORT_VAZIO_TEXTO;
  }

  /**
   * Valor de ordenação da coluna "Execução prevista para": timestamp numérico da data
   * de início (o texto dd/MM/yyyy ordenaria como string). Entregas sem data vão
   * sempre para o mesmo extremo da ordem crescente.
   */
  sortValueData(e: PlanoEntregaEntregaItem): number {
    const timestamp = e.data_inicio ? new Date(e.data_inicio).getTime() : NaN;
    return Number.isFinite(timestamp) ? timestamp : PlanoEntregaV2ShowPage.SORT_VAZIO_DATA;
  }

  /** Paleta/ícones de fallback quando a nota não traz cor/ícone (espelha a avaliação do PT). */
  private readonly notaPalette = ['#c0392b', '#e67e22', '#27ae60', '#1589c0', '#1351b4'];
  private readonly notaIcones = ['fa-frown', 'fa-frown', 'fa-smile', 'fa-smile', 'fa-smile'];

  notaCor(index: number, total: number): string {
    const daNota = this.notasAvaliacao()[index]?.cor;
    if (daNota) { return daNota; }
    if (total <= 1) { return this.notaPalette[2]; }
    const step = (this.notaPalette.length - 1) / (total - 1);
    return this.notaPalette[Math.round(index * step)];
  }

  notaIcone(index: number, total: number): string {
    if (total <= 1) { return this.notaIcones[2]; }
    const step = (this.notaIcones.length - 1) / (total - 1);
    return this.notaIcones[Math.round(index * step)];
  }

  /** True quando a nota selecionada exige justificativa: apenas descumprimento —
   * nota que não aprova (Art. 22, IV da IN). */
  notaExigeJustificativa(): boolean {
    const nota = this.notasAvaliacao().find(n => n.id === this.notaSelecionada());
    if (!nota) { return false; }
    return !nota.aprova;
  }

  private podeSalvarAvaliacao(): boolean {
    return !!this.notaSelecionada() && (!this.notaExigeJustificativa() || !!this.justificativaAvaliacao().trim());
  }

  selecionarNota(id: string): void {
    this.notaSelecionada.set(id);
    this.erroAvaliacao.set(null);
  }

  onJustificativaAvaliacao(event: Event): void {
    this.justificativaAvaliacao.set((event.target as HTMLTextAreaElement).value ?? '');
  }

  /** Carrega as notas quando o bloco de avaliação fica disponível (uma vez). */
  garantirNotasAvaliacao(): void {
    if (this.notasAvaliacao().length > 0 || this.carregandoNotas()) {
      return;
    }
    this.carregandoNotas.set(true);
    this.api.getNotasAvaliacao(this.planoEntregaId)
      .pipe(finalize(() => this.carregandoNotas.set(false)))
      .subscribe({
        next: notas => this.notasAvaliacao.set(notas),
        error: () => this.erroAvaliacao.set('Não foi possível carregar as notas de avaliação.'),
      });
  }

  /** #2498 RN61: abre a confirmação com a nota escolhida antes de submeter. */
  solicitarAvaliacao(): void {
    if (!this.podeSalvarAvaliacao()) {
      if (this.notaExigeJustificativa()) {
        this.erroAvaliacao.set('A justificativa é obrigatória para esta nota.');
      }
      return;
    }
    this.confirmandoAvaliacao.set(true);
  }

  cancelarConfirmacaoAvaliacao(): void {
    this.confirmandoAvaliacao.set(false);
  }

  /** Texto da nota selecionada (para a mensagem de confirmação RN61). */
  notaSelecionadaLabel(): string {
    return this.notasAvaliacao().find(n => n.id === this.notaSelecionada())?.nota ?? '';
  }

  confirmarAvaliacao(): void {
    if (this.salvandoAvaliacao() || !this.podeSalvarAvaliacao()) return;
    this.salvandoAvaliacao.set(true);
    this.erroAvaliacao.set(null);
    this.api.avaliar(this.planoEntregaId, this.notaSelecionada(), this.justificativaAvaliacao().trim() || null)
      .pipe(finalize(() => this.salvandoAvaliacao.set(false)))
      .subscribe({
        next: () => {
          this.confirmandoAvaliacao.set(false);
          this.carregar();
        },
        error: () => {
          this.confirmandoAvaliacao.set(false);
          this.erroAvaliacao.set('Não foi possível registrar a avaliação.');
        },
      });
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

  // --- #2461 Contribuições dos Participantes ---

  abrirContribuicoes(): void {
    this.contribuicoesModalAberto.set(true);
  }

  fecharContribuicoes(): void {
    this.contribuicoesModalAberto.set(false);
  }

  onContribuicoesSalvas(): void {
    this.contribuicoesModalAberto.set(false);
  }

  // --- Ações de ciclo de vida ---

  editar(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'editar', this.planoEntregaId]);
  }

  /** #2498 RN81/RN82: Clonar disponível na Tela Específica para quem tem gestão. */
  podeClonar(): boolean {
    return this.podeGerir() && this.status() !== 'CANCELADO';
  }

  clonar(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'novo'], { queryParams: { clone_de: this.planoEntregaId } });
  }

  solicitarAcao(acao: PlanoEntregaAcao): void {
    this.erroAcao.set(null);
    this.erroAcaoGrupos.set([]);
    this.justificativaCancelamento.set('');
    this.acaoPendente.set(acao);
  }

  cancelarAcao(): void {
    this.acaoPendente.set(null);
    this.justificativaCancelamento.set('');
  }

  mensagemAcao(): string {
    const acao = this.acaoPendente();
    if (!acao) return '';
    return mensagemAcaoDe(acao, { dispensadoHomologacao: this.dispensadoDeHomologacao() });
  }

  /** #2498 RN34: unidade executora imediatamente subordinada à unidade máxima do órgão. */
  private dispensadoDeHomologacao(): boolean {
    return this.detalhe()?.dispensado_homologacao ?? false;
  }

  /** #2498 RN66: apenas o cancelamento da avaliação exige justificativa. */
  acaoExigeJustificativa(): boolean {
    return this.acaoPendente() === 'cancelar-avaliacao';
  }

  onJustificativaCancelamento(event: Event): void {
    this.justificativaCancelamento.set((event.target as HTMLTextAreaElement).value ?? '');
  }

  confirmarAcao(): void {
    const acao = this.acaoPendente();
    if (!acao) return;

    if (this.acaoExigeJustificativa() && !this.justificativaCancelamento().trim()) {
      this.erroAcao.set('A justificativa é obrigatória para cancelar a avaliação.');
      this.erroAcaoGrupos.set([]);
      return;
    }

    this.processandoAcao.set(true);
    this.erroAcao.set(null);
    this.erroAcaoGrupos.set([]);

    const chamada = this.chamadaAcao(acao);
    chamada.pipe(finalize(() => this.processandoAcao.set(false))).subscribe({
      next: () => {
        this.acaoPendente.set(null);
        this.justificativaCancelamento.set('');
        if (acao === 'excluir') {
          this.router.navigate(['gestao', 'plano-entrega-v2']);
          return;
        }
        this.carregar();
        this.carregarEntregas();
      },
      error: (err) => this.aplicarErroAcao(err, 'Não foi possível concluir a ação. Verifique se você tem permissão e se o plano atende aos requisitos.'),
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
      case 'cancelar-envio-avaliacao': return this.api.cancelarEnvioAvaliacao(id);
      case 'cancelar-avaliacao': return this.api.cancelarAvaliacao(id, this.justificativaCancelamento().trim());
      case 'arquivar': return this.api.arquivar(id);
      default: return this.api.desarquivar(id);
    }
  }

  /**
   * Aplica a mensagem de erro da ação e, quando o back-end devolve o payload
   * estruturado `{"errors": { <id da Entrega>: [<mensagens>] }}`, converte-o em
   * grupos rotulados com o nome da Entrega para renderizar como lista no modal.
   */
  private aplicarErroAcao(err: unknown, fallback: string): void {
    const payload = (err as { error?: { error?: string; message?: string; errors?: Record<string, string[]> } })?.error;
    const mensagem = payload?.error ?? payload?.message ?? fallback;
    const errors = payload?.errors ?? {};

    this.erroAcao.set(mensagem);
    this.erroAcaoGrupos.set(
      Object.entries(errors).map(([entregaId, itens]) => ({
        titulo: `${this.nomeEntrega(entregaId)}:`,
        itens: Array.isArray(itens) ? itens : [],
      })),
    );
  }

  /** Nome da Entrega pelo id (a chave dos erros estruturados do back-end); usa o id quando não localizada. */
  private nomeEntrega(entregaId: string): string {
    return this.entregas().find((entrega) => entrega.id === entregaId)?.nome ?? entregaId;
  }

  /** Extrai a mensagem específica retornada pelo backend ({ error } | { message }); usa o fallback quando ausente. */
  private mensagemErro(err: unknown, fallback: string): string {
    const payload = (err as { error?: { error?: string; message?: string } })?.error;
    return payload?.error ?? payload?.message ?? fallback;
  }

  // --- #2461 RN43-50 Tabela de Entregas ---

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

  /**
   * Excluir disponível quando a Entrega está Incluída, Em andamento ou Pausada.
   * Para Em andamento e Pausada, o back-end ainda valida a ausência de contribuição
   * em Plano de Trabalho e rejeita a exclusão quando houver.
   */
  entregaPodeExcluir(e: PlanoEntregaEntregaItem): boolean { return ['INCLUIDO', 'EM_ANDAMENTO', 'PAUSADA'].includes(e.situacao); }

  /**
   * Ação disparada por `br-table-action` (clique direto ou item do menu automático
   * de ações excedentes). A entrega é resolvida pelo atributo `data-entrega-id` da
   * linha do DOM em `rowIndex`, e não pela posição na signal `entregas()`: depois de
   * o usuário ordenar a tabela, o índice da linha exibida não corresponde mais à
   * ordem original devolvida pelo back-end.
   */
  onAcaoLinha(event: BrTableCustomEvent<TableActionClickDetail>): void {
    const entrega = this.entregaDaLinha(event);
    if (!entrega) return;

    switch (event.detail?.label) {
      case 'Editar': this.editarEntrega(entrega); break;
      case 'Iniciar': this.iniciarEntrega(entrega); break;
      case 'Pausar': this.abrirPausarEntrega(entrega); break;
      case 'Continuar': this.continuarEntrega(entrega); break;
      case 'Finalizar': this.finalizarEntrega(entrega); break;
      case 'Cancelar finalização': this.cancelarFinalizacaoEntrega(entrega); break;
      case 'Excluir': this.abrirExcluirEntrega(entrega); break;
      default: break;
    }
  }

  /** Resolve a entrega da linha exibida em `rowIndex` pelo `data-entrega-id`. */
  private entregaDaLinha(event: BrTableCustomEvent<TableActionClickDetail>): PlanoEntregaEntregaItem | undefined {
    const rowIndex = event.detail?.rowIndex;
    if (rowIndex === undefined || rowIndex < 0) return undefined;

    // O evento é composto (atravessa o shadow DOM); o caminho traz a ação de origem.
    const origem = (event.composedPath?.()[0] ?? event.target) as Element | null;
    const tabela = origem?.closest?.('br-table') ?? null;
    if (!tabela) return undefined;

    // `rowIndex` conta apenas as linhas do corpo: as linhas do cabeçalho (e as
    // colunas geradas de seleção/expansão) não entram na conta. Filtrar pelo
    // `br-table-body` mantém o índice alinhado com o que o componente informa.
    const linhas = tabela.querySelectorAll('br-table-body br-table-row');
    const id = linhas[rowIndex]?.getAttribute('data-entrega-id');
    if (!id) return undefined;

    return this.entregas().find(e => e.id === id);
  }

  /** #2513 RN45/RN46: marca/desmarca a Entrega para Acompanhamento Especial (individual). */
  toggleAcompanhamentoEspecial(e: PlanoEntregaEntregaItem): void {
    const novoEstado = !e.acompanhamento_especial;

    // Atualização otimista; reverte em caso de erro.
    this.aplicarMarcacao(e.id, novoEstado);

    const req = novoEstado
      ? this.acompanhamentoApi.marcar(e.id)
      : this.acompanhamentoApi.desmarcar(e.id);

    req.subscribe({
      error: () => this.aplicarMarcacao(e.id, !novoEstado),
    });
  }

  private aplicarMarcacao(entregaId: string, marcada: boolean): void {
    this.entregas.update(lista =>
      lista.map(item => item.id === entregaId ? { ...item, acompanhamento_especial: marcada } : item));
  }

  editarEntrega(e: PlanoEntregaEntregaItem): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'consultar', this.planoEntregaId, 'entrega', e.id], { queryParams: { editar: 1 } });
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

  // --- RN66-RN72 Exclusão da Entrega ---

  abrirExcluirEntrega(e: PlanoEntregaEntregaItem): void {
    this.erroEntrega.set(null);
    this.excluirEntregaId.set(e.id);
  }

  fecharExcluirEntrega(): void {
    this.excluirEntregaId.set(null);
  }

  confirmarExcluirEntrega(): void {
    const id = this.excluirEntregaId();
    if (!id || this.processandoEntrega()) return;
    this.processandoEntrega.set(true);
    this.erroEntrega.set(null);
    this.api.excluirEntrega(this.planoEntregaId, id)
      .pipe(finalize(() => this.processandoEntrega.set(false)))
      .subscribe({
        next: () => {
          this.excluirEntregaId.set(null);
          this.carregar();
          this.carregarEntregas();
        },
        error: (err) => this.erroEntrega.set(this.mensagemErro(err, 'Não foi possível excluir a Entrega. Verifique se ela está na situação Incluída, Em andamento ou Pausada e se não possui contribuições em Planos de Trabalho.')),
      });
  }

  private executarAcaoEntrega(obs: import('rxjs').Observable<void>): void {
    if (this.processandoEntrega()) return;
    this.processandoEntrega.set(true);
    this.erroEntrega.set(null);
    obs.pipe(finalize(() => this.processandoEntrega.set(false))).subscribe({
      next: () => { this.carregar(); this.carregarEntregas(); },
      error: (err) => this.erroEntrega.set(this.mensagemErro(err, 'Não foi possível concluir a ação na Entrega. Verifique a situação atual.')),
    });
  }

  private carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.api.getById(this.planoEntregaId)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: detalhe => {
          this.detalhe.set(detalhe);
          if (this.podeAvaliar()) {
            this.garantirNotasAvaliacao();
          }
        },
        error: () => this.erro.set('Não foi possível carregar o plano de entregas.'),
      });
  }

  private carregarEntregas(): void {
    this.loadingEntregas.set(true);
    this.api.listEntregas(this.planoEntregaId)
      .pipe(finalize(() => this.loadingEntregas.set(false)))
      .subscribe({
        next: entregas => {
          this.entregas.set(entregas);
          this.carregarMarcacoesAcompanhamento(entregas);
          // As linhas só entram no DOM depois da resposta: reativa os tooltips a cada carga.
          this.reativarTooltipsDasAcoes();
        },
        error: () => this.entregas.set([]),
      });
  }

  /** #2513: marca na estrela as Entregas já incluídas no Acompanhamento Especial do usuário. */
  private carregarMarcacoesAcompanhamento(entregas: PlanoEntregaEntregaItem[]): void {
    const ids = entregas.map(e => e.id);
    if (ids.length === 0) return;

    this.acompanhamentoApi.marcacoes(ids).subscribe({
      next: marcadas => {
        const marcadasSet = new Set(marcadas);
        this.entregas.update(lista =>
          lista.map(item => ({ ...item, acompanhamento_especial: marcadasSet.has(item.id) })));
      },
      error: () => { },
    });
  }
}
