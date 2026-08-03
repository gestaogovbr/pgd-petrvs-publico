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
  participantes_propria_unidade: number;
  participantes_outras_unidades: number;
  planos_trabalho_count: number;
  esforco_total: number;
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
}
