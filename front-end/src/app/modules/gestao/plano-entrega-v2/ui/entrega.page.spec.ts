import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { of } from 'rxjs';

import { PlanoEntregaV2EntregaPage } from './entrega.page';
import { PlanoEntregaApiClient } from '../infra/plano-entrega-api.client';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';

/**
 * Testes focados na integração da Modal Execução na Tela da Entrega (RN35-36).
 */
describe('PlanoEntregaV2EntregaPage (Execução)', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let breadcrumbStub: Partial<BreadcrumbService>;

  function criar(): PlanoEntregaV2EntregaPage {
    return TestBed.runInInjectionContext(() => new PlanoEntregaV2EntregaPage());
  }

  beforeEach(() => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', ['getEntregaDetalhe']);
    apiSpy.getEntregaDetalhe.and.returnValue(of({} as any));
    breadcrumbStub = { setDynamicParents: () => {}, setLastLabel: () => {} };

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2EntregaPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: BreadcrumbService, useValue: breadcrumbStub },
        { provide: ActivatedRoute, useValue: { snapshot: { params: { peId: 'plano-1', entregaId: 'entrega-1' } } } },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });
  });

  it('abrirExecucao abre a modal', () => {
    const page = criar();
    page.abrirExecucao();
    expect(page.execucaoModalAberto()).toBeTrue();
  });

  it('onExecucaoModalClosed sem alteração apenas fecha (não recarrega)', () => {
    const page = criar();
    page.abrirExecucao();
    apiSpy.getEntregaDetalhe.calls.reset();

    page.onExecucaoModalClosed({ houveAlteracao: false });

    expect(page.execucaoModalAberto()).toBeFalse();
    expect(apiSpy.getEntregaDetalhe).not.toHaveBeenCalled();
  });

  it('onExecucaoModalClosed com alteração recarrega o detalhe (RN35-36)', () => {
    const page = criar();
    page.abrirExecucao();
    apiSpy.getEntregaDetalhe.calls.reset();

    page.onExecucaoModalClosed({ houveAlteracao: true });

    expect(page.execucaoModalAberto()).toBeFalse();
    expect(apiSpy.getEntregaDetalhe).toHaveBeenCalledWith('plano-1', 'entrega-1');
  });
});
