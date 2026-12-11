import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import {
  Page,
  PlanoTrabalho,
  PlanoTrabalhoAuditLog,
  PlanoTrabalhoCreatePayload,
  PlanoTrabalhoId,
  PlanoTrabalhoLogModelOption,
  PlanoTrabalhoLogsQueryParams,
  QueryParams,
} from '../domain/types';
import { normalizeQueryParams } from 'src/app/v2/infra/normalize-query-params';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';

/** #2461: contribuição definida pela chefia disponível para o participante/unidade do PT. */
export interface ContribuicaoChefiaItem {
  plano_entrega_entrega_id: string;
  descricao: string;
  percentual: number;
}

@Injectable()
export class PlanoApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/plano-trabalho';

  query(params: QueryParams): Observable<Page<PlanoTrabalho>> {
    return this.getCollectionPaged<PlanoTrabalho>(normalizeQueryParams(params), 15);
  }

  queryAguardandoMinhaAssinatura(page: number = 1, size: number = 15, orderBy?: string, orderDir?: 'asc' | 'desc', unidadeId?: string): Observable<Page<PlanoTrabalho>> {
    return this.getCollectionPaged<PlanoTrabalho>(this.ordenacaoParams(page, size, orderBy, orderDir, unidadeId), size, '/aguardando-minha-assinatura');
  }

  queryAguardandoMinhaAvaliacao(page: number = 1, size: number = 15, orderBy?: string, orderDir?: 'asc' | 'desc', unidadeId?: string): Observable<Page<PlanoTrabalho>> {
    return this.getCollectionPaged<PlanoTrabalho>(this.ordenacaoParams(page, size, orderBy, orderDir, unidadeId), size, '/aguardando-minha-avaliacao');
  }

  queryAguardandoMeuRegistroExecucao(page: number = 1, size: number = 15, orderBy?: string, orderDir?: 'asc' | 'desc', unidadeId?: string): Observable<Page<PlanoTrabalho>> {
    return this.getCollectionPaged<PlanoTrabalho>(this.ordenacaoParams(page, size, orderBy, orderDir, unidadeId), size, '/aguardando-meu-registro-execucao');
  }

  queryMinhasPendencias(page: number = 1, size: number = 15, orderBy?: string, orderDir?: 'asc' | 'desc', unidadeId?: string): Observable<Page<PlanoTrabalho>> {
    return this.http
      .get<unknown>(this.resourceUrl('/minhas-pendencias'), { params: this.ordenacaoParams(page, size, orderBy, orderDir, unidadeId) })
      .pipe(map((response) => TenantV2ResourceApiBase.mapLaravelWrappedPage<PlanoTrabalho>(response, size)));
  }

  private ordenacaoParams(page: number, size: number, orderBy?: string, orderDir?: 'asc' | 'desc', unidadeId?: string): Record<string, string> {
    const params: Record<string, string> = { page: String(page), size: String(size) };
    if (orderBy) params['order_by'] = orderBy;
    if (orderDir) params['order_dir'] = orderDir;
    if (unidadeId) params['unidade_id'] = unidadeId;
    return params;
  }

  getById(id: PlanoTrabalhoId): Observable<PlanoTrabalho> {
    return this.http
      .get<any>(this.resourceUrl(`/${id}`))
      .pipe(map((r: any) => (r?.data as PlanoTrabalho) ?? r));
  }

  create(payload: PlanoTrabalhoCreatePayload): Observable<PlanoTrabalho> {
    return this.http
      .post<any>(this.resourceUrl(), payload)
      .pipe(map((r: any) => (r?.data as PlanoTrabalho) ?? r));
  }

  update(id: PlanoTrabalhoId, payload: Partial<PlanoTrabalho>): Observable<PlanoTrabalho> {
    return this.http.patch<{ success: boolean; data: PlanoTrabalho }>(this.resourceUrl(`/${id}`), payload)
      .pipe(map(r => r.data));
  }

  delete(id: PlanoTrabalhoId): Observable<void> {
    return this.http.delete<void>(this.resourceUrl(`/${id}`));
  }

  createEntrega(planoTrabalhoId: string, payload: any): Observable<any> {
    return this.http.post<any>(this.resourceUrl(`/${planoTrabalhoId}/entrega`), payload)
      .pipe(map((r: any) => r?.data ?? r));
  }

  /**
   * #2461 RN23/RN27: contribuições definidas pela chefia disponíveis para um
   * participante numa unidade, restritas às entregas com interseção de período
   * com a vigência informada (referência inicial para o Plano de Trabalho).
   */
  getContribuicoesChefia(usuarioId: string, unidadeId: string, dataInicio: string, dataFim: string): Observable<ContribuicaoChefiaItem[]> {
    return this.http
      .get<{ success: boolean; data: ContribuicaoChefiaItem[] }>(this.resourceUrl('/contribuicoes-chefia'), {
        params: { usuario_id: usuarioId, unidade_id: unidadeId, data_inicio: dataInicio, data_fim: dataFim },
      })
      .pipe(map(r => r.data ?? []));
  }

  updateEntrega(planoTrabalhoId: string, entregaId: string, payload: any): Observable<any> {
    return this.http.put<any>(this.resourceUrl(`/${planoTrabalhoId}/entrega/${entregaId}`), payload)
      .pipe(map((r: any) => r?.data ?? r));
  }

  deleteEntrega(planoTrabalhoId: string, entregaId: string): Observable<void> {
    return this.http.delete<void>(this.resourceUrl(`/${planoTrabalhoId}/entrega/${entregaId}`));
  }

  cancel(id: PlanoTrabalhoId, justificativa: string): Observable<PlanoTrabalho> {
    return this.http.patch<PlanoTrabalho>(this.resourceUrl(`/${id}/cancelar`), { justificativa });
  }

  archive(id: PlanoTrabalhoId): Observable<PlanoTrabalho> {
    return this.http.patch<any>(this.resourceUrl(`/${id}/arquivar`), {})
      .pipe(map((r: any) => (r?.data as PlanoTrabalho) ?? r));
  }

  unarchive(id: PlanoTrabalhoId): Observable<PlanoTrabalho> {
    return this.http.patch<any>(this.resourceUrl(`/${id}/desarquivar`), {})
      .pipe(map((r: any) => (r?.data as PlanoTrabalho) ?? r));
  }

  encerrar(id: PlanoTrabalhoId, justificativa: string): Observable<PlanoTrabalho> {
    return this.http.patch<any>(this.resourceUrl(`/${id}/encerrar`), { justificativa })
      .pipe(map((r: any) => (r?.data as PlanoTrabalho) ?? r));
  }

  cancelAssinatura(id: PlanoTrabalhoId): Observable<PlanoTrabalho> {
    return this.http.post<any>(this.resourceUrl(`/${id}/cancelar-assinatura`), {})
      .pipe(map((r: any) => (r?.data as PlanoTrabalho) ?? r));
  }

  clone(id: PlanoTrabalhoId): Observable<PlanoTrabalho> {
    return this.http.post<any>(this.resourceUrl(`/${id}/clonar`), {})
      .pipe(map((r: any) => (r?.data as PlanoTrabalho) ?? r));
  }

  listLogs(planoId: PlanoTrabalhoId, params: PlanoTrabalhoLogsQueryParams): Observable<Page<PlanoTrabalhoAuditLog>> {
    const query = normalizeQueryParams({
      page: params.page ?? 1,
      pageSize: params.size ?? 20,
      filters: params.filters ?? {},
    });

    return this.http
      .get<unknown>(this.resourceUrl(`/${planoId}/logs`), { params: query })
      .pipe(map((response) => PlanoApiClient.mapLogsPage(response, params.size ?? 20)));
  }

  listLogModelos(planoId: PlanoTrabalhoId): Observable<PlanoTrabalhoLogModelOption[]> {
    return this.http
      .get<{ success: boolean; data: PlanoTrabalhoLogModelOption[] }>(this.resourceUrl(`/${planoId}/logs/modelos`))
      .pipe(map(r => r.data ?? []));
  }

  private static mapLogsPage(response: unknown, defaultPerPage: number): Page<PlanoTrabalhoAuditLog> {
    const r = response as { data?: Record<string, unknown> };
    const data = r?.data ?? {};
    const items = Array.isArray(data['data']) ? (data['data'] as PlanoTrabalhoAuditLog[]) : [];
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
