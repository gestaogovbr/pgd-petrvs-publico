import { Injectable } from '@angular/core';
import { HttpContext } from '@angular/common/http';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';
import { normalizeQueryParams } from 'src/app/v2/infra/normalize-query-params';
import { SKIP_ERROR_MESSAGE } from 'src/app/v2/http/tokens';
import { Page } from 'src/app/v2/domain/pagination';

export interface PlanoEntregaListItem {
  id: string;
  numero: number;
  nome: string;
  unidade_id: string;
  unidade: { id: string; nome: string; sigla: string } | null;
  programa: { id: string; nome: string } | null;
  data_inicio: string;
  data_fim: string | null;
  data_arquivamento: string | null;
  status: string;
  entregas_count: number;
  planos_trabalho_count: number;
  esforco_planejado: number;
  esforco_realizado: number;
  /** #2288 RN27-RN29: participantes lotados na própria Unidade Executora do PE. */
  participantes_da_unidade: number;
  /** #2288 RN27-RN29: participantes de outras unidades com contribuição no PE. */
  participantes_de_outras_unidades: number;
}

export interface PlanoEntregaPage {
  current_page: number;
  data: PlanoEntregaListItem[];
  last_page: number;
  per_page: number;
  total: number;
}

export interface PlanoEntregaQueryParams {
  page?: number;
  size?: number;
  orderBy?: string;
  orderDir?: 'asc' | 'desc';
  filters?: Record<string, unknown>;
}

/** Origens de listagem servidas pelos data providers de pendência (mesmo contrato da listagem). */
export type PlanoEntregaOrigem =
  | 'avaliacao-pendente'
  | 'homologacao-pendente'
  | 'registro-execucao-atraso'
  | 'vigentes';

export interface PlanoEntregaCreatePayload {
  nome: string;
  unidade_id: string;
  programa_id: string;
  data_inicio: string;
  data_fim: string;
  planejamento_id?: string | null;
  cadeia_valor_id?: string | null;
  /** #2498 RN81-90: id do PE de origem quando a criação é uma clonagem. */
  clone_de?: string | null;
}

export interface PlanoEntregaUpdatePayload {
  nome: string;
  data_inicio: string;
  data_fim: string;
  planejamento_id?: string | null;
  cadeia_valor_id?: string | null;
}

export interface PlanoEntrega {
  id: string;
  numero: number;
  nome: string;
  unidade_id: string;
  programa_id: string;
  data_inicio: string;
  data_fim: string | null;
  status: string;
  /** Versão da tela em que o plano foi criado (1 = legada, 2 = v2). Definida pelo backend. */
  versao_tela: number;
}

/** Dados do plano que existiam na v1 e não são tratados pela v2 (somente planos criados na v1). */
export interface PlanoEntregaLegado {
  planejamento_nome: string | null;
  cadeia_valor_nome: string | null;
  plano_superior_numero: number | null;
  plano_superior_nome: string | null;
  criador_nome: string | null;
}

/** Dados da entrega que existiam na v1 e não são tratados pela v2 (somente planos criados na v1). */
export interface EntregaLegado {
  /** Tipo de indicador não suportado pela v2 (VALOR/QUALITATIVO): só então catálogo, tipo e meta original são exibidos. */
  formato_meta_legado: boolean;
  catalogo_nome: string | null;
  tipo_indicador: string | null;
  /** Valor no formato original da v1; preenchido somente para os tipos VALOR e QUALITATIVO. */
  meta_original: string | null;
  progresso_inicio_original: string | null;
  realizado_original: string | null;
  progresso_esperado: number | null;
  progresso_realizado: number | null;
  homologado: boolean;
  entrega_superior_nome: string | null;
  entrega_superior_unidade_sigla: string | null;
  entrega_superior_plano_numero: number | null;
  entrega_superior_plano_nome: string | null;
  produtos: { nome: string; tipo: string | null }[];
  comentarios: { texto: string; data_comentario: string | null; autor: string | null }[];
}

export interface PlanoEntregaIndicadores {
  quantidade_entregas: number;
  esforco_planejado: number;
  esforco_realizado: number;
  quantidade_planos_trabalho_vinculados: number;
  quantidade_participantes: number;
  entregas_vinculadas_planejamento: number;
  entregas_vinculadas_cadeia_valor: number;
  /** Entregas vinculadas a outra Entrega (superior ou subordinada). Não é mutuamente exclusivo dos demais vínculos. */
  entregas_vinculadas_outras: number;
  /** Entregas sem nenhum vínculo (objetivo, processo, superior ou subordinada). */
  entregas_sem_vinculacao: number;
}

export interface PlanoEntregaDetalhe {
  plano: PlanoEntrega & {
    data_arquivamento: string | null;
    unidade: { id: string; nome: string; sigla: string } | null;
    programa: { id: string; nome: string } | null;
  };
  indicadores: PlanoEntregaIndicadores;
  avaliacao: PlanoEntregaAvaliacao | null;
  /** pode_tramitar: chefia titular/substituta (sem delegado) — enviar/cancelar homologação e avaliação (RN29/37/47/52). */
  permissoes: { pode_gerir: boolean; pode_tramitar: boolean; pode_homologar_avaliar: boolean; pode_cancelar_avaliacao: boolean; pode_definir_contribuicoes: boolean };
  /** #2498 RN34/RN35: envio dispensa homologação (unidade imediatamente subordinada à unidade máxima). */
  dispensado_homologacao: boolean;
}

export interface PlanoEntregaAvaliacao {
  nota: string | null;
  nota_descricao: string | null;
  justificativa: string | null;
  data_avaliacao: string | null;
  avaliador: string | null;
}

export interface PlanoEntregaNotaAvaliacao {
  id: string;
  nota: string | null;
  descricao: string | null;
  cor: string | null;
  icone: string | null;
  justifica: boolean;
  aprova: boolean;
}

export interface PlanoEntregaEntregaItem {
  id: string;
  /** Título curto da entrega (coluna `descricao`; "Nome da Entrega" no cadastro). */
  nome: string;
  /** Descrição longa da entrega (coluna `descricao_entrega`). */
  descricao: string | null;
  data_inicio: string | null;
  data_fim: string | null;
  tipo_meta: TipoMeta;
  meta_valor: number;
  progresso_inicio: number;
  valor_atingido: number;
  esforco_planejado: number;
  esforco_realizado: number;
  repeticao_ativa: boolean;
  vinculo_planejamento: boolean;
  vinculo_cadeia_valor: boolean;
  vinculo_entrega_superior: boolean;
  vinculo_entrega_subordinada: boolean;
  ponto_focal_nome: string | null;
  situacao: string;
  situacao_label: string;
  situacao_complementar: string | null;
  acompanhamento_especial?: boolean;
  participantes: { nome: string }[];
  /** Etiquetas da entrega (key/icon/color/value). */
  etiquetas: EntregaEtiqueta[];
  /** Início do próximo ciclo de repetição da meta (Y-m-d) ou null. */
  proxima_repeticao: string | null;
  /** Sem ciclo seguinte (hoje já está no último ciclo de repetição). */
  ultima_repeticao: boolean;
}

export interface EntregaEtiqueta {
  key?: string;
  icon?: string;
  color?: string;
  value?: string;
}

/** #2431 RN42-44: uma Etapa (item de to-do list) da Entrega. */
export interface EntregaEtapa {
  id?: string;
  texto: string;
  checked: boolean;
}

export interface EntregaParticipante {
  usuario_id: string;
  nome: string;
  plano_trabalho_id: string;
  plano_trabalho_numero: number;
}

export interface EntregaContribuicao {
  participante: string;
  plano_trabalho_id: string;
  plano_trabalho_numero: number;
  status: string;
  data_inicio: string;
  data_fim: string;
  unidade_sigla: string;
  esforco_planejado: number;
  esforco_realizado: number;
}

export interface EntregaDetalhe {
  id: string;
  numero: number;
  plano_entrega_id: string;
  plano_entrega_numero: number | null;
  /** Versão da tela em que o plano da entrega foi criado (1 = legada, 2 = v2). */
  plano_versao_tela: number;
  /** Título curto da entrega (coluna `descricao`; "Nome da Entrega" no cadastro). */
  nome: string;
  /** Descrição longa da entrega (coluna `descricao_entrega`). */
  descricao: string | null;
  descricao_meta: string | null;
  data_inicio: string | null;
  data_fim: string | null;
  tipo_meta: TipoMeta;
  meta_valor: number;
  progresso_inicio: number;
  valor_atingido: number;
  esforco_planejado: number;
  esforco_realizado: number;
  esforco_realizado_percentual: number;
  repeticao_ativa: boolean;
  repeticao_valor: number | null;
  repeticao_unidade: string | null;
  iniciar_automaticamente: boolean;
  destinatario: string | null;
  unidade_id: string | null;
  unidade_sigla: string | null;
  unidade_nome: string | null;
  ponto_focal_id: string | null;
  ponto_focal_nome: string | null;
  situacao: string;
  situacao_label: string;
  situacao_complementar: string | null;
  etiquetas: EntregaEtiqueta[];
  vinculo_planejamento: boolean;
  vinculo_cadeia_valor: boolean;
  participantes: EntregaParticipante[];
  contribuicoes: EntregaContribuicao[];
  historico: { acao: string; data_hora: string | null; responsavel: string | null; justificativa: string }[];
  permissoes: { pode_gerir: boolean; pode_gerir_registro_execucao: boolean };
}

export type RepeticaoUnidade = 'DIA' | 'SEMANA' | 'MES';

/** Tipo de meta cadastrável no fluxo v2 (RN24-A). */
export type TipoMeta = 'QUANTIDADE' | 'PORCENTAGEM';

export interface ElegivelPontoFocal {
  id: string;
  nome: string;
}

/** Linha do Histórico dos Registros de Execução (timeline — RN37-40). */
export interface RegistroExecucaoItem {
  id: string;
  data_referencia: string;
  valor_atingido: number;
  detalhamento: string;
  registrado_em: string | null;
  responsavel: string | null;
  pode_editar_valor: boolean;
  pode_editar_detalhamento: boolean;
}

/** Payload de inclusão de um Registro de Execução (RN12-31). */
export interface RegistroExecucaoStorePayload {
  valor_atingido: number;
  data_referencia: string;
  detalhamento?: string | null;
}

/** Payload de edição de um Registro de Execução (estado final — RN43-47). */
export interface RegistroExecucaoUpdatePayload {
  valor_atingido: number | null;
  detalhamento: string | null;
}

/** #2676 Modal "Consolidação dos Registros de Execução Individuais". */
export interface RegistroExecucaoIndividual {
  id: string;
  participante: string;
  plano_trabalho_id: string;
  plano_trabalho_numero: number;
  plano_trabalho_inicio: string | null;
  plano_trabalho_fim: string | null;
  periodo_inicio: string | null;
  periodo_fim: string | null;
  /** Nulo quando a contribuição foi executada sem planejamento de origem (exibir "-"). */
  esforco_planejado: number | null;
  esforco_realizado: number;
  conteudo: string | null;
  registrado_at: string | null;
}

export interface RegistrosExecucaoIndividuaisResponse {
  entrega: { id: string; numero: number; nome: string };
  registros: RegistroExecucaoIndividual[];
  participantes: { usuario_id: string; nome: string }[];
}

/**
 * Filtros opcionais e combináveis da modal (RN06-RN11).
 *
 * Os períodos são `Date` (o valor canônico dos `br-datetime-picker`); a
 * conversão para o `YYYY-MM-DD` esperado pela query string do back-end é feita
 * aqui, em {@link PlanoEntregaApiClient.listRegistrosExecucaoIndividuais}.
 */
export interface RegistrosExecucaoIndividuaisFiltros {
  participante_id?: string | null;
  periodo_inicio?: Date | null;
  periodo_fim?: Date | null;
}

/**
 * Formata uma `Date` como `YYYY-MM-DD` no fuso local (dia civil), formato aceito
 * pelo back-end na query string.
 *
 * Evita `toISOString().split('T')[0]`, que converte para UTC: em fusos negativos
 * como `America/Sao_Paulo`, uma data com hora tardia recuaria para o dia anterior
 * (ou avançaria, em fusos positivos), deslocando o filtro em um dia.
 */
function formatarDataLocal(data: Date): string {
  const ano = data.getFullYear();
  const mes = String(data.getMonth() + 1).padStart(2, '0');
  const dia = String(data.getDate()).padStart(2, '0');
  return `${ano}-${mes}-${dia}`;
}

export interface PlanoEntregaEntregaPayload {
  descricao_entrega: string;
  descricao: string;
  data_inicio: string;
  data_fim: string;
  iniciar_automaticamente: boolean;
  tipo_meta: TipoMeta;
  meta_valor: number;
  progresso_inicio: number;
  descricao_meta: string;
  repeticao_ativa: boolean;
  repeticao_valor: number | null;
  repeticao_unidade: RepeticaoUnidade | null;
  demandante_id: string;
  destinatario: string;
}

export interface PlanoEntregaEntregaResponse {
  id: string;
  plano_entrega_id: string;
  descricao_entrega: string;
  descricao: string;
  data_inicio: string;
  data_fim: string;
  iniciar_automaticamente: boolean;
  tipo_meta: TipoMeta;
  meta: { quantitativo?: number; porcentagem?: number };
  progresso_inicio: { quantitativo?: number; porcentagem?: number };
  descricao_meta: string;
  repeticao_ativa: boolean;
  repeticao_valor: number | null;
  repeticao_unidade: RepeticaoUnidade | null;
  unidade_id: string;
  unidade?: { id: string; sigla: string; nome: string } | null;
  destinatario: string;
  ponto_focal_id?: string | null;
}

export interface PlanoEntregaAuditLog {
  id: string;
  event: string;
  auditable_type: string;
  auditable_type_class: string;
  usuario: string;
  created_at: string;
  old_values: Record<string, unknown>;
  new_values: Record<string, unknown>;
}

export interface PlanoEntregaLogModelOption {
  key: string;
  value: string;
}

/**
 * #2461 RN28-RN31: pendência de ciência de alteração de PE Em Execução.
 * `audit` traz os valores anterior/novo da edição para a chefia decidir Confirmar ou Reverter.
 */
export interface PlanoEntregaCienciaPendente {
  id: string;
  created_at: string | null;
  unidade: { id: string; sigla: string; nome: string } | null;
  plano_entrega: { id: string; numero: number; nome: string } | null;
  audit: {
    performed_by?: string;
    old_values?: Record<string, unknown>;
    new_values?: Record<string, unknown>;
  } | null;
}

export interface PlanoEntregaLogsQueryParams {
  page?: number;
  size?: number;
  filters?: {
    usuario_id?: string;
    usuario_nome?: string;
    data_inicio?: string;
    data_fim?: string;
    event?: string;
    search?: string;
    modelo?: string;
  };
}

/** #2461: matriz de contribuições dos participantes definida pela chefia. */
export interface ContribuicaoMatrizEntrega {
  id: string;
  descricao: string;
}

export interface ContribuicaoMatrizParticipante {
  id: string;
  nome: string;
}

export interface ContribuicaoCelula {
  plano_entrega_entrega_id: string;
  usuario_id: string;
  percentual: number;
}

export interface ContribuicaoMatriz {
  entregas: ContribuicaoMatrizEntrega[];
  participantes: ContribuicaoMatrizParticipante[];
  contribuicoes: ContribuicaoCelula[];
  /** RN25: escopo de acesso — COMPLETO (chefia) ou PROPRIA_COLUNA (participante). */
  escopo: 'COMPLETO' | 'PROPRIA_COLUNA';
}

/** #2495: tipos de vínculo da Entrega. */
export type TipoVinculo = 'PLANEJAMENTO' | 'CADEIA_VALOR' | 'ENTREGA_SUPERIOR' | 'ENTREGA_SUBORDINADA';

/** #2495 RN45-51: vínculo cadastrado, com encadeamento hierárquico. */
export interface VinculoCadastrado {
  id: string;
  elemento_id: string;
  tipo: TipoVinculo;
  nome: string;
  cadeia: string[];
  etiqueta: string | null;
}

/** #2495: resposta das seções de vínculos cadastrados. */
export interface VinculosCadastrados {
  PLANEJAMENTO: VinculoCadastrado[];
  CADEIA_VALOR: VinculoCadastrado[];
  ENTREGA_SUPERIOR: VinculoCadastrado[];
  ENTREGA_SUBORDINADA: VinculoCadastrado[];
}

/** #2495 RN17: nó navegável da coluna "Incluir Vínculo". */
export interface VinculoNavegacaoNode {
  id: string;
  nome: string;
  tem_filhos: boolean;
  selecionavel: boolean;
  ja_vinculado: boolean;
}

/** #2495: parâmetros da navegação progressiva. */
export interface VinculoNavegacaoParams {
  tipo: TipoVinculo;
  planejamento_id?: string | null;
  parent_id?: string | null;
  unidade_id?: string | null;
  plano_entrega_selecionado_id?: string | null;
}

export interface VinculoSyncResult {
  incluidos: number;
  removidos: number;
}


@Injectable()
export class PlanoEntregaApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/plano-entrega';

  listagem(params: PlanoEntregaQueryParams): Observable<PlanoEntregaPage> {
    const query = normalizeQueryParams({
      page: params.page,
      pageSize: params.size,
      orderBy: params.orderBy,
      orderDir: params.orderDir,
      filters: params.filters,
    });

    return this.http
      .get<{ success: boolean; data: PlanoEntregaPage }>(this.resourceUrl('/listagem'), { params: query })
      .pipe(map(r => r.data));
  }

  /**
   * Listagem por origem: reutiliza os endpoints dos data providers de pendência
   * (avaliacao-pendente, homologacao-pendente, registro-execucao-atraso, vigentes),
   * que retornam o MESMO contrato da listagem (PlanoEntregaListItem). Usado quando o
   * Home navega para exibir exatamente os PEs de uma pendência/atalho.
   */
  listagemPorOrigem(origem: PlanoEntregaOrigem, page = 1, size = 15): Observable<PlanoEntregaPage> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaPage }>(this.resourceUrl(`/${origem}`), {
        params: { page: String(page), size: String(size) },
      })
      .pipe(map(r => r.data));
  }

  create(payload: PlanoEntregaCreatePayload): Observable<PlanoEntrega> {
    return this.http
      .post<{ success: boolean; data: PlanoEntrega }>(this.resourceUrl(), payload)
      .pipe(map(r => r.data));
  }

  update(id: string, payload: PlanoEntregaUpdatePayload): Observable<PlanoEntrega> {
    return this.http
      .put<{ success: boolean; data: PlanoEntrega }>(this.resourceUrl(`/${id}`), payload)
      .pipe(map(r => r.data));
  }

  getById(id: string): Observable<PlanoEntregaDetalhe> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaDetalhe }>(this.resourceUrl(`/${id}`))
      .pipe(map(r => r.data));
  }

  /** Dados da v1 não tratados pela v2. Responde 404 para planos criados na v2. */
  getLegado(id: string): Observable<PlanoEntregaLegado> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaLegado }>(this.resourceUrl(`/${id}/legado`))
      .pipe(map(r => r.data));
  }

  getEntregaLegado(planoEntregaId: string, entregaId: string): Observable<EntregaLegado> {
    return this.http
      .get<{ success: boolean; data: EntregaLegado }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/legado`))
      .pipe(map(r => r.data));
  }

  // --- #2461 Contribuições dos Participantes ---

  getContribuicoes(planoEntregaId: string): Observable<ContribuicaoMatriz> {
    return this.http
      .get<{ success: boolean; data: ContribuicaoMatriz }>(this.resourceUrl(`/${planoEntregaId}/contribuicoes`))
      .pipe(map(r => r.data));
  }

  salvarContribuicoes(planoEntregaId: string, contribuicoes: ContribuicaoCelula[]): Observable<void> {
    return this.http
      .put<{ success: boolean }>(this.resourceUrl(`/${planoEntregaId}/contribuicoes`), { contribuicoes })
      .pipe(map(() => void 0));
  }

  listEntregas(planoEntregaId: string): Observable<PlanoEntregaEntregaItem[]> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaEntregaItem[] }>(this.resourceUrl(`/${planoEntregaId}/entrega`))
      .pipe(map(r => r.data ?? []));
  }

  getEntregaDetalhe(planoEntregaId: string, entregaId: string): Observable<EntregaDetalhe> {
    return this.http
      .get<{ success: boolean; data: EntregaDetalhe }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}`))
      .pipe(map(r => r.data));
  }

  storeEntrega(planoEntregaId: string, payload: PlanoEntregaEntregaPayload): Observable<PlanoEntregaEntregaResponse> {
    return this.http
      .post<{ success: boolean; data: PlanoEntregaEntregaResponse }>(this.resourceUrl(`/${planoEntregaId}/entrega`), payload)
      .pipe(map(r => r.data));
  }

  updateEntrega(planoEntregaId: string, entregaId: string, payload: PlanoEntregaEntregaPayload): Observable<PlanoEntregaEntregaResponse> {
    return this.http
      .put<{ success: boolean; data: PlanoEntregaEntregaResponse }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}`), payload)
      .pipe(map(r => r.data));
  }

  // --- Registros de Execução (Modal Execução da Entrega) ---

  listRegistrosExecucao(planoEntregaId: string, entregaId: string): Observable<RegistroExecucaoItem[]> {
    return this.http
      .get<{ success: boolean; data: RegistroExecucaoItem[] }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/registro-execucao`))
      .pipe(map(r => r.data ?? []));
  }

  storeRegistroExecucao(planoEntregaId: string, entregaId: string, payload: RegistroExecucaoStorePayload): Observable<RegistroExecucaoItem[]> {
    return this.http
      .post<{ success: boolean; data: RegistroExecucaoItem[] }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/registro-execucao`), payload)
      .pipe(map(r => r.data ?? []));
  }

  updateRegistroExecucao(planoEntregaId: string, entregaId: string, registroId: string, payload: RegistroExecucaoUpdatePayload): Observable<RegistroExecucaoItem[]> {
    return this.http
      .put<{ success: boolean; data: RegistroExecucaoItem[] }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/registro-execucao/${registroId}`), payload)
      .pipe(map(r => r.data ?? []));
  }

  // --- #2676 Modal Consolidação dos Registros de Execução Individuais ---

  listRegistrosExecucaoIndividuais(
    planoEntregaId: string,
    entregaId: string,
    filtros: RegistrosExecucaoIndividuaisFiltros = {},
  ): Observable<RegistrosExecucaoIndividuaisResponse> {
    // Params planos (o back-end lê participante_id/periodo_inicio/periodo_fim do request).
    // As datas entram como `Date` e são formatadas para `YYYY-MM-DD` no fuso local
    // (o back-end compara por dia civil); evita o recuo/avanço de dia que o
    // `toISOString()` (UTC) provocaria em fusos negativos.
    const params: Record<string, string> = {};
    if (filtros.participante_id) params['participante_id'] = filtros.participante_id;
    if (filtros.periodo_inicio) params['periodo_inicio'] = formatarDataLocal(filtros.periodo_inicio);
    if (filtros.periodo_fim) params['periodo_fim'] = formatarDataLocal(filtros.periodo_fim);

    return this.http
      .get<{ success: boolean; data: RegistrosExecucaoIndividuaisResponse }>(
        this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/registro-execucao-individual`),
        { params },
      )
      .pipe(map(r => r.data));
  }

  elegiveisPontoFocal(planoEntregaId: string, entregaId: string, termo?: string, page = 1, perPage = 20): Observable<Page<ElegivelPontoFocal>> {
    const params = normalizeQueryParams({ page, pageSize: perPage, filters: { termo: termo ?? null } });
    return this.getCollectionPaged<ElegivelPontoFocal>(params, perPage, `/${planoEntregaId}/entrega/${entregaId}/elegiveis-ponto-focal`);
  }

  definirPontoFocal(planoEntregaId: string, entregaId: string, pontoFocalId: string | null): Observable<void> {
    return this.http
      .patch<{ success: boolean }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/ponto-focal`), { ponto_focal_id: pontoFocalId })
      .pipe(map(() => void 0));
  }

  // --- #2431 RN41 Etiquetas da Entrega (bloco Organização) ---

  /** RN41: catálogo de etiquetas da unidade (+ ascendentes) e as já aplicadas. */
  getEtiquetasDisponiveis(planoEntregaId: string, entregaId: string): Observable<{ disponiveis: EntregaEtiqueta[]; aplicadas: EntregaEtiqueta[] }> {
    return this.http
      .get<{ success: boolean; data: { disponiveis: EntregaEtiqueta[]; aplicadas: EntregaEtiqueta[] } }>(
        this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/etiquetas/disponiveis`),
      )
      .pipe(map(r => r.data ?? { disponiveis: [], aplicadas: [] }));
  }

  /** RN41: sincroniza o conjunto final de etiquetas da entrega (permite criar novas). */
  sincronizarEtiquetas(planoEntregaId: string, entregaId: string, etiquetas: EntregaEtiqueta[]): Observable<EntregaEtiqueta[]> {
    return this.http
      .patch<{ success: boolean; data: EntregaEtiqueta[] }>(
        this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/etiquetas`),
        { etiquetas },
      )
      .pipe(map(r => r.data ?? []));
  }

  // --- #2431 RN42-44 Etapas da Entrega (to-do list, bloco Organização) ---

  /** RN42-44: lista as etapas (to-do) da entrega. */
  getEtapas(planoEntregaId: string, entregaId: string): Observable<EntregaEtapa[]> {
    return this.http
      .get<{ success: boolean; data: EntregaEtapa[] }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/etapas`))
      .pipe(map(r => r.data ?? []));
  }

  /** RN43: sincroniza o conjunto final de etapas (inclusão/edição/remoção/reordenação). */
  sincronizarEtapas(planoEntregaId: string, entregaId: string, etapas: EntregaEtapa[]): Observable<EntregaEtapa[]> {
    return this.http
      .patch<{ success: boolean; data: EntregaEtapa[] }>(
        this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/etapas`),
        { etapas },
      )
      .pipe(map(r => r.data ?? []));
  }

  // --- #2499 Ciclo de vida da Entrega (seccionado) ---

  private acaoEntrega(planoEntregaId: string, entregaId: string, acao: string, body: object = {}): Observable<void> {
    return this.http
      .patch<{ success: boolean }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/${acao}`), body)
      .pipe(map(() => void 0));
  }

  iniciarEntrega(planoEntregaId: string, entregaId: string): Observable<void> {
    return this.acaoEntrega(planoEntregaId, entregaId, 'iniciar');
  }

  pausarEntrega(planoEntregaId: string, entregaId: string, justificativa: string): Observable<void> {
    return this.acaoEntrega(planoEntregaId, entregaId, 'pausar', { justificativa });
  }

  continuarEntrega(planoEntregaId: string, entregaId: string): Observable<void> {
    return this.acaoEntrega(planoEntregaId, entregaId, 'continuar');
  }

  finalizarEntrega(planoEntregaId: string, entregaId: string): Observable<void> {
    return this.acaoEntrega(planoEntregaId, entregaId, 'finalizar');
  }

  cancelarFinalizacaoEntrega(planoEntregaId: string, entregaId: string): Observable<void> {
    return this.acaoEntrega(planoEntregaId, entregaId, 'cancelar-finalizacao');
  }

  /** RN66-RN72: exclui (soft delete) definitivamente a Entrega (situação Incluída, Em andamento ou Pausada; nas duas últimas, sem contribuição em PT). */
  excluirEntrega(planoEntregaId: string, entregaId: string): Observable<void> {
    return this.http
      .delete<{ success: boolean }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}`))
      .pipe(map(() => void 0));
  }

  // --- Ações de ciclo de vida ---

  private acao(id: string, acao: string, context?: HttpContext): Observable<void> {
    return this.http
      .patch<{ success: boolean }>(this.resourceUrl(`/${id}/${acao}`), {}, context ? { context } : {})
      .pipe(map(() => void 0));
  }

  /**
   * RN29: o erro de integridade das Entregas é exibido no modal de confirmação
   * (`erroAcao`), então a requisição é marcada para não gerar o toast global de
   * erro — evitando a mensagem duplicada.
   */
  enviarHomologacao(id: string): Observable<void> {
    return this.acao(id, 'enviar-homologacao', new HttpContext().set(SKIP_ERROR_MESSAGE, true));
  }

  cancelarHomologacao(id: string): Observable<void> {
    return this.acao(id, 'cancelar-homologacao');
  }

  homologar(id: string): Observable<void> {
    return this.acao(id, 'homologar');
  }

  enviarAvaliacao(id: string): Observable<void> {
    return this.acao(id, 'enviar-avaliacao');
  }

  /** RN52: cancela o ENVIO para avaliação (Aguardando Avaliação → Em Execução). */
  cancelarEnvioAvaliacao(id: string): Observable<void> {
    return this.acao(id, 'cancelar-envio-avaliacao');
  }

  /** #2498 RN63-68: cancela a avaliação realizada (Avaliado → Aguardando Avaliação), exige justificativa. */
  cancelarAvaliacao(id: string, justificativa: string): Observable<void> {
    return this.http
      .patch<{ success: boolean }>(this.resourceUrl(`/${id}/cancelar-avaliacao`), { justificativa })
      .pipe(map(() => void 0));
  }

  getNotasAvaliacao(id: string): Observable<PlanoEntregaNotaAvaliacao[]> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaNotaAvaliacao[] }>(this.resourceUrl(`/${id}/notas-avaliacao`))
      .pipe(map(r => r.data ?? []));
  }

  avaliar(id: string, tipoAvaliacaoNotaId: string, justificativa: string | null): Observable<void> {
    return this.http
      .patch<{ success: boolean }>(this.resourceUrl(`/${id}/avaliar`), {
        tipo_avaliacao_nota_id: tipoAvaliacaoNotaId,
        justificativa: justificativa,
      })
      .pipe(map(() => void 0));
  }

  arquivar(id: string): Observable<void> {
    return this.acao(id, 'arquivar');
  }

  desarquivar(id: string): Observable<void> {
    return this.acao(id, 'desarquivar');
  }

  // --- #2461 RN28-RN31 Pendência de Ciência ---

  /** Lista as pendências de ciência das unidades geridas pelo usuário logado. */
  listarCienciasPendentes(): Observable<PlanoEntregaCienciaPendente[]> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaCienciaPendente[] }>(this.resourceUrl('/ciencias'))
      .pipe(map(r => r.data ?? []));
  }

  /** RN30: registra a ciência da alteração. */
  confirmarCiencia(cienciaId: string): Observable<void> {
    return this.http
      .patch<{ success: boolean }>(this.resourceUrl(`/ciencias/${cienciaId}/confirmar`), {})
      .pipe(map(() => void 0));
  }

  excluir(id: string): Observable<void> {
    return this.http
      .delete<{ success: boolean }>(this.resourceUrl(`/${id}`))
      .pipe(map(() => void 0));
  }

  listLogs(planoEntregaId: string, params: PlanoEntregaLogsQueryParams): Observable<Page<PlanoEntregaAuditLog>> {
    const query = normalizeQueryParams({
      page: params.page ?? 1,
      pageSize: params.size ?? 20,
      filters: params.filters ?? {},
    });

    return this.http
      .get<unknown>(this.resourceUrl(`/${planoEntregaId}/logs`), { params: query })
      .pipe(map((response) => PlanoEntregaApiClient.mapLogsPage(response, params.size ?? 20)));
  }

  listLogModelos(planoEntregaId: string): Observable<PlanoEntregaLogModelOption[]> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaLogModelOption[] }>(this.resourceUrl(`/${planoEntregaId}/logs/modelos`))
      .pipe(map(r => r.data ?? []));
  }

  // --- #2495 Vínculos da Entrega (Modal Gerenciamento de Vínculos) ---

  /** RN45-51: vínculos cadastrados, agrupados nas 4 seções. */
  getVinculos(planoEntregaId: string, entregaId: string): Observable<VinculosCadastrados> {
    return this.http
      .get<{ success: boolean; data: VinculosCadastrados }>(this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/vinculos`))
      .pipe(map(r => r.data));
  }

  /** RN17/RN24-42: navegação progressiva da coluna "Incluir Vínculo". */
  navegarVinculos(planoEntregaId: string, entregaId: string, params: VinculoNavegacaoParams): Observable<VinculoNavegacaoNode[]> {
    const query: Record<string, string> = { tipo: params.tipo };
    if (params.planejamento_id) query['planejamento_id'] = params.planejamento_id;
    if (params.parent_id) query['parent_id'] = params.parent_id;
    if (params.unidade_id) query['unidade_id'] = params.unidade_id;
    if (params.plano_entrega_selecionado_id) query['plano_entrega_selecionado_id'] = params.plano_entrega_selecionado_id;

    return this.http
      .get<{ success: boolean; data: VinculoNavegacaoNode[] }>(
        this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/vinculos/navegacao`),
        { params: query },
      )
      .pipe(map(r => r.data ?? []));
  }

  /** RN11/RN20: sincroniza (estado final) os vínculos de Planejamento Institucional. */
  sincronizarVinculosPlanejamento(planoEntregaId: string, entregaId: string, ids: string[]): Observable<VinculoSyncResult> {
    return this.sincronizarVinculos(planoEntregaId, entregaId, 'planejamento', ids);
  }

  /** RN11/RN20: sincroniza (estado final) os vínculos de Cadeia de Valor. */
  sincronizarVinculosCadeiaValor(planoEntregaId: string, entregaId: string, ids: string[]): Observable<VinculoSyncResult> {
    return this.sincronizarVinculos(planoEntregaId, entregaId, 'cadeia-valor', ids);
  }

  /** RN11/RN20: sincroniza (estado final) os vínculos com Entregas (sup. + sub. combinadas). */
  sincronizarVinculosEntregas(planoEntregaId: string, entregaId: string, ids: string[]): Observable<VinculoSyncResult> {
    return this.sincronizarVinculos(planoEntregaId, entregaId, 'entregas', ids);
  }

  private sincronizarVinculos(planoEntregaId: string, entregaId: string, secao: string, ids: string[]): Observable<VinculoSyncResult> {
    return this.http
      .patch<{ success: boolean; data: VinculoSyncResult }>(
        this.resourceUrl(`/${planoEntregaId}/entrega/${entregaId}/vinculos/${secao}`),
        { ids },
      )
      .pipe(map(r => r.data));
  }

  private static mapLogsPage(response: unknown, defaultPerPage: number): Page<PlanoEntregaAuditLog> {
    const r = response as { data?: Record<string, unknown> };
    const data = r?.data ?? {};
    const items = Array.isArray(data['data']) ? (data['data'] as PlanoEntregaAuditLog[]) : [];
    const total = typeof data['total'] === 'number' ? data['total'] : 0;
    const page = typeof data['current_page'] === 'number' ? data['current_page'] : 1;
    const perPage = typeof data['per_page'] === 'number' ? data['per_page'] : defaultPerPage;
    const lastPage =
      typeof data['last_page'] === 'number'
        ? data['last_page']
        : Math.max(1, Math.ceil(total / Math.max(1, perPage)));

    return { items, total, page, perPage, lastPage };
  }
}
