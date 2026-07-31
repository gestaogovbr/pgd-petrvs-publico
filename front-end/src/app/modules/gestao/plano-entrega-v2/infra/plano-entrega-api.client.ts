import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';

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
  order_by?: string;
  order_dir?: 'asc' | 'desc';
  filters?: Record<string, unknown>;
}

@Injectable()
export class PlanoEntregaApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/plano-entrega';

  listagem(params: PlanoEntregaQueryParams): Observable<PlanoEntregaPage> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaPage }>(this.resourceUrl('/listagem'), { params: this.buildParams(params) })
      .pipe(map(r => r.data));
  }

  private buildParams(params: PlanoEntregaQueryParams): Record<string, string> {
    const result: Record<string, string> = {};

    if (params.page) result['page'] = String(params.page);
    if (params.size) result['size'] = String(params.size);
    if (params.order_by) result['order_by'] = params.order_by;
    if (params.order_dir) result['order_dir'] = params.order_dir;

    if (params.filters) {
      for (const [key, value] of Object.entries(params.filters)) {
        if (value !== null && value !== undefined && value !== '') {
          result[`filters[${key}]`] = String(value);
        }
      }
    }

    return result;
  }
}
