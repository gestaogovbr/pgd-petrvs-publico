import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  input,
  OnInit,
  output,
  signal,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BrInfoTooltipComponent } from 'src/app/v2/components/br-info-tooltip/br-info-tooltip.component';
import { finalize } from 'rxjs';
import {
  EntregaDetalhe,
  PlanoEntregaApiClient,
  RegistroExecucaoIndividual,
} from '../../infra/plano-entrega-api.client';

/**
 * #2676 Modal "Consolidação dos Registros de Execução Individuais" (RN01-RN21).
 *
 * Apresenta, de forma consolidada, os Registros de Execução Individuais realizados
 * pelos participantes nos Planos de Trabalho vinculados (atual ou anteriormente) à
 * Entrega. Permite filtrar por Período do Plano de Trabalho e por Participante, de
 * forma combinada. Cada registro é exibido em um bloco próprio, em ordem cronológica
 * decrescente (RN17). Somente leitura (consulta histórica).
 */
@Component({
  selector: 'app-entrega-registros-individuais-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, RouterLink, WebcomponentsAngularModule, BrInfoTooltipComponent],
  templateUrl: './entrega-registros-individuais-modal.component.html',
  styleUrl: './entrega-registros-individuais-modal.component.scss',
})
export class EntregaRegistrosIndividuaisModalComponent implements OnInit {
  private readonly api = inject(PlanoEntregaApiClient);

  /** ID do plano de entregas ao qual a entrega pertence. */
  readonly planoEntregaId = input.required<string>();

  /** Detalhe da entrega (cabeçalho: id/numero/nome — RN01/RN02). */
  readonly entrega = input.required<EntregaDetalhe>();

  /** Emitido quando o modal é fechado. */
  readonly modalClosed = output<void>();

  readonly carregando = signal(false);
  readonly registros = signal<RegistroExecucaoIndividual[]>([]);
  readonly participantes = signal<{ usuario_id: string; nome: string }[]>([]);

  /** Filtros (RN06/RN08) — aplicados no servidor, combináveis (RN10/RN11). */
  readonly participanteId = signal<string>('');
  readonly periodoInicio = signal<string>('');
  readonly periodoFim = signal<string>('');

  readonly semDados = computed(() => !this.carregando() && this.registros().length === 0);

  static readonly TOOLTIP_PERIODO =
    'Filtre os Registros de Execução Individuais de acordo com o período de vigência do respectivo Plano de Trabalho.';
  static readonly TOOLTIP_ESFORCO_PLANEJADO =
    'Apresenta o percentual de contribuição atribuído para a Entrega no planejamento do Plano de Trabalho multiplicado pela Carga Horária Bruta Disponível para o Plano.';
  static readonly TOOLTIP_ESFORCO_REALIZADO =
    'Apresenta o percentual de contribuição atribuído para a Entrega na execução do Plano de Trabalho multiplicado pela Carga Horária Bruta Disponível para o Plano. Para Planos de Trabalho concluídos no modelo antigo do sistema, o valor do Esforço Realizado deve ser equivalente ao valor planejado.';

  readonly tooltipPeriodo = EntregaRegistrosIndividuaisModalComponent.TOOLTIP_PERIODO;
  readonly tooltipEsforcoPlanejado = EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_PLANEJADO;
  readonly tooltipEsforcoRealizado = EntregaRegistrosIndividuaisModalComponent.TOOLTIP_ESFORCO_REALIZADO;

  /**
   * O componente é criado sob demanda pelo pai (`@if`), já com os inputs
   * definidos. Carrega a lista completa (sem filtros) na abertura. Roda em
   * ngOnInit (não no constructor) porque `planoEntregaId` e `entrega` são
   * inputs obrigatórios e ainda não têm valor durante a construção.
   */
  ngOnInit(): void {
    this.resetarFiltros();
    this.carregar();
  }

  onParticipante(event: Event): void {
    this.participanteId.set((event.target as HTMLSelectElement)?.value ?? '');
    this.carregar();
  }

  onPeriodoInicio(valor: string | null): void {
    this.periodoInicio.set(valor ?? '');
    this.carregar();
  }

  onPeriodoFim(valor: string | null): void {
    this.periodoFim.set(valor ?? '');
    this.carregar();
  }

  limparFiltros(): void {
    this.resetarFiltros();
    this.carregar();
  }

  fechar(): void {
    this.modalClosed.emit();
  }

  private resetarFiltros(): void {
    this.participanteId.set('');
    this.periodoInicio.set('');
    this.periodoFim.set('');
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
