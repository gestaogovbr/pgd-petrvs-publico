import { ChangeDetectionStrategy, Component, OnInit, OnDestroy, Injector, inject, signal, computed } from '@angular/core';
import { Overlay, OverlayRef } from '@angular/cdk/overlay';
import { ComponentPortal } from '@angular/cdk/portal';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterModule } from '@angular/router';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { PaginationV2Component } from 'src/app/v2/components/pagination/pagination.component';
import { AuthService } from 'src/app/services/auth.service';
import { UnidadeService } from 'src/app/services/unidade.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { PlanoEntregaApiClient, PlanoEntregaListItem, PlanoEntregaPage, PlanoEntregaOrigem } from '../infra/plano-entrega-api.client';
import { PlanoEntregaLogsModalComponent } from './components/plano-entrega-logs-modal.component';
import { debounceTime, distinctUntilChanged, finalize, Subject, takeUntil } from 'rxjs';

@Component({
  selector: 'app-plano-entrega-v2-list-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, ReactiveFormsModule, RouterModule, WebcomponentsAngularModule, BreadcrumbComponent, PaginationV2Component],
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
    subordinadas: FormControl<boolean>;
    vigentes: FormControl<boolean>;
    arquivados: FormControl<boolean>;
    nome: FormControl<string>;
    numero: FormControl<string>;
    status: FormControl<string>;
  }> = this.fb.group({
    data_inicio: this.fb.control<string | null>(null),
    data_fim: this.fb.control<string | null>(null),
    subordinadas: this.fb.nonNullable.control(true),
    vigentes: this.fb.nonNullable.control(false),
    arquivados: this.fb.nonNullable.control(false),
    nome: this.fb.nonNullable.control(''),
    numero: this.fb.nonNullable.control(''),
    status: this.fb.nonNullable.control(''),
  });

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

    if (this.isParticipante) {
      this.filters.controls.subordinadas.setValue(false);
      this.filters.controls.subordinadas.disable({ emitEvent: false });
    }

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
      subordinadas: !this.isParticipante,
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
      titulo: 'Arquivar Plano de Entregas',
      mensagem: 'Ao arquivar este Plano de Entregas, ele deixará de ser exibido na listagem, ficando disponível apenas quando consultado. Deseja confirmar?',
      onConfirm: () => this.executarAcao(this.api.arquivar(p.id), 'Plano de Entregas arquivado com sucesso.'),
    });
  }

  desarquivar(p: PlanoEntregaListItem): void {
    this.confirmacaoPendente.set({
      titulo: 'Desarquivar Plano de Entregas',
      mensagem: 'Ao desarquivar este Plano de Entregas, ele voltará a ser exibido na listagem. Deseja confirmar?',
      onConfirm: () => this.executarAcao(this.api.desarquivar(p.id), 'Plano de Entregas desarquivado com sucesso.'),
    });
  }

  excluir(p: PlanoEntregaListItem): void {
    this.confirmacaoPendente.set({
      titulo: 'Excluir Plano de Entregas',
      mensagem: 'Ao excluir este Plano de Entregas, ele será removido definitivamente do sistema. Essa ação é irreversível. Deseja confirmar?',
      onConfirm: () => this.executarAcao(this.api.excluir(p.id), 'Plano de Entregas excluído com sucesso.'),
    });
  }

  homologar(p: PlanoEntregaListItem): void {
    this.confirmacaoPendente.set({
      titulo: 'Homologar Plano de Entregas',
      mensagem: 'Ao homologar este Plano de Entregas, ele passará para Em Execução. Deseja confirmar?',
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

    if (!raw.subordinadas && !this.isParticipante) {
      result['unidade_id'] = this.auth.unidade?.id;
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
