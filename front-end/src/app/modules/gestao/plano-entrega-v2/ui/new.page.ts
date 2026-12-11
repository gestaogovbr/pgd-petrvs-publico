import { ChangeDetectionStrategy, Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { ActivatedRoute } from '@angular/router';
import { RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { distinctUntilChanged, finalize, merge } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { VoltarNavegacaoService } from 'src/app/v2/services/voltar-navegacao.service';
import { SelectOption } from 'src/app/v2/domain/select-option';
import { UnidadeService, UnidadeResumo } from 'src/app/v2/services/unidade.service';
import { AuthService } from 'src/app/services/auth.service';
import { ProgramaApiService } from 'src/app/v2/services/programa-api.service';
import { ProgramaService } from 'src/app/services/programa.service';
import { Programa } from 'src/app/models/programa.model';
import { PlanoEntregaApiClient } from '../infra/plano-entrega-api.client';

@Component({
  selector: 'app-plano-entrega-v2-new-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, ReactiveFormsModule, WebcomponentsAngularModule, BreadcrumbComponent, RouterLink],
  templateUrl: './new.page.html',
})
export class PlanoEntregaV2NewPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly unidadeService = inject(UnidadeService);
  private readonly auth = inject(AuthService);
  private readonly programaApi = inject(ProgramaApiService);
  private readonly programaService = inject(ProgramaService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly voltarNav = inject(VoltarNavegacaoService);
  private readonly breadcrumb = inject(BreadcrumbService);

  readonly saving = signal(false);
  readonly carregandoRegramento = signal(false);
  /** #2498 RN81-90: id do PE de origem quando a tela está em modo clonagem. */
  readonly cloneDe = signal<string | null>(null);
  readonly cloneDeNumero = signal<number | null>(null);
  readonly erroPeriodo = signal(false);
  readonly erroRegramento = signal('');
  readonly erro = signal<string | null>(null);
  /**
   * #2461 RN08: usuário sem nenhuma unidade executora disponível. Quando verdadeiro,
   * o bloco Informações Gerais abre com todos os campos desabilitados e a tela
   * apresenta a mensagem orientativa, impedindo a inclusão.
   */
  readonly semUnidadeExecutora = signal(false);
  readonly confirmacao = signal<{ titulo: string; mensagem: string; onConfirmar: () => void } | null>(null);

  private readonly unidades = signal<UnidadeResumo[]>([]);
  private readonly selectedUnidadeId = signal('');
  private readonly programas = signal<Programa[]>([]);
  readonly programasVisiveis = signal<Programa[]>([]);
  readonly programaId = signal('');

  readonly form: FormGroup<{
    nome: FormControl<string>;
    unidade_id: FormControl<string>;
    data_inicio: FormControl<string>;
    data_fim: FormControl<string>;
  }> = this.fb.group({
    nome: this.fb.nonNullable.control('', [Validators.required, Validators.maxLength(256)]),
    unidade_id: this.fb.nonNullable.control('', Validators.required),
    data_inicio: this.fb.nonNullable.control('', Validators.required),
    data_fim: this.fb.nonNullable.control('', Validators.required),
  });

  readonly formStatus = signal(this.form.status);

  readonly podeSalvar = computed(() =>
    this.formStatus() === 'VALID' && !!this.programaId() && !this.saving() && !this.erroRegramento() && !this.semUnidadeExecutora()
  );

  readonly unidadesOptions = computed<SelectOption[]>(() => {
    const sel = this.selectedUnidadeId();
    return this.unidades().map(u => ({ value: u.id, label: u.sigla, selected: u.id === sel }));
  });

  readonly programasOptions = computed<SelectOption[]>(() => {
    const sel = this.programaId();
    return this.programasVisiveis().map(p => ({ value: p.id, label: p.nome, selected: p.id === sel }));
  });

  ngOnInit(): void {
    this.form.statusChanges.pipe(
      takeUntilDestroyed(this.destroyRef)
    ).subscribe(status => this.formStatus.set(status));

    this.carregarUnidades();

    // #2498 RN81-90: modo clonagem — pré-preenche nome e unidade do PE de origem
    // (NÃO as datas, RN84). O regramento é resolvido quando as novas datas forem informadas.
    const cloneDe = this.route.snapshot.queryParamMap.get('clone_de');
    if (cloneDe) {
      this.cloneDe.set(cloneDe);
      this.breadcrumb.setLastLabel('Clonar');
      this.prefillClone(cloneDe);
    }

    this.form.controls.unidade_id.valueChanges.pipe(
      distinctUntilChanged(),
      takeUntilDestroyed(this.destroyRef)
    ).subscribe(unidadeId => {
      if (!unidadeId) return;
      this.selectedUnidadeId.set(unidadeId);
      void this.carregarRegramento(unidadeId);
    });

    merge(
      this.form.controls.data_inicio.valueChanges,
      this.form.controls.data_fim.valueChanges
    ).pipe(
      takeUntilDestroyed(this.destroyRef)
    ).subscribe(() => {
      this.erroPeriodo.set(false);
      this.selecionarProgramaPorPeriodo();
    });
  }

  selecionarPrograma(event: any): void {
    const id = event?.detail ?? event?.target?.value ?? event ?? '';
    this.programaId.set(id);
    const dataInicio = this.form.controls.data_inicio.value;
    const dataFim = this.form.controls.data_fim.value;
    if (dataInicio && dataFim) {
      this.validarCoberturaProgramaSelecionado(dataInicio, dataFim);
    }
  }

  voltar(): void {
    if (this.form.dirty) {
      this.confirmacao.set({
        titulo: 'Voltar',
        mensagem: 'Ao voltar, todos os dados serão descartados. Deseja confirmar?',
        onConfirmar: () => this.voltarNav.voltar('/gestao/plano-entrega-v2'),
      });
      return;
    }
    this.voltarNav.voltar('/gestao/plano-entrega-v2');
  }

  salvar(): void {
    if (this.saving() || this.form.invalid || !this.programaId() || this.erroRegramento()) return;

    const { data_inicio, data_fim } = this.form.controls;
    if (data_inicio.value && data_fim.value && data_fim.value < data_inicio.value) {
      this.erroPeriodo.set(true);
      return;
    }

    const payload = {
      nome: this.form.controls.nome.value.trim(),
      unidade_id: this.form.controls.unidade_id.value,
      programa_id: this.programaId(),
      data_inicio: this.form.controls.data_inicio.value,
      data_fim: this.form.controls.data_fim.value,
      // #2498 RN81-90: quando presente, o back-end clona as Entregas do PE de origem.
      ...(this.cloneDe() ? { clone_de: this.cloneDe() } : {}),
    };

    this.saving.set(true);
    this.erro.set(null);
    this.api.create(payload)
      .pipe(finalize(() => this.saving.set(false)))
      .subscribe({
        next: res => this.router.navigate(['gestao', 'plano-entrega-v2', 'consultar', res.id]),
        error: () => this.erro.set('Não foi possível salvar o plano de entregas.'),
      });
  }

  private carregarUnidades(): void {
    this.unidadeService.gerenciadasExecutoras().pipe(
      takeUntilDestroyed(this.destroyRef)
    ).subscribe(unidades => {
      this.unidades.set(unidades);

      // #2461 RN08: nenhuma unidade executora disponível — desabilita o bloco
      // Informações Gerais e exibe a mensagem orientativa, impedindo a inclusão.
      if (unidades.length === 0) {
        this.semUnidadeExecutora.set(true);
        this.form.disable();
        return;
      }

      this.semUnidadeExecutora.set(false);
      this.preselecionarUnidadePrioritaria(unidades);
    });
  }

  /**
   * #2461 RN02: pré-seleciona a unidade de maior prioridade — a unidade atual do
   * usuário logado quando ela está entre as gerenciáveis; caso contrário, a primeira
   * da lista (ordenada por prioridade pelo back-end).
   *
   * #2498 RN81-90: em modo clonagem, não sobrescreve a unidade já pré-preenchida
   * a partir do PE de origem.
   */
  private preselecionarUnidadePrioritaria(unidades: UnidadeResumo[]): void {
    if (unidades.length === 0) return;
    if (this.cloneDe() && this.form.controls.unidade_id.value) return;

    const unidadeAtualId = this.auth.unidade?.id;
    const prioritaria = unidades.find(u => u.id === unidadeAtualId) ?? unidades[0];

    this.selectedUnidadeId.set(prioritaria.id);
    this.form.controls.unidade_id.setValue(prioritaria.id);
  }

  /**
   * #2498 RN84/RN87: carrega o PE de origem e pré-preenche nome e unidade (NÃO as
   * datas). As Entregas são clonadas no back-end a partir do clone_de no store.
   */
  private prefillClone(cloneDe: string): void {
    this.api.getById(cloneDe).pipe(
      takeUntilDestroyed(this.destroyRef)
    ).subscribe({
      next: detalhe => {
        this.form.controls.nome.setValue(detalhe.plano.nome);
        this.form.controls.unidade_id.setValue(detalhe.plano.unidade_id);
        this.cloneDeNumero.set(detalhe.plano.numero);
        this.form.markAsPristine();
      },
      error: () => this.erro.set('Não foi possível carregar o Plano de Entregas de origem para clonagem.'),
    });
  }

  private async carregarRegramento(unidadeId: string): Promise<void> {
    if (this.carregandoRegramento()) return;
    this.carregandoRegramento.set(true);
    try {
      this.programas.set(await this.programaApi.buscarPorUnidadeExecutora(unidadeId));
      this.selecionarProgramaPorPeriodo();
    } finally {
      this.carregandoRegramento.set(false);
    }
  }

  private selecionarProgramaPorPeriodo(): void {
    const programas = this.programas();
    if (programas.length === 0) {
      this.programasVisiveis.set([]);
      return;
    }

    const dataInicio = this.form.controls.data_inicio.value;
    const dataFim = this.form.controls.data_fim.value;
    if (!dataInicio || !dataFim) {
      this.programaId.set('');
      this.programasVisiveis.set([]);
      this.erroRegramento.set('Selecione as datas de vigência do plano.');
      return;
    }

    const visiveis = programas.filter(p =>
      String(p.data_inicio).substring(0, 10) <= dataFim && String(p.data_fim).substring(0, 10) >= dataInicio
    );
    this.programasVisiveis.set(visiveis);

    if (visiveis.length === 0) {
      this.programaId.set('');
      this.erroRegramento.set('O período selecionado não possui Regramento ativo. Selecione outro período.');
      return;
    }

    if (visiveis.length === 1) {
      this.programaId.set(visiveis[0].id);
    } else if (!visiveis.find(p => p.id === this.programaId())) {
      this.programaId.set('');
    }

    this.validarCoberturaProgramaSelecionado(dataInicio, dataFim);
  }

  private validarCoberturaProgramaSelecionado(dataInicio: string, dataFim: string): void {
    const programa = this.programasVisiveis().find(p => p.id === this.programaId());
    if (!programa) {
      this.erroRegramento.set('');
      return;
    }

    if (!this.programaService.programaCobrePeriodo(programa, dataInicio, dataFim)) {
      const inicio = String(programa.data_inicio).substring(0, 10).split('-').reverse().join('/');
      const fim = String(programa.data_fim).substring(0, 10).split('-').reverse().join('/');
      this.erroRegramento.set(`O período do plano de entregas deve coincidir integralmente com o período do Regramento: ${inicio} a ${fim}`);
      return;
    }

    this.erroRegramento.set('');
  }
}
