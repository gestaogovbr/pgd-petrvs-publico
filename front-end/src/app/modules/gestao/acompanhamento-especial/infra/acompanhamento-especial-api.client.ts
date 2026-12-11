import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { ServerService } from 'src/app/services/server.service';
import {
  AcompanhamentoIndexParams,
  AcompanhamentoIndexResult,
  CategoriaTematica,
} from '../domain/types';

@Injectable({ providedIn: 'root' })
export class AcompanhamentoEspecialApiClient {
  private readonly server = inject(ServerService);

  index(params: AcompanhamentoIndexParams): Observable<AcompanhamentoIndexResult> {
    const query = new URLSearchParams();
    if (params.agrupamento) query.set('agrupamento', params.agrupamento);
    if (params.unidade_id) query.set('unidade_id', params.unidade_id);
    if (params.categoria_id) query.set('categoria_id', params.categoria_id);
    if (params.order_by) query.set('order_by', params.order_by);
    if (params.order_dir) query.set('order_dir', params.order_dir);
    for (const [coluna, valor] of Object.entries(params.filters ?? {})) {
      const termo = (valor ?? '').trim();
      if (termo) {
        query.set(`filters[${coluna}]`, termo);
      }
    }
    const suffix = query.toString() ? `?${query.toString()}` : '';
    return this.server.get(`api/v2/acompanhamento-especial${suffix}`).pipe(
      map((r: { data: AcompanhamentoIndexResult }) => r.data),
    );
  }

  marcar(entregaId: string): Observable<unknown> {
    return this.server.post(`api/v2/acompanhamento-especial/entregas/${entregaId}`, {});
  }

  desmarcar(entregaId: string): Observable<unknown> {
    return this.server.delete(`api/v2/acompanhamento-especial/entregas/${entregaId}`);
  }

  marcacoes(entregaIds: string[]): Observable<string[]> {
    const query = new URLSearchParams();
    for (const id of entregaIds) {
      query.append('entrega_ids[]', id);
    }
    const suffix = query.toString() ? `?${query.toString()}` : '';
    return this.server.get(`api/v2/acompanhamento-especial/marcacoes${suffix}`).pipe(
      map((r: { data?: { ids?: string[] } }) => r.data?.ids ?? []),
    );
  }

  criarCategoria(nome: string, entregaId?: string): Observable<CategoriaTematica> {
    return this.server
      .post('api/v2/acompanhamento-especial/categorias', {
        nome,
        entrega_id: entregaId ?? null,
      })
      .pipe(map((r: { data: CategoriaTematica }) => r.data));
  }

  renomearCategoria(id: string, nome: string): Observable<CategoriaTematica> {
    return this.server
      .post(`api/v2/acompanhamento-especial/categorias/${id}`, { nome })
      .pipe(map((r: { data: CategoriaTematica }) => r.data));
  }

  excluirCategoria(id: string): Observable<unknown> {
    return this.server.delete(`api/v2/acompanhamento-especial/categorias/${id}`);
  }

  associarCategoria(entregaId: string, categoriaId: string | null): Observable<unknown> {
    return this.server.post(`api/v2/acompanhamento-especial/entregas/${entregaId}/categoria`, {
      categoria_id: categoriaId,
    });
  }
}
