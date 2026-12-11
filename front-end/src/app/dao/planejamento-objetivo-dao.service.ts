import { Injectable, Injector } from '@angular/core';
import { DaoBaseService } from './dao-base.service';
import { PlanejamentoObjetivo } from '../models/planejamento-objetivo.model';

@Injectable({
  providedIn: 'root'
})
export class PlanejamentoObjetivoDaoService extends DaoBaseService<PlanejamentoObjetivo> {

  constructor(protected injector: Injector) {
    super("PlanejamentoObjetivo", injector);
    this.inputSearchConfig.searchFields = ["nome"];
  }

  public ordenar(objetivos: PlanejamentoObjetivo[]): Promise<PlanejamentoObjetivo[]> {
    return new Promise<PlanejamentoObjetivo[]>((resolve, reject) => {
      this.server.post('api/PlanejamentoObjetivo/ordenar', { objetivos: objetivos }).subscribe(response => {
        resolve(response.data);
      }, error => {
        reject(error);
      });
    });
  }

  /**
   * #2495 RN58: `true` quando algum dos objetivos informados está vinculado a
   * alguma entrega (planos_entregas_entregas_objetivos). Usado no aviso de
   * confirmação da exclusão.
   */
  public async possuiVinculosEntregas(objetivoIds: string[]): Promise<boolean> {
    const result = await this.server.post('api/' + this.collection + '/possui-vinculos-entregas', { objetivoIds }).toPromise();
    return result?.possui_vinculos === true;
  }

}

