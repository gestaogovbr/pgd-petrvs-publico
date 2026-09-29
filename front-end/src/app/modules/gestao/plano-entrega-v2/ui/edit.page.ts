import { ChangeDetectionStrategy, Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router } from '@angular/router';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { distinctUntilChanged, finalize, merge } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { VoltarNavegacaoService } from 'src/app/v2/services/voltar-navegacao.service';
import { SelectOption } from 'src/app/v2/domain/select-option';
import { UnidadeService, UnidadeResumo } from 'src/app/v2/services/unidade.service';
import { ProgramaApiService } from 'src/app/v2/services/programa-api.service';
import { ProgramaService } from 'src/app/services/programa.service';
import { Programa } from 'src/app/models/programa.model';
import { PlanoEntregaApiClient, PlanoEntregaDetalhe } from '../infra/plano-entrega-api.client';

// NOTA (reversível): esta tela permite alterar a Unidade Executora e o Regramento
// na edição. O #2498 (RN14-RN23) não proíbe isso — apenas a RN17 preserva
// o status. Para torná-los imutáveis, exiba-os como leitura e remova os campos do
// payload (e reverta as validações correspondentes no back-end).
@Component({
  selector: 'app-plano-entrega-v2-edit-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, ReactiveFormsModule, WebcomponentsAngularModule, BreadcrumbComponent],
  templateUrl: './edit.page.html',
})
export class PlanoEntregaV2EditPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly unidadeService = inject(UnidadeService);
  private readonly programaApi = inject(ProgramaApiService);
  private readonly programaService = inject(ProgramaService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly voltarNav = inject(VoltarNavegacaoService);

  readonly planoEntregaId: string = this.route.snapshot.params['id'] ?? '';

  readonly loading = signal(true);
  readonly saving = signal(false);
  readonly carregandoRegramento = signal(false);
  readonly erro = signal<string | null>(null);
  readonly erroPeriodo = signal(false);
  readonly erroRegramento = signal('');
  readonly confirmando = signal(false);
  readonly numero = signal<number | null>(null);
  readonly status = signal<string>('');

  /** #2461 RN28: só há ciência (e mensagem correspondente) quando o plano está Em execução. */
  readonly emExecucao = computed(() => this.status() === 'ATIVO');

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
    this.formStatus() === 'VALID' && !!this.programaId() && !this.saving() && !this.erroRegramento()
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
    this.form.statusChanges
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(status => this.formStatus.set(status));

    this.form.controls.unidade_id.valueChanges.pipe(
      distinctUntilChanged(),
      takeUntilDestroyed(this.destroyRef),
    ).subscribe(unidadeId => {
      if (!unidadeId) return;
      this.selectedUnidadeId.set(unidadeId);
      void this.carregarRegramento(unidadeId);
    });

    merge(
      this.form.controls.data_inicio.valueChanges,
      this.form.controls.data_fim.valueChanges,
    ).pipe(
      takeUntilDestroyed(this.destroyRef),
    ).subscribe(() => {
      this.erroPeriodo.set(false);
      this.selecionarProgramaPorPeriodo();
    });

    this.carregar();
  }

  private carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.unidadeService.gerenciadasExecutoras().pipe(
      takeUntilDestroyed(this.destroyRef),
    ).subscribe(unidades => this.unidades.set(unidades));

    this.api.getById(this.planoEntregaId)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: detalhe => this.preencher(detalhe),
        error: () => this.erro.set('Não foi possível carregar o plano de entregas.'),
      });
  }

  private preencher(detalhe: PlanoEntregaDetalhe): void {
    const plano = detalhe.plano;

    if (!this.isEditavel(plano.status)) {
      this.erro.set('Este Plano de Entregas não pode ser editado no status atual.');
      return;
    }

    this.numero.set(plano.numero);
    this.status.set(plano.status ?? '');
    this.selectedUnidadeId.set(plano.unidade?.id ?? '');
    this.programaId.set(plano.programa?.id ?? '');

    this.form.patchValue({
      nome: plano.nome ?? '',
      unidade_id: plano.unidade?.id ?? '',
      data_inicio: this.paraData(plano.data_inicio),
      data_fim: this.paraData(plano.data_fim),
    }, { emitEvent: false });
    this.form.markAsPristine();

    if (plano.unidade?.id) {
      void this.carregarRegramento(plano.unidade.id, plano.programa?.id ?? '');
    }
  }

  private isEditavel(status: string): boolean {
    return status === 'INCLUIDO' || status === 'ATIVO';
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

  solicitarSalvar(): void {
    if (!this.podeSalvar()) return;

    const { data_inicio, data_fim } = this.form.controls;
    if (data_inicio.value && data_fim.value && data_fim.value < data_inicio.value) {
      this.erroPeriodo.set(true);
      return;
    }
    this.erroPeriodo.set(false);
    this.confirmando.set(true);
  }

  cancelarConfirmacao(): void {
    this.confirmando.set(false);
  }

  confirmarSalvar(): void {
    this.confirmando.set(false);
    this.saving.set(true);
    this.erro.set(null);

    const payload = {
      nome: this.form.controls.nome.value.trim(),
      unidade_id: this.form.controls.unidade_id.value,
      programa_id: this.programaId(),
      data_inicio: this.form.controls.data_inicio.value,
      data_fim: this.form.controls.data_fim.value,
    };

    this.api.update(this.planoEntregaId, payload)
      .pipe(finalize(() => this.saving.set(false)))
      .subscribe({
        next: () => this.router.navigate(['gestao', 'plano-entrega-v2', 'consultar', this.planoEntregaId]),
        error: () => this.erro.set('Não foi possível salvar as alterações. Verifique as datas e se as Entregas permanecem dentro da vigência.'),
      });
  }

  voltar(): void {
    this.voltarNav.voltar(`/gestao/plano-entrega-v2/consultar/${this.planoEntregaId}`);
  }

  private async carregarRegramento(unidadeId: string, manterProgramaId = ''): Promise<void> {
    if (this.carregandoRegramento()) return;
    this.carregandoRegramento.set(true);
    try {
      this.programas.set(await this.programaApi.buscarPorUnidadeExecutora(unidadeId));
      if (manterProgramaId) {
        this.programaId.set(manterProgramaId);
      }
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

    // #2461 RN23: o Regramento é atribuído em função da Unidade; na edição, mantida a
    // mesma unidade, preserva-se o regramento atual enquanto ele continuar válido para
    // o período (não troca automaticamente quando há vários programas cobrindo o período).
    // Nunca troca automaticamente quando há vários programas cobrindo o período.
    const atualAindaValido = !!this.programaId() && visiveis.some(p => p.id === this.programaId());

    if (!atualAindaValido) {
      if (visiveis.length === 1) {
        this.programaId.set(visiveis[0].id);
      } else {
        this.programaId.set('');
      }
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

  /** Converte data do back ('YYYY-MM-DD' ou com hora) para 'YYYY-MM-DD'. */
  private paraData(valor: string | null | undefined): string {
    if (!valor) return '';
    const match = valor.match(/^(\d{4}-\d{2}-\d{2})/);
    return match ? match[1] : '';
  }
}
