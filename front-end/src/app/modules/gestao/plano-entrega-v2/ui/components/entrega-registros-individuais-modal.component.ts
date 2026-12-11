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
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BrInfoTooltipComponent } from 'src/app/v2/components/br-info-tooltip/br-info-tooltip.component';
import { BrDatetimePickerDisplayFixDirective } from 'src/app/v2/components/br-datetime-picker-display-fix/br-datetime-picker-display-fix.directive';
import { EntregaCabecalhoComponent } from './entrega-cabecalho.component';
import { finalize } from 'rxjs';
import {
  EntregaDetalhe,
  PlanoEntregaApiClient,
  RegistroExecucaoIndividual,
} from '../../infra/plano-entrega-api.client';
import { AuthService } from 'src/app/services/auth.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { SelectOption, TODOS_SENTINEL } from 'src/app/v2/domain/select-option';
import {
  RegistrosIndividuaisEstado,
  carregarRegistrosIndividuaisEstado,
  limparRegistrosIndividuaisEstado,
  registrosIndividuaisStorageKey,
  salvarRegistrosIndividuaisEstado,
} from '../../application/registros-individuais-estado';

/** Controls do form único de filtros da modal. */
interface FiltrosFormControls {
  participante_id: FormControl<string>;
  periodo_inicio: FormControl<Date | null>;
  periodo_fim: FormControl<Date | null>;
}

/**
 * #2676 Modal "Consolidação dos Registros de Execução Individuais" (RN01-RN21).
 *
 * Apresenta, de forma consolidada, os Registros de Execução Individuais realizados
 * pelos participantes nos Planos de Trabalho vinculados (atual ou anteriormente) à
 * Entrega. Permite filtrar por Período do Plano de Trabalho e por Participante, de
 * forma combinada. Cada registro é exibido em um bloco próprio, em ordem cronológica
 * decrescente (RN17). Somente leitura (consulta histórica).
 *
 * Os três filtros usam Reactive Forms (`formControlName`), como nos modais
 * `entrega-dados-modal` e `entrega-execucao-modal`: os CVAs registrados por
 * `WebcomponentsAngularModule` fazem a ponte com os web components govbr-ds
 * (br-datetime-picker → `TextValueAccessor`; br-select → `SelectValueAccessor`),
 * sem qualquer escrita imperativa no shadow DOM. A exibição do valor inicial dos
 * pickers é garantida globalmente pela `BrDatetimePickerDisplayFixDirective`.
 */
@Component({
  selector: 'app-entrega-registros-individuais-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    RouterLink,
    WebcomponentsAngularModule,
    BrInfoTooltipComponent,
    BrDatetimePickerDisplayFixDirective,
    EntregaCabecalhoComponent,
  ],
  templateUrl: './entrega-registros-individuais-modal.component.html',
  styleUrl: './entrega-registros-individuais-modal.component.scss',
})
export class EntregaRegistrosIndividuaisModalComponent implements OnInit {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly auth = inject(AuthService);
  private readonly filterStorage = inject(FilterStorageService);

  /**
   * Referência ao `<form>` nativo. Usado apenas no "Limpar filtros": `reset()`
   * dispara o `formResetCallback` dos web components form-associated, que é o
   * único caminho que reescreve o valor exibido no shadow DOM dos pickers.
   */
  private readonly formRef = viewChild<ElementRef<HTMLFormElement>>('formRef');

  /** ID do plano de entregas ao qual a entrega pertence. */
  readonly planoEntregaId = input.required<string>();

  /** Detalhe da entrega (cabeçalho: id/numero/nome — RN01/RN02). */
  readonly entrega = input.required<EntregaDetalhe>();

  /** Emitido quando o modal é fechado. */
  readonly modalClosed = output<void>();

  readonly carregando = signal(false);
  readonly registros = signal<RegistroExecucaoIndividual[]>([]);
  readonly participantes = signal<{ usuario_id: string; nome: string }[]>([]);

  /**
   * Filtros (RN06/RN08) — aplicados no servidor, combináveis (RN10/RN11).
   *
   * São projeção derivada do `form` (sincronizadas em `valueChanges`): continuam
   * sendo a única fonte de verdade do que é consultado (`carregar`) e persistido
   * (#2676). O participante é string (`''` = sem filtro); os períodos são
   * `Date | null` (`null` = sem filtro), o mesmo tipo do control e do
   * `br-datetime-picker` — a formatação para a query string fica no
   * `PlanoEntregaApiClient`. Alterar um campo apenas atualiza estes signals — a
   * consulta só ocorre no carregamento inicial e no clique em "Filtrar".
   */
  readonly participanteId = signal<string>('');
  readonly periodoInicio = signal<Date | null>(null);
  readonly periodoFim = signal<Date | null>(null);

  readonly semDados = computed(() => !this.carregando() && this.registros().length === 0);

  /** Form único dos três filtros (Reactive Forms). */
  readonly form: FormGroup<FiltrosFormControls> = this.fb.group({
    participante_id: this.fb.nonNullable.control(''),
    periodo_inicio: this.fb.control<Date | null>(null),
    periodo_fim: this.fb.control<Date | null>(null),
  });

  /**
   * Opções do `br-select` de Participante.
   *
   * O `br-select` exibe a seleção pela `<br-select-option>` marcada como
   * `selected` — o `writeValue` do CVA, sozinho, não garante a exibição inicial.
   * É um getter (não `computed`) porque lê o valor do `FormControl`, que não é
   * signal: um `computed` não recalcularia ao mudar o control.
   */
  get participanteOptions(): SelectOption[] {
    const atual = this.form.controls.participante_id.value;
    return [
      { value: TODOS_SENTINEL, label: 'Todos', selected: atual === TODOS_SENTINEL || atual === '' },
      ...this.participantes().map(p => ({
        value: p.usuario_id,
        label: p.nome,
        selected: p.usuario_id === atual,
      })),
    ];
  }

  static readonly TOOLTIP_PERIODO =
    'Filtre os Registros de Execução Individuais de acordo com o período de vigência do respectivo Plano de Trabalho.';
  static readonly TOOLTIP_ESFORCO_PLANEJADO =
    'Apresenta o percentual de contribuição atribuído para a Entrega no planejamento do Plano de Trabalho multiplicado pela Carga Horária Bruta Disponível no Período Avaliativo.';
  static readonly TOOLTIP_ESFORCO_REALIZADO =
    'Apresenta o percentual de contribuição atribuído para a Entrega na execução do Plano de Trabalho multiplicado pela Carga Horária Bruta Disponível para o Plano. Para Planos de Trabalho concluídos no modelo antigo do sistema, o valor do Esforço Realizado deve ser equivalente ao valor planejado.';

  readonly tooltipPeriodo = EntregaRegistrosIndividuaisModalComponent.TOOLTIP_PERIODO;
  readonly tooltipEsforcoPlanejado = EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_PLANEJADO;
  readonly tooltipEsforcoRealizado = EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_REALIZADO;

  constructor() {
    // Os signals são a projeção derivada do form: qualquer alteração nos campos
    // (via CVA) atualiza os valores usados pela API e pela persistência (string
    // do participante, `Date` dos períodos). Não consulta a API — preserva a
    // semântica "alterar não consulta".
    this.form.valueChanges.pipe(takeUntilDestroyed()).subscribe(valor => {
      const participante = valor.participante_id ?? '';
      this.participanteId.set(participante === TODOS_SENTINEL ? '' : participante);
      this.periodoInicio.set(valor.periodo_inicio ?? null);
      this.periodoFim.set(valor.periodo_fim ?? null);
    });
  }

  /**
   * Restaura os filtros persistidos no form.
   *
   * O `participante_id` (br-select) é restaurado pelo CVA. Os
   * `br-datetime-picker` recebem o `Date` pelo `writeValue` do CVA e a exibição
   * do texto inicial é responsabilidade da
   * {@link BrDatetimePickerDisplayFixDirective} — a correção do bug de
   * inicialização do componente (prop `value` escrita antes de o shadow DOM
   * montar) é global e não precisa mais de tratamento local aqui.
   */
  private restaurarFiltros(estado: RegistrosIndividuaisEstado | null): void {
    this.form.patchValue({
      participante_id: estado?.participanteId ? estado.participanteId : TODOS_SENTINEL,
      // `?? null`: sem estado persistido (ou sem a data), o control deve ficar
      // `null` — nunca `undefined` (o `patchValue` de `undefined` sobrescreveria
      // o default do control e dessincronizaria o contrato `Date | null`).
      periodo_inicio: estado?.periodoInicio ?? null,
      periodo_fim: estado?.periodoFim ?? null,
    });
    this.form.markAsPristine();
  }

  /**
   * O componente é criado sob demanda pelo pai (`@if`), já com os inputs
   * definidos. Carrega a lista completa (sem filtros) na abertura. Roda em
   * ngOnInit (não no constructor) porque `planoEntregaId` e `entrega` são
   * inputs obrigatórios e ainda não têm valor durante a construção.
   *
   * #2676: quando existe estado persistido (voltamos da tela do PT), os filtros
   * são restaurados em vez de resetados — a modal reabre exatamente como estava.
   */
  ngOnInit(): void {
    const estado = carregarRegistrosIndividuaisEstado(this.filterStorage, this.storageKey);

    // Restaura os filtros no form (a exibição das datas nos pickers é
    // responsabilidade da BrDatetimePickerDisplayFixDirective).
    this.restaurarFiltros(estado);

    // Carrega com os filtros restaurados (ou sem filtros, quando não há estado).
    // Os signals ainda não refletiram o patchValue (assíncrono), então os valores
    // iniciais são aplicados explicitamente aqui para a primeira consulta.
    if (estado) {
      this.participanteId.set(estado.participanteId);
      this.periodoInicio.set(estado.periodoInicio);
      this.periodoFim.set(estado.periodoFim);
    } else {
      this.resetarFiltros();
    }
    this.carregar();
  }

  /**
   * Aplica os filtros selecionados e recarrega a lista.
   *
   * Único ponto (além do carregamento inicial) que consulta a API — evita
   * recargas a cada interação com os campos.
   */
  filtrar(): void {
    this.persistirFiltrosAtuais();
    this.carregar();
  }

  /**
   * #2676: disparado no clique do hiperlink do PT (o `routerLink` segue
   * navegando normalmente na SPA). Antes de sair, persiste o estado atual da
   * modal — inclusive o flag `aberto` — para que, ao voltar (`history.back()`),
   * a tela da Entrega reabra a modal com os filtros preservados.
   *
   * Marca a saída como "por navegação": a destruição do modal dispara
   * `brModalBeforeClose` → {@link fechar}, que não pode apagar este estado.
   */
  onPtLinkClick(): void {
    const estado: RegistrosIndividuaisEstado = {
      aberto: true,
      participanteId: this.participanteId(),
      periodoInicio: this.periodoInicio(),
      periodoFim: this.periodoFim(),
    };
    salvarRegistrosIndividuaisEstado(this.filterStorage, this.storageKey, estado);
  }

  /**
   * Zera os filtros e recarrega a lista sem filtros.
   *
   * O `reset()` no `<form>` nativo (na ordem primeiro) dispara o
   * `formResetCallback` dos web components form-associated — é o que esvazia o
   * texto do shadow DOM dos pickers e a exibição do br-select. Em seguida,
   * `form.reset(...)` restaura os defaults do form reativo (o reset nativo
   * sozinho zera os controls para os `initialValue`, capturados na criação).
   */
  limparFiltros(): void {
    this.formRef()?.nativeElement.reset();
    this.form.reset({
      participante_id: TODOS_SENTINEL,
      periodo_inicio: null,
      periodo_fim: null,
    });
    this.persistirFiltrosAtuais();
    this.carregar();
  }

  fechar(): void {
    // #2676: fechamento explícito limpa o estado, evitando reabertura indevida
    // numa visita futura à tela da Entrega.
    limparRegistrosIndividuaisEstado(this.filterStorage, this.storageKey);
    this.modalClosed.emit();
  }

  /** Chave escopada por usuário + Plano de Entregas + Entrega (mesma usada pela página). */
  private get storageKey(): string {
    return registrosIndividuaisStorageKey(this.auth.usuario?.id, this.planoEntregaId(), this.entrega().id);
  }

  /** Mantém o estado persistido coerente com os filtros aplicados em tela. */
  private persistirFiltrosAtuais(): void {
    const estado: RegistrosIndividuaisEstado = {
      aberto: true,
      participanteId: this.participanteId(),
      periodoInicio: this.periodoInicio(),
      periodoFim: this.periodoFim(),
    };
    salvarRegistrosIndividuaisEstado(this.filterStorage, this.storageKey, estado);
  }

  /** Zera os signals de filtro (usado ao abrir sem estado persistido). */
  private resetarFiltros(): void {
    this.participanteId.set('');
    this.periodoInicio.set(null);
    this.periodoFim.set(null);
  }

  private carregar(): void {
    this.carregando.set(true);
    this.api
      .listRegistrosExecucaoIndividuais(this.planoEntregaId(), this.entrega().id, {
        participante_id: this.participanteId() || null,
        periodo_inicio: this.periodoInicio() || null,
        periodo_fim: this.periodoFim() || null,
      })
      .pipe(finalize(() => this.carregando.set(false)))
      .subscribe({
        next: (res) => {
          this.registros.set(res.registros);
          // A lista de participantes não depende dos filtros; só atualiza na carga inicial
          // para não "sumir" opções ao filtrar por um participante.
          if (this.participantes().length === 0) {
            this.participantes.set(res.participantes);
          }
        },
        error: () => this.registros.set([]), // toast exibido pelo errorInterceptor (v2)
      });
  }
}
