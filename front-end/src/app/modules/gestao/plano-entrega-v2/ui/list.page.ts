import { ChangeDetectionStrategy, Component, OnInit, OnDestroy, Injector, inject, signal, computed } from '@angular/core';
import { Overlay, OverlayRef } from '@angular/cdk/overlay';
import { ComponentPortal } from '@angular/cdk/portal';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterModule } from '@angular/router';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { BrInfoTooltipComponent } from 'src/app/v2/components/br-info-tooltip/br-info-tooltip.component';
import { PaginationV2Component } from 'src/app/v2/components/pagination/pagination.component';
import { AuthService } from 'src/app/services/auth.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { UnidadeService, UnidadeResumo } from 'src/app/v2/services/unidade.service';
import { SelectOption, TODOS_SENTINEL } from 'src/app/v2/domain/select-option';
import { SelectTodosSentinelDirective } from 'src/app/v2/domain/select-todos-sentinel.directive';
import { PlanoEntregaApiClient, PlanoEntregaListItem, PlanoEntregaPage, PlanoEntregaOrigem } from '../infra/plano-entrega-api.client';
import { PlanoEntregaLogsModalComponent } from './components/plano-entrega-logs-modal.component';
import { mensagemAcao, TITULOS_ACAO } from '../application/plano-entrega-acoes.messages';
import { debounceTime, distinctUntilChanged, finalize, Subject, takeUntil } from 'rxjs';

@Component({
  selector: 'app-plano-entrega-v2-list-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, ReactiveFormsModule, RouterModule, WebcomponentsAngularModule, BreadcrumbComponent, BrInfoTooltipComponent, PaginationV2Component, SelectTodosSentinelDirective],
  templateUrl: './list.page.html',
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
  private readonly destroy$ = new Subject<void>();
  private logsOverlayRef: OverlayRef | null = null;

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

  readonly statusOptions = [
    { value: '', label: 'Todos' },
    { value: 'INCLUIDO', label: 'Rascunho' },
    { value: 'HOMOLOGANDO', label: 'Aguardando Homologação' },
    { value: 'ATIVO', label: 'Em Execução' },
    { value: 'CONCLUIDO', label: 'Concluído' },
    { value: 'AVALIADO', label: 'Avaliado' },
    { value: 'CANCELADO', label: 'Cancelado' },
  ];

  private readonly statusLabels: Record<string, string> = {
    INCLUIDO: 'Rascunho',
    HOMOLOGANDO: 'Aguardando Homologação',
    ATIVO: 'Em Execução',
    CONCLUIDO: 'Concluído',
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

    const origem = this.route.snapshot.queryParamMap.get('origem') as PlanoEntregaOrigem | null;
    this.origem.set(origem);

    this.load();
  }

  /**
   * #2288: carrega as unidades do usuário para o filtro principal e publica as
   * options DEPOIS de fixar o valor do control — o br-select descarta valores
   * setados antes de as options existirem.
   */
  private carregarUnidades(): void {
    this.filters.controls.unidade_id.setValue(TODOS_SENTINEL);

    this.unidadeService.minhasUnidades(false).pipe(
      takeUntil(this.destroy$),
    ).subscribe({
      next: (unidades) => this.unidadeOptions.set(this.montarUnidadeOptions(unidades)),
      // Em erro, o filtro permanece apenas com "Todas" e a listagem segue sem restrição de unidade.
      error: () => this.unidadeOptions.set([]),
    });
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
    this.destroy$.next();
    this.destroy$.complete();
  }

  toggleAdvanced(): void {
    this.advanced.set(!this.advanced());
  }

  onConsultar(): void {
    this.page.set(1);
    this.load();
  }

  onPageChange(page: number): void {
    this.page.set(page);
    this.load();
  }

  onSort(field: string): void {
    if (this.orderBy() === field) {
      this.orderDir.set(this.orderDir() === 'asc' ? 'desc' : 'asc');
    } else {
      this.orderBy.set(field);
      this.orderDir.set('asc');
    }
    this.page.set(1);
    this.load();
  }

  onToggleChange(field: 'vigentes' | 'arquivados' | 'subordinadas', value: boolean): void {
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
      error: () => {},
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

    const numero = raw.numero.trim();
    if (numero) result['numero'] = numero;

    if (raw.status) result['status'] = raw.status;

    return result;
  }

  private load(): void {
    this.loading.set(true);
    this.erro.set(null);

    const origem = this.origem();
    const request$ = origem
      ? this.api.listagemPorOrigem(origem, this.page(), 15)
      : this.api.listagem({
          page: this.page(),
          size: 15,
          orderBy: this.orderBy(),
          orderDir: this.orderDir(),
          filters: this.buildFilters(),
        });

    request$.pipe(
      finalize(() => this.loading.set(false)),
    ).subscribe({
      next: (result) => {
        this.items.set(result.data);
        this.total.set(result.total);
        this.lastPage.set(result.last_page);
        this.page.set(result.current_page);
      },
      error: () => {
        this.items.set([]);
        this.erro.set('Não foi possível carregar os planos de entregas.');
      },
    });
  }
}
