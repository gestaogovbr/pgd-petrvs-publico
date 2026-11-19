import {
  ChangeDetectionStrategy,
  Component,
  computed,
  ElementRef,
  inject,
  input,
  OnInit,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { finalize } from 'rxjs';
import {
  EntregaDetalhe,
  PlanoEntregaApiClient,
  RegistroExecucaoItem,
} from '../../infra/plano-entrega-api.client';
import { MetaValorPipe } from '../meta-valor.pipe';
import { BrDatetimePickerDisplayFixDirective } from 'src/app/v2/components/br-datetime-picker-display-fix/br-datetime-picker-display-fix.directive';
import { EntregaCabecalhoComponent } from './entrega-cabecalho.component';

interface InclusaoFormControls {
  valor_atingido: FormControl<string>;
  data_referencia: FormControl<Date | string | null>;
  detalhamento: FormControl<string>;
}

/**
 * Modal Execução da Entrega (Registros de Execução — RN05-52).
 *
 * Cabeçalho com identificador (link para a Tela da Entrega), nome e barra de
 * progresso; bloco de inclusão de novo registro; e histórico (timeline) dos
 * registros com edição inline conforme permissão.
 */
@Component({
  selector: 'app-entrega-execucao-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    WebcomponentsAngularModule,
    MetaValorPipe,
    BrDatetimePickerDisplayFixDirective,
    EntregaCabecalhoComponent,
  ],
  templateUrl: './entrega-execucao-modal.component.html',
  styleUrl: './entrega-execucao-modal.component.scss',
})
export class EntregaExecucaoModalComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(PlanoEntregaApiClient);

  /**
   * Referência ao `<form>` nativo do bloco de inclusão. Usado para disparar
   * `reset()`, que aciona o `formResetCallback` dos br-input (form-associated)
   * e reescreve o valor exibido no shadow DOM.
   */
  private readonly formRef = viewChild<ElementRef<HTMLFormElement>>('formRef');

  /** ID do plano de entregas ao qual a entrega pertence. */
  readonly planoEntregaId = input.required<string>();

  /** Detalhe da entrega (nome, meta, situação, permissões). */
  readonly entrega = input.required<EntregaDetalhe>();

  /** Emitido quando o modal é fechado. Informa se houve alteração persistida. */
  readonly modalClosed = output<{ houveAlteracao: boolean }>();

  readonly registros = signal<RegistroExecucaoItem[]>([]);
  readonly carregando = signal(false);
  readonly salvando = signal(false);

  /** Confirmação de descarte ao sair com alterações não salvas (RN10-11). */
  readonly confirmandoVoltar = signal(false);
  /** Confirmação prévia à inclusão de um novo registro (RN33-34). */
  readonly confirmandoInclusao = signal(false);

  /** Edição inline: id do registro em edição e campo alvo. */
  readonly editandoId = signal<string | null>(null);
  readonly editValor = signal<string>('');
  readonly editDetalhamento = signal<string>('');

  /** Indica se algum registro foi criado/editado desde a abertura (RN35-36). */
  private houveAlteracao = false;

  static readonly TEXTO_DESCARTE = 'As informações não salvas serão descartadas. Deseja continuar?';
  static readonly TEXTO_PRE_INCLUSAO =
    'Atenção! Após a inclusão deste Registro de Execução, o Registro anterior não poderá mais ter o Valor Atingido alterado. Deseja confirmar?';

  readonly textoDescarte = EntregaExecucaoModalComponent.TEXTO_DESCARTE;
  readonly textoPreInclusao = EntregaExecucaoModalComponent.TEXTO_PRE_INCLUSAO;

  readonly form: FormGroup<InclusaoFormControls> = this.fb.group({
    // RN14/RN31: Valor Atingido vazio é tratado como igual ao Valor anterior —
    // por isso o campo não é required (o pattern valida apenas quando preenchido).
    valor_atingido: this.fb.nonNullable.control('', [Validators.pattern(/^\d+(,\d)?$/)]),
    data_referencia: this.fb.control<Date | string | null>(null, [Validators.required]),
    detalhamento: this.fb.nonNullable.control('', [Validators.maxLength(1000)]),
  });

  /**
   * RN04/RN51: inclusão e edição só quando pode gerir os Registros de Execução e a
   * Entrega não está Finalizada. Usa `pode_gerir_registro_execucao` (RN01-04) porque
   * a gestão dos registros também contempla o Ponto Focal, diferentemente do ciclo
   * de vida da Entrega (`pode_gerir`).
   */
  readonly podeGerir = computed(() => this.entrega().permissoes?.pode_gerir_registro_execucao ?? false);
  readonly finalizada = computed(() => this.entrega().situacao === 'FINALIZADA');
  readonly controlesHabilitados = computed(() => this.podeGerir() && !this.finalizada());

  /** Espelha a data de referência como signal, para recalcular o "Valor anterior". */
  private readonly dataReferenciaValue = signal<Date | string | null>(null);

  /**
   * Registro vizinho anterior: o de maior data de referência estritamente menor
   * que a data informada. `null` quando não há anterior (usa-se o progresso inicial).
   */
  readonly registroAnterior = computed(() => this.registroAnteriorA(this.dataReferenciaValue()));

  /**
   * Registro vizinho seguinte: o de menor data de referência estritamente maior
   * que a data informada. `null` quando não há seguinte (data igual/posterior ao
   * último registro).
   */
  readonly registroSeguinte = computed(() => this.registroSeguinteA(this.dataReferenciaValue()));

  /**
   * "Valor anterior": valor do último registro com data de referência anterior à
   * data informada; na ausência de anterior, o progresso inicial da Entrega.
   * Somente leitura — serve de referência ao lado do Valor Atingido.
   */
  readonly valorAnterior = computed(() => {
    const anterior = this.registroAnterior();
    if (anterior) return anterior.valor_atingido;
    return this.entrega().progresso_inicio ?? 0;
  });

  /**
   * "Valor seguinte": valor do registro imediatamente posterior à data informada,
   * ou `null` quando não existe (limite superior do Valor Atingido).
   */
  readonly valorSeguinte = computed<number | null>(() => this.registroSeguinte()?.valor_atingido ?? null);

  /**
   * Data que rotula o "Valor anterior": a data de referência do registro vizinho
   * anterior ou, quando não há anterior, a data de início da Entrega (o valor
   * exibido é o progresso inicial). `null` quando a Entrega não tem data de início.
   */
  readonly dataValorAnterior = computed<string | null>(() => {
    const anterior = this.registroAnterior();
    if (anterior) return anterior.data_referencia;
    return this.entrega().data_inicio;
  });

  /** Data que rotula o "Valor seguinte": a data do registro vizinho seguinte. */
  readonly dataValorSeguinte = computed<string | null>(() => this.registroSeguinte()?.data_referencia ?? null);

  constructor() {
    // Mantém o signal da data sincronizado com o control, recalculando o "Valor anterior".
    // O Valor Atingido NÃO é mais apagado ao mudar a data de referência.
    this.form.controls.data_referencia.valueChanges.subscribe((data) => this.dataReferenciaValue.set(data ?? null));
  }

  /**
   * O componente é criado sob demanda pelo pai (`@if`), já com os inputs
   * definidos. Carrega o histórico e, só então, prepara o formulário — o valor
   * default do "Valor Atingido" depende dos registros carregados (RN15-16).
   * Roda em ngOnInit (não no constructor) porque `planoEntregaId` e `entrega`
   * são inputs obrigatórios e ainda não têm valor durante a construção.
   */
  ngOnInit(): void {
    this.houveAlteracao = false;
    this.carregarHistorico(() => this.prepararFormulario());
  }

  // ── Formulário de inclusão ────────────────────────────────────────

  /** Valor Atingido informado convertido para número (vírgula decimal — RN19), ou null. */
  private valorInformado(): number | null {
    return this.parseValor(this.form.controls.valor_atingido.value);
  }

  /**
   * Valor Atingido efetivo: o informado ou, quando o campo está vazio, o Valor
   * anterior — vazio comporta-se como "igual ao Valor anterior" (RN14/RN31).
   */
  private valorEfetivo(): number {
    return this.valorInformado() ?? this.valorAnterior();
  }

  /** Converte a string do campo (vírgula decimal) em número, ou null se vazio/inválido. */
  private parseValor(valor: string | null | undefined): number | null {
    const raw = valor?.trim();
    if (!raw) return null;
    const normalizado = Number(raw.replace(',', '.'));
    return Number.isFinite(normalizado) ? normalizado : null;
  }

  /**
   * Registro com a maior data de referência estritamente anterior à data informada.
   * Retorna null quando não há registro anterior (usa-se então o progresso inicial).
   */
  private registroAnteriorA(data: Date | string | null): RegistroExecucaoItem | null {
    const limite = this.paraDia(data);
    if (limite === null) return null;

    let anterior: RegistroExecucaoItem | null = null;
    for (const registro of this.registros()) {
      const ref = this.paraDia(registro.data_referencia);
      if (ref === null || ref >= limite) continue;
      if (anterior === null || this.paraDia(anterior.data_referencia)! < ref) {
        anterior = registro;
      }
    }
    return anterior;
  }

  /**
   * Registro com a menor data de referência estritamente posterior à data
   * informada. Retorna null quando a data é igual ou posterior ao último registro.
   */
  private registroSeguinteA(data: Date | string | null): RegistroExecucaoItem | null {
    const limite = this.paraDia(data);
    if (limite === null) return null;

    let seguinte: RegistroExecucaoItem | null = null;
    for (const registro of this.registros()) {
      const ref = this.paraDia(registro.data_referencia);
      if (ref === null || ref <= limite) continue;
      if (seguinte === null || this.paraDia(seguinte.data_referencia)! > ref) {
        seguinte = registro;
      }
    }
    return seguinte;
  }

  /** Converte uma data (Date/string 'YYYY-MM-DD...') para o timestamp do início do dia. */
  private paraDia(valor: Date | string | null): number | null {
    if (!valor) return null;
    if (valor instanceof Date) return new Date(valor.getFullYear(), valor.getMonth(), valor.getDate()).getTime();
    const match = valor.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return null;
    const [, ano, mes, dia] = match;
    return new Date(Number(ano), Number(mes) - 1, Number(dia)).getTime();
  }

  /** RN31: habilita Salvar quando há alteração do Valor ou preenchimento do Detalhamento. */
  get isSalvarDesabilitado(): boolean {
    if (!this.controlesHabilitados()) return true;
    if (this.form.invalid) return true;
    if (this.salvando()) return true;
    if (this.erroDataDuplicada()) return true;
    if (this.erroValorMenorQueAnterior()) return true;
    if (this.erroValorMaiorQueSeguinte()) return true;
    if (this.erroValorIgualSemDetalhamento()) return true;
    return !this.temAlteracaoInclusao();
  }

  /** Não é permitido incluir dois Registros de Execução para o mesmo dia. */
  erroDataDuplicada(): boolean {
    const dia = this.paraDia(this.form.controls.data_referencia.value);
    if (dia === null) return false;
    return this.registros().some((r) => this.paraDia(r.data_referencia) === dia);
  }

  /**
   * A mensagem de data duplicada só deve aparecer após o usuário interagir com o
   * campo. O form recém-resetado (pós-salvar) é untouched — se a data padrão
   * colidir com um registro existente, a mensagem não aparece ao salvar, apenas
   * após interação com o campo.
   */
  mostrarErroDataDuplicada(): boolean {
    return this.form.controls.data_referencia.touched && this.erroDataDuplicada();
  }

  /**
   * Meta cumulativa (repeticao_ativa = false): o Valor Atingido deve ser maior ou
   * igual ao Valor anterior (vizinho anterior por data ou progresso inicial). Na
   * Repetição da Meta o valor é livre (sem validação).
   *
   * Valor Atingido vazio é tratado como igual ao Valor anterior (RN14/RN31) —
   * logo, nunca é "menor que o anterior".
   */
  erroValorMenorQueAnterior(): boolean {
    if (this.entrega().repeticao_ativa) return false;
    return this.valorEfetivo() < this.valorAnterior();
  }

  /**
   * Meta cumulativa (repeticao_ativa = false): o Valor Atingido não pode ultrapassar
   * o "Valor seguinte" (registro imediatamente posterior por data) — o registro não
   * pode ficar acima do valor já registrado depois dele. A regra só se aplica quando
   * existe Valor seguinte; na Repetição da Meta o valor é livre (sem validação).
   *
   * Valor igual ao seguinte é permitido, desde que informado o Detalhamento
   * (RN14/RN31). Valor Atingido vazio vale como igual ao Valor anterior.
   */
  erroValorMaiorQueSeguinte(): boolean {
    if (this.entrega().repeticao_ativa) return false;
    const seguinte = this.valorSeguinte();
    if (seguinte === null) return false;
    return this.valorEfetivo() > seguinte;
  }

  /**
   * RN14/RN31: um registro só é válido se agrega informação. Se o Valor Atingido
   * for igual ao Valor anterior — inclusive quando o campo está vazio —, é
   * obrigatório informar o Detalhamento da Execução.
   */
  erroValorIgualSemDetalhamento(): boolean {
    const temDetalhamento = this.form.controls.detalhamento.value.trim() !== '';
    return this.valorEfetivo() === this.valorAnterior() && !temDetalhamento;
  }

  private temAlteracaoInclusao(): boolean {
    const valorPreenchido = this.form.controls.valor_atingido.value.trim() !== '';
    const detalhamentoPreenchido = this.form.controls.detalhamento.value.trim() !== '';
    return valorPreenchido || detalhamentoPreenchido;
  }

  /** RN10: houve entrada não salva no formulário de inclusão? */
  get isDirty(): boolean {
    return this.temAlteracaoInclusao() || this.editandoId() !== null;
  }

  private prepararFormulario(): void {
    // ORDEM IMPORTANTE: o reset nativo vem primeiro. Ele dispara o
    // `formResetCallback` dos web components, que restaura o `initialValue`
    // capturado na criação do elemento (vazio). Se rodasse depois, apagaria os
    // defaults definidos abaixo — foi o que fazia a data de referência sumir.
    this.formRef()?.nativeElement.reset();

    // Depois o reset do form reativo, com os defaults do domínio (data = hoje).
    this.form.reset({
      valor_atingido: '',
      data_referencia: new Date(),
      detalhamento: '',
    });
    this.dataReferenciaValue.set(new Date());
  }

  onSalvar(): void {
    if (this.isSalvarDesabilitado) return;
    // RN33-34: confirmação prévia quando já existe registro (o anterior será travado).
    if (this.registros().length > 0) {
      this.confirmandoInclusao.set(true);
      return;
    }
    this.executarInclusao();
  }

  confirmarInclusao(): void {
    this.confirmandoInclusao.set(false);
    this.executarInclusao();
  }

  cancelarInclusao(): void {
    this.confirmandoInclusao.set(false);
  }

  private executarInclusao(): void {
    this.salvando.set(true);

    // RN14/RN31: Valor Atingido vazio é tratado como igual ao Valor anterior —
    // o valor efetivo (informado ou anterior) é enviado sem mudança de contrato.
    const valor = this.valorEfetivo();
    const detalhamento = this.form.controls.detalhamento.value.trim();

    this.api.storeRegistroExecucao(this.planoEntregaId(), this.entrega().id, {
      valor_atingido: valor,
      data_referencia: this.formatarData(this.form.controls.data_referencia.value),
      detalhamento: detalhamento !== '' ? detalhamento : null,
    })
      .pipe(finalize(() => this.salvando.set(false)))
      .subscribe({
        next: (registros) => {
          this.registros.set(registros);
          this.houveAlteracao = true;
          setTimeout(() => this.prepararFormulario()); // RN32-VI: mantém a modal para novos registros
        },
        error: () => {}, // o toast de erro é exibido pelo errorInterceptor (v2)
      });
  }

  // ── Edição inline (timeline) ──────────────────────────────────────

  iniciarEdicao(registro: RegistroExecucaoItem): void {
    this.editandoId.set(registro.id);
    this.editValor.set(this.formatarValor(registro.valor_atingido));
    this.editDetalhamento.set(registro.detalhamento);
  }

  cancelarEdicao(): void {
    this.editandoId.set(null);
  }

  onEditValor(event: Event): void {
    this.editValor.set((event.target as HTMLInputElement)?.value ?? '');
  }

  onEditDetalhamento(event: Event): void {
    this.editDetalhamento.set((event.target as HTMLTextAreaElement)?.value ?? '');
  }

  /**
   * Valor final na edição: o informado quando o registro permite editar o valor;
   * senão o atual (inalterado). Campo vazio não é editado — mantém o valor atual
   * (comporta-se como igual ao Valor anterior, RN14/RN31).
   */
  private valorFinalEdicao(registro: RegistroExecucaoItem): number | null {
    if (!registro.pode_editar_valor) {
      return registro.valor_atingido;
    }
    return this.parseValor(this.editValor()) ?? registro.valor_atingido;
  }

  salvarEdicao(registro: RegistroExecucaoItem): void {
    if (this.salvando()) return;
    this.salvando.set(true);

    // Envia sempre o ESTADO FINAL completo (valor + detalhamento), simplificando a
    // validação no back-end. Registros que não permitem editar o valor reenviam o
    // valor atual (inalterado).
    const detalhe = this.editDetalhamento().trim();
    const payload: { valor_atingido: number | null; detalhamento: string | null } = {
      valor_atingido: this.valorFinalEdicao(registro),
      detalhamento: detalhe !== '' ? detalhe : null,
    };

    this.api.updateRegistroExecucao(this.planoEntregaId(), this.entrega().id, registro.id, payload)
      .pipe(finalize(() => this.salvando.set(false)))
      .subscribe({
        next: (registros) => {
          this.registros.set(registros);
          this.houveAlteracao = true;
          this.editandoId.set(null);
        },
        error: () => {}, // o toast de erro é exibido pelo errorInterceptor (v2)
      });
  }

  // ── Navegação / fechamento ────────────────────────────────────────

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
    this.modalClosed.emit({ houveAlteracao: this.houveAlteracao });
  }

  // ── Helpers ───────────────────────────────────────────────────────

  getErroValor(): string {
    const control = this.form.controls.valor_atingido;
    if (control.touched && control.errors) {
      if (control.errors['pattern']) return 'Use vírgula como separador e no máximo uma casa decimal.';
      return 'Valor inválido.';
    }
    if (this.erroValorMenorQueAnterior()) {
      return 'O Valor Atingido deve ser maior ou igual ao Valor anterior.';
    }
    if (this.erroValorMaiorQueSeguinte()) {
      return 'O Valor Atingido deve ser menor ou igual ao Valor seguinte.';
    }
    return '';
  }

  /**
   * RN14/RN31: quando o Valor Atingido não muda em relação ao Valor anterior —
   * inclusive quando o campo está vazio —, o Detalhamento da Execução torna-se
   * obrigatório (o registro precisa agregar algo).
   */
  getErroDetalhamento(): string {
    if (!this.form.controls.detalhamento.touched) return '';
    if (this.erroValorIgualSemDetalhamento()) {
      return 'O Detalhamento da Execução é obrigatório quando não há alteração no Valor Atingido.';
    }
    return '';
  }

  private carregarHistorico(onCarregado?: () => void): void {
    this.carregando.set(true);
    this.api.listRegistrosExecucao(this.planoEntregaId(), this.entrega().id)
      .pipe(finalize(() => this.carregando.set(false)))
      .subscribe({
        next: (registros) => {
          this.registros.set(registros);
          onCarregado?.();
        },
        error: () => {}, // o toast de erro é exibido pelo errorInterceptor (v2)
      });
  }

  private formatarValor(valor: number): string {
    return valor.toString().replace('.', ',');
  }

  private formatarData(valor: Date | string | null): string {
    if (!valor) return '';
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
