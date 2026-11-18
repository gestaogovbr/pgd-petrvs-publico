import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize, of, Observable } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { VoltarNavegacaoService } from 'src/app/v2/services/voltar-navegacao.service';
import { AuthService } from 'src/app/services/auth.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import {
  carregarRegistrosIndividuaisEstado,
  limparRegistrosIndividuaisEstado,
  registrosIndividuaisStorageKey,
} from '../application/registros-individuais-estado';
import { iconeEtiqueta } from '../application/etiqueta-icone';
import { AgentePublicoSelectComponent, AgentePublicoSelectEvent } from 'src/app/modules/gestao/ocorrencia-v2/ui/components/agente-publico-select.component';
import { MetaValorPipe } from './meta-valor.pipe';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { EntregaExecucaoModalComponent } from './components/entrega-execucao-modal.component';
import { EntregaExecucaoGraficoComponent } from './components/entrega-execucao-grafico.component';
import { EntregaVinculosModalComponent } from './components/entrega-vinculos-modal.component';
import { EntregaRegistrosIndividuaisModalComponent } from './components/entrega-registros-individuais-modal.component';
import { CollapseChevronComponent } from './components/collapse-chevron.component';
import { EntregaDetalhe, EntregaLegado, ElegivelPontoFocal, PlanoEntregaApiClient, PlanoEntregaEntregaResponse, RegistroExecucaoItem, RepeticaoUnidade, TipoMeta, TipoVinculo, EntregaEtiqueta, EntregaEtapa } from '../infra/plano-entrega-api.client';
import { Md5 } from 'ts-md5/dist/md5';
import { PaginatedSelectComponent } from 'src/app/v2/components/paginated-select/paginated-select.component';
import type { Page } from 'src/app/v2/domain/pagination';
import { AvatarIniciaisComponent } from './components/avatar-iniciais.component';

/** #2495: metadados de exibição dos vínculos (mesmos ícones/rótulos da modal de vínculos). */
const TIPOS_VINCULO: { tipo: TipoVinculo; rotulo: string; icone: string }[] = [
  { tipo: 'PLANEJAMENTO', rotulo: 'Planejamento Institucional', icone: '🎯' },
  { tipo: 'CADEIA_VALOR', rotulo: 'Cadeia de Valor', icone: '🟩' },
  { tipo: 'ENTREGA_SUPERIOR', rotulo: 'Entrega de Unidade Superior', icone: '⬆' },
  { tipo: 'ENTREGA_SUBORDINADA', rotulo: 'Entrega de Unidade Subordinada', icone: '⬇' },
];

@Component({
  selector: 'app-plano-entrega-v2-entrega-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, RouterLink, WebcomponentsAngularModule, BreadcrumbComponent, EntregaDadosModalComponent, EntregaExecucaoModalComponent, EntregaExecucaoGraficoComponent, EntregaVinculosModalComponent, EntregaRegistrosIndividuaisModalComponent, CollapseChevronComponent, AgentePublicoSelectComponent, PaginatedSelectComponent, MetaValorPipe, AvatarIniciaisComponent],
  templateUrl: './entrega.page.html',
})
export class PlanoEntregaV2EntregaPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly breadcrumb = inject(BreadcrumbService);
  private readonly router = inject(Router);
  private readonly voltarNav = inject(VoltarNavegacaoService);
  private readonly auth = inject(AuthService);
  private readonly filterStorage = inject(FilterStorageService);

  readonly planoEntregaId: string = this.route.snapshot.params['peId'] ?? this.route.snapshot.params['id'] ?? '';
  readonly entregaId: string = this.route.snapshot.params['entregaId'] ?? '';
  /** Abre a modal de edicao automaticamente quando navegado com ?editar=1 (acao Editar na tabela). */
  private abrirEdicaoAoCarregar = this.route.snapshot.queryParams['editar'] === '1';

  readonly loading = signal(true);
  readonly erro = signal<string | null>(null);
  readonly entrega = signal<EntregaDetalhe | null>(null);

  readonly dadosExpandido = signal(true);
  readonly organizacaoExpandido = signal(false);
  /** Bloco Vínculos: seção recolhível própria (fora do bloco Organização). */
  readonly vinculosExpandido = signal(true);
  /** Blocos Execução, Contribuições Individuais e Histórico: recolhíveis a partir do cabeçalho. */
  readonly execucaoExpandido = signal(true);
  readonly contribuicoesExpandido = signal(true);
  readonly historicoExpandido = signal(true);

  /** Seção "Dados legado" (entregas de planos criados na v1): recolhida e carregada sob demanda na 1ª abertura. */
  readonly legadoExpandido = signal(false);
  readonly legado = signal<EntregaLegado | null>(null);
  readonly loadingLegado = signal(false);
  readonly erroLegado = signal<string | null>(null);
  readonly modalAberto = signal(false);
  readonly execucaoModalAberto = signal(false);
  /** #2676 RN89: controla a Modal Consolidação dos Registros de Execução Individuais. */
  readonly registrosIndividuaisModalAberto = signal(false);

  /** #2495: modal de Gerenciamento de Vínculos. */
  readonly vinculosModalAberto = signal(false);
  /** #2495 RN02/RN03: total de vínculos cadastrados (controla o rótulo do botão). */
  readonly totalVinculos = signal(0);
  /** #2495: resumo dos vínculos cadastrados por tipo (somente tipos com vínculos). */
  readonly vinculosPorTipo = signal<{ icone: string; rotulo: string; total: number }[]>([]);
  readonly rotuloBotaoVinculos = computed(() =>
    this.totalVinculos() === 0 ? 'Incluir Vínculos' : 'Gerenciar Vínculos',
  );

  /** RN48-III/RN63: Registros de Execução da Entrega (base do gráfico e do último registro). */
  readonly registros = signal<RegistroExecucaoItem[]>([]);

  /** RN63-RN68: Último Registro de Execução (maior data de referência); null se não houver. */
  readonly ultimoRegistro = computed<RegistroExecucaoItem | null>(() => {
    const lista = this.registros();
    if (lista.length === 0) return null;
    return lista.reduce((maisRecente, atual) =>
      atual.data_referencia.localeCompare(maisRecente.data_referencia) > 0 ? atual : maisRecente,
    );
  });

  /** RN70/RN71: rótulo do botão conforme existência de Registros de Execução. */
  readonly rotuloBotaoExecucao = computed(() =>
    this.registros().length === 0 ? 'Incluir Registro de Execução' : 'Gerenciar Registros de Execução',
  );

  /** RN73/RN74: botão habilitado exclusivamente quando a Entrega está Em andamento. */
  readonly botaoExecucaoHabilitado = computed(() => this.entrega()?.situacao === 'EM_ANDAMENTO');

  /** #2431 RN39/RN40 - gerenciamento do Ponto Focal no bloco Organização (via agente-publico-select). */
  readonly pontoFocalSelecionado = signal<string>('');
  /** Nome do ponto focal selecionado (preserva o rótulo exibido no seletor). */
  readonly pontoFocalSelecionadoNome = signal<string>('');
  readonly salvandoPontoFocal = signal(false);
  readonly erroPontoFocal = signal<string | null>(null);
  /** Alterna o modo de edição do Ponto Focal (seletor só aparece ao Editar). */
  readonly editandoPontoFocal = signal(false);

  /** #2431 RN41 — gestão das etiquetas da entrega (bloco Organização). */
  readonly etiquetasDisponiveis = signal<EntregaEtiqueta[]>([]);
  /** Etiquetas selecionadas (staging local até Salvar Etiquetas). */
  readonly etiquetasSelecionadas = signal<EntregaEtiqueta[]>([]);
  readonly salvandoEtiquetas = signal(false);
  readonly erroEtiquetas = signal<string | null>(null);
  /** RN41: alterna o modo de edição das etiquetas (controles só aparecem ao Editar). */
  readonly editandoEtiquetas = signal(false);

  /** Etiquetas do catálogo ainda não selecionadas (para o select de inclusão). */
  readonly etiquetasSelecionaveis = computed<EntregaEtiqueta[]>(() => {
    const selecionadasKeys = new Set(this.etiquetasSelecionadas().map(e => e.key));
    return this.etiquetasDisponiveis().filter(e => e.key && !selecionadasKeys.has(e.key));
  });

  /** #2431 RN42-44 — Etapas (to-do list) da entrega. Staging local até Salvar Etapas. */
  readonly etapas = signal<EntregaEtapa[]>([]);
  readonly novaEtapaTexto = signal<string>('');
  readonly salvandoEtapas = signal(false);
  readonly erroEtapas = signal<string | null>(null);
  /** Limite de caracteres por etapa (RN42). */
  readonly etapaMaxLength = 150;
  /** Índice da etapa em edição inline (-1 = nenhuma). */
  readonly etapaEditandoIndex = signal(-1);
  /** Controla a exibição do campo de adicionar etapa. */
  readonly adicionandoEtapa = signal(false);
  /** Índice da etapa pendente de confirmação de remoção (-1 = sem confirmação). */
  readonly etapaRemoverIndex = signal(-1);

  /** Percentual visual do preenchimento (valor atingido / meta), limitado a 100% (RN14). */
  /**
   * Preenchimento (%) do progresso DESTE plano: avanço de `progresso_inicio` até
   * `valor_atingido` relativo ao intervalo [progresso_inicio, meta]. Limitado a 0–100%.
   */
  readonly progressoVisual = computed(() => {
    const e = this.entrega();
    if (!e) return 0;
    const intervalo = e.meta_valor - e.progresso_inicio;
    if (intervalo <= 0) return 0;
    const avanco = e.valor_atingido - e.progresso_inicio;
    return Math.min(Math.max((avanco / intervalo) * 100, 0), 100);
  });

  /** #2499 - guards das ações do ciclo de vida da entrega, por situação principal. */
  readonly podeIniciar = computed(() => this.entrega()?.situacao === 'INCLUIDO');
  readonly podePausar = computed(() => this.entrega()?.situacao === 'EM_ANDAMENTO');
  readonly podeContinuar = computed(() => this.entrega()?.situacao === 'PAUSADA');
  readonly podeFinalizar = computed(() => ['EM_ANDAMENTO', 'PAUSADA'].includes(this.entrega()?.situacao ?? ''));
  readonly podeCancelarFinalizacao = computed(() => this.entrega()?.situacao === 'FINALIZADA');

  /**
   * Excluir disponível quando a Entrega está Incluída, Em andamento ou Pausada.
   * Para Em andamento e Pausada, o back-end ainda valida a ausência de contribuição
   * em Plano de Trabalho (informação não disponível neste detalhe) e rejeita a
   * exclusão quando houver — a mensagem de erro cobre esse caso.
   */
  readonly podeExcluir = computed(() => ['INCLUIDO', 'EM_ANDAMENTO', 'PAUSADA'].includes(this.entrega()?.situacao ?? ''));

  readonly salvandoAcao = signal(false);
  readonly erroAcao = signal<string | null>(null);
  readonly pausarModalAberto = signal(false);
  readonly justificativaPausa = signal('');

  /** RN70: confirmação da exclusão (ação definitiva e irreversível). */
  readonly excluirModalAberto = signal(false);

  /** Mapeia o detalhe carregado para o formato esperado pelo modal de dados (edição). */
  readonly entregaParaModal = computed<PlanoEntregaEntregaResponse | null>(() => {
    const e = this.entrega();
    if (!e) return null;

    return {
      id: e.id,
      plano_entrega_id: e.plano_entrega_id,
      descricao: e.nome,
      descricao_entrega: e.descricao ?? '',
      data_inicio: e.data_inicio ?? '',
      data_fim: e.data_fim ?? '',
      iniciar_automaticamente: e.iniciar_automaticamente,
      tipo_meta: e.tipo_meta,
      meta: e.tipo_meta === 'PORCENTAGEM' ? { porcentagem: e.meta_valor } : { quantitativo: e.meta_valor },
      progresso_inicio: e.tipo_meta === 'PORCENTAGEM' ? { porcentagem: e.progresso_inicio } : { quantitativo: e.progresso_inicio },
      descricao_meta: e.descricao_meta ?? '',
      repeticao_ativa: e.repeticao_ativa,
      repeticao_valor: e.repeticao_valor,
      repeticao_unidade: (e.repeticao_unidade as RepeticaoUnidade | null),
      unidade_id: e.unidade_id ?? '',
      unidade: e.unidade_id
        ? { id: e.unidade_id, sigla: e.unidade_sigla ?? '', nome: e.unidade_nome ?? '' }
        : null,
      destinatario: e.destinatario ?? '',
    };
  });

  private readonly statusLabels: Record<string, string> = {
    INCLUIDO: 'Rascunho',
    AGUARDANDO_ASSINATURA: 'Aguardando Assinatura',
    ATIVO: 'Em Execução',
    CONCLUIDO: 'Concluído',
    AVALIADO: 'Avaliado',
    SUSPENSO: 'Suspenso',
    CANCELADO: 'Cancelado',
  };

  ngOnInit(): void {
    this.carregar();
  }

  voltar(): void {
    this.voltarNav.voltar(`/gestao/plano-entrega-v2/consultar/${this.planoEntregaId}`);
  }

  statusLabel(status: string): string {
    return this.statusLabels[status] ?? status;
  }

  /** Rótulo do Tipo de Meta (RN24-A), espelhando as opções do cadastro. */
  tipoMetaLabel(tipo: TipoMeta | null | undefined): string {
    const rotulos: Record<TipoMeta, string> = {
      QUANTIDADE: 'Quantidade',
      PORCENTAGEM: 'Percentual',
    };
    return tipo ? rotulos[tipo] ?? tipo : '-';
  }

  isMetaPercentual(): boolean {
    return this.tipoMetaLabel(this.entrega()?.tipo_meta) == 'Percentual';
  }

  /**
   * Rótulo do Demandante (unidade demandante) exibido no bloco Dados da Entrega.
   * Segue o padrão do seletor de unidade (`sigla - nome`), caindo para o que
   * estiver disponível ou "-" quando a Entrega não tem unidade.
   */
  demandanteLabel(e: EntregaDetalhe): string {
    if (e.unidade_sigla && e.unidade_nome) return `${e.unidade_sigla} - ${e.unidade_nome}`;
    return e.unidade_nome || e.unidade_sigla || '-';
  }

  /** Rótulo da repetição da meta: "A cada N dia(s)/semana(s)/mês(es)". */
  repeticaoLabel(valor: number | null, unidade: string | null): string {
    if (!valor || !unidade) return '-';
    const plural = valor > 1;
    const unidades: Record<string, [string, string]> = {
      DIA: ['dia', 'dias'],
      SEMANA: ['semana', 'semanas'],
      MES: ['mês', 'meses'],
    };
    const par = unidades[unidade];
    const texto = par ? (plural ? par[1] : par[0]) : unidade.toLowerCase();
    return `A cada ${valor} ${texto}`;
  }

  /**
   * Normaliza a classe do ícone da etiqueta (Bootstrap Icons ou Font Awesome).
   * Helper compartilhado com a Tela Específica do Plano de Entregas.
   */
  readonly iconeEtiqueta = iconeEtiqueta;

  toggleDados(): void {
    this.dadosExpandido.set(!this.dadosExpandido());
  }

  toggleOrganizacao(): void {
    const abrindo = !this.organizacaoExpandido();
    this.organizacaoExpandido.set(abrindo);
  }

  toggleVinculos(): void {
    this.vinculosExpandido.set(!this.vinculosExpandido());
  }

  toggleExecucao(): void {
    this.execucaoExpandido.set(!this.execucaoExpandido());
  }

  toggleContribuicoes(): void {
    this.contribuicoesExpandido.set(!this.contribuicoesExpandido());
  }

  toggleHistorico(): void {
    this.historicoExpandido.set(!this.historicoExpandido());
  }

  toggleLegado(): void {
    const abrindo = !this.legadoExpandido();
    this.legadoExpandido.set(abrindo);
    if (abrindo && this.legado() === null && !this.loadingLegado()) {
      this.carregarLegado();
    }
  }

  private carregarLegado(): void {
    this.loadingLegado.set(true);
    this.erroLegado.set(null);
    this.api.getEntregaLegado(this.planoEntregaId, this.entregaId)
      .pipe(finalize(() => this.loadingLegado.set(false)))
      .subscribe({
        next: legado => this.legado.set(legado),
        error: () => this.erroLegado.set('Não foi possível carregar os dados legado.'),
      });
  }

  /** searchFn do agente-publico-select: página de elegíveis a Ponto Focal (nome + paginação). */
  readonly buscarPontosFocais = (termo: string | null, page: number, size: number) =>
    this.api.elegiveisPontoFocal(this.planoEntregaId, this.entregaId, termo ?? undefined, page, size);

  onPontoFocalSelecionado(agente: AgentePublicoSelectEvent): void {
    this.pontoFocalSelecionado.set(agente.id);
    this.pontoFocalSelecionadoNome.set(agente.nome);
  }

  onPontoFocalLimpo(): void {
    this.pontoFocalSelecionado.set('');
    this.pontoFocalSelecionadoNome.set('');
  }

  /** RN39/RN40: entra no modo de edição do Ponto Focal (exibe o agente-publico-select). */
  editarPontoFocal(): void {
    this.erroPontoFocal.set(null);
    this.editandoPontoFocal.set(true);
  }

  /** Cancela a edição, restaurando o Ponto Focal aplicado na entrega. */
  cancelarEdicaoPontoFocal(): void {
    const e = this.entrega();
    this.pontoFocalSelecionado.set(e?.ponto_focal_id ?? '');
    this.pontoFocalSelecionadoNome.set(e?.ponto_focal_nome ?? '');
    this.erroPontoFocal.set(null);
    this.editandoPontoFocal.set(false);
  }

  /** #2431 RN39/RN40 - salva o Ponto Focal via endpoint dedicado e recarrega a entrega. */
  salvarPontoFocal(): void {
    if (this.salvandoPontoFocal()) return;
    this.salvandoPontoFocal.set(true);
    this.erroPontoFocal.set(null);

    const id = this.pontoFocalSelecionado() || null;
    this.api.definirPontoFocal(this.planoEntregaId, this.entregaId, id)
      .pipe(finalize(() => this.salvandoPontoFocal.set(false)))
      .subscribe({
        next: () => {
          this.editandoPontoFocal.set(false);
          this.carregar();
        },
        error: () => this.erroPontoFocal.set('Não foi possível salvar o Ponto Focal. Verifique se o servidor está lotado, vinculado ou é delegado da unidade.'),
      });
  }

  editarDados(): void {
    this.modalAberto.set(true);
  }

  // --- #2431 RN41 Etiquetas da Entrega ---

  /** Gera a key da etiqueta no mesmo formato do V1: md5(removeAcentos(value.toLowerCase())). */
  private gerarKeyEtiqueta(value: string): string {
    const normalizado = this.removeAcentos(value.trim().toLowerCase());
    return Md5.hashStr(normalizado);
  }

  private removeAcentos(source: string): string {
    return source.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }

  /** Inclui (staging) uma etiqueta do catálogo pela key. */
  incluirEtiqueta(key: string): void {
    if (!key) return;
    const etiqueta = this.etiquetasDisponiveis().find(e => e.key === key);
    if (!etiqueta) return;
    if (this.etiquetasSelecionadas().some(e => e.key === key)) return;
    this.etiquetasSelecionadas.update(lista => [...lista, etiqueta]);
  }

  /**
   * #2486: searchFn do paginated-select, operando sobre o catálogo em memória
   * (staging). Filtra as etiquetas selecionáveis (catálogo menos as já selecionadas)
   * pelo termo e devolve o resultado no formato Page esperado pelo componente.
   *
   * As etiquetas criadas localmente (ainda não salvas) permanecem visíveis porque
   * entram em `etiquetasDisponiveis`/`etiquetasSelecionaveis` no momento da criação.
   */
  readonly buscarEtiquetasCatalogo = (termo: string | null, page: number, size: number): Observable<Page<EntregaEtiqueta>> => {
    const t = (termo ?? '').trim().toLowerCase();
    const itens = this.etiquetasSelecionaveis()
      .filter(e => !t || (e.value ?? '').toLowerCase().includes(t));
    const perPage = Math.max(1, size);
    const inicio = Math.max(0, (page - 1) * perPage);
    const pagina = itens.slice(inicio, inicio + perPage);

    return of({
      items: pagina,
      total: itens.length,
      page,
      perPage,
      lastPage: Math.max(1, Math.ceil(itens.length / perPage)),
    });
  };

  readonly etiquetaKeyOf = (e: EntregaEtiqueta) => e.key ?? '';
  readonly etiquetaDisplayFn = (e: EntregaEtiqueta) => e.value ?? '';

  /** paginated-select: inclui a etiqueta escolhida (staging). */
  onEtiquetaCatalogoSelecionada(e: EntregaEtiqueta): void {
    if (e?.key) {
      this.incluirEtiqueta(e.key);
    }
  }

  removerEtiqueta(key: string): void {
    this.etiquetasSelecionadas.update(lista => lista.filter(e => e.key !== key));
  }

  /** RN41: entra no modo de edição das etiquetas (exibe os controles). */
  editarEtiquetas(): void {
    this.erroEtiquetas.set(null);
    this.editandoEtiquetas.set(true);
  }

  /** Cancela a edição, descartando as alterações não salvas (recarrega as aplicadas). */
  cancelarEdicaoEtiquetas(): void {
    this.editandoEtiquetas.set(false);
    this.erroEtiquetas.set(null);
    this.carregarEtiquetas();
  }

  /** RN41: persiste o conjunto final de etiquetas, recarrega e sai do modo de edição. */
  salvarEtiquetas(): void {
    if (this.salvandoEtiquetas()) return;
    this.salvandoEtiquetas.set(true);
    this.erroEtiquetas.set(null);

    this.api.sincronizarEtiquetas(this.planoEntregaId, this.entregaId, this.etiquetasSelecionadas())
      .pipe(finalize(() => this.salvandoEtiquetas.set(false)))
      .subscribe({
        next: () => {
          this.editandoEtiquetas.set(false);
          this.carregar();
          this.carregarEtiquetas();
        },
        error: () => this.erroEtiquetas.set('Não foi possível salvar as etiquetas.'),
      });
  }

  /** Carrega o catálogo de etiquetas disponíveis e inicializa a seleção com as aplicadas. */
  private carregarEtiquetas(): void {
    this.api.getEtiquetasDisponiveis(this.planoEntregaId, this.entregaId).subscribe({
      next: ({ disponiveis, aplicadas }) => {
        this.etiquetasDisponiveis.set(disponiveis);
        this.etiquetasSelecionadas.set(aplicadas);
      },
      error: () => {
        this.etiquetasDisponiveis.set([]);
        this.etiquetasSelecionadas.set([]);
      },
    });
  }

  // --- #2431 RN42-44 Etapas da Entrega (to-do list) ---

  /** RN43-I: abre a edição inline de uma etapa específica. */
  editarEtapa(index: number): void {
    this.erroEtapas.set(null);
    this.etapaEditandoIndex.set(index);
  }

  /** Fecha a edição inline e persiste a alteração do texto. */
  concluirEdicaoEtapa(): void {
    this.etapaEditandoIndex.set(-1);
    this.salvarEtapas();
  }

  /** Abre o campo de adicionar etapa. */
  abrirAdicionarEtapa(): void {
    this.erroEtapas.set(null);
    this.novaEtapaTexto.set('');
    this.adicionandoEtapa.set(true);
  }

  /** Fecha o campo de adicionar etapa sem incluir. */
  cancelarAdicionarEtapa(): void {
    this.novaEtapaTexto.set('');
    this.adicionandoEtapa.set(false);
  }

  onNovaEtapaInput(event: Event): void {
    const target = event.target as HTMLInputElement | null;
    this.novaEtapaTexto.set(target?.value ?? '');
  }

  /** Adiciona a etapa e persiste imediatamente (RN42: máx. 150). */
  adicionarEtapa(): void {
    const texto = this.novaEtapaTexto().trim().slice(0, this.etapaMaxLength);
    if (!texto) return;
    this.etapas.update(lista => [...lista, { texto, checked: false }]);
    this.novaEtapaTexto.set('');
    this.adicionandoEtapa.set(false);
    this.salvarEtapas();
  }

  /** RN43-IV: alterna a conclusão da etapa e persiste (RN44: não altera meta/situação). */
  toggleEtapa(index: number): void {
    this.etapas.update(lista => lista.map((et, i) => i === index ? { ...et, checked: !et.checked } : et));
    this.salvarEtapas();
  }

  /** RN43-I: edita o texto da etapa em memória (persistência ao sair do campo). */
  editarEtapaTexto(index: number, event: Event): void {
    const target = event.target as HTMLInputElement | null;
    const texto = (target?.value ?? '').slice(0, this.etapaMaxLength);
    this.etapas.update(lista => lista.map((et, i) => i === index ? { ...et, texto } : et));
  }

  /** RN43-II: solicita confirmação antes de remover a etapa. */
  confirmarRemoverEtapa(index: number): void {
    this.etapaRemoverIndex.set(index);
  }

  /** Cancela a remoção pendente. */
  cancelarRemoverEtapa(): void {
    this.etapaRemoverIndex.set(-1);
  }

  /** Texto da etapa pendente de remoção (para a mensagem de confirmação). */
  etapaRemoverTexto(): string {
    const index = this.etapaRemoverIndex();
    return index >= 0 ? (this.etapas()[index]?.texto ?? '') : '';
  }

  /** RN43-II: remove a etapa confirmada e persiste. */
  removerEtapa(): void {
    const index = this.etapaRemoverIndex();
    if (index < 0) return;
    this.etapaRemoverIndex.set(-1);
    this.etapas.update(lista => lista.filter((_, i) => i !== index));
    this.salvarEtapas();
  }

  /** RN43-III: reordena a etapa (move para cima/baixo) e persiste. */
  moverEtapa(index: number, direcao: -1 | 1): void {
    const destino = index + direcao;
    let alterou = false;
    this.etapas.update(lista => {
      if (destino < 0 || destino >= lista.length) return lista;
      const copia = [...lista];
      [copia[index], copia[destino]] = [copia[destino], copia[index]];
      alterou = true;
      return copia;
    });
    if (alterou) this.salvarEtapas();
  }

  /** Persiste o conjunto final de etapas (ignora etapas sem texto). */
  salvarEtapas(): void {
    if (this.salvandoEtapas()) return;

    const etapas = this.etapas().filter(et => et.texto.trim() !== '');

    this.salvandoEtapas.set(true);
    this.erroEtapas.set(null);
    this.api.sincronizarEtapas(this.planoEntregaId, this.entregaId, etapas)
      .pipe(finalize(() => this.salvandoEtapas.set(false)))
      .subscribe({
        next: (lista) => this.etapas.set(lista),
        error: () => this.erroEtapas.set('Não foi possível salvar as etapas.'),
      });
  }

  private carregarEtapas(): void {
    this.api.getEtapas(this.planoEntregaId, this.entregaId).subscribe({
      next: etapas => this.etapas.set(etapas),
      error: () => this.etapas.set([]),
    });
  }

  onEntregaSalva(): void {
    this.modalAberto.set(false);
    this.carregar();
  }

  fecharModal(): void {
    this.modalAberto.set(false);
  }

  // --- Modal Execução da Entrega (Registros de Execução) ---

  abrirExecucao(): void {
    this.execucaoModalAberto.set(true);
  }

  onExecucaoModalClosed(evento: { houveAlteracao: boolean }): void {
    this.execucaoModalAberto.set(false);
    if (evento.houveAlteracao) {
      this.carregar(); // RN35-36: reflete valor/barra atualizados
      this.carregarRegistros(); // RN49/RN63: atualiza gráfico e último registro
    }
  }

  // --- #2495 Modal de Gerenciamento de Vínculos ---

  abrirVinculos(): void {
    this.vinculosModalAberto.set(true);
  }

  onVinculosModalClosed(evento: { houveAlteracao: boolean }): void {
    this.vinculosModalAberto.set(false);
    if (evento.houveAlteracao) {
      this.carregarVinculos(); // RN02/RN03: atualiza contagem e rótulo do botão
    }
  }

  // --- #2676 Modal Consolidação dos Registros de Execução Individuais (RN88/RN89) ---

  abrirRegistrosIndividuais(): void {
    this.registrosIndividuaisModalAberto.set(true);
  }

  /**
   * #2676: fechamento explícito limpa o estado persistido — a modal só é
   * reaberta automaticamente se o usuário havia saído dela pelo hiperlink do PT.
   */
  fecharRegistrosIndividuais(): void {
    limparRegistrosIndividuaisEstado(this.filterStorage, this.registrosIndividuaisStorageKey);
    this.registrosIndividuaisModalAberto.set(false);
  }

  /** Chave escopada por usuário + Plano de Entregas + Entrega (mesma do modal). */
  private get registrosIndividuaisStorageKey(): string {
    return registrosIndividuaisStorageKey(this.auth.usuario?.id, this.planoEntregaId, this.entregaId);
  }

  /**
   * #2676: se o usuário saiu da modal pelo hiperlink do PT, o estado persistido
   * traz `aberto: true` — ao voltar (`history.back()`), a página é recriada e a
   * modal é reaberta aqui, com os filtros restaurados pelo próprio componente.
   */
  private reabrirRegistrosIndividuaisSePersistido(): void {
    const estado = carregarRegistrosIndividuaisEstado(this.filterStorage, this.registrosIndividuaisStorageKey);
    if (estado?.aberto) {
      this.registrosIndividuaisModalAberto.set(true);
    }
  }

  // --- #2499 Ações do ciclo de vida da entrega ---

  iniciar(): void {
    this.executarAcao(this.api.iniciarEntrega(this.planoEntregaId, this.entregaId));
  }

  continuar(): void {
    this.executarAcao(this.api.continuarEntrega(this.planoEntregaId, this.entregaId));
  }

  finalizar(): void {
    this.executarAcao(this.api.finalizarEntrega(this.planoEntregaId, this.entregaId));
  }

  cancelarFinalizacao(): void {
    this.executarAcao(this.api.cancelarFinalizacaoEntrega(this.planoEntregaId, this.entregaId));
  }

  abrirPausar(): void {
    this.justificativaPausa.set('');
    this.pausarModalAberto.set(true);
  }

  fecharPausar(): void {
    this.pausarModalAberto.set(false);
  }

  onJustificativaPausa(event: any): void {
    this.justificativaPausa.set(event?.target?.value ?? event?.detail ?? '');
  }

  confirmarPausar(): void {
    const justificativa = this.justificativaPausa().trim();
    if (!justificativa) return;
    this.pausarModalAberto.set(false);
    this.executarAcao(this.api.pausarEntrega(this.planoEntregaId, this.entregaId, justificativa));
  }

  // --- RN66-RN72 Exclusão da Entrega ---

  abrirExcluir(): void {
    this.erroAcao.set(null);
    this.excluirModalAberto.set(true);
  }

  fecharExcluir(): void {
    this.excluirModalAberto.set(false);
  }

  confirmarExcluir(): void {
    if (this.salvandoAcao()) return;
    this.salvandoAcao.set(true);
    this.erroAcao.set(null);
    this.api.excluirEntrega(this.planoEntregaId, this.entregaId)
      .pipe(finalize(() => this.salvandoAcao.set(false)))
      .subscribe({
        next: () => {
          this.excluirModalAberto.set(false);
          this.router.navigate(['/gestao/plano-entrega-v2/consultar', this.planoEntregaId]);
        },
        error: (err) => this.erroAcao.set(this.mensagemErro(err, 'Não foi possível excluir a Entrega. Verifique se ela está na situação Incluída, Em andamento ou Pausada e se não possui contribuições em Planos de Trabalho.')),
      });
  }

  private executarAcao(obs: import('rxjs').Observable<void>): void {
    if (this.salvandoAcao()) return;
    this.salvandoAcao.set(true);
    this.erroAcao.set(null);
    obs.pipe(finalize(() => this.salvandoAcao.set(false))).subscribe({
      next: () => this.carregar(),
      error: (err) => this.erroAcao.set(this.mensagemErro(err, 'Não foi possível concluir a ação. Verifique a situação atual da Entrega.')),
    });
  }

  /** Extrai a mensagem específica retornada pelo backend ({ error } | { message }); usa o fallback quando ausente. */
  private mensagemErro(err: unknown, fallback: string): string {
    const payload = (err as { error?: { error?: string; message?: string } })?.error;
    return payload?.error ?? payload?.message ?? fallback;
  }

  private carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.carregarRegistros(); // RN49/RN63: independe do detalhe — dispara em paralelo
    this.carregarVinculos(); // #2495 RN02/RN03: contagem para o rótulo do botão
    this.carregarEtiquetas(); // #2431 RN41: catálogo + aplicadas
    this.carregarEtapas(); // #2431 RN42-44: to-do list
    this.api.getEntregaDetalhe(this.planoEntregaId, this.entregaId)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: entrega => {
          this.entrega.set(entrega);
          this.pontoFocalSelecionado.set(entrega.ponto_focal_id ?? '');
          this.pontoFocalSelecionadoNome.set(entrega.ponto_focal_nome ?? '');
          this.atualizarBreadcrumb(entrega);
          if (this.abrirEdicaoAoCarregar) {
            this.abrirEdicaoAoCarregar = false;
            this.modalAberto.set(true);
          }
          // #2676: reabre a modal de Registros Individuais ao voltar do PT.
          this.reabrirRegistrosIndividuaisSePersistido();
        },
        error: () => this.erro.set('Não foi possível carregar a entrega.'),
      });
  }

  /** RN48-III/RN63: carrega os Registros de Execução que alimentam o gráfico e o último registro. */
  private carregarRegistros(): void {
    this.api.listRegistrosExecucao(this.planoEntregaId, this.entregaId).subscribe({
      next: registros => this.registros.set(registros),
      error: () => this.registros.set([]),
    });
  }

  /** #2495 RN02/RN03: carrega a contagem de vínculos para definir o rótulo do botão. */
  private carregarVinculos(): void {
    this.api.getVinculos(this.planoEntregaId, this.entregaId).subscribe({
      next: v => {
        const resumo = TIPOS_VINCULO
          .map(t => ({ icone: t.icone, rotulo: t.rotulo, total: v[t.tipo].length }))
          .filter(t => t.total > 0);
        this.vinculosPorTipo.set(resumo);
        this.totalVinculos.set(resumo.reduce((soma, t) => soma + t.total, 0));
      },
      error: () => {
        this.vinculosPorTipo.set([]);
        this.totalVinculos.set(0);
      },
    });
  }

  private atualizarBreadcrumb(entrega: EntregaDetalhe): void {
    const numero = entrega.plano_entrega_numero;
    this.breadcrumb.setDynamicParents([
      {
        label: numero != null ? `Plano de Entregas #${numero}` : 'Plano de Entregas',
        url: `/gestao/plano-entrega-v2/consultar/${this.planoEntregaId}`,
      },
    ]);
    this.breadcrumb.setLastLabel(`Entrega #${entrega.numero}`);
  }
}
