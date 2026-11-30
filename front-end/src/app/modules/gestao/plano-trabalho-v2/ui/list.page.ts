import { ChangeDetectionStrategy, ChangeDetectorRef, Component, Injector, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { Overlay, OverlayRef } from '@angular/cdk/overlay';
import { ComponentPortal } from '@angular/cdk/portal';
import { PlanoTrabalhoListFacade } from '../application/list.facade';
import { FormBuilder, FormControl, FormGroup } from '@angular/forms';
import { CommonModule } from '@angular/common';
import { ReactiveFormsModule } from '@angular/forms';
import { AuthService } from 'src/app/services/auth.service';
import { PlanoTrabalhoPolicy } from '../application/plano-trabalho.policy';
import { Router } from '@angular/router';
import { Subject, Subscription, debounceTime } from 'rxjs';
import { PlanoTrabalho, planoTrabalhoStatusLabel } from '../domain/types';
import { PlanoTrabalhoStatus, PlanoTrabalhoStatusGroups } from 'src/app/models/plano-trabalho.model';
import { CancelarPlanoUseCase } from '../application/cancelar-plano.usecase';
import { ExcluirPlanoUseCase } from '../application/excluir-plano.usecase';
import { EncerrarPlanoUseCase } from '../application/encerrar-plano.usecase';
import { ArquivarPlanoUseCase } from '../application/arquivar-plano.usecase';
import { PlanoApiClient } from '../infra/plano-api.client';
import { AssinarPlanoUseCase } from '../application/assinar-plano.usecase';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { chaveFiltrosPlanoTrabalho } from '../application/plano-trabalho-filtros-sessao.service';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { PaginationV2Component } from 'src/app/v2/components/pagination/pagination.component';
import { PlanoTrabalhoLogsModalComponent } from './components/plano-trabalho-logs-modal.component';
import { TipoModalidadeService, ModalidadePgdOption } from 'src/app/v2/services/tipo-modalidade.service';
import { SelectOption, TODOS_SENTINEL } from 'src/app/v2/domain/select-option';
import { SelectTodosSentinelDirective } from 'src/app/v2/domain/select-todos-sentinel.directive';
import { MessageService } from 'src/app/v2/services/message.service';

@Component({
  selector: 'app-plano-trabalho-v2-list-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    WebcomponentsAngularModule,
    BreadcrumbComponent,
    PaginationV2Component,
    SelectTodosSentinelDirective,
  ],
  templateUrl: './list.page.html',
  styleUrl: './list.page.scss',
})
export class PlanoTrabalhoV2ListPage implements OnInit, OnDestroy {
  readonly facade = inject(PlanoTrabalhoListFacade);
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  readonly policy = inject(PlanoTrabalhoPolicy);
  private readonly router = inject(Router);
  private readonly cancelarPlanoUC = inject(CancelarPlanoUseCase);
  private readonly encerrarPlanoUC = inject(EncerrarPlanoUseCase);
  private readonly excluirPlanoUC = inject(ExcluirPlanoUseCase);
  private readonly arquivarPlanoUC = inject(ArquivarPlanoUseCase);
  private readonly planoApi = inject(PlanoApiClient);
  readonly assinatura = inject(AssinarPlanoUseCase);
  private readonly filterStorage = inject(FilterStorageService);
  private readonly tipoModalidadeApi = inject(TipoModalidadeService);
  private readonly overlay = inject(Overlay);
  private readonly injector = inject(Injector);
  private readonly message = inject(MessageService);
  private readonly cdr = inject(ChangeDetectorRef);
  private logsOverlayRef: OverlayRef | null = null;

  readonly statusGroups = PlanoTrabalhoStatusGroups;

  private get filterStorageKey(): string {
    return chaveFiltrosPlanoTrabalho(this.auth.usuario?.id);
  }

  readonly advanced = signal(false);

  /** Plano aguardando justificativa de cancelamento */
  readonly cancelandoPlano = signal<PlanoTrabalho | null>(null);
  readonly justificativaCancelamento = signal('');
  readonly encerrando = signal<PlanoTrabalho | null>(null);
  readonly justificativaEncerramento = signal('');

  /** Confirmação genérica (clonar / excluir) */
  readonly confirmacaoPendente = signal<{ titulo: string; mensagem: string; onConfirm: () => void } | null>(null);

  readonly modalidades = signal<ModalidadePgdOption[]>([]);

  modalidadeOptions(): SelectOption[] {
    const current = this.filters.controls.tipo_modalidade_id.value;
    return [
      { value: TODOS_SENTINEL, label: 'Todas' },
      ...this.modalidades().map(m => ({ value: m.key, label: m.value })),
    ].map(o => ({ ...o, selected: o.value === current }));
  }

  get statusOptions(): SelectOption[] {
    const current = this.filters.controls.status.value;
    return [
      { value: TODOS_SENTINEL, label: 'Todos' },
      { value: PlanoTrabalhoStatus.INCLUIDO, label: 'Rascunho' },
      { value: PlanoTrabalhoStatus.AGUARDANDO_ASSINATURA, label: 'Aguardando assinatura' },
      { value: PlanoTrabalhoStatus.ATIVO, label: 'Em execução' },
      { value: PlanoTrabalhoStatus.SUSPENSO, label: 'Suspenso' },
      { value: PlanoTrabalhoStatus.CONCLUIDO, label: 'Concluído' },
      { value: 'ENCERRADO', label: 'Encerrado antecipadamente' },
      { value: PlanoTrabalhoStatus.CANCELADO, label: 'Cancelado' },
    ].map(o => ({ ...o, selected: o.value === current }));
  }
  private readonly subscriptions: Subscription[] = [];
  private readonly filterChange$ = new Subject<void>();

  readonly filters: FormGroup<{
    periodo_inicio: FormControl<string | null>;
    periodo_fim: FormControl<string | null>;
    incluir_subordinadas: FormControl<boolean>;
    vigentes: FormControl<boolean>;
    minhas_pendencias: FormControl<boolean>;
    incluir_arquivados: FormControl<boolean>;
    meus_planos: FormControl<boolean>;
    minha_equipe: FormControl<boolean>;
    numero: FormControl<string>;
    usuario: FormControl<string>;
    unidade_regramento: FormControl<string>;
    tipo_modalidade_id: FormControl<string>;
    status: FormControl<string>;
    aguardando_minha_avaliacao: FormControl<boolean>;
    aguardando_minha_assinatura: FormControl<boolean>;
    registro_execucao_atraso: FormControl<boolean>;
    unidade_id: FormControl<string>;
  }> = this.fb.group({
    periodo_inicio: this.fb.control<string | null>(null),
    periodo_fim: this.fb.control<string | null>(null),
    incluir_subordinadas: this.fb.nonNullable.control(true),
    vigentes: this.fb.nonNullable.control(false),
    minhas_pendencias: this.fb.nonNullable.control(false),
    incluir_arquivados: this.fb.nonNullable.control(false),
    meus_planos: this.fb.nonNullable.control(false),
    minha_equipe: this.fb.nonNullable.control(false),
    numero: this.fb.nonNullable.control(''),
    usuario: this.fb.nonNullable.control(''),
    unidade_regramento: this.fb.nonNullable.control(''),
    tipo_modalidade_id: this.fb.nonNullable.control(TODOS_SENTINEL),
    status: this.fb.nonNullable.control(TODOS_SENTINEL),
    aguardando_minha_avaliacao: this.fb.nonNullable.control(false),
    aguardando_minha_assinatura: this.fb.nonNullable.control(false),
    registro_execucao_atraso: this.fb.nonNullable.control(false),
    unidade_id: this.fb.nonNullable.control(''),
  });


  get isParticipante(): boolean {
    return this.auth.isUsuarioParticipante();
  }

  get isChefia(): boolean {
    return this.auth.isGestorAlgumaAreaTrabalho(false, true);
  }

  ngOnInit(): void {
    if (this.isParticipante) {
      this.filters.controls.incluir_subordinadas.setValue(false);
      this.filters.controls.incluir_subordinadas.disable({ emitEvent: false });
      this.filters.controls.usuario.setValue('');
      this.filters.controls.usuario.disable({ emitEvent: false });
      this.filters.controls.meus_planos.setValue(true);
      this.filters.controls.meus_planos.disable({ emitEvent: false });
    }

    const hadStoredFilters = this.restoreFilters();

    if (this.isChefia) {
      if (!hadStoredFilters) {
        this.filters.controls.minha_equipe.setValue(true, { emitEvent: false });
        this.filters.controls.incluir_subordinadas.setValue(false, { emitEvent: false });
      }
      if (this.filters.getRawValue().minha_equipe) {
        this.filters.controls.incluir_subordinadas.disable({ emitEvent: false });
        this.filters.controls.meus_planos.disable({ emitEvent: false });
      }
    }

    this.applyFiltersAndLoad(true);
    this.setupSubscriptions();

    this.tipoModalidadeApi.listar().then(modalidades => {
      this.modalidades.set(modalidades);
    });
  }

  ngOnDestroy(): void {
    this.fecharLogs();
    this.subscriptions.forEach(s => s.unsubscribe());
    this.filterChange$.complete();
  }

  toggleAdvanced() {
    this.advanced.set(!this.advanced());
    this.saveFilters();
  }

  onConsultar() {
    this.applyFiltersAndLoad(true);
  }

  limparFiltros() {
    this.advanced.set(false);
    this.filters.reset({
      periodo_inicio: null,
      periodo_fim: null,
      incluir_subordinadas: !this.isParticipante && !this.isChefia,
      vigentes: false,
      minhas_pendencias: false,
      incluir_arquivados: false,
      aguardando_minha_avaliacao: false,
      aguardando_minha_assinatura: false,
      registro_execucao_atraso: false,
      meus_planos: this.isParticipante,
      minha_equipe: this.isChefia,
      numero: '',
      usuario: '',
      unidade_regramento: '',
      tipo_modalidade_id: TODOS_SENTINEL,
      status: TODOS_SENTINEL
    }, { emitEvent: false });
    if (this.isChefia) {
      this.filters.controls.incluir_subordinadas.disable({ emitEvent: false });
      this.filters.controls.meus_planos.disable({ emitEvent: false });
    }
    this.applyFiltersAndLoad(true);
  }

  onFilterChange() {
    this.filterChange$.next();
  }

  private setupSubscriptions() {
    const arquivados = this.filters.controls.incluir_arquivados;
    const vigentes = this.filters.controls.vigentes;
    const meusPlanos = this.filters.controls.meus_planos;
    const subordinadas = this.filters.controls.incluir_subordinadas;
    const minhaEquipe = this.filters.controls.minha_equipe;
    const minhasPendencias = this.filters.controls.minhas_pendencias;

    this.subscriptions.push(
      this.filterChange$.pipe(debounceTime(400)).subscribe(() => this.applyFiltersAndLoad(true)),
      arquivados.valueChanges.subscribe(() => this.onFilterChange()),
      vigentes.valueChanges.subscribe(() => this.onFilterChange()),
      meusPlanos.valueChanges.subscribe(checked => {
        if (checked) subordinadas.setValue(false, { emitEvent: false });
        this.onFilterChange();
      }),
      subordinadas.valueChanges.subscribe(checked => {
        if (checked) meusPlanos.setValue(false, { emitEvent: false });
        this.onFilterChange();
      }),
      minhasPendencias.valueChanges.subscribe(checked => {
        if (!checked) {
          this.filters.controls.aguardando_minha_assinatura.setValue(false, { emitEvent: false });
          this.filters.controls.aguardando_minha_avaliacao.setValue(false, { emitEvent: false });
          this.filters.controls.registro_execucao_atraso.setValue(false, { emitEvent: false });
        }
        this.onFilterChange();
      }),
      minhaEquipe.valueChanges.subscribe(checked => {
        if (checked) {
          this.filters.controls.incluir_subordinadas.setValue(false, { emitEvent: false });
          this.filters.controls.incluir_subordinadas.disable({ emitEvent: false });
          this.filters.controls.meus_planos.setValue(false, { emitEvent: false });
          this.filters.controls.meus_planos.disable({ emitEvent: false });
        } else {
          if (!this.isParticipante) {
            this.filters.controls.incluir_subordinadas.enable({ emitEvent: false });
            this.filters.controls.meus_planos.enable({ emitEvent: false });
          }
        }
        this.cdr.markForCheck();
        this.onFilterChange();
      }),
      this.filters.controls.tipo_modalidade_id.valueChanges.subscribe(() => this.onFilterChange()),
      this.filters.controls.status.valueChanges.subscribe(() => this.onFilterChange()),
    );
  }

  private saveFilters() {
    const raw = this.filters.getRawValue();
    // #2740 Erro 2: mantém todos os filtros (inclusive os de pendência vindos da home —
    // aguardando_minha_*, registro_execucao_atraso) durante a navegação interna do módulo,
    // para que o retorno da tela de detalhe preserve a seleção. Só `unidade_id` é descartado
    // por ser derivado em tempo de montagem do payload.
    const { unidade_id, ...persistable } = raw;
    this.filterStorage.save(this.filterStorageKey, { ...persistable, advanced: this.advanced() });
  }

  private restoreFilters(): boolean {
    const parsed = this.filterStorage.load<Record<string, unknown>>(this.filterStorageKey);
    if (!parsed) return false;
    this.filters.patchValue(parsed, { emitEvent: false });
    if (parsed['advanced']) this.advanced.set(true);
    if (parsed['aguardando_minha_assinatura'] || parsed['aguardando_minha_avaliacao'] || parsed['registro_execucao_atraso']) {
      this.filters.controls.minhas_pendencias.setValue(true, { emitEvent: false });
    }
    return true;
  }

  private applyFiltersAndLoad(resetPage: boolean) {
    if (resetPage) this.facade.page.set(1);
    this.saveFilters();
    this.facade.filters.set(this.buildFilters());
    this.facade.load();
  }

  private buildFilters(): Record<string, unknown> {
    const raw = this.filters.getRawValue();
    const result: Record<string, unknown> = {};

    if (raw.periodo_inicio?.length) result['data_inicio'] = raw.periodo_inicio;
    if (raw.periodo_fim?.length) result['data_fim'] = raw.periodo_fim;
    if (raw.vigentes) result['vigentes'] = true;
    if (raw.minhas_pendencias) result['minhas_pendencias'] = true;
    if (raw.incluir_arquivados) result['arquivados'] = true;
    if (raw.meus_planos) result['usuario_id'] = this.auth.usuario?.id;
    if (raw.minha_equipe) {
      result['minha_equipe'] = true;
    } else if (raw.incluir_subordinadas) {
      result['incluir_subordinadas'] = true;
    }
    const unidadeId = raw.unidade_id || this.auth.unidade?.id;
    if (unidadeId) result['unidade_id'] = unidadeId;

    const numero = String(raw.numero ?? '').trim();
    if (numero.length) result['numero'] = numero;
    if (raw.tipo_modalidade_id.length && raw.tipo_modalidade_id !== TODOS_SENTINEL) result['modalidade_pgd'] = raw.tipo_modalidade_id;
    if (raw.status.length && raw.status !== TODOS_SENTINEL) result['status'] = raw.status;
    const usuario = String(raw.usuario ?? '').trim();
    if (usuario.length) result['usuario_nome'] = usuario;
    const unidadeRegramento = String(raw.unidade_regramento ?? '').trim();
    if (unidadeRegramento.length) result['unidade_regramento'] = unidadeRegramento;
    if (raw.aguardando_minha_avaliacao) result['aguardando_minha_avaliacao'] = true;
    if (raw.aguardando_minha_assinatura) result['aguardando_minha_assinatura'] = true;
    if (raw.registro_execucao_atraso) result['registro_execucao_atraso'] = true;

    return result;
  }

  onSort(field: string) {
    if (this.facade.orderBy() === field) {
      this.facade.orderDir.set(this.facade.orderDir() === 'asc' ? 'desc' : 'asc');
    } else {
      this.facade.orderBy.set(field);
      this.facade.orderDir.set('asc');
    }
    this.facade.page.set(1);
    this.facade.filters.set(this.buildFilters());
    this.facade.load();
  }

  onPageChange(page: number) {
    this.facade.page.set(page);
    this.facade.filters.set(this.buildFilters());
    this.facade.load();
  }

  statusClass(value: PlanoTrabalhoStatus | undefined): string {
    const cores: Partial<Record<PlanoTrabalhoStatus, string>> = {
      ATIVO: '#2a9c2a',
      INCLUIDO: '#686868',
      AGUARDANDO_ASSINATURA: '#cac704',
      SUSPENSO: '#df8e32',
      CANCELADO: '#c92c2c',
      CONCLUIDO: '#28128a',
    };
    return value ? (cores[value] ?? 'secondary') : 'secondary';
  }

  statusLabel(value: PlanoTrabalhoStatus | undefined, plano?: PlanoTrabalho): string {
    return planoTrabalhoStatusLabel(value, plano);
  }

  isPlanoDoDia(p: PlanoTrabalho): boolean {
    if (!p.data_inicio || !p.data_fim) return false;
    const hoje = new Date();
    hoje.setHours(0, 0, 0, 0);
    const inicio = new Date(p.data_inicio);
    inicio.setHours(0, 0, 0, 0);
    const fim = new Date(p.data_fim);
    fim.setHours(0, 0, 0, 0);
    return inicio <= hoje && fim >= hoje;
  }

  novoPlano() {
    this.router.navigate(['gestao', 'plano-trabalho-v2', 'novo']);
  }

  detalhesDoPlano(p: PlanoTrabalho) {
    this.router.navigate(['gestao', 'plano-trabalho-v2', 'consultar', p.id]);
  }

  editarPlano(p: PlanoTrabalho) {
    this.router.navigate(['gestao', 'plano-trabalho-v2', 'editar', p.id]);
  }

  abrirLogs(p: PlanoTrabalho) {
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

    const portal = new ComponentPortal(PlanoTrabalhoLogsModalComponent, null, this.injector);
    const componentRef = this.logsOverlayRef.attach(portal);
    componentRef.setInput('plano', p);
    componentRef.instance.modalClosed.subscribe(() => this.fecharLogs());
  }

  fecharLogs() {
    this.logsOverlayRef?.dispose();
    this.logsOverlayRef = null;
  }

  assinarPlano(p: PlanoTrabalho) {
    const chd = Number((p as any).carga_trabalho_total) || 0;
    this.assinatura.init(p, [{ forca_trabalho: chd }]);
    this.assinatura.onAfterAssinar = () => this.facade.load();
    this.assinatura.onAfterCancelar = () => this.facade.load();
    if (p.documento_id) {
      this.assinatura.abrirConfirmacaoAssinatura();
    } else {
      this.router.navigate(['gestao', 'plano-trabalho-v2', 'consultar', p.id]);
    }
  }

  cancelarAssinaturaPlano(p: PlanoTrabalho) {
    const chd = Number((p as any).carga_trabalho_total) || 0;
    this.assinatura.init(p, [{ forca_trabalho: chd }]);
    this.assinatura.onAfterCancelar = () => this.facade.load();
    this.assinatura.abrirConfirmacaoCancelamento();
  }

  verTcrDoPlanoAssinatura() {
    const id = this.assinatura.plano()?.id;
    if (id) {
      this.assinatura.confirmandoAssinatura.set(false);
      this.router.navigate(['gestao', 'plano-trabalho-v2', 'tcr', id]);
    }
  }

  confirmarAssinaturaEAtualizar() {
    this.assinatura.confirmarAssinatura();
  }

  confirmarCancelamentoEAtualizar() {
    this.assinatura.confirmarCancelamentoAssinatura();
  }

  arquivarPlano(p: PlanoTrabalho) {
    this.confirmacaoPendente.set({
      titulo: 'Arquivar Plano de Trabalho',
      mensagem: 'Ao arquivar este Plano de Trabalho, ele será removido da tela, ficando disponível apenas quando consultado. Deseja confirmar?',
      onConfirm: () => this.arquivarPlanoUC.execute(p.id).subscribe(() => {
        this.applyFiltersAndLoad(false);
        this.message.success('Plano de trabalho arquivado com sucesso.');
      })
    });
  }

  desarquivarPlano(p: PlanoTrabalho) {
    this.confirmacaoPendente.set({
      titulo: 'Desarquivar Plano de Trabalho',
      mensagem: 'Ao desarquivar este Plano de Trabalho, ele voltará a ser exibido na listagem. Deseja confirmar?',
      onConfirm: () => this.planoApi.unarchive(p.id).subscribe(() => {
        this.applyFiltersAndLoad(false);
        this.message.success('Plano de trabalho desarquivado com sucesso.');
      })
    });
  }

  clonarPlano(p: PlanoTrabalho) {
    this.router.navigate(['gestao', 'plano-trabalho-v2', 'novo'], { queryParams: { clone_de: p.id } });
    // this.confirmacaoPendente.set({
    //   titulo: 'Clonar Plano de Trabalho',
    //   mensagem: 'Você será redirecionado para a tela de criação com os dados deste plano pré-preenchidos (exceto datas). Os percentuais de contribuição serão zerados e vínculos com entregas indisponíveis não serão copiados.',
    //   onConfirm: () => this.router.navigate(['gestao', 'plano-trabalho-v2', 'novo'], { queryParams: { clone_de: p.id } })
    // });
  }

  excluirPlano(p: PlanoTrabalho) {
    this.confirmacaoPendente.set({
      titulo: 'Excluir Plano de Trabalho',
      mensagem: 'Ao excluir este Plano de Trabalho, ele será removido definitivamente do sistema. Essa ação é irreversível. Deseja confirmar?',
      onConfirm: () => this.excluirPlanoUC.execute(p.id).subscribe(() => this.applyFiltersAndLoad(false))
    });
  }

  cancelarConfirmacao() {
    this.confirmacaoPendente.set(null);
  }

  confirmarAcao() {
    const acao = this.confirmacaoPendente();
    if (!acao) return;
    this.confirmacaoPendente.set(null);
    acao.onConfirm();
  }

  iniciarCancelamento(p: PlanoTrabalho) {
    this.cancelandoPlano.set(p);
    this.justificativaCancelamento.set('');
  }

  cancelarCancelamento() {
    this.cancelandoPlano.set(null);
    this.justificativaCancelamento.set('');
  }

  confirmarCancelamento() {
    const plano = this.cancelandoPlano();
    const justificativa = this.justificativaCancelamento().trim();
    if (!plano || !justificativa) return;

    this.cancelarPlanoUC.execute(plano.id, justificativa).subscribe(() => {
      this.cancelandoPlano.set(null);
      this.justificativaCancelamento.set('');
      this.applyFiltersAndLoad(false);
    });
  }

  iniciarEncerramento(p: PlanoTrabalho) {
    this.encerrando.set(p);
    this.justificativaEncerramento.set('');
  }

  cancelarEncerramento() {
    this.encerrando.set(null);
    this.justificativaEncerramento.set('');
  }

  confirmarEncerramento() {
    const plano = this.encerrando();
    const justificativa = this.justificativaEncerramento().trim();
    if (!plano || !justificativa) return;

    this.encerrarPlanoUC.execute(plano.id, justificativa).subscribe(() => {
      this.encerrando.set(null);
      this.justificativaEncerramento.set('');
      this.applyFiltersAndLoad(false);
    });
  }
}
