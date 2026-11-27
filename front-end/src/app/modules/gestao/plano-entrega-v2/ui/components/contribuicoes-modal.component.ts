import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  ElementRef,
  inject,
  input,
  LOCALE_ID,
  OnInit,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { CommonModule, formatNumber } from '@angular/common';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { finalize } from 'rxjs';
import {
  ContribuicaoMatrizEntrega,
  ContribuicaoMatrizParticipante,
  PlanoEntregaApiClient,
} from '../../infra/plano-entrega-api.client';
import { AvatarIniciaisComponent } from './avatar-iniciais.component';
import { ContribuicaoPercentualPolicy } from '../../application/contribuicao-percentual.policy';
import { AuthService } from 'src/app/services/auth.service';

/**
 * O label do br-table-header-cell fica no shadow DOM sem `part` e com
 * justify-content fixo em flex-start (ignora horizontal-alignment), então o
 * centro só é alcançável adotando uma folha no shadowRoot de cada célula.
 * Seletor composto para vencer a regra nativa caso o Stencil a adote depois.
 */
const CSS_CABECALHO_CENTRALIZADO = '.br-table-header-cell .br-table-header-cell-label { justify-content: center; }';

/**
 * #2461: Modal "Definir Contribuições dos Participantes".
 *
 * Apresenta a matriz Entrega × Participante (RN04-07): linhas = entregas do PE,
 * colunas = participantes da unidade, células = percentual de contribuição. O
 * somatório por participante é exibido ao final de cada coluna. A definição é
 * opcional e substitui integralmente a anterior ao salvar (RN11/RN18).
 */
@Component({
  selector: 'app-contribuicoes-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule, AvatarIniciaisComponent],
  templateUrl: './contribuicoes-modal.component.html',
  styleUrl: './contribuicoes-modal.component.scss',
})
export class ContribuicoesModalComponent implements OnInit {
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly locale = inject(LOCALE_ID);
  private readonly auth = inject(AuthService);

  readonly planoEntregaId = input.required<string>();

  /** Emitido ao salvar com sucesso. */
  readonly saved = output<void>();
  /** Emitido ao fechar sem salvar. */
  readonly modalClosed = output<void>();

  readonly carregando = signal(false);
  readonly salvando = signal(false);
  readonly erro = signal<string | null>(null);
  readonly confirmandoVoltar = signal(false);
  /** #2494: confirmação ao salvar com células preenchidas incorretamente. */
  readonly confirmandoSalvar = signal(false);

  readonly entregas = signal<ContribuicaoMatrizEntrega[]>([]);
  readonly participantes = signal<ContribuicaoMatrizParticipante[]>([]);

  /**
   * RN25: escopo de acesso retornado pelo back-end. PROPRIA_COLUNA (participante)
   * exibe e salva apenas as células da própria coluna; COMPLETO (chefia) exibe
   * e salva a matriz inteira.
   */
  readonly escopo = signal<'COMPLETO' | 'PROPRIA_COLUNA'>('COMPLETO');

  /** RN25: modo participante — apenas a própria coluna, editável. */
  readonly ehPropriaColuna = computed(() => this.escopo() === 'PROPRIA_COLUNA');

  /** Estado editável das células: mapa "entregaId::usuarioId" => percentual (string do input). */
  readonly valores = signal<Record<string, string>>({});

  /** Snapshot do estado salvo, para o dirty-check do Voltar (RN19/RN20). */
  private estadoInicial: Record<string, string> = {};

  readonly temAlteracoes = computed(() => {
    const atual = this.valores();
    const inicial = this.estadoInicial;
    const chaves = new Set([...Object.keys(atual), ...Object.keys(inicial)]);
    for (const chave of chaves) {
      if (this.normalizar(atual[chave]) !== this.normalizar(inicial[chave])) {
        return true;
      }
    }
    return false;
  });

  /** #2494: há ao menos uma célula da matriz com valor inválido. */
  readonly temValoresInvalidos = computed(() => {
    const mapa = this.valores();
    return this.entregas().some(entrega =>
      this.participantes().some(participante =>
        ContribuicaoPercentualPolicy.invalido(mapa[this.chaveCelula(entrega.id, participante.id)])
      )
    );
  });

  readonly matrizVazia = computed(() =>
    this.entregas().length === 0 || this.participantes().length === 0
  );

  /**
   * Entregas + linha de total. Usado em visible-rows e heightRows: a br-table
   * renderiza e exibe todas as linhas (sem virtualização nem scroll interno); o
   * limite de altura e o scroll ficam no wrapper (ver SCSS).
   */
  readonly linhasTabela = computed(() => this.entregas().length + 1);

  private readonly tabelaWrapper = viewChild<ElementRef<HTMLElement>>('tabelaWrapper');

  private estiloCabecalho: CSSStyleSheet | null = null;

  constructor() {
    // As células de cabeçalho hidratam (ganham shadowRoot) depois de o wrapper
    // entrar no DOM; a hidratação altera o tamanho da br-table, o que dispara o
    // ResizeObserver e permite centralizar os cabeçalhos dos participantes.
    effect(onCleanup => {
      const wrapper = this.tabelaWrapper()?.nativeElement;
      const tabela = wrapper?.querySelector('br-table');
      if (!wrapper || !tabela) {
        return;
      }
      const observer = new ResizeObserver(() => this.centralizarCabecalhos(wrapper));
      observer.observe(tabela);
      onCleanup(() => observer.disconnect());
    });
  }

  /**
   * O componente é criado sob demanda pelo pai (`@if`), então carrega a matriz
   * na criação — não há estado residual de aberturas anteriores. Roda em
   * ngOnInit (não no constructor) porque `planoEntregaId` é input obrigatório
   * e ainda não tem valor durante a construção.
   */
  ngOnInit(): void {
    this.carregar();
  }

  chaveCelula(entregaId: string, usuarioId: string): string {
    return `${entregaId}::${usuarioId}`;
  }

  valorCelula(entregaId: string, usuarioId: string): string {
    return this.valores()[this.chaveCelula(entregaId, usuarioId)] ?? '';
  }

  celulaInvalida(entregaId: string, usuarioId: string): boolean {
    return ContribuicaoPercentualPolicy.invalido(this.valorCelula(entregaId, usuarioId));
  }

  onCelulaInput(entregaId: string, usuarioId: string, event: Event): void {
    const valor = (event.target as HTMLInputElement).value ?? '';
    this.valores.update(mapa => ({ ...mapa, [this.chaveCelula(entregaId, usuarioId)]: valor }));
  }

  /** RN06/RN07: somatório das contribuições de um participante (coluna). */
  totalParticipante(usuarioId: string): number {
    return this.entregas().reduce((soma, entrega) => {
      const valor = this.normalizar(this.valorCelula(entrega.id, usuarioId));
      return soma + valor;
    }, 0);
  }

  totalParticipanteLabel(usuarioId: string): string {
    const total = this.totalParticipante(usuarioId);
    return `${formatNumber(total, this.locale, '1.0-2')}\u00A0%`;
  }

  onVoltar(): void {
    if (this.temAlteracoes()) {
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

  /**
   * #2494: com valores inválidos, pede confirmação antes de salvar. Se o
   * usuário confirmar, salva só os valores válidos e o modal fecha (RN12-1);
   * se cancelar, o modal continua aberto com o que foi digitado (RN22-2).
   */
  salvar(): void {
    if (this.salvando()) {
      return;
    }
    if (this.temValoresInvalidos()) {
      this.confirmandoSalvar.set(true);
      return;
    }
    this.enviar();
  }

  confirmarSalvar(): void {
    this.confirmandoSalvar.set(false);
    this.enviar();
  }

  cancelarSalvar(): void {
    this.confirmandoSalvar.set(false);
  }

  private enviar(): void {
    if (this.salvando()) {
      return;
    }
    this.salvando.set(true);
    this.erro.set(null);

    const payload = this.montarPayload();
    this.api.salvarContribuicoes(this.planoEntregaId(), payload)
      .pipe(finalize(() => this.salvando.set(false)))
      .subscribe({
        next: () => {
          this.estadoInicial = { ...this.valores() };
          this.saved.emit();
        },
        error: () => this.erro.set('Não foi possível salvar as contribuições. Tente novamente.'),
      });
  }

  private fechar(): void {
    this.modalClosed.emit();
  }

  /**
   * Adota a folha de centralização no shadowRoot das células de cabeçalho dos
   * participantes (avatar-iniciais), marcadas com `.cabecalho-participante`.
   * A coluna "Entrega" mantém o alinhamento nativo. Idempotente.
   */
  private centralizarCabecalhos(wrapper: HTMLElement): void {
    const folha = this.obterEstiloCabecalho();
    wrapper.querySelectorAll('br-table-header-cell.cabecalho-participante').forEach(celula => {
      const raiz = celula.shadowRoot;
      if (!raiz || raiz.adoptedStyleSheets.includes(folha)) {
        return;
      }
      raiz.adoptedStyleSheets = [...raiz.adoptedStyleSheets, folha];
    });
  }

  private obterEstiloCabecalho(): CSSStyleSheet {
    if (!this.estiloCabecalho) {
      this.estiloCabecalho = new CSSStyleSheet();
      this.estiloCabecalho.replaceSync(CSS_CABECALHO_CENTRALIZADO);
    }
    return this.estiloCabecalho;
  }

  private carregar(): void {
    this.carregando.set(true);
    this.erro.set(null);
    this.confirmandoVoltar.set(false);

    this.api.getContribuicoes(this.planoEntregaId())
      .pipe(finalize(() => this.carregando.set(false)))
      .subscribe({
        next: matriz => {
          this.entregas.set(matriz.entregas);
          this.participantes.set(matriz.participantes);
          this.escopo.set(matriz.escopo ?? 'COMPLETO');

          const estado: Record<string, string> = {};
          for (const celula of matriz.contribuicoes) {
            estado[this.chaveCelula(celula.plano_entrega_entrega_id, celula.usuario_id)] =
              this.valorBrutoInput(celula.percentual);
          }
          this.valores.set(estado);
          this.estadoInicial = { ...estado };
        },
        error: () => this.erro.set('Não foi possível carregar as contribuições.'),
      });
  }

  /** RN15: células sem valor são omitidas (equivalem a 0%). No modo participante
   *  (RN25), o payload contém apenas as células da própria coluna. */
  private montarPayload(): { plano_entrega_entrega_id: string; usuario_id: string; percentual: number }[] {
    const payload: { plano_entrega_entrega_id: string; usuario_id: string; percentual: number }[] = [];
    for (const entrega of this.entregas()) {
      for (const participante of this.participantes()) {
        if (this.ehPropriaColuna() && participante.id !== this.auth.usuario?.id) {
          continue;
        }
        const valor = this.normalizar(this.valorCelula(entrega.id, participante.id));
        if (valor > 0) {
          payload.push({
            plano_entrega_entrega_id: entrega.id,
            usuario_id: participante.id,
            percentual: valor,
          });
        }
      }
    }
    return payload;
  }

  /** Valor numérico da célula; vazio e inválido valem 0 (não entram no total nem no payload). */
  private normalizar(valor: string | undefined): number {
    return ContribuicaoPercentualPolicy.interpretar(valor).numero;
  }

  /**
   * Valor para popular o campo editável no padrão pt-BR (separador vírgula),
   * coerente com o que o usuário digita. A conversão para número ocorre em
   * normalizar(), via ContribuicaoPercentualPolicy (aceita vírgula ou ponto).
   */
  private valorBrutoInput(valor: number): string {
    const comDuasCasas = Number.isInteger(valor) ? String(valor) : String(Number(valor.toFixed(2)));
    return comDuasCasas.replace('.', ',');
  }
}
