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
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { forkJoin, of } from 'rxjs';
import {
  PlanoEntregaApiClient,
  EntregaDetalhe,
  TipoVinculo,
  VinculoCadastrado,
  VinculoNavegacaoNode,
  VinculosCadastrados,
} from '../../infra/plano-entrega-api.client';
import { EntregaCabecalhoComponent } from './entrega-cabecalho.component';

/** Um item em "staging": pode estar cadastrado (persistido) e/ou pendente de inclusão/remoção. */
interface VinculoLocal {
  elementoId: string;
  tipo: TipoVinculo;
  nome: string;
  cadeia: string[];
  etiqueta: string | null;
}

/** Um nível da navegação progressiva (breadcrumb da coluna esquerda). */
interface NivelNavegacao {
  nome: string;
  planejamentoId: string | null;
  parentId: string | null;
  unidadeId: string | null;
  planoEntregaSelecionadoId: string | null;
}

type SecaoKey = TipoVinculo;

const TIPOS: { tipo: TipoVinculo; rotulo: string; icone: string }[] = [
  { tipo: 'PLANEJAMENTO', rotulo: 'Planejamento Institucional', icone: '🎯' },
  { tipo: 'CADEIA_VALOR', rotulo: 'Cadeia de Valor', icone: '🟩' },
  { tipo: 'ENTREGA_SUPERIOR', rotulo: 'Entrega de Unidade Superior', icone: '⬆' },
  { tipo: 'ENTREGA_SUBORDINADA', rotulo: 'Entrega de Unidade Subordinada', icone: '⬇' },
];

/**
 * #2495: Modal de Gerenciamento de Vínculos da Entrega.
 *
 * Coluna esquerda (Incluir Vínculo): seleção do tipo + navegação progressiva.
 * Coluna direita (Vínculos Cadastrados): 4 seções com encadeamento hierárquico.
 * Inclusões/remoções ficam locais até "Salvar Alterações" (RN10/RN11/RN56).
 */
@Component({
  selector: 'app-entrega-vinculos-modal',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule, EntregaCabecalhoComponent],
  templateUrl: './entrega-vinculos-modal.component.html',
  styleUrl: './entrega-vinculos-modal.component.scss',
})
export class EntregaVinculosModalComponent implements OnInit {
  private readonly api = inject(PlanoEntregaApiClient);

  readonly planoEntregaId = input.required<string>();
  /** #2681: entrega recebida do pai (sem chamada extra à API para o detalhe). */
  readonly entrega = input.required<EntregaDetalhe>();

  /** Id da entrega (deriva do input `entrega`). */
  readonly entregaId = computed(() => this.entrega().id);

  /** Emitido ao fechar; informa se houve persistência (para o pai recarregar). */
  readonly modalClosed = output<{ houveAlteracao: boolean }>();

  readonly tipos = TIPOS;

  /** #2681: cabeçalho padrão da Entrega no topo do modal. */
  readonly cabecalho = computed<Pick<EntregaDetalhe, 'numero' | 'nome' | 'meta_valor' | 'tipo_meta' | 'data_inicio' | 'data_fim'>>(() => {
    const e = this.entrega();
    return {
      numero: e.numero,
      nome: e.nome,
      meta_valor: e.meta_valor,
      tipo_meta: e.tipo_meta,
      data_inicio: e.data_inicio,
      data_fim: e.data_fim,
    };
  });

  readonly carregando = signal(false);
  readonly salvando = signal(false);
  readonly erro = signal<string | null>(null);
  readonly confirmandoVoltar = signal(false);

  /** Tipo de vínculo selecionado na coluna esquerda (RN16). */
  readonly tipoSelecionado = signal<TipoVinculo | null>(null);

  /** Nós do nível atual da navegação (RN17/RN25-42). */
  readonly nosNavegacao = signal<VinculoNavegacaoNode[]>([]);
  readonly navegando = signal(false);

  /** Trilha de níveis navegados (para voltar e para o breadcrumb). */
  readonly trilha = signal<NivelNavegacao[]>([]);

  /** Estado local das 4 seções (RN10): o que será o estado final ao salvar. */
  readonly secaoPlanejamento = signal<VinculoLocal[]>([]);
  readonly secaoCadeiaValor = signal<VinculoLocal[]>([]);
  readonly secaoEntregaSuperior = signal<VinculoLocal[]>([]);
  readonly secaoEntregaSubordinada = signal<VinculoLocal[]>([]);

  /** Estado persistido inicial (para calcular se há alterações — RN12/RN13). */
  private persistidoInicial: Record<SecaoKey, string[]> = this.estadoVazio();

  /** Houve persistência bem-sucedida nesta sessão da modal (para o pai recarregar). */
  private houvePersistencia = false;

  readonly totalVinculos = computed(() =>
    this.secaoPlanejamento().length +
    this.secaoCadeiaValor().length +
    this.secaoEntregaSuperior().length +
    this.secaoEntregaSubordinada().length,
  );

  /** RN12/RN13: há alterações não salvas em relação ao estado persistido? */
  readonly temAlteracoes = computed(() => {
    const atual = this.snapshotAtual();
    return (['PLANEJAMENTO', 'CADEIA_VALOR', 'ENTREGA_SUPERIOR', 'ENTREGA_SUBORDINADA'] as SecaoKey[])
      .some(k => !this.mesmosIds(atual[k], this.persistidoInicial[k]));
  });

  /** Ids já vinculados localmente para o tipo selecionado (RN22 — desabilita Incluir). */
  readonly idsLocaisDoTipoSelecionado = computed<Set<string>>(() => {
    const tipo = this.tipoSelecionado();
    if (!tipo) return new Set();
    return new Set(this.secaoDoTipo(tipo)().map(v => v.elementoId));
  });

  /**
   * O componente é criado sob demanda pelo pai (`@if`), já com os inputs
   * definidos. Roda em ngOnInit (não no constructor) porque `planoEntregaId` e
   * `entregaId` são inputs obrigatórios e ainda não têm valor na construção.
   */
  ngOnInit(): void {
    this.inicializar();
  }

  secaoPorTipo(tipo: TipoVinculo): VinculoLocal[] {
    return this.secaoDoTipo(tipo)();
  }

  rotuloTipo(tipo: TipoVinculo): string {
    return TIPOS.find(t => t.tipo === tipo)?.rotulo ?? tipo;
  }

  iconeTipo(tipo: TipoVinculo): string {
    return TIPOS.find(t => t.tipo === tipo)?.icone ?? '';
  }

  // --- Coluna esquerda: seleção de tipo e navegação ---

  selecionarTipo(tipo: TipoVinculo): void {
    this.tipoSelecionado.set(tipo);
    this.trilha.set([]);
    this.carregarNivel();
  }

  /** Entra em um nó navegável (RN25/RN26/RN31/RN39/RN40). */
  entrar(no: VinculoNavegacaoNode): void {
    if (!no.tem_filhos) return;

    const tipo = this.tipoSelecionado();
    if (!tipo) return;

    const atual = this.proximoNivel(tipo, no);
    this.trilha.update(t => [...t, atual]);
    this.carregarNivel();
  }

  /** Volta um nível na navegação. */
  voltarNivel(): void {
    this.trilha.update(t => t.slice(0, -1));
    this.carregarNivel();
  }

  /** RN19/RN20: inclui o nó selecionado na seção correspondente (apenas local). */
  incluir(no: VinculoNavegacaoNode): void {
    if (!no.selecionavel) return;

    const tipo = this.tipoSelecionado();
    if (!tipo) return;

    if (this.idsLocaisDoTipoSelecionado().has(no.id)) return; // RN21/RN22

    const sinal = this.secaoDoTipo(tipo);
    const novo: VinculoLocal = {
      elementoId: no.id,
      tipo,
      nome: no.nome,
      cadeia: [...this.trilha().map(n => n.nome), no.nome],
      etiqueta: null,
    };
    sinal.update(lista => [...lista, novo].sort((a, b) => a.nome.localeCompare(b.nome)));
  }

  /**
   * RN22/RN23: o nó já está vinculado no estado atual da edição?
   *
   * Baseia-se exclusivamente no estado local da seção (que já contém os vínculos
   * persistidos carregados na abertura + inclusões locais, e reflete remoções). NÃO
   * usa `no.ja_vinculado` do servidor, que fica desatualizado após uma remoção local
   * e manteria o "Incluir" indevidamente desabilitado (RN23).
   */
  jaVinculado(no: VinculoNavegacaoNode): boolean {
    return this.idsLocaisDoTipoSelecionado().has(no.id);
  }

  // --- Coluna direita: remoção (RN54-56) ---

  remover(tipo: TipoVinculo, elementoId: string): void {
    const sinal = this.secaoDoTipo(tipo);
    sinal.update(lista => lista.filter(v => v.elementoId !== elementoId));
  }

  // --- Rodapé (RN09-15) ---

  voltar(): void {
    if (this.temAlteracoes()) {
      this.confirmandoVoltar.set(true); // RN13
      return;
    }
    this.fechar(); // RN12
  }

  confirmarVoltar(): void {
    this.confirmandoVoltar.set(false);
    this.fechar(); // RN14
  }

  cancelarVoltar(): void {
    this.confirmandoVoltar.set(false); // RN15
  }

  /** RN11: persiste todas as inclusões/remoções (dispara apenas as seções que mudaram). */
  salvar(): void {
    if (this.salvando()) return;

    const atual = this.snapshotAtual();
    const planoId = this.planoEntregaId();
    const entregaId = this.entregaId();

    const requisicoes = [];

    if (!this.mesmosIds(atual.PLANEJAMENTO, this.persistidoInicial.PLANEJAMENTO)) {
      requisicoes.push(this.api.sincronizarVinculosPlanejamento(planoId, entregaId, atual.PLANEJAMENTO));
    }
    if (!this.mesmosIds(atual.CADEIA_VALOR, this.persistidoInicial.CADEIA_VALOR)) {
      requisicoes.push(this.api.sincronizarVinculosCadeiaValor(planoId, entregaId, atual.CADEIA_VALOR));
    }

    const entregasAtuais = [...atual.ENTREGA_SUPERIOR, ...atual.ENTREGA_SUBORDINADA];
    const entregasIniciais = [...this.persistidoInicial.ENTREGA_SUPERIOR, ...this.persistidoInicial.ENTREGA_SUBORDINADA];
    if (!this.mesmosIds(entregasAtuais, entregasIniciais)) {
      requisicoes.push(this.api.sincronizarVinculosEntregas(planoId, entregaId, entregasAtuais));
    }

    if (requisicoes.length === 0) {
      this.fechar();
      return;
    }

    this.salvando.set(true);
    this.erro.set(null);

    forkJoin(requisicoes.length ? requisicoes : [of(null)]).subscribe({
      next: () => {
        this.houvePersistencia = true;
        this.salvando.set(false);
        this.fechar();
      },
      error: (err) => {
        this.salvando.set(false);
        this.erro.set(this.mensagemErro(err, 'Não foi possível salvar os vínculos.'));
      },
    });
  }

  // --- Internos ---

  private inicializar(): void {
    this.erro.set(null);
    this.confirmandoVoltar.set(false);
    this.tipoSelecionado.set(null);
    this.trilha.set([]);
    this.nosNavegacao.set([]);
    this.houvePersistencia = false;
    this.carregando.set(true);

    this.api.getVinculos(this.planoEntregaId(), this.entregaId()).subscribe({
      next: (data) => {
        this.aplicarCadastrados(data);
        this.carregando.set(false);
      },
      error: () => {
        this.erro.set('Não foi possível carregar os vínculos.');
        this.carregando.set(false);
      },
    });
  }

  private aplicarCadastrados(data: VinculosCadastrados): void {
    this.secaoPlanejamento.set(this.mapear(data.PLANEJAMENTO));
    this.secaoCadeiaValor.set(this.mapear(data.CADEIA_VALOR));
    this.secaoEntregaSuperior.set(this.mapear(data.ENTREGA_SUPERIOR));
    this.secaoEntregaSubordinada.set(this.mapear(data.ENTREGA_SUBORDINADA));
    this.persistidoInicial = this.snapshotAtual();
  }

  private mapear(itens: VinculoCadastrado[]): VinculoLocal[] {
    return itens.map(v => ({
      elementoId: v.elemento_id,
      tipo: v.tipo,
      nome: v.nome,
      cadeia: v.cadeia,
      etiqueta: v.etiqueta,
    }));
  }

  private carregarNivel(): void {
    const tipo = this.tipoSelecionado();
    if (!tipo) return;

    const nivel = this.trilha().at(-1) ?? null;
    this.navegando.set(true);
    this.nosNavegacao.set([]);

    this.api.navegarVinculos(this.planoEntregaId(), this.entregaId(), {
      tipo,
      planejamento_id: nivel?.planejamentoId ?? null,
      parent_id: nivel?.parentId ?? null,
      unidade_id: nivel?.unidadeId ?? null,
      plano_entrega_selecionado_id: nivel?.planoEntregaSelecionadoId ?? null,
    }).subscribe({
      next: (nos) => {
        this.nosNavegacao.set(nos);
        this.navegando.set(false);
      },
      error: () => {
        this.erro.set('Não foi possível carregar a navegação.');
        this.navegando.set(false);
      },
    });
  }

  /**
   * Monta os parâmetros do próximo nível conforme o tipo e o nó clicado.
   * - PLANEJAMENTO: raiz → planejamento_id = nó; descer → parent_id = nó.
   * - CADEIA_VALOR: raiz → planejamento_id transporta cadeia_valor_id; descer → parent_id = nó.
   * - ENTREGA_*: Unidade → Plano → Entrega.
   */
  private proximoNivel(tipo: TipoVinculo, no: VinculoNavegacaoNode): NivelNavegacao {
    const nivel = this.trilha().at(-1) ?? null;

    if (tipo === 'PLANEJAMENTO') {
      const planejamentoId = nivel?.planejamentoId ?? no.id;
      const parentId = nivel ? no.id : null;
      return { nome: no.nome, planejamentoId, parentId, unidadeId: null, planoEntregaSelecionadoId: null };
    }

    if (tipo === 'CADEIA_VALOR') {
      const cadeiaValorId = nivel?.planejamentoId ?? no.id;
      const parentId = nivel ? no.id : null;
      return { nome: no.nome, planejamentoId: cadeiaValorId, parentId, unidadeId: null, planoEntregaSelecionadoId: null };
    }

    // ENTREGA_SUPERIOR / ENTREGA_SUBORDINADA
    if (!nivel?.unidadeId) {
      return { nome: no.nome, planejamentoId: null, parentId: null, unidadeId: no.id, planoEntregaSelecionadoId: null };
    }
    return { nome: no.nome, planejamentoId: null, parentId: null, unidadeId: nivel.unidadeId, planoEntregaSelecionadoId: no.id };
  }

  private secaoDoTipo(tipo: TipoVinculo) {
    switch (tipo) {
      case 'PLANEJAMENTO': return this.secaoPlanejamento;
      case 'CADEIA_VALOR': return this.secaoCadeiaValor;
      case 'ENTREGA_SUPERIOR': return this.secaoEntregaSuperior;
      case 'ENTREGA_SUBORDINADA': return this.secaoEntregaSubordinada;
    }
  }

  private snapshotAtual(): Record<SecaoKey, string[]> {
    return {
      PLANEJAMENTO: this.secaoPlanejamento().map(v => v.elementoId),
      CADEIA_VALOR: this.secaoCadeiaValor().map(v => v.elementoId),
      ENTREGA_SUPERIOR: this.secaoEntregaSuperior().map(v => v.elementoId),
      ENTREGA_SUBORDINADA: this.secaoEntregaSubordinada().map(v => v.elementoId),
    };
  }

  private estadoVazio(): Record<SecaoKey, string[]> {
    return { PLANEJAMENTO: [], CADEIA_VALOR: [], ENTREGA_SUPERIOR: [], ENTREGA_SUBORDINADA: [] };
  }

  private mesmosIds(a: string[], b: string[]): boolean {
    if (a.length !== b.length) return false;
    const sa = [...a].sort();
    const sb = [...b].sort();
    return sa.every((v, i) => v === sb[i]);
  }

  private fechar(): void {
    this.modalClosed.emit({ houveAlteracao: this.houvePersistencia });
  }

  private mensagemErro(err: unknown, fallback: string): string {
    const payload = (err as { error?: { error?: string; message?: string } })?.error;
    return payload?.error ?? payload?.message ?? fallback;
  }
}
