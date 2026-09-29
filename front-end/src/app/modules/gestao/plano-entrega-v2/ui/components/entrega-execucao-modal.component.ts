import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  input,
  output,
  signal,
  untracked,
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
import { AlcanceMetaPolicy } from '../../application/alcance-meta.policy';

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
  imports: [CommonModule, ReactiveFormsModule, WebcomponentsAngularModule],
  templateUrl: './entrega-execucao-modal.component.html',
  styleUrl: './entrega-execucao-modal.component.scss',
})
export class EntregaExecucaoModalComponent {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(PlanoEntregaApiClient);

  /** ID do plano de entregas ao qual a entrega pertence. */
  readonly planoEntregaId = input.required<string>();

  /** Detalhe da entrega (nome, meta, situação, permissões). */
  readonly entrega = input.required<EntregaDetalhe>();

  /** Controla a visibilidade do modal. */
  readonly visivel = input<boolean>(false);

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
    valor_atingido: this.fb.nonNullable.control('', [Validators.required, Validators.pattern(/^\d+(,\d)?$/)]),
    data_referencia: this.fb.control<Date | string | null>(null, [Validators.required]),
    detalhamento: this.fb.nonNullable.control('', [Validators.maxLength(1000)]),
  });

  /** RN04/RN51: inclusão e edição só quando pode gerir e a Entrega não está Finalizada. */
  readonly podeGerir = computed(() => this.entrega().permissoes?.pode_gerir ?? false);
  readonly finalizada = computed(() => this.entrega().situacao === 'FINALIZADA');
  readonly controlesHabilitados = computed(() => this.podeGerir() && !this.finalizada());

  /** RN13/RN26-29: Alcance da Meta calculado do Valor Atingido informado. */
  readonly alcancePreview = computed(() => {
    const valor = this.parseValor(this.valorAtingidoValue());
    if (valor === null) return null;
    return AlcanceMetaPolicy.calcular(valor, this.entrega().meta_valor);
  });

  /** Espelha o valor do control `valor_atingido` como signal, para reatividade do preview. */
  private readonly valorAtingidoValue = signal<string>('');

  /** Percentual visual da barra do cabeçalho, limitado a 100% (RN07). */
  readonly progressoVisual = computed(() => Math.min(this.entrega().percentual_alcance ?? 0, 100));

  private readonly valorInicial = signal<string>('');

  /** Evita limpar o Valor Atingido durante o preenchimento programático do formulário. */
  private preparandoFormulario = false;

  constructor() {
    // Mantém o signal do valor sincronizado com o control, para o preview reativo do Alcance.
    this.form.controls.valor_atingido.valueChanges.subscribe((valor) => this.valorAtingidoValue.set(valor ?? ''));

    // Ao alterar a data de referência, limpa o Valor Atingido default — mas só se o
    // usuário ainda não o tiver alterado manualmente (mantém o que ele digitou).
    this.form.controls.data_referencia.valueChanges.subscribe(() => {
      if (this.preparandoFormulario) return;
      if (this.form.controls.valor_atingido.value.trim() === this.valorInicial()) {
        this.form.controls.valor_atingido.setValue('');
      }
    });

    // Ao abrir: carrega o histórico e, só então, prepara o formulário — o valor
    // default do "Valor Atingido" depende dos registros carregados (RN15-16).
    effect(() => {
      if (this.visivel()) {
        untracked(() => {
          this.houveAlteracao = false;
          this.carregarHistorico(() => this.prepararFormulario());
        });
      }
    });
  }

  // ── Formulário de inclusão ────────────────────────────────────────

  /** Valor Atingido informado convertido para número (vírgula decimal — RN19), ou null. */
  private valorInformado(): number | null {
    return this.parseValor(this.form.controls.valor_atingido.value);
  }

  /** Converte a string do campo (vírgula decimal) em número, ou null se vazio/inválido. */
  private parseValor(valor: string | null | undefined): number | null {
    const raw = valor?.trim();
    if (!raw) return null;
    const normalizado = Number(raw.replace(',', '.'));
    return Number.isFinite(normalizado) ? normalizado : null;
  }

  /** RN31: habilita Salvar quando há alteração do Valor ou preenchimento do Detalhamento. */
  get isSalvarDesabilitado(): boolean {
    if (!this.controlesHabilitados()) return true;
    if (this.form.invalid) return true;
    if (this.salvando()) return true;
    return !this.temAlteracaoInclusao();
  }

  private temAlteracaoInclusao(): boolean {
    const valorAlterado = this.form.controls.valor_atingido.value.trim() !== this.valorInicial();
    const detalhamentoPreenchido = this.form.controls.detalhamento.value.trim() !== '';
    return valorAlterado || detalhamentoPreenchido;
  }

  /** RN10: houve entrada não salva no formulário de inclusão? */
  get isDirty(): boolean {
    return this.temAlteracaoInclusao() || this.editandoId() !== null;
  }

  private prepararFormulario(): void {
    this.preparandoFormulario = true;

    const ultimoValor = this.valorAtingidoAtual();
    const valorStr = this.formatarValor(ultimoValor);

    this.form.reset({
      valor_atingido: valorStr,
      data_referencia: new Date(),
      detalhamento: '',
    });
    this.valorInicial.set(valorStr);

    this.preparandoFormulario = false;
  }

  /** RN15-16: último valor por data de referência (o histórico vem decrescente), ou 0. */
  private valorAtingidoAtual(): number {
    const registros = this.registros();
    return registros.length > 0 ? registros[0].valor_atingido : 0;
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

    const valor = this.valorInformado();
    if (valor === null) return; // Valor Atingido é obrigatório (RN14/RN31); guarda de segurança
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

  /** Valor final na edição: o informado quando o registro permite editar o valor; senão o atual (inalterado). */
  private valorFinalEdicao(registro: RegistroExecucaoItem): number | null {
    if (!registro.pode_editar_valor) {
      return registro.valor_atingido;
    }
    return this.parseValor(this.editValor());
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
    if (!control.touched || !control.errors) return '';
    if (control.errors['required']) return 'O Valor Atingido é obrigatório.';
    if (control.errors['pattern']) return 'Use vírgula como separador e no máximo uma casa decimal.';
    return 'Valor inválido.';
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
