import { Injectable, Injector } from '@angular/core';
import { DaoBaseService } from './dao-base.service';
import { CadeiaValorProcesso } from '../models/cadeia-valor-processo.model';

@Injectable({
  providedIn: 'root'
})
export class CadeiaValorProcessoDaoService extends DaoBaseService<CadeiaValorProcesso> {

  constructor(protected injector: Injector) {
    super("CadeiaValorProcesso", injector);
    this.inputSearchConfig.searchFields = ["nome"];
  }

  public async ordenar(processos: any[]): Promise<CadeiaValorProcesso[]> {
    const result = await this.server.post('api/' + this.collection + '/ordenar', { processos }).toPromise();
    return result?.data || [];
  }

  /**
   * #2495 RN57: `true` quando algum dos processos informados está vinculado a
   * alguma entrega (planos_entregas_entregas_processos). Usado no aviso de
   * confirmação da exclusão.
   */
  public async possuiVinculosEntregas(processoIds: string[]): Promise<boolean> {
    const result = await this.server.post('api/' + this.collection + '/possui-vinculos-entregas', { processoIds }).toPromise();
    return result?.possui_vinculos === true;
  }
}
