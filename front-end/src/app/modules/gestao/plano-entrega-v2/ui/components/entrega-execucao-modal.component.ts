import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  LOCALE_ID,
  OnInit,
  computed,
  inject,
  input,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BrTableCustomEvent, TableActionClickDetail } from '@govbr-ds/webcomponents';
import { finalize } from 'rxjs';
import {
  EntregaDetalhe,
  PlanoEntregaApiClient,
  RegistroExecucaoV2Item,
  RegistroExecucaoV2Payload,
} from '../../infra/plano-entrega-api.client';
import {
  formatarValorRegistro,
  preCalcularRegistro,
  rotuloAcumulado,
  rotuloRealizadoPeriodo,
} from '../../application/registros-execucao-rotulos';
import { BrDatetimePickerDisplayFixDirective } from 'src/app/v2/components/br-datetime-picker-display-fix/br-datetime-picker-display-fix.directive';
import { BrDatetimePickerRangeFixDirective, limparPickerRange } from 'src/app/v2/components/br-datetime-picker-display-fix/br-datetime-picker-range-fix.directive';
import { BrTableExpandedHeightFixDirective } from 'src/app/v2/components/br-table-expanded-fix/br-table-expanded-height-fix.directive';
import { EntregaCabecalhoComponent } from './entrega-cabecalho.component';

type CampoValor = 'realizado_periodo' | 'acumulado';

type PeriodoRange = { start: Date | null; end: Date | null } | null;

interface RegistroFormControls {
  periodo: FormControl<PeriodoRange>;
  realizado_periodo: FormControl<string>;
  acumulado: FormControl<string>;
  detalhamento: FormControl<string>;
}

// Mesma precisão do back-end: vírgula decimal, até duas casas.
const PADRAO_VALOR = /^\d+(,\d{1,2})?$/;

export const DETALHAMENTO_MAX_CARACTERES = 1000;

export const TEXTO_DESCARTE = 'As informações não salvas serão descartadas. Deseja continuar?';
export const TEXTO_EXCLUSAO =
  'Atenção! Após a exclusão deste Registro de Execução, os valores dos registros posteriores serão recalculados. Deseja confirmar?';

/**
 * Registros de Execução da Entrega por período. O usuário informa o realizado ou o
 * acumulado e o outro é pré-calculado; o servidor recalcula a cadeia ao salvar.
 */
@Component({
  selector: 'app-entrega-execucao-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    WebcomponentsAngularModule,
    BrDatetimePickerDisplayFixDirective,
    BrDatetimePickerRangeFixDirective,
    BrTableExpandedHeightFixDirective,
    EntregaCabecalhoComponent,
  ],
  templateUrl: './entrega-execucao-modal.component.html',
  styleUrl: './entrega-execucao-modal.component.scss',
})
export class EntregaExecucaoModalComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly locale = inject(LOCALE_ID);
  private readonly el = inject<ElementRef<HTMLElement>>(ElementRef);

  readonly planoEntregaId = input.required<string>();

  readonly entrega = input.required<EntregaDetalhe>();

  readonly modalClosed = output<{ houveAlteracao: boolean }>();

  readonly registros = signal<RegistroExecucaoV2Item[]>([]);
  readonly carregando = signal(false);
  readonly salvando = signal(false);
  readonly excluindo = signal(false);

  readonly erro = signal<string | null>(null);

  readonly incluirAtivo = signal(false);
  readonly editandoId = signal<string | null>(null);

  readonly confirmandoVoltar = signal(false);
  readonly confirmandoExclusao = signal<RegistroExecucaoV2Item | null>(null);

  private houveAlteracao = false;

  // Último campo de valor digitado: base do cálculo do outro.
  private campoBase: CampoValor | null = null;

  readonly textoDescarte = TEXTO_DESCARTE;
  readonly textoExclusao = TEXTO_EXCLUSAO;
  readonly detalhamentoMaxCaracteres = DETALHAMENTO_MAX_CARACTERES;

  readonly form: FormGroup<RegistroFormControls> = this.fb.group({
    periodo: this.fb.control<PeriodoRange>(null, [Validators.required]),
    realizado_periodo: this.fb.nonNullable.control('', [Validators.pattern(PADRAO_VALOR)]),
    acumulado: this.fb.nonNullable.control('', [Validators.pattern(PADRAO_VALOR)]),
    detalhamento: this.fb.nonNullable.control('', [Validators.maxLength(DETALHAMENTO_MAX_CARACTERES)]),
  });

  readonly rotuloRealizadoPeriodo = rotuloRealizadoPeriodo;
  readonly rotuloAcumulado = rotuloAcumulado;

  private readonly pickerRange = viewChild<ElementRef<HTMLBrDatetimePickerElement>>('pickerRange');

  // O status do plano (Em Execução) e o gate de gestão vêm do back-end, via `pode_gerir`.
  readonly podeGerir = computed(() => this.entrega().permissoes?.pode_gerir_registro_execucao ?? false);
  readonly finalizada = computed(() => this.entrega().situacao === 'FINALIZADA');
  readonly controlesHabilitados = computed(() => this.podeGerir() && !this.finalizada());
  readonly isMetaPercentual = computed(() => this.entrega().tipo_meta === 'PORCENTAGEM');

  constructor() {
    // O fim do período define o "acumulado anterior": recalcula o campo derivado.
    this.form.controls.periodo.valueChanges.subscribe(() => this.recalcularDerivado());
  }

  ngOnInit(): void {
    this.houveAlteracao = false;
    this.carregarHistorico();
  }

  formatarValorExibicao(valor: number): string {
    return formatarValorRegistro(valor, this.entrega().tipo_meta, this.locale);
  }

  iniciarInclusao(): void {
    if (!this.controlesHabilitados()) return;

    this.erro.set(null);
    this.editandoId.set(null);
    this.limparFormulario();
    const inicio = this.inicioSugerido();
    if (inicio !== null) {
      this.form.controls.periodo.setValue({ start: inicio, end: null });
    }
    this.incluirAtivo.set(true);
  }

  cancelarFormulario(): void {
    this.incluirAtivo.set(false);
    this.erro.set(null);
    this.limparFormulario();
  }

  // Dia seguinte ao maior `periodo_fim` ou, sem registros, o início da Entrega.
  private inicioSugerido(): Date | null {
    let maiorFim: Date | null = null;
    for (const registro of this.registros()) {
      const fim = this.paraData(registro.periodo_fim);
      if (fim !== null && (maiorFim === null || fim > maiorFim)) maiorFim = fim;
    }
    if (maiorFim !== null) {
      return new Date(maiorFim.getFullYear(), maiorFim.getMonth(), maiorFim.getDate() + 1);
    }
    return this.paraData(this.entrega().data_inicio);
  }

  // `rowIndex` conta só as linhas do corpo, na mesma ordem de `registros()` (a linha de inclusão vem por último).
  onAcaoLinha(event: BrTableCustomEvent<TableActionClickDetail>): void {
    const rowIndex = event.detail?.rowIndex;
    if (rowIndex === undefined || rowIndex < 0) return;

    const registro = this.registros()[rowIndex];
    if (!registro || !this.controlesHabilitados()) return;

    switch (event.detail?.label) {
      case 'Editar': if (registro.pode_gerir) this.iniciarEdicao(registro); break;
      case 'Excluir': if (registro.pode_gerir) this.pedirExclusao(registro); break;
      default: break;
    }
  }

  iniciarEdicao(registro: RegistroExecucaoV2Item): void {
    this.erro.set(null);
    this.incluirAtivo.set(false);
    this.campoBase = null;
    this.editandoId.set(registro.id);

    this.form.reset({
      periodo: {
        start: this.paraData(registro.periodo_inicio),
        end: this.paraData(registro.periodo_fim),
      },
      realizado_periodo: this.formatarValorEntrada(registro.realizado_periodo),
      acumulado: this.formatarValorEntrada(registro.acumulado),
      detalhamento: registro.detalhamento ?? '',
    });
  }

  cancelarEdicao(): void {
    this.editandoId.set(null);
    this.erro.set(null);
    this.limparFormulario();
  }

  onValorInput(campo: CampoValor, event: Event): void {
    const bruto = ((event.target as HTMLInputElement | null)?.value ?? '').trim();
    const outro: CampoValor = campo === 'realizado_periodo' ? 'acumulado' : 'realizado_periodo';

    this.form.controls[campo].setValue(bruto, { emitEvent: false, emitModelToViewChange: false });

    if (bruto === '') {
      this.campoBase = null;
      this.escreverDerivado(outro, '');
      return;
    }

    this.campoBase = campo;
    this.recalcularDerivado();
  }

  private recalcularDerivado(): void {
    const campo = this.campoBase;
    if (campo === null) return;

    const valor = this.parseValor(this.form.controls[campo].value);
    if (valor === null) return;

    const calculo = preCalcularRegistro(
      campo === 'realizado_periodo' ? { realizado_periodo: valor } : { acumulado: valor },
      this.acumuladoAnterior(),
    );

    if (campo === 'realizado_periodo') {
      this.escreverDerivado('acumulado', this.formatarValorEntrada(calculo.acumulado));
    } else {
      // Realizado negativo (acumulado menor que o anterior) não é exibido; o erro vem de erroAcumuladoMenorQueAnterior().
      const negativo = calculo.realizado_periodo !== null && calculo.realizado_periodo < 0;
      this.escreverDerivado('realizado_periodo', negativo ? '' : this.formatarValorEntrada(calculo.realizado_periodo));
    }
  }

  // Workaround govbr-ds 2.6.0: o <input> nativo do br-input mantém o texto digitado mesmo após setValue; reescreve-o.
  private escreverDerivado(campo: CampoValor, valor: string): void {
    this.form.controls[campo].setValue(valor);

    const host = this.el.nativeElement.querySelector<HTMLBrInputElement>(`br-input[data-campo="${campo}"]`);
    if (!host) return;
    void host.componentOnReady().then(() => {
      const nativo = host.shadowRoot?.querySelector('input');
      if (nativo && nativo.value !== valor) nativo.value = valor;
    });
  }

  // Acumulado do registro com maior `periodo_fim` < fim informado (exceto o em edição); 0 sem anterior.
  private acumuladoAnterior(): number {
    const idEmEdicao = this.editandoId();
    const fim = this.paraDia(this.form.controls.periodo.value?.end ?? null);

    let anterior: RegistroExecucaoV2Item | null = null;
    let anteriorFim = -Infinity;
    for (const registro of this.registros()) {
      if (registro.id === idEmEdicao) continue;
      const registroFim = this.paraDia(registro.periodo_fim);
      if (registroFim === null) continue;
      if (fim !== null && registroFim >= fim) continue;
      if (registroFim > anteriorFim) {
        anterior = registro;
        anteriorFim = registroFim;
      }
    }
    return anterior?.acumulado ?? 0;
  }

  // O campo base ou, sem base, o realizado e depois o acumulado preenchidos.
  private entradaEfetiva(): { campo: CampoValor; valor: number } | null {
    const candidatos: CampoValor[] = this.campoBase !== null ? [this.campoBase] : ['realizado_periodo', 'acumulado'];
    for (const campo of candidatos) {
      const valor = this.parseValor(this.form.controls[campo].value);
      if (valor !== null) return { campo, valor };
    }
    return null;
  }

  private realizadoEfetivo(): number | null {
    const entrada = this.entradaEfetiva();
    if (entrada === null) return null;
    if (entrada.campo === 'realizado_periodo') return entrada.valor;
    return preCalcularRegistro({ acumulado: entrada.valor }, this.acumuladoAnterior()).realizado_periodo;
  }

  erroPeriodoInvertido(): boolean {
    const { start, end } = this.rangeAtual();
    const inicio = this.paraDia(start);
    const fim = this.paraDia(end);
    return inicio !== null && fim !== null && inicio > fim;
  }

  erroPeriodoForaPrazo(): boolean {
    const { start, end } = this.rangeAtual();
    const inicio = this.paraDia(start);
    const fim = this.paraDia(end);
    const prazoInicio = this.paraDia(this.entrega().data_inicio);
    const prazoFim = this.paraDia(this.entrega().data_fim);

    if (inicio !== null && prazoInicio !== null && inicio < prazoInicio) return true;
    if (fim !== null && prazoFim !== null && fim > prazoFim) return true;
    return false;
  }

  // Realizado 0 (informado ou derivado do acumulado) exige Detalhamento.
  erroRealizadoZeroSemDetalhamento(): boolean {
    const realizado = this.realizadoEfetivo();
    if (realizado === null || realizado !== 0) return false;
    return this.form.controls.detalhamento.value.trim() === '';
  }

  erroAcumuladoMenorQueAnterior(): boolean {
    if (this.entradaEfetiva()?.campo !== 'acumulado') return false;
    const realizado = this.realizadoEfetivo();
    return realizado !== null && realizado < 0;
  }

  private temEntrada(): boolean {
    const { realizado_periodo, acumulado, detalhamento } = this.form.controls;
    return [realizado_periodo.value, acumulado.value, detalhamento.value].some((v) => v.trim() !== '');
  }

  get isSalvarDesabilitado(): boolean {
    if (!this.controlesHabilitados()) return true;
    if (this.salvando()) return true;
    if (this.form.invalid) return true;
    if (this.erroPeriodoInvertido() || this.erroPeriodoForaPrazo()) return true;
    if (this.erroRealizadoZeroSemDetalhamento() || this.erroAcumuladoMenorQueAnterior()) return true;
    return !this.temEntrada();
  }

  get isDirty(): boolean {
    return this.editandoId() !== null || (this.incluirAtivo() && this.temEntrada());
  }

  onSalvar(): void {
    if (this.isSalvarDesabilitado) return;

    const payload = this.montarPayload();
    const idEdicao = this.editandoId();

    this.erro.set(null);
    this.salvando.set(true);

    const requisicao = idEdicao !== null
      ? this.api.updateRegistroExecucaoV2(this.planoEntregaId(), this.entrega().id, idEdicao, payload)
      : this.api.storeRegistroExecucaoV2(this.planoEntregaId(), this.entrega().id, payload);

    requisicao
      .pipe(finalize(() => this.salvando.set(false)))
      .subscribe({
        next: (registros) => {
          this.registros.set(registros);
          this.houveAlteracao = true;
          this.editandoId.set(null);
          this.incluirAtivo.set(false);
          this.limparFormulario();
        },
        error: (err) => this.exibirErroBackend(err, 'Não foi possível salvar o Registro de Execução.'),
      });
  }

  // Exatamente um entre realizado e acumulado; sem valor, envia realizado 0 (exige Detalhamento).
  private montarPayload(): RegistroExecucaoV2Payload {
    const detalhamento = this.form.controls.detalhamento.value.trim();
    const { start, end } = this.rangeAtual();
    const base: RegistroExecucaoV2Payload = {
      periodo_inicio: this.formatarData(start),
      periodo_fim: this.formatarData(end),
      detalhamento: detalhamento !== '' ? detalhamento : null,
    };

    const entrada = this.entradaEfetiva();
    if (entrada === null) return { ...base, realizado_periodo: 0 };
    return entrada.campo === 'realizado_periodo'
      ? { ...base, realizado_periodo: entrada.valor }
      : { ...base, acumulado: entrada.valor };
  }

  pedirExclusao(registro: RegistroExecucaoV2Item): void {
    this.erro.set(null);
    this.confirmandoExclusao.set(registro);
  }

  cancelarExclusao(): void {
    this.confirmandoExclusao.set(null);
  }

  confirmarExclusao(): void {
    const registro = this.confirmandoExclusao();
    if (registro === null || this.excluindo()) return;

    this.excluindo.set(true);
    this.api.deleteRegistroExecucaoV2(this.planoEntregaId(), this.entrega().id, registro.id)
      .pipe(finalize(() => this.excluindo.set(false)))
      .subscribe({
        next: (registros) => {
          this.registros.set(registros);
          this.houveAlteracao = true;
          this.confirmandoExclusao.set(null);
          if (this.editandoId() === registro.id) this.cancelarEdicao();
        },
        error: (err) => {
          this.confirmandoExclusao.set(null);
          this.exibirErroBackend(err, 'Não foi possível excluir o Registro de Execução.');
        },
      });
  }

  onVoltar(): void {
    if (this.isDirty) {
      this.confirmandoVoltar.set(true);
      return;
    }
    this.fechar();
  }

  confirmarVoltar(): void {
    this.confirmandoVoltar.set(false);
    this.fechar();
  }

  cancelarVoltar(): void {
    this.confirmandoVoltar.set(false);
  }

  private fechar(): void {
    this.editandoId.set(null);
    this.incluirAtivo.set(false);
    this.modalClosed.emit({ houveAlteracao: this.houveAlteracao });
  }

  // Usa `error`, `message` ou o primeiro item de `errors` do corpo; senão, o fallback.
  exibirErroBackend(err: unknown, fallback: string): void {
    const corpo = (err as { error?: { error?: unknown; message?: unknown; errors?: unknown } } | null)?.error;

    let mensagem: string | null = null;
    if (typeof corpo?.error === 'string') {
      mensagem = corpo.error;
    } else if (typeof corpo?.message === 'string') {
      mensagem = corpo.message;
    } else if (corpo?.errors && typeof corpo.errors === 'object') {
      const primeira = Object.values(corpo.errors as Record<string, unknown>)[0];
      const texto = Array.isArray(primeira) ? primeira[0] : primeira;
      mensagem = typeof texto === 'string' ? texto : null;
    }

    this.erro.set(mensagem && mensagem.trim() !== '' ? mensagem : fallback);
  }

  private carregarHistorico(): void {
    this.carregando.set(true);
    this.api.listRegistrosExecucaoV2(this.planoEntregaId(), this.entrega().id)
      .pipe(finalize(() => this.carregando.set(false)))
      .subscribe({
        next: (registros) => this.registros.set(registros),
        error: (err) => this.exibirErroBackend(err, 'Não foi possível carregar os Registros de Execução.'),
      });
  }

  private limparFormulario(): void {
    this.campoBase = null;
    this.form.reset({
      periodo: null,
      realizado_periodo: '',
      acumulado: '',
      detalhamento: '',
    });

    // Workaround govbr-ds 2.6.0: reset() não limpa o picker em range; só setRange(null, null) limpa (ver BrDatetimePickerRangeFixDirective).
    void limparPickerRange(this.pickerRange()?.nativeElement ?? null);
  }

  private rangeAtual(): { start: Date | null; end: Date | null } {
    return this.form.controls.periodo.value ?? { start: null, end: null };
  }

  private parseValor(valor: string | null | undefined): number | null {
    const bruto = valor?.trim();
    if (!bruto) return null;
    const numero = Number(bruto.replace(',', '.'));
    return Number.isFinite(numero) ? numero : null;
  }

  private formatarValorEntrada(valor: number | null): string {
    return valor === null ? '' : String(valor).replace('.', ',');
  }

  // Parse manual de 'YYYY-MM-DD' para Date local (evita o deslocamento de fuso do parse UTC).
  private paraData(valor: Date | string | null | undefined): Date | null {
    if (!valor) return null;
    if (valor instanceof Date) return isNaN(valor.getTime()) ? null : valor;
    const match = valor.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return null;
    return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  }

  private paraDia(valor: Date | string | null | undefined): number | null {
    const data = this.paraData(valor);
    return data === null ? null : new Date(data.getFullYear(), data.getMonth(), data.getDate()).getTime();
  }

  private formatarData(valor: Date | string | null): string {
    const data = this.paraData(valor);
    if (data === null) return '';
    const ano = data.getFullYear();
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${ano}-${mes}-${dia}`;
  }
}
