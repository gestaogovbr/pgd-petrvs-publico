import { inject, Injectable } from '@angular/core';
import { PlanoApiClient } from '../infra/plano-api.client';
import { Observable } from 'rxjs';
import { Page, PlanoTrabalho, QueryParams } from '../domain/types';

@Injectable()
export class ListarPlanos {
  private readonly api = inject(PlanoApiClient);

  execute(params: QueryParams): Observable<Page<PlanoTrabalho>> {
    const unidadeId = typeof params.filters?.['unidade_id'] === 'string' ? params.filters['unidade_id'] : undefined;
    if (params.filters?.['aguardando_minha_assinatura']) {
      return this.api.queryAguardandoMinhaAssinatura(params.page, params.pageSize, params.orderBy, params.orderDir, unidadeId);
    }
    if (params.filters?.['aguardando_minha_avaliacao']) {
      return this.api.queryAguardandoMinhaAvaliacao(params.page, params.pageSize, params.orderBy, params.orderDir, unidadeId);
    }
    if (params.filters?.['registro_execucao_atraso']) {
      return this.api.queryAguardandoMeuRegistroExecucao(params.page, params.pageSize, params.orderBy, params.orderDir, unidadeId);
    }
    if (params.filters?.['minhas_pendencias']) {
      return this.api.queryMinhasPendencias(params.page, params.pageSize, params.orderBy, params.orderDir, unidadeId);
    }
    return this.api.query(params);
  }
}
