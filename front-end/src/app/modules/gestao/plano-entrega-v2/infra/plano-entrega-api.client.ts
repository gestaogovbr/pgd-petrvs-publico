import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';
import { normalizeQueryParams } from 'src/app/v2/infra/normalize-query-params';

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
  esforco_total: number;
  esforco_realizado: number;
  media_alcance_metas: number;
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

export interface PlanoEntregaCreatePayload {
  nome: string;
  unidade_id: string;
  programa_id: string;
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
}

export interface PlanoEntregaIndicadores {
  quantidade_entregas: number;
  media_alcance_metas: number;
  quantidade_participantes: number;
  entregas_vinculadas_planejamento: number;
  entregas_vinculadas_cadeia_valor: number;
}

export interface PlanoEntregaDetalhe {
  plano: PlanoEntrega & {
    data_arquivamento: string | null;
    unidade: { id: string; nome: string; sigla: string } | null;
    programa: { id: string; nome: string } | null;
  };
  indicadores: PlanoEntregaIndicadores;
}

export interface PlanoEntregaEntregaItem {
  id: string;
  plano_entrega_id: string;
  entrega_id: string | null;
  descricao: string | null;
  descricao_entrega: string | null;
  entrega: { id: string; nome: string } | null;
}

export type RepeticaoUnidade = 'DIA' | 'SEMANA' | 'MES';

export interface PlanoEntregaEntregaPayload {
  descricao_entrega: string;
  descricao: string;
  data_inicio: string;
  data_fim: string;
  iniciar_automaticamente: boolean;
  meta_valor: number;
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
  meta: { quantitativo?: number };
  descricao_meta: string;
  repeticao_ativa: boolean;
  repeticao_valor: number | null;
  repeticao_unidade: RepeticaoUnidade | null;
  unidade_id: string;
  unidade?: { id: string; sigla: string; nome: string } | null;
  destinatario: string;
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

  create(payload: PlanoEntregaCreatePayload): Observable<PlanoEntrega> {
    return this.http
      .post<{ success: boolean; data: PlanoEntrega }>(this.resourceUrl(), payload)
      .pipe(map(r => r.data));
  }

  getById(id: string): Observable<PlanoEntregaDetalhe> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaDetalhe }>(this.resourceUrl(`/${id}`))
      .pipe(map(r => r.data));
  }

  listEntregas(planoEntregaId: string): Observable<PlanoEntregaEntregaItem[]> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaEntregaItem[] }>(this.resourceUrl(`/${planoEntregaId}/entrega`))
      .pipe(map(r => r.data ?? []));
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
}
