import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { VoltarNavegacaoService } from 'src/app/v2/services/voltar-navegacao.service';
import { AgentePublicoSelectComponent, AgentePublicoSelectEvent } from 'src/app/modules/gestao/ocorrencia-v2/ui/components/agente-publico-select.component';
import { MetaValorPipe } from './meta-valor.pipe';
import { EntregaDadosModalComponent } from './components/entrega-dados-modal.component';
import { EntregaExecucaoModalComponent } from './components/entrega-execucao-modal.component';
import { EntregaExecucaoGraficoComponent } from './components/entrega-execucao-grafico.component';
import { EntregaDetalhe, PlanoEntregaApiClient, PlanoEntregaEntregaResponse, RegistroExecucaoItem, RepeticaoUnidade, TipoMeta } from '../infra/plano-entrega-api.client';

@Component({
  selector: 'app-plano-entrega-v2-entrega-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, RouterLink, WebcomponentsAngularModule, BreadcrumbComponent, EntregaDadosModalComponent, EntregaExecucaoModalComponent, EntregaExecucaoGraficoComponent, AgentePublicoSelectComponent, MetaValorPipe],
  templateUrl: './entrega.page.html',
})
export class PlanoEntregaV2EntregaPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly breadcrumb = inject(BreadcrumbService);
  private readonly router = inject(Router);
  private readonly voltarNav = inject(VoltarNavegacaoService);

  readonly planoEntregaId: string = this.route.snapshot.params['peId'] ?? this.route.snapshot.params['id'] ?? '';
  readonly entregaId: string = this.route.snapshot.params['entregaId'] ?? '';
  /** Abre a modal de edicao automaticamente quando navegado com ?editar=1 (acao Editar na tabela). */
  private abrirEdicaoAoCarregar = this.route.snapshot.queryParams['editar'] === '1';

  readonly loading = signal(true);
  readonly erro = signal<string | null>(null);
  readonly entrega = signal<EntregaDetalhe | null>(null);

  readonly dadosExpandido = signal(true);
  readonly organizacaoExpandido = signal(false);
  readonly modalAberto = signal(false);
  readonly execucaoModalAberto = signal(false);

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

  /** RN66/RN67: Excluir disponível somente quando a Entrega está na situação Incluída. */
  readonly podeExcluir = computed(() => this.entrega()?.situacao === 'INCLUIDO');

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
      descricao_entrega: e.nome,
      descricao: e.descricao ?? '',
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

  iniciais(nome: string): string {
    const partes = nome.trim().split(/\s+/);
    if (partes.length === 1) return partes[0].substring(0, 2).toUpperCase();
    return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
  }

  /**
   * Normaliza a classe do ícone da etiqueta. Os dados misturam Bootstrap Icons
   * (`bi bi-*`) e Font Awesome (`fa-solid *`/`fas fa-*`). Se não houver prefixo
   * reconhecido, assume Font Awesome solid.
   */
  iconeEtiqueta(icon: string | undefined | null): string | null {
    if (!icon) return null;
    const normalizado = icon.trim();
    if (normalizado.includes('bi-') || normalizado.includes('fa-') || normalizado.startsWith('fas') || normalizado.startsWith('far')) {
      return normalizado;
    }
    return `fas fa-${normalizado}`;
  }

  toggleDados(): void {
    this.dadosExpandido.set(!this.dadosExpandido());
  }

  toggleOrganizacao(): void {
    const abrindo = !this.organizacaoExpandido();
    this.organizacaoExpandido.set(abrindo);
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

  /** #2431 RN39/RN40 - salva o Ponto Focal via endpoint dedicado e recarrega a entrega. */
  salvarPontoFocal(): void {
    if (this.salvandoPontoFocal()) return;
    this.salvandoPontoFocal.set(true);
    this.erroPontoFocal.set(null);

    const id = this.pontoFocalSelecionado() || null;
    this.api.definirPontoFocal(this.planoEntregaId, this.entregaId, id)
      .pipe(finalize(() => this.salvandoPontoFocal.set(false)))
      .subscribe({
        next: () => this.carregar(),
        error: () => this.erroPontoFocal.set('Não foi possível salvar o Ponto Focal. Verifique se o servidor está lotado, vinculado ou é delegado da unidade.'),
      });
  }

  editarDados(): void {
    this.modalAberto.set(true);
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
        error: (err) => this.erroAcao.set(this.mensagemErro(err, 'Não foi possível excluir a Entrega. Verifique se ela está na situação Incluída e se não possui contribuições em Planos de Trabalho.')),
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
