import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  OnDestroy,
  Injector,
  DestroyRef,
  ElementRef,
  afterNextRender,
  computed,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { Overlay, OverlayRef } from '@angular/cdk/overlay';
import { ComponentPortal } from '@angular/cdk/portal';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterModule } from '@angular/router';
import { BrTableCustomEvent, TableActionClickDetail, TableSortChangeDetail } from '@govbr-ds/webcomponents';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { BrInfoTooltipComponent } from 'src/app/v2/components/br-info-tooltip/br-info-tooltip.component';
import { AuthService } from 'src/app/services/auth.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { UnidadeService, UnidadeResumo } from 'src/app/v2/services/unidade.service';
import { SelectOption, TODOS_SENTINEL } from 'src/app/v2/domain/select-option';
import { SelectTodosSentinelDirective } from 'src/app/v2/domain/select-todos-sentinel.directive';
import { PaginationV2Component } from 'src/app/v2/components/pagination/pagination.component';
import { BrTablePageScrollDirective } from 'src/app/v2/components/br-table-page-scroll/br-table-page-scroll.directive';
import { PlanoEntregaApiClient, PlanoEntregaListItem, PlanoEntregaOrigem } from '../infra/plano-entrega-api.client';
import { PlanoEntregaLogsModalComponent } from './components/plano-entrega-logs-modal.component';
import { mensagemAcao, TITULOS_ACAO } from '../application/plano-entrega-acoes.messages';
import { debounceTime, distinctUntilChanged, finalize, Subject, Subscription, takeUntil } from 'rxjs';

/** Colunas ordenáveis, na ordem do cabeçalho: traduz o `columnIndex` do `brTableSortChange` para o campo do back-end. */
const COLUNAS_ORDENAVEIS = ['numero', 'nome'] as const;

/**
 * Evento interno (`@internal`, br-table 2.6.0) que o cabeçalho emite ao clicar em
 * ordenar. É a única forma de restaurar o indicador num host novo; se mudar numa
 * atualização do GovBR-DS, `list.page.br-table.spec.ts` acusa.
 */
const EVENTO_ORDENACAO_HEADER = 'brInternalTableSortRequest';

@Component({
  selector: 'app-plano-entrega-v2-list-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, ReactiveFormsModule, RouterModule, WebcomponentsAngularModule, BreadcrumbComponent, BrInfoTooltipComponent, SelectTodosSentinelDirective, BrTablePageScrollDirective, PaginationV2Component],
  templateUrl: './list.page.html',
  styleUrl: './list.page.scss',
})
export class PlanoEntregaV2ListPage implements OnInit, OnDestroy {
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly unidadeService = inject(UnidadeService);
  private readonly message = inject(MessageService);
  private readonly overlay = inject(Overlay);
  private readonly injector = inject(Injector);
  private readonly filterStorage = inject(FilterStorageService);
  private readonly destroy$ = new Subject<void>();
  private logsOverlayRef: OverlayRef | null = null;

  /** Tamanho da página aceito pelo back-end (fixo). */
  readonly TAMANHO_PAGINA = 15;

  /** Linhas para o `heightRows`; nunca 0, que quebra o br-table na hidratação. */
  readonly linhasDaPagina = computed(() => Math.max(1, this.items().length));

  /** Host do `<br-table>` atual. */
  private readonly tabela = viewChild<string, ElementRef<HTMLBrTableElement>>('tabela', { read: ElementRef<HTMLBrTableElement> });

  /** Evita que o clique simulado na restauração do indicador dispare outra carga. */
  private restaurandoOrdenacao = false;

  private readonly destroyRef = inject(DestroyRef);

  /**
   * Subscription da listagem em curso. É cancelada a cada novo `load()` para que
   * uma resposta antiga (ex.: disparada com uma unidade já descartada, ou com a
   * página restaurada além do limite) não sobrescreva `items`/`page` depois que
   * uma requisição mais recente já respondeu.
   */
  private listagemSub: Subscription | null = null;

  /** Número de ordem da requisição de listagem corrente (ver `load`). */
  private loadSeq = 0;

  /**
   * `true` enquanto a página atual veio do estado restaurado. Serve de guarda
   * para a correção "página salva além do limite": a recarga acontece no máximo
   * uma vez por restauração (e não quando o usuário escolhe a página).
   */
  private readonly paginaRestaurada = signal(false);


  /** Chave-base do estado persistido da listagem; o escopo por usuário é acrescentado em {@link filterStorageKey}. */
  private static readonly FILTER_KEY_PREFIX = 'plano-entrega-v2:filters';

  /** Confirmação pendente de uma ação de ciclo de vida (null = sem modal). */
  readonly confirmacaoPendente = signal<{ titulo: string; mensagem: string; onConfirm: () => void } | null>(null);
  readonly processandoAcao = signal(false);

  /** Quando presente (via ?origem=...), a listagem exibe os PEs do data provider correspondente. */
  private readonly origem = signal<PlanoEntregaOrigem | null>(null);

  get podeIncluir(): boolean {
    return this.auth.isGestorAlgumaAreaTrabalho();
  }

  readonly loading = signal(false);
  readonly items = signal<PlanoEntregaListItem[]>([]);
  readonly total = signal(0);
  readonly lastPage = signal(1);
  readonly page = signal(1);
  readonly advanced = signal(false);
  readonly erro = signal<string | null>(null);
  readonly orderBy = signal<string | undefined>(undefined);
  readonly orderDir = signal<'asc' | 'desc'>('asc');

  readonly filters: FormGroup<{
    data_inicio: FormControl<string | null>;
    data_fim: FormControl<string | null>;
    unidade_id: FormControl<string>;
    subordinadas: FormControl<boolean>;
    vigentes: FormControl<boolean>;
    arquivados: FormControl<boolean>;
    nome: FormControl<string>;
    numero: FormControl<string>;
    status: FormControl<string>;
  }> = this.fb.group({
    data_inicio: this.fb.control<string | null>(null),
    data_fim: this.fb.control<string | null>(null),
    unidade_id: this.fb.nonNullable.control(TODOS_SENTINEL),
    subordinadas: this.fb.nonNullable.control(false),
    vigentes: this.fb.nonNullable.control(false),
    arquivados: this.fb.nonNullable.control(false),
    nome: this.fb.nonNullable.control(''),
    numero: this.fb.nonNullable.control(''),
    status: this.fb.nonNullable.control(''),
  });

  /** #2288: unidades do usuário para o filtro principal (vazio = todas). */
  readonly unidadeOptions = signal<SelectOption[]>([]);

  /**
   * Options do filtro de Status.
   *
   * Precisa ser um **getter** (e não um array estático): o `br-select` deriva a
   * exibição das options e só mostra o valor atual se a option correspondente
   * estiver marcada com `selected`. Como o valor vive em um `FormControl` (que
   * não é signal), a marcação tem de ser reavaliada a cada ciclo de detecção —
   * mesmo padrão do `statusOptions` do Plano de Trabalho v2.
   */
  get statusOptions(): SelectOption[] {
    const atual = this.filters.controls.status.value;
    return [
      { value: '', label: 'Todos' },
      { value: 'INCLUIDO', label: 'Rascunho' },
      { value: 'HOMOLOGANDO', label: 'Aguardando Homologação' },
      { value: 'ATIVO', label: 'Em Execução' },
      { value: 'CONCLUIDO', label: 'Aguardando Avaliação' },
      { value: 'AVALIADO', label: 'Avaliado' },
      { value: 'CANCELADO', label: 'Cancelado' },
    ].map((o) => ({ ...o, selected: o.value === atual }));
  }

  private readonly statusLabels: Record<string, string> = {
    INCLUIDO: 'Rascunho',
    HOMOLOGANDO: 'Aguardando Homologação',
    ATIVO: 'Em Execução',
    CONCLUIDO: 'Aguardando Avaliação',
    AVALIADO: 'Avaliado',
    CANCELADO: 'Cancelado',
  };

  private readonly statusColors: Record<string, string> = {
    INCLUIDO: '#686868',
    HOMOLOGANDO: '#cac704',
    ATIVO: '#2a9c2a',
    CONCLUIDO: '#28128a',
    AVALIADO: '#1a6b5c',
    CANCELADO: '#c92c2c',
  };

  get isParticipante(): boolean {
    return this.auth.isUsuarioParticipante();
  }

  get isConsulta(): boolean {
    return this.auth.isUsuarioConsulta();
  }

  /** #Log do PE: só quem tem MOD_AUDIT_LOG vê a ação Logs (espelha o PT). */
  podeVerLogs(): boolean {
    return this.auth.hasPermissionTo('MOD_AUDIT_LOG');
  }

  ngOnInit(): void {
    if (this.isConsulta) {
      this.erro.set('Usuários com perfil Consulta não possuem acesso à listagem de Planos de Entregas.');
      return;
    }

    const origem = this.route.snapshot.queryParamMap.get('origem') as PlanoEntregaOrigem | null;
    this.origem.set(origem);

    // Modo `?origem=...`: a listagem vem do data provider e ignora os filtros do
    // formulário. Nesse modo o estado salvo não é lido nem sobrescrito — os
    // filtros salvos do modo normal ficam intactos para quando o usuário voltar.
    if (origem) {
      this.load();
      return;
    }

    // Estado restaurado ANTES de carregar as unidades (o valor de `unidade_id`
    // precisa estar no control antes de `unidadeOptions` ser publicada) e antes
    // de assinar `nome`/`numero` (evita uma recarga extra pelo debounce deles).
    this.restoreState();

    // #2288: o filtro de Unidade é sempre exibido (inclui perfil Participante).
    // Sem unidade selecionada a listagem abrange todas as unidades do usuário.
    this.carregarUnidades();

    this.filters.controls.nome.valueChanges.pipe(
      debounceTime(400),
      distinctUntilChanged(),
      takeUntil(this.destroy$),
    ).subscribe(() => this.onConsultar());

    this.filters.controls.numero.valueChanges.pipe(
      debounceTime(400),
      distinctUntilChanged(),
      takeUntil(this.destroy$),
    ).subscribe(() => this.onConsultar());

    this.load();
  }

  /**
   * #Persistência: chave do estado da listagem, escopada por usuário, no mesmo
   * padrão do Plano de Trabalho v2. Sem usuário carregado, degrada para um escopo
   * sem usuário (mesma decisão adotada pelo PT v2 e pelo estado do #2676).
   */
  private get filterStorageKey(): string {
    const userId = this.auth.usuario?.id;
    return userId
      ? `${PlanoEntregaV2ListPage.FILTER_KEY_PREFIX}:${userId}`
      : PlanoEntregaV2ListPage.FILTER_KEY_PREFIX;
  }

  /**
   * Grava formulário, painel avançado, ordenação e página para sobreviver à
   * navegação. Chamado por {@link load}, exceto no modo `?origem=`.
   */
  private saveState(): void {
    this.filterStorage.save(this.filterStorageKey, {
      filters: this.filters.getRawValue(),
      advanced: this.advanced(),
      orderBy: this.orderBy(),
      orderDir: this.orderDir(),
      page: this.page(),
    });
  }

  /**
   * Restaura o estado salvo, validando o conteúdo: apenas chaves conhecidas são
   * aplicadas, com os tipos esperados, e `vigentes`/`arquivados` nunca ficam
   * simultaneamente verdadeiros (invariante mantido por
   * {@link onToggleChange}). JSON inválido ou valores inesperados são ignorados.
   * `orderBy` só é aceito se for uma coluna ordenável.
   */
  private restoreState(): void {
    const saved = this.filterStorage.load<unknown>(this.filterStorageKey);
    if (!saved || typeof saved !== 'object' || Array.isArray(saved)) return;

    const state = saved as Record<string, unknown>;

    const filters = this.normalizeStoredFilters(state['filters']);
    if (filters) this.filters.patchValue(filters, { emitEvent: false });

    if (state['advanced'] === true) this.advanced.set(true);

    const orderBy = state['orderBy'];
    if (typeof orderBy === 'string' && (COLUNAS_ORDENAVEIS as readonly string[]).includes(orderBy)) {
      this.orderBy.set(orderBy);
      if (state['orderDir'] === 'asc' || state['orderDir'] === 'desc') {
        this.orderDir.set(state['orderDir']);
      }
    }

    if (this.isPaginaValida(state['page'])) {
      this.page.set(state['page']);
      this.paginaRestaurada.set(true);
    }
  }

  /** Reconstrói os campos do formulário a partir do estado salvo. */
  private normalizeStoredFilters(saved: unknown): Partial<{
    data_inicio: string | null;
    data_fim: string | null;
    unidade_id: string;
    subordinadas: boolean;
    vigentes: boolean;
    arquivados: boolean;
    nome: string;
    numero: string;
    status: string;
  }> | null {
    if (!saved || typeof saved !== 'object' || Array.isArray(saved)) return null;
    const raw = saved as Record<string, unknown>;

    const texto = (value: unknown): string | null =>
      typeof value === 'string' && value.length > 0 ? value : null;

    const vigentes = raw['vigentes'] === true;
    const arquivados = raw['arquivados'] === true;

    return {
      data_inicio: texto(raw['data_inicio']),
      data_fim: texto(raw['data_fim']),
      unidade_id: texto(raw['unidade_id']) ?? TODOS_SENTINEL,
      subordinadas: raw['subordinadas'] === true,
      // Invariante: os toggles são mutuamente exclusivos; `vigentes` vence.
      vigentes,
      arquivados: vigentes ? false : arquivados,
      nome: typeof raw['nome'] === 'string' ? raw['nome'] : '',
      numero: typeof raw['numero'] === 'string' ? raw['numero'] : '',
      status: typeof raw['status'] === 'string' ? raw['status'] : '',
    };
  }

  private isPaginaValida(value: unknown): value is number {
    return typeof value === 'number' && Number.isInteger(value) && value >= 1;
  }

  /**
   * #2288: carrega as unidades do usuário para o filtro principal e publica as
   * options DEPOIS de fixar o valor do control — o br-select descarta valores
   * setados antes de as options existirem.
   *
   * #Persistência: o valor já pode ter sido restaurado do storage, então ele NÃO
   * é sobrescrito incondicionalmente. Se a unidade salva não estiver mais entre
   * as unidades do usuário (ou a consulta falhar), o filtro volta para
   * "Todas" ({@link TODOS_SENTINEL}) — e a listagem é recarregada, porque a
   * carga inicial pode ter usado o valor antigo.
   */
  private carregarUnidades(): void {
    this.unidadeService.minhasUnidades(false).pipe(
      takeUntil(this.destroy$),
    ).subscribe({
      next: (unidades) => {
        const atual = this.filters.controls.unidade_id.value;
        if (!this.unidadeDisponivel(atual, unidades)) {
          this.filters.controls.unidade_id.setValue(TODOS_SENTINEL);
          this.recarregarPorUnidadeInvalidada(atual);
        }
        this.unidadeOptions.set(this.montarUnidadeOptions(unidades));
      },
      // Em erro, o filtro permanece apenas com "Todas" e a listagem segue sem restrição de unidade.
      error: () => {
        const atual = this.filters.controls.unidade_id.value;
        if (atual !== TODOS_SENTINEL) {
          this.filters.controls.unidade_id.setValue(TODOS_SENTINEL);
          this.recarregarPorUnidadeInvalidada(atual);
        }
        this.unidadeOptions.set([]);
      },
    });
  }

  /** `true` quando o valor do filtro é o sentinela "Todas" ou uma unidade do usuário. */
  private unidadeDisponivel(unidadeId: string, unidades: UnidadeResumo[]): boolean {
    return unidadeId === TODOS_SENTINEL || unidades.some((u) => u.id === unidadeId);
  }

  /**
   * A listagem já foi disparada com o `unidade_id` que acabou de ser descartado
   * (a unidade não existe mais ou a consulta falhou), então é preciso recarregar
   * sem o filtro antigo.
   *
   * A recarga só acontece se o valor realmente mudou — se o filtro já era
   * "Todas", a requisição em curso continua válida e uma segunda chamada seria
   * desperdício.
   */
  private recarregarPorUnidadeInvalidada(unidadeAnterior: string): void {
    if (unidadeAnterior === TODOS_SENTINEL) return;
    this.erro.set(null);
    this.load();
  }

  private montarUnidadeOptions(unidades: UnidadeResumo[]): SelectOption[] {
    const atual = this.filters.controls.unidade_id.value;
    return [
      { value: TODOS_SENTINEL, label: 'Todas', selected: atual === TODOS_SENTINEL },
      ...unidades.map((u) => ({
        value: u.id,
        label: u.sigla ? `${u.sigla} - ${u.nome}` : u.nome,
        selected: u.id === atual,
      })),
    ];
  }

  ngOnDestroy(): void {
    this.fecharLogs();
    this.listagemSub?.unsubscribe();
    this.listagemSub = null;
    this.destroy$.next();
    this.destroy$.complete();
  }

  toggleAdvanced(): void {
    this.advanced.set(!this.advanced());
    // Não recarrega a listagem, então persiste o estado aqui diretamente.
    if (!this.origem()) this.saveState();
  }

  onConsultar(): void {
    // Nova consulta: a correção da página restaurada não se aplica mais.
    this.paginaRestaurada.set(false);
    this.page.set(1);
    this.load();
  }

  onPageChange(page: number): void {
    if (!Number.isInteger(page) || page < 1) return;

    this.paginaRestaurada.set(false);
    this.page.set(page);
    this.load();
  }

  /**
   * Ordenação no servidor (`sort-strategy="manual"`: a tabela só mostra o
   * indicador). `sorting` vazio = ordenação limpa. Volta sempre à página 1.
   */
  onSortChange(event: BrTableCustomEvent<TableSortChangeDetail>): void {
    if (this.restaurandoOrdenacao) return;

    const criterio = event.detail?.sorting?.[0];
    const campo = criterio ? COLUNAS_ORDENAVEIS[criterio.columnIndex] : undefined;

    this.paginaRestaurada.set(false);

    if (!campo) {
      this.orderBy.set(undefined);
      this.orderDir.set('asc');
    } else {
      this.orderBy.set(campo);
      this.orderDir.set(criterio!.direction === 'desc' ? 'desc' : 'asc');
    }

    this.page.set(1);
    this.load();
  }

  onToggleChange(field: 'vigentes' | 'arquivados' | 'subordinadas', value: boolean): void {
    this.paginaRestaurada.set(false);
    this.filters.controls[field].setValue(value);

    if (field === 'vigentes' && value) {
      this.filters.controls.arquivados.setValue(false);
    }
    if (field === 'arquivados' && value) {
      this.filters.controls.vigentes.setValue(false);
    }

    this.page.set(1);
    this.load();
  }

  limparFiltros(): void {
    this.advanced.set(false);
    this.filters.reset({
      data_inicio: null,
      data_fim: null,
      unidade_id: TODOS_SENTINEL,
      subordinadas: false,
      vigentes: false,
      arquivados: false,
      nome: '',
      numero: '',
      status: '',
    });
    // Voltar ao padrão inclui ordenação e página; o load() seguinte sobrescreve
    // o estado salvo com esse padrão.
    this.orderBy.set(undefined);
    this.orderDir.set('asc');
    this.page.set(1);
    this.load();
  }

  statusLabel(status: string): string {
    return this.statusLabels[status] ?? status;
  }

  statusColor(status: string): string {
    return this.statusColors[status] ?? '#686868';
  }

  arquivar(p: PlanoEntregaListItem): void {
    this.confirmacaoPendente.set({
      titulo: TITULOS_ACAO['arquivar'],
      mensagem: mensagemAcao('arquivar'),
      onConfirm: () => this.executarAcao(this.api.arquivar(p.id), 'Plano de Entregas arquivado com sucesso.'),
    });
  }

  desarquivar(p: PlanoEntregaListItem): void {
    this.confirmacaoPendente.set({
      titulo: TITULOS_ACAO['desarquivar'],
      mensagem: mensagemAcao('desarquivar'),
      onConfirm: () => this.executarAcao(this.api.desarquivar(p.id), 'Plano de Entregas desarquivado com sucesso.'),
    });
  }

  excluir(p: PlanoEntregaListItem): void {
    this.confirmacaoPendente.set({
      titulo: TITULOS_ACAO['excluir'],
      mensagem: mensagemAcao('excluir'),
      onConfirm: () => this.executarAcao(this.api.excluir(p.id), 'Plano de Entregas excluído com sucesso.'),
    });
  }

  homologar(p: PlanoEntregaListItem): void {
    this.confirmacaoPendente.set({
      titulo: TITULOS_ACAO['homologar'],
      mensagem: mensagemAcao('homologar'),
      onConfirm: () => this.executarAcao(this.api.homologar(p.id), 'Plano de Entregas homologado com sucesso.'),
    });
  }

  cancelarConfirmacao(): void {
    this.confirmacaoPendente.set(null);
  }

  confirmarAcao(): void {
    const acao = this.confirmacaoPendente();
    if (!acao) return;
    this.confirmacaoPendente.set(null);
    acao.onConfirm();
  }

  /** Executa a ação, exibe feedback e recarrega a listagem. */
  private executarAcao(obs: import('rxjs').Observable<void>, sucesso: string): void {
    if (this.processandoAcao()) return;
    this.processandoAcao.set(true);
    obs.pipe(finalize(() => this.processandoAcao.set(false))).subscribe({
      next: () => {
        this.message.success(sucesso);
        this.load();
      },
      // Em erro, o errorInterceptor já exibe a mensagem específica do backend (toast).
      error: () => { },
    });
  }

  logs(p: PlanoEntregaListItem): void {
    document.querySelectorAll('.dropdown-menu.show').forEach(el => el.classList.remove('show'));
    document.querySelectorAll('[data-bs-toggle="dropdown"][aria-expanded="true"]').forEach(el => {
      el.setAttribute('aria-expanded', 'false');
    });

    this.fecharLogs();

    this.logsOverlayRef = this.overlay.create({
      hasBackdrop: true,
      backdropClass: 'cdk-overlay-dark-backdrop',
      scrollStrategy: this.overlay.scrollStrategies.block(),
      positionStrategy: this.overlay.position().global().centerHorizontally().centerVertically(),
      width: '80vw',
      height: '80vh',
      maxWidth: '80vw',
      maxHeight: '80vh',
    });

    const portal = new ComponentPortal(PlanoEntregaLogsModalComponent, null, this.injector);
    const componentRef = this.logsOverlayRef.attach(portal);
    componentRef.setInput('plano', p);
    componentRef.instance.modalClosed.subscribe(() => this.fecharLogs());
  }

  fecharLogs(): void {
    this.logsOverlayRef?.dispose();
    this.logsOverlayRef = null;
  }

  isArquivavel(p: PlanoEntregaListItem): boolean {
    return ['CONCLUIDO', 'AVALIADO'].includes(p.status) && !p.data_arquivamento;
  }

  podeEditar(p: PlanoEntregaListItem): boolean {
    return p.status === 'INCLUIDO';
  }

  podeExcluir(p: PlanoEntregaListItem): boolean {
    return p.status === 'INCLUIDO';
  }

  podeHomologar(p: PlanoEntregaListItem): boolean {
    return p.status === 'HOMOLOGANDO';
  }

  podeDesarquivar(p: PlanoEntregaListItem): boolean {
    return !!p.data_arquivamento;
  }

  /** Ação de `br-table-action` (direta ou do menu "Mais ações"), identificada pelo rótulo. */
  onAcaoLinha(event: BrTableCustomEvent<TableActionClickDetail>): void {
    const plano = this.planoDaLinha(event);
    if (!plano) return;

    switch (event.detail?.label) {
      case 'Editar': this.editar(plano); break;
      case 'Excluir': this.excluir(plano); break;
      case 'Homologar': this.homologar(plano); break;
      case 'Arquivar': this.arquivar(plano); break;
      case 'Desarquivar': this.desarquivar(plano); break;
      case 'Clonar': this.clonar(plano); break;
      case 'Logs': this.logs(plano); break;
      default: break;
    }
  }

  editar(p: PlanoEntregaListItem): void {
    if (!this.podeEditar(p)) return;
    this.router.navigate(['gestao', 'plano-entrega-v2', 'editar', p.id]);
  }

  /** Resolve o PE pelo `data-plano-id` da linha em `rowIndex` (que conta só as linhas do corpo). */
  private planoDaLinha(event: BrTableCustomEvent<TableActionClickDetail>): PlanoEntregaListItem | undefined {
    const rowIndex = event.detail?.rowIndex;
    if (rowIndex === undefined || rowIndex < 0) return undefined;

    // O br-table emite o evento no próprio host.
    const linhas = event.target.querySelectorAll('br-table-body br-table-row');
    const id = linhas[rowIndex]?.getAttribute('data-plano-id');
    if (!id) return undefined;

    return this.items().find(p => p.id === id);
  }


  novoPlano(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'novo']);
  }

  /** #2498 RN81/RN82: clona o PE a partir da listagem (Tela Geral), reusando a tela de criação. */
  clonar(p: PlanoEntregaListItem): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'novo'], { queryParams: { clone_de: p.id } });
  }

  isPlanoDoDia(p: PlanoEntregaListItem): boolean {
    if (!p.data_inicio || !p.data_fim) return false;
    const hoje = new Date();
    hoje.setHours(0, 0, 0, 0);
    const inicio = new Date(p.data_inicio);
    inicio.setHours(0, 0, 0, 0);
    const fim = new Date(p.data_fim);
    fim.setHours(0, 0, 0, 0);
    return inicio <= hoje && fim >= hoje;
  }

  private buildFilters(): Record<string, unknown> {
    const raw = this.filters.getRawValue();
    const result: Record<string, unknown> = {};

    // #2288 RN-id: com #ID preenchido, a busca despreza os demais filtros da tela
    // (unidade, período, subordinadas, Plano do dia, arquivados, nome, status) e
    // busca somente pelo ID — o back-end mantém o escopo de permissões do usuário.
    // Os valores dos outros filtros permanecem na tela; basta limpar o #ID para
    // eles voltarem a valer.
    const numero = raw.numero.trim();
    if (numero) {
      result['numero'] = numero;
      return result;
    }

    if (raw.data_inicio) result['data_inicio'] = raw.data_inicio;
    if (raw.data_fim) result['data_fim'] = raw.data_fim;
    if (raw.subordinadas) result['subordinadas'] = true;
    if (raw.vigentes) result['vigentes'] = true;
    if (raw.arquivados) result['arquivados'] = true;

    // #2288: unidade explícita no filtro. Sem unidade ("Todas"), o back-end recebe
    // `subordinadas` quando o toggle está ligado (todas + subordinadas) ou nada,
    // caindo na RN03/RN04 (todas as unidades com atribuição do usuário).
    if (raw.unidade_id && raw.unidade_id !== TODOS_SENTINEL) {
      result['unidade_id'] = raw.unidade_id;
    }

    const nome = raw.nome.trim();
    if (nome) result['nome'] = nome;

    if (raw.status) result['status'] = raw.status;

    return result;
  }

  private load(): void {
    this.loading.set(true);
    this.erro.set(null);

    const origem = this.origem();
    if (!origem) {
      // Ponto único de persistência: qualquer gatilho de recarga grava o estado.
      this.saveState();
    }

    const clamping = !origem && this.paginaRestaurada();

    const request$ = origem
      ? this.api.listagemPorOrigem(origem, this.page(), this.TAMANHO_PAGINA)
      : this.api.listagem({
        page: this.page(),
        size: this.TAMANHO_PAGINA,
        orderBy: this.orderBy(),
        orderDir: this.orderDir(),
        filters: this.buildFilters(),
      });

    // Descarta a requisição anterior: se ela responder depois desta, não deve
    // sobrescrever o estado (ver `listagemSub`).
    this.listagemSub?.unsubscribe();

    // O contador evita que o cancelamento de uma requisição antiga (que também
    // dispara `finalize`) desligue o loading da requisição corrente.
    const ordem = ++this.loadSeq;

    this.listagemSub = request$.pipe(
      finalize(() => {
        if (ordem === this.loadSeq) this.loading.set(false);
      }),
    ).subscribe({
      next: (result) => {
        // Se o back-end devolveu outro `current_page` (página inexistente ⇒
        // página 1), a requisição enviada foi por uma página inválida: refaz o
        // request com a página efetiva em vez de exibir dados de outra página.
        if (clamping && result.current_page !== this.page()) {
          this.page.set(result.current_page);
          this.load();
          return;
        }

        this.paginaRestaurada.set(false);
        this.items.set(result.data);
        this.total.set(result.total);
        this.lastPage.set(result.last_page);
        this.page.set(result.current_page);
        this.renovarTabela();

        // A página restaurada pode não existir mais (os dados mudaram). Nesse
        // caso, recarrega uma única vez na última página — a guarda
        // `paginaRestaurada` impede um loop de recarga.
        if (clamping && result.last_page >= 1 && result.current_page > result.last_page) {
          this.page.set(result.last_page);
          this.load();
        }
      },
      error: () => {
        this.paginaRestaurada.set(false);
        this.items.set([]);
        this.erro.set('Não foi possível carregar os planos de entregas.');
      },
    });
  }

  /** Depois que o `<br-table>` novo é montado, sincroniza página, ordenação e tooltips. */
  private renovarTabela(): void {
    if (this.destroyRef.destroyed) return;
    afterNextRender(() => { void this.sincronizarTabela(); }, { injector: this.injector });
  }

  /**
   * Ajustes no host novo, após a hidratação:
   * - Indicador de ordenação: o br-table não aceita ordenação inicial, então o
   *   clique no cabeçalho é simulado (1x = asc, 2x = desc).
   */
  private async sincronizarTabela(): Promise<void> {
    const tabela = this.tabela()?.nativeElement;
    if (!tabela) return;

    await tabela.componentOnReady();
    // A página pode ter sido destruída, ou outra carga recriado a tabela, nesse meio-tempo.
    if (this.destroyRef.destroyed || !tabela.isConnected || tabela !== this.tabela()?.nativeElement) return;

    void this.reativarTooltipsDoCabecalho(tabela);
    void this.reativarTooltipsDasAcoes(tabela);

    const campo = this.orderBy();
    const cabecalho = campo ? tabela.querySelector(`br-table-header-cell[data-coluna="${campo}"]`) : null;
    if (!cabecalho) return;

    const cliques = this.orderDir() === 'desc' ? 2 : 1;
    this.restaurandoOrdenacao = true;
    try {
      for (let i = 0; i < cliques; i++) {
        cabecalho.dispatchEvent(new CustomEvent(EVENTO_ORDENACAO_HEADER, { bubbles: true, composed: true }));
      }
    } finally {
      this.restaurandoOrdenacao = false;
    }
  }

  /**
   * Reativa o hover dos "i" do cabeçalho. O br-table move o cabeçalho na
   * montagem, e o `br-tooltip` movido perde os listeners de hover (só o clique
   * continuaria abrindo). `setTriggerElement(null)` os registra de novo.
   */
  private async reativarTooltipsDoCabecalho(tabela: HTMLBrTableElement): Promise<void> {
    const tooltips = Array.from(tabela.querySelectorAll<HTMLBrTooltipElement>('br-table-header br-tooltip'));
    await Promise.all(tooltips.map(async tooltip => {
      await tooltip.componentOnReady();
      if (tooltip.isConnected) await tooltip.setTriggerElement(null);
    }));
  }

  /**
   * Reativa o hover dos tooltips das ações das células. Cada `br-table-action`
   * de célula (shape circular) carrega um `br-tooltip` próprio no shadow DOM,
   * que não abre no hover até que `setTriggerElement` registre o gatilho —
   * o mesmo problema já resolvido nos tooltips do cabeçalho. O gatilho é o
   * próprio elemento anfitrião (br-table-action), como o DS faz para os
   * botões de menu: o botão interno do tooltip está no shadow DOM dele.
   */
  private async reativarTooltipsDasAcoes(tabela: HTMLBrTableElement): Promise<void> {
    const acoes = Array.from(tabela.querySelectorAll<HTMLBrTableActionElement>('br-table-cell br-table-action'));
    await Promise.all(acoes.map(async acao => {
      await acao.componentOnReady();
      if (!acao.isConnected || this.destroyRef.destroyed) return;
      const tooltip = acao.shadowRoot?.querySelector<HTMLBrTooltipElement>('br-tooltip');
      if (!tooltip) return;
      await tooltip.componentOnReady();
      if (!tooltip.isConnected || this.destroyRef.destroyed) return;
      await tooltip.setTriggerElement(acao);
    }));
  }
}
