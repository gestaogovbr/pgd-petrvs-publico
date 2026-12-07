import {
  ChangeDetectionStrategy,
  ChangeDetectorRef,
  Component,
  ElementRef,
  inject,
  input,
  OnInit,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule, Validators, AbstractControl, ValidationErrors } from '@angular/forms';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { PlanoEntregaApiClient, PlanoEntregaEntregaPayload, PlanoEntregaEntregaResponse, TipoMeta } from '../../infra/plano-entrega-api.client';
import { UnidadeSelectComponent, UnidadeSelectEvent } from 'src/app/v2/components/unidade-select/unidade-select.component';
import { BrInfoTooltipComponent } from 'src/app/v2/components/br-info-tooltip/br-info-tooltip.component';
import { BrDatetimePickerDisplayFixDirective } from 'src/app/v2/components/br-datetime-picker-display-fix/br-datetime-picker-display-fix.directive';
import { TIPO_META_LABELS } from '../tipo-meta.label';
import { finalize } from 'rxjs';

interface EntregaFormControls {
  descricao_entrega: FormControl<string>;
  descricao: FormControl<string>;
  data_inicio: FormControl<Date | string | null>;
  data_fim: FormControl<Date | string | null>;
  tipo_meta: FormControl<string>;
  meta_valor: FormControl<number | null>;
  descricao_meta: FormControl<string>;
  demandante_id: FormControl<string>;
  destinatario: FormControl<string>;
}

/** Limites do valor da meta conforme o tipo (RN24). */
const META_PERCENTUAL_MAXIMO = 1000;
const META_QUANTITATIVO_MAXIMO = 999999;
const META_CASAS_DECIMAIS = 2;

/**
 * Valida o valor da meta conforme o tipo de meta do form (RN24):
 * PORCENTAGEM → maior que 0 e menor que 1000, com no máximo 2 casas decimais;
 * QUANTITATIVO → até 999999. Ignora valores vazios (obrigatoriedade é do required).
 *
 * O tipo é lido do controle irmão `tipo_meta` via parent — a validação reage
 * à troca do tipo quando o form revalida (o trocar de tipo revalida via
 * updateValueAndValidity no onTipoMetaChange da modal).
 */
function metaValorValido(control: AbstractControl): ValidationErrors | null {
  const valor = control.value;
  if (valor === null || valor === undefined || valor === '') return null;

  const tipoMeta = control.parent?.get('tipo_meta')?.value;
  const numero = Number(valor);

  if (tipoMeta === 'PORCENTAGEM') {
    if (numero <= 0 || numero >= META_PERCENTUAL_MAXIMO) {
      return { metaValorForaDoIntervalo: true };
    }

    return null;
  }

  if (numero > META_QUANTITATIVO_MAXIMO) {
    return { metaValorAcimaDoTeto: true };
  }

  if (Math.round(numero * 10 ** META_CASAS_DECIMAIS) !== numero * 10 ** META_CASAS_DECIMAIS) {
    return { metaValorCasasDecimais: true };
  }

  return null;
}

@Component({
  selector: 'app-entrega-dados-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    WebcomponentsAngularModule,
    UnidadeSelectComponent,
    BrInfoTooltipComponent,
    BrDatetimePickerDisplayFixDirective,
  ],
  templateUrl: './entrega-dados-modal.component.html',
  styleUrl: './entrega-dados-modal.component.scss',
})
export class EntregaDadosModalComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly cdr = inject(ChangeDetectorRef);

  /**
   * Referência ao `<form>` nativo. Usado para disparar `reset()` e, com isso, o
   * `formResetCallback` dos br-input — o único caminho que reescreve o valor
   * exibido no shadow DOM (o `writeValue` do Angular não o atualiza).
   */
  private readonly formRef = viewChild<ElementRef<HTMLFormElement>>('formRef');

  /** ID do plano de entregas ao qual a entrega pertence */
  readonly planoEntregaId = input.required<string>();

  /** Entrega existente para edição. Se null, modo cadastro. */
  readonly entrega = input<PlanoEntregaEntregaResponse | null>(null);

  /** Emitido quando a entrega é salva com sucesso */
  readonly saved = output<PlanoEntregaEntregaResponse>();

  /** Emitido quando o modal é fechado sem salvar */
  readonly modalClosed = output<void>();

  readonly saving = signal(false);
  readonly confirmandoVoltar = signal(false);

  /** Dados de exibição do demandante selecionado (para o unidade-select em modo edição) */
  readonly demandanteSigla = signal('');
  readonly demandanteNome = signal('');

  readonly form: FormGroup<EntregaFormControls> = this.fb.group({
    descricao: this.fb.nonNullable.control('', [Validators.required, Validators.maxLength(200)]),
    descricao_entrega: this.fb.nonNullable.control('', [Validators.required, Validators.maxLength(500)]),
    demandante_id: this.fb.nonNullable.control('', [Validators.required]),
    destinatario: this.fb.nonNullable.control('', [Validators.required, Validators.maxLength(100)]),
    data_inicio: this.fb.control<Date | string | null>(null, [Validators.required]),
    data_fim: this.fb.control<Date | string | null>(null, [Validators.required]),
    tipo_meta: this.fb.nonNullable.control('QUANTIDADE', [Validators.required]),
    meta_valor: this.fb.control<number | null>(null, [Validators.required, Validators.min(0.1), metaValorValido]),
    descricao_meta: this.fb.nonNullable.control('', [Validators.maxLength(500)]),
  });

  /**
   * Opções do Tipo de meta (RN24-A). Restrito a Quantidade e Percentual.
   * Marca `selected` na opção atual: o br-select processa as options antes do writeValue.
   */
  get tipoMetaSelectOptions(): { value: TipoMeta; label: string; selected: boolean }[] {
    const atual = this.form.controls.tipo_meta.value;
    return [
      { value: 'QUANTIDADE', label: TIPO_META_LABELS.QUANTIDADE, selected: atual === 'QUANTIDADE' },
      { value: 'PORCENTAGEM', label: TIPO_META_LABELS.PORCENTAGEM, selected: atual === 'PORCENTAGEM' },
    ];
  }

  /** RN24-B: quando o tipo de meta é Percentual, o valor é exibido como percentual. */
  get isMetaPercentual(): boolean {
    return this.form.controls.tipo_meta.value === 'PORCENTAGEM';
  }

  /** RN24: granularidade do input da meta (ambos os tipos → 0,01). */
  get metaStep(): number {
    return 0.01;
  }

  /** RN24: menor valor válido do input da meta. */
  get metaMin(): number {
    return 0.01;
  }

  /** Converte o valor do datetime-picker (string 'YYYY-MM-DD' ou Date) em Date local. */
  private paraDate(valor: Date | string | null): Date | null {
    if (!valor) return null;
    if (valor instanceof Date) return valor;
    const match = valor.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return null;
    const [, ano, mes, dia] = match;
    return new Date(Number(ano), Number(mes) - 1, Number(dia));
  }

  readonly tooltips = {
    meta_valor: 'Informe a quantidade ou o percentual que deverá ser alcançado ao final deste plano de entregas.',
  };

  get isEdicao(): boolean {
    return this.entrega() !== null;
  }

  get isSalvarDesabilitado(): boolean {
    if (this.form.invalid) return true;
    return this.saving();
  }

  get isDirty(): boolean {
    return this.form.dirty;
  }

  /** Retorna 'danger' se o campo foi tocado e tem erro, senão undefined */
  getState(controlName: keyof EntregaFormControls): 'danger' | undefined {
    const control = this.form.get(controlName);
    return control?.touched && control?.errors ? 'danger' : undefined;
  }

  /** Retorna a mensagem de erro do campo, ou string vazia */
  getErro(controlName: keyof EntregaFormControls): string {
    const control = this.form.get(controlName);
    if (!control?.touched || !control?.errors) return '';

    const erros = control.errors;
    if (erros['required']) return 'Campo obrigatório.';
    if (erros['maxlength']) return `Máximo de ${erros['maxlength'].requiredLength} caracteres.`;
    if (erros['metaValorForaDoIntervalo']) return 'Quando a meta é percentual, o valor deve ser maior que 0 e menor que 1000.';
    if (erros['metaValorCasasDecimais']) {
      return this.isMetaPercentual
        ? 'Quando a meta é percentual, o valor deve ter no máximo 2 casas decimais.'
        : 'Quando a meta é quantitativa, o valor deve ter no máximo 2 casas decimais.';
    }
    if (erros['metaValorAcimaDoTeto']) return 'Quando a meta é quantitativa, o valor deve ser de até 999999.';
    if (erros['min']) {
      if (controlName === 'meta_valor') return 'A meta deve ser um valor positivo.';
      return `Valor mínimo: ${erros['min'].min}.`;
    }
    return 'Campo inválido.';
  }

  constructor() {
    this.configurarRevalidacaoDaMetaAoTrocarTipo();
    this.configurarSanitizacaoDaMeta();

    // Sob OnPush, atualizações programáticas do form vindas de componentes
    // filhos (ex.: unidade-select → demandante_id) não marcam este componente
    // como dirty. Observar statusChanges garante que o estado do botão Salvar
    // ([disabled]="isSalvarDesabilitado") seja reavaliado.
    this.form.statusChanges
      .pipe(takeUntilDestroyed())
      .subscribe(() => this.cdr.markForCheck());
  }

  /**
   * #2495 RN24: sanitiza o valor da meta para o formato esperado pelo tipo —
   * ambos os tipos com no máximo 2 casas decimais (arredonda). A guarda
   * (`Number(valor) !== sanitizado`) evita recursão: setar o valor dispara
   * valueChanges de novo, e o valor já sanitizado não é re-setado.
   *
   * Valores fora dos limites do tipo NÃO são sanitizados: arredondar poderia
   * mascarar a violação (ex.: 999999.01 → 999999), deixando o teto passar —
   * nesses casos o validador mantém o erro para o usuário corrigir.
   */
  private configurarSanitizacaoDaMeta(): void {
    this.form.controls.meta_valor.valueChanges.subscribe((valor) => {
      if (valor === null || valor === undefined) return;

      // Fora dos limites: deixa o validador acusar (não mascara a violação).
      const numero = Number(valor);
      if (numero <= 0 || numero >= META_QUANTITATIVO_MAXIMO) return;
      if (this.isMetaPercentual && numero >= META_PERCENTUAL_MAXIMO) return;

      const sanitizado = Number(Number(valor).toFixed(META_CASAS_DECIMAIS));

      if (numero !== sanitizado) {
        this.form.controls.meta_valor.setValue(sanitizado);
      }
    });
  }

  /**
   * #2495 RN24: a validação do valor da meta depende do tipo (percentual ×
   * quantitativo). Ao trocar o tipo, revalida o valor já informado para que o
   * erro apareça (ou suma) imediatamente.
   */
  private configurarRevalidacaoDaMetaAoTrocarTipo(): void {
    this.form.controls.tipo_meta.valueChanges.subscribe(() => {
      this.form.controls.meta_valor.updateValueAndValidity();
    });
  }

  /**
   * Preenche o formulário na abertura (apenas no modo edição). Roda em ngOnInit
   * (não no constructor) porque depende do input `entrega()`, ainda indefinido
   * na construção.
   *
   * O preenchimento é SÍNCRONO: escreve o `value` dos pickers (via CVA) antes de
   * o shadow DOM montar, e a exibição do texto é garantida pela
   * BrDatetimePickerDisplayFixDirective, cujo `afterNextRender` roda depois do
   * ngOnInit (quando o valor já está no control). Preencher num setTimeout
   * quebraria isso: rodaria DEPOIS do afterNextRender da diretiva, reescrevendo
   * o `value` quando a correção já passou.
   *
   * No modo cadastro não há preenchimento: o componente é recriado a cada
   * abertura (`@if` do pai), então o form já nasce com os defaults do
   * `fb.group`. O `resetarFormulario` (com reset nativo) fica reservado ao
   * descartar/voltar, quando o `formRef` já está disponível.
   */
  ngOnInit(): void {
    if (this.entrega()) {
      this.preencherCamposEdicao();
    }
  }

  /** Handler de seleção de demandante via unidade-select (atualiza exibição; valor/touched são geridos pelo formControlName) */
  onDemandanteSelected(evento: UnidadeSelectEvent): void {
    this.demandanteSigla.set(evento.sigla);
    this.demandanteNome.set(evento.nome);
    this.cdr.markForCheck();
  }

  onSalvar(): void {
    if (this.isSalvarDesabilitado) return;

    this.saving.set(true);

    const payload = this.buildPayload();

    const request$ = this.isEdicao
      ? this.api.updateEntrega(this.planoEntregaId(), this.entrega()!.id, payload)
      : this.api.storeEntrega(this.planoEntregaId(), payload);

    request$.pipe(finalize(() => this.saving.set(false))).subscribe({
      next: (result) => this.saved.emit(result),
      error: () => { },
    });
  }

  onVoltar(): void {
    if (this.isDirty) {
      this.confirmandoVoltar.set(true);
      return;
    }
    this.resetarFormulario();
    this.modalClosed.emit();
  }

  confirmarVoltar(): void {
    this.confirmandoVoltar.set(false);
    this.resetarFormulario();
    this.modalClosed.emit();
  }

  cancelarVoltar(): void {
    this.confirmandoVoltar.set(false);
  }

  /**
   * Restaura o formulário ao estado inicial de cadastro (RN59: descartar dados
   * não salvos). Usa defaults explícitos porque `form.reset()` sem argumentos
   * zera os controls para null, ignorando os valores iniciais declarados.
   *
   * Depois do reset do form reativo, aciona `reset()` no `<form>` nativo: é o que
   * dispara o `formResetCallback` de cada br-input (form-associated), reescrevendo
   * o `<input>` do shadow DOM. Sem isso, o modelo fica limpo mas os campos
   * continuam exibindo o texto anterior — porque o `writeValue` do Angular não
   * atualiza a exibição dos web components governados pelo Stencil.
   */
  private resetarFormulario(): void {
    // ORDEM IMPORTANTE: o reset nativo vem primeiro. Ele dispara o
    // `formResetCallback` dos web components, que restaura o `initialValue`
    // capturado na criação do elemento (vazio). Se rodasse depois, apagaria os
    // defaults definidos abaixo (ex.: `tipo_meta`).
    this.formRef()?.nativeElement.reset();

    this.form.reset({
      descricao_entrega: '',
      descricao: '',
      data_inicio: null,
      data_fim: null,
      tipo_meta: 'QUANTIDADE',
      meta_valor: null,
      descricao_meta: '',
      demandante_id: '',
      destinatario: '',
    });
    this.demandanteSigla.set('');
    this.demandanteNome.set('');
    this.form.markAsPristine();
    this.form.markAsUntouched();
    this.cdr.markForCheck();
  }

  private preencherCamposEdicao(): void {
    const entrega = this.entrega();
    if (!entrega) return;

    this.form.patchValue({
      descricao_entrega: entrega.descricao_entrega ?? '',
      descricao: entrega.descricao ?? '',
      data_inicio: this.paraData(entrega.data_inicio),
      data_fim: this.paraData(entrega.data_fim),
      tipo_meta: entrega.tipo_meta ?? 'QUANTIDADE',
      meta_valor: entrega.meta?.porcentagem ?? entrega.meta?.quantitativo ?? null,
      descricao_meta: entrega.descricao_meta ?? '',
      demandante_id: entrega.unidade_id ?? '',
      destinatario: entrega.destinatario ?? '',
    });

    if (entrega.unidade) {
      this.demandanteSigla.set(entrega.unidade.sigla ?? '');
      this.demandanteNome.set(entrega.unidade.nome ?? '');
    }

    this.form.markAsPristine();
  }

  private buildPayload(): PlanoEntregaEntregaPayload {
    const raw = this.form.getRawValue();
    return {
      descricao_entrega: raw.descricao_entrega.trim(),
      descricao: raw.descricao.trim(),
      data_inicio: this.formatarData(raw.data_inicio),
      data_fim: this.formatarData(raw.data_fim),
      tipo_meta: raw.tipo_meta as TipoMeta,
      // #2495 RN24: valor sanitizado conforme o tipo (ambos com 2 casas),
      // garantindo o formato esperado pelo back-end.
      meta_valor: this.sanitizarMetaValor(raw.meta_valor),
      descricao_meta: raw.descricao_meta.trim(),
      demandante_id: raw.demandante_id,
      destinatario: raw.destinatario.trim(),
    };
  }

  /**
   * #2495 RN24: formata o valor da meta para o formato esperado — no máximo
   * 2 casas decimais (ambos os tipos).
   */
  private sanitizarMetaValor(valor: number | null): number {
    if (valor === null || valor === undefined) return 0;
    return Number(Number(valor).toFixed(META_CASAS_DECIMAIS));
  }

  /**
   * Converte a data recebida do back-end ('YYYY-MM-DD' ou 'YYYY-MM-DD HH:mm:ss')
   * para um Date local (tipo canônico aceito pelo br-datetime-picker).
   */
  private paraData(valor: string | null | undefined): Date | null {
    return this.paraDate(valor ?? null);
  }

  /**
   * Normaliza o valor de data para o formato YYYY-MM-DD esperado pelo back-end.
   * O br-datetime-picker pode retornar um Date, uma string ISO ou já YYYY-MM-DD.
   */
  private formatarData(valor: string | Date | null): string {
    if (!valor) return '';

    // String que já começa com YYYY-MM-DD: extrai direto, sem conversão de timezone
    if (typeof valor === 'string') {
      const match = valor.match(/^(\d{4}-\d{2}-\d{2})/);
      if (match) return match[1];
    }

    const data = valor instanceof Date ? valor : new Date(valor);
    if (isNaN(data.getTime())) return '';

    const ano = data.getFullYear();
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${ano}-${mes}-${dia}`;
  }
}
