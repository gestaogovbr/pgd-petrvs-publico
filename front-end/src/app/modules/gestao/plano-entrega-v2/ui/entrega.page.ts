import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Subject, debounceTime, distinctUntilChanged, finalize } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { EntregaDetalhe, ElegivelPontoFocal, PlanoEntregaApiClient, PlanoEntregaEntregaResponse, RepeticaoUnidade } from '../infra/plano-entrega-api.client';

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

  /** #2431 RN39/RN40 - gerenciamento do Ponto Focal no bloco Organização */
  readonly pontosFocais = signal<ElegivelPontoFocal[]>([]);
  /** Paginação por scroll (infinite scroll) do br-select de elegíveis. */
  private readonly pontoFocalPerPage = 20;
  private pontoFocalPage = 1;
  private pontoFocalTotal = 0;
  private carregandoMaisPontosFocais = false;
  private scrollListenerLigado = false;
  /** Termo de busca remota (server-side) digitado no br-select. */
  private readonly pontoFocalSearch = signal('');
  private readonly pontoFocalSearch$ = new Subject<string>();
  readonly pontoFocalSelecionado = signal<string>('');
  /** Nome do ponto focal atualmente selecionado (preserva o rótulo mesmo fora da página/busca atual). */
  readonly pontoFocalSelecionadoNome = signal<string>('');
  readonly salvandoPontoFocal = signal(false);
  readonly erroPontoFocal = signal<string | null>(null);
  readonly carregandoPontosFocais = signal(false);
  /** Marca a 1a carga concluída: depois disso o select permanece montado (busca/paginação atualizam as opções sem desmontá-lo). */
  readonly pontoFocalInicializado = signal(false);

  /** Unidade para a qual a lista de elegíveis foi carregada (RN40 depende da unidade da entrega). */
  private readonly unidadeElegiveisCarregada = signal<string | null>(null);

  /** Options do br-select de Ponto Focal (opção vazia + elegíveis), com `selected` na atual. */
  readonly pontoFocalOptions = computed(() => {
    const atual = this.pontoFocalSelecionado();
    const lista = this.pontosFocais();
    const opcoes = lista.map(u => ({ value: u.id, label: u.nome, selected: u.id === atual }));

    // Em busca/paginação remota, o selecionado pode não estar na página atual:
    // preserva o rótulo incluindo-o explicitamente (somente se tivermos o nome,
    // para não renderizar uma linha em branco).
    const nomeAtual = this.pontoFocalSelecionadoNome();
    if (atual && nomeAtual && !lista.some(u => u.id === atual)) {
      opcoes.unshift({ value: atual, label: nomeAtual, selected: true });
    }

    // A opção "Nenhum" (limpar seleção) fica sempre disponível.
    return [{ value: '', label: 'Nenhum', selected: atual === '' }, ...opcoes];
  });

  /** Percentual visual da barra de progresso, limitado a 100% (RN14). */
  readonly progressoVisual = computed(() => Math.min(this.entrega()?.percentual_alcance ?? 0, 100));

  /** #2499 - guards das ações do ciclo de vida da entrega, por situação principal. */
  readonly podeIniciar = computed(() => this.entrega()?.situacao === 'INCLUIDO');
  readonly podePausar = computed(() => this.entrega()?.situacao === 'EM_ANDAMENTO');
  readonly podeContinuar = computed(() => this.entrega()?.situacao === 'PAUSADA');
  readonly podeFinalizar = computed(() => ['EM_ANDAMENTO', 'PAUSADA'].includes(this.entrega()?.situacao ?? ''));
  readonly podeCancelarFinalizacao = computed(() => this.entrega()?.situacao === 'FINALIZADA');

  readonly salvandoAcao = signal(false);
  readonly erroAcao = signal<string | null>(null);
  readonly pausarModalAberto = signal(false);
  readonly justificativaPausa = signal('');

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

  constructor() {
    // #2461: busca remota do br-select com debounce (o componente delega debounce
    // e transporte à aplicação). Cada termo reinicia a paginação a partir da pág. 1.
    this.pontoFocalSearch$
      .pipe(debounceTime(600), distinctUntilChanged(), takeUntilDestroyed())
      .subscribe(termo => {
        this.pontoFocalSearch.set(termo);
        this.carregarElegiveisPontoFocal();
      });
  }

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
    const abrindo = !this.organizacaoExpandido();
    this.organizacaoExpandido.set(abrindo);
    if (abrindo) {
      this.sincronizarElegiveisPontoFocal();
    }
  }

  onPontoFocalSelected(event: any): void {
    const id: string = event?.detail ?? event?.target?.value ?? event ?? '';
    this.pontoFocalSelecionado.set(id);
    const escolhido = this.pontosFocais().find(u => u.id === id);
    this.pontoFocalSelecionadoNome.set(escolhido?.nome ?? '');
  }

  /** #2431 RN39/RN40 - salva o Ponto Focal via endpoint dedicado e recarrega a entrega. */
  salvarPontoFocal(): void {
    if (this.salvandoPontoFocal()) return;
    this.salvandoPontoFocal.set(true);
    this.erroPontoFocal.set(null);

    const id = this.pontoFocalSelecionado() || null;
    this.api.definirPontoFocal(this.planoEntregaId, this.entregaId, id)
      .pipe(finalize(() => this.salvandoPontoFocal.set(false)))
      .subscribe({
        next: () => this.carregar(),
        error: () => this.erroPontoFocal.set('Não foi possível salvar o Ponto Focal. Verifique se o servidor está lotado, vinculado ou é delegado da unidade.'),
      });
  }

  /**
   * #2431 RN39/RN40: carrega a 1a pagina de elegiveis a Ponto Focal. As paginas
   * seguintes sao anexadas via infinite scroll no br-select (ver onScrollListaPontoFocal).
   */
  private carregarElegiveisPontoFocal(): void {
    const unidadeId = this.entrega()?.unidade_id ?? null;
    this.pontoFocalPage = 1;
    // O loading só aparece na 1a carga (antes de o select existir). Buscas e
    // paginação NÃO desmontam o select — apenas atualizam as opções — para não
    // perder o texto digitado e o dropdown aberto.
    if (!this.pontoFocalInicializado()) {
      this.carregandoPontosFocais.set(true);
    }
    this.api.elegiveisPontoFocal(this.planoEntregaId, this.entregaId, this.pontoFocalSearch() || undefined, 1, this.pontoFocalPerPage)
      .pipe(finalize(() => {
        this.carregandoPontosFocais.set(false);
        this.pontoFocalInicializado.set(true);
      }))
      .subscribe({
        next: (res) => {
          this.pontosFocais.set(res.items);
          this.pontoFocalTotal = res.total;
          this.unidadeElegiveisCarregada.set(unidadeId);
        },
        error: () => {
          this.pontosFocais.set([]);
          this.pontoFocalTotal = 0;
          this.unidadeElegiveisCarregada.set(null);
        },
      });
  }

  /** Anexa a proxima pagina de elegiveis ao br-select (nao substitui). */
  private carregarMaisPontosFocais(): void {
    if (this.carregandoMaisPontosFocais || this.pontosFocais().length >= this.pontoFocalTotal) {
      return;
    }
    this.carregandoMaisPontosFocais = true;
    const proximaPagina = this.pontoFocalPage + 1;
    this.api.elegiveisPontoFocal(this.planoEntregaId, this.entregaId, this.pontoFocalSearch() || undefined, proximaPagina, this.pontoFocalPerPage)
      .pipe(finalize(() => { this.carregandoMaisPontosFocais = false; }))
      .subscribe({
        next: (res) => {
          this.pontoFocalPage = proximaPagina;
          this.pontoFocalTotal = res.total;
          this.pontosFocais.update(atual => [...atual, ...res.items]);
        },
      });
  }

  /**
   * #2461: infinite scroll do br-select. Ao abrir a lista, localiza o elemento
   * rolavel virtualizado (.br-select-list) dentro do shadow DOM e escuta o scroll;
   * proximo ao fim, carrega a proxima pagina.
   */
  /** #2461: recebe o termo digitado no br-select (search-mode remote) e debounça. */
  onSelectPontoFocalBusca(event: Event): void {
    const query = (event as CustomEvent<{ query: string }>).detail?.query ?? '';
    this.pontoFocalSearch$.next(query.trim());
  }

  onSelectPontoFocalStateChange(event: Event): void {
    const detail = (event as CustomEvent<{ isOpen: boolean }>).detail;
    if (!detail?.isOpen || this.scrollListenerLigado) {
      return;
    }
    const host = event.target as HTMLElement | null;
    if (!host) {
      return;
    }
    // A lista rolável fica no shadow do subcomponente <br-select-list>, que por sua
    // vez está no shadow do <br-select>. Ela pode não existir no exato instante do
    // open, então tentamos algumas vezes.
    this.tentarLigarScrollPontoFocal(host, 10);
  }

  private tentarLigarScrollPontoFocal(host: HTMLElement, tentativas: number): void {
    const listEl = host.shadowRoot?.querySelector('br-select-list') as HTMLElement | null;
    const scrollable = listEl?.shadowRoot?.querySelector('[part="list"], .br-select-list') as HTMLElement | null;

    if (!scrollable) {
      if (tentativas > 0) {
        setTimeout(() => this.tentarLigarScrollPontoFocal(host, tentativas - 1), 60);
      }
      return;
    }

    scrollable.addEventListener('scroll', () => {
      if (scrollable.scrollTop + scrollable.clientHeight >= scrollable.scrollHeight - 32) {
        this.carregarMaisPontosFocais();
      }
    });
    this.scrollListenerLigado = true;
  }

  /**
   * Carrega os elegíveis quando ainda não foram buscados ou quando a unidade da
   * entrega mudou (RN40 depende da unidade responsável) — ex.: após editar os Dados.
   */
  private sincronizarElegiveisPontoFocal(): void {
    const unidadeId = this.entrega()?.unidade_id ?? null;
    if (this.pontosFocais().length === 0 || this.unidadeElegiveisCarregada() !== unidadeId) {
      this.carregarElegiveisPontoFocal();
    }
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

  // --- #2499 Ações do ciclo de vida da entrega ---

  iniciar(): void {
    this.executarAcao(this.api.iniciarEntrega(this.planoEntregaId, this.entregaId));
  }

  continuar(): void {
    this.executarAcao(this.api.continuarEntrega(this.planoEntregaId, this.entregaId));
  }

  finalizar(): void {
    this.executarAcao(this.api.finalizarEntrega(this.planoEntregaId, this.entregaId));
  }

  cancelarFinalizacao(): void {
    this.executarAcao(this.api.cancelarFinalizacaoEntrega(this.planoEntregaId, this.entregaId));
  }

  abrirPausar(): void {
    this.justificativaPausa.set('');
    this.pausarModalAberto.set(true);
  }

  fecharPausar(): void {
    this.pausarModalAberto.set(false);
  }

  onJustificativaPausa(event: any): void {
    this.justificativaPausa.set(event?.target?.value ?? event?.detail ?? '');
  }

  confirmarPausar(): void {
    const justificativa = this.justificativaPausa().trim();
    if (!justificativa) return;
    this.pausarModalAberto.set(false);
    this.executarAcao(this.api.pausarEntrega(this.planoEntregaId, this.entregaId, justificativa));
  }

  private executarAcao(obs: import('rxjs').Observable<void>): void {
    if (this.salvandoAcao()) return;
    this.salvandoAcao.set(true);
    this.erroAcao.set(null);
    obs.pipe(finalize(() => this.salvandoAcao.set(false))).subscribe({
      next: () => this.carregar(),
      error: () => this.erroAcao.set('Não foi possível concluir a ação. Verifique a situação atual da Entrega.'),
    });
  }

  private carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.api.getEntregaDetalhe(this.planoEntregaId, this.entregaId)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: entrega => {
          this.entrega.set(entrega);
          this.pontoFocalSelecionado.set(entrega.ponto_focal_id ?? '');
          this.pontoFocalSelecionadoNome.set(entrega.ponto_focal_nome ?? '');
          this.atualizarBreadcrumb(entrega);
          if (this.organizacaoExpandido()) {
            this.sincronizarElegiveisPontoFocal();
          }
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
