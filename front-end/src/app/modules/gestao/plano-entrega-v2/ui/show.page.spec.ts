import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { of, throwError } from 'rxjs';

import { PlanoEntregaV2ShowPage } from './show.page';
import { PlanoEntregaApiClient, PlanoEntregaEntregaItem } from '../infra/plano-entrega-api.client';
import { VoltarNavegacaoService } from 'src/app/v2/services/voltar-navegacao.service';
import { AcompanhamentoEspecialApiClient } from '../../acompanhamento-especial/infra/acompanhamento-especial-api.client';

/**
 * Testes da exclusão da Entrega (RN66-RN72) no menu de ações da listagem de
 * entregas do Plano de Entregas: habilitação por situação (RN67), confirmação
 * (RN70), sucesso (recarrega) e tratamento de erro (RN68).
 */
describe('PlanoEntregaV2ShowPage (Exclusão de Entrega)', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;

  function entrega(over: Partial<PlanoEntregaEntregaItem> = {}): PlanoEntregaEntregaItem {
    return { id: 'entrega-1', situacao: 'INCLUIDO' } as PlanoEntregaEntregaItem & typeof over;
  }

  function criar(): PlanoEntregaV2ShowPage {
    return TestBed.runInInjectionContext(() => new PlanoEntregaV2ShowPage());
  }

  beforeEach(() => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'getById',
      'listEntregas',
      'excluirEntrega',
      'getNotasAvaliacao',
    ]);
    apiSpy.getById.and.returnValue(of({} as any));
    apiSpy.listEntregas.and.returnValue(of([]));
    apiSpy.excluirEntrega.and.returnValue(of(void 0));

    const acompanhamentoSpy = jasmine.createSpyObj<AcompanhamentoEspecialApiClient>('AcompanhamentoEspecialApiClient', ['marcacoes', 'marcar', 'desmarcar']);
    acompanhamentoSpy.marcacoes.and.returnValue(of([]));

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2ShowPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: Router, useValue: jasmine.createSpyObj<Router>('Router', ['navigate']) },
        { provide: VoltarNavegacaoService, useValue: { voltar: () => {} } },
        { provide: AcompanhamentoEspecialApiClient, useValue: acompanhamentoSpy },
        { provide: ActivatedRoute, useValue: { snapshot: { params: { id: 'plano-1' } } } },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });
  });

  it('entregaPodeExcluir só quando a Entrega está Incluída (RN67)', () => {
    const page = criar();
    expect(page.entregaPodeExcluir(entrega({ situacao: 'INCLUIDO' }))).toBeTrue();

    for (const situacao of ['EM_ANDAMENTO', 'PAUSADA', 'FINALIZADA']) {
      expect(page.entregaPodeExcluir(entrega({ situacao }))).withContext(situacao).toBeFalse();
    }
  });

  it('abrirExcluirEntrega define a entrega alvo, fecha o menu e limpa erro', () => {
    const page = criar();
    page.menuEntregaAberto.set('entrega-1');
    page.erroEntrega.set('erro antigo');

    page.abrirExcluirEntrega(entrega({ id: 'entrega-1' }));

    expect(page.excluirEntregaId()).toBe('entrega-1');
    expect(page.menuEntregaAberto()).toBeNull();
    expect(page.erroEntrega()).toBeNull();
  });

  it('fecharExcluirEntrega limpa a entrega alvo', () => {
    const page = criar();
    page.abrirExcluirEntrega(entrega());
    page.fecharExcluirEntrega();
    expect(page.excluirEntregaId()).toBeNull();
  });

  it('confirmarExcluirEntrega chama a API e recarrega no sucesso (RN71)', () => {
    const page = criar();
    page.abrirExcluirEntrega(entrega({ id: 'entrega-1' }));
    apiSpy.getById.calls.reset();
    apiSpy.listEntregas.calls.reset();

    page.confirmarExcluirEntrega();

    expect(apiSpy.excluirEntrega).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(page.excluirEntregaId()).toBeNull();
    expect(apiSpy.getById).toHaveBeenCalledWith('plano-1');
    expect(apiSpy.listEntregas).toHaveBeenCalledWith('plano-1');
  });

  it('confirmarExcluirEntrega exibe mensagem do backend e mantém o modal no erro (RN68)', () => {
    const page = criar();
    apiSpy.excluirEntrega.and.returnValue(
      throwError(() => ({ error: { error: 'A Entrega não pode ser excluída porque possui contribuições registradas em Planos de Trabalho.' } })),
    );
    page.abrirExcluirEntrega(entrega({ id: 'entrega-1' }));

    page.confirmarExcluirEntrega();

    expect(page.erroEntrega()).toBe('A Entrega não pode ser excluída porque possui contribuições registradas em Planos de Trabalho.');
    expect(page.excluirEntregaId()).toBe('entrega-1');
  });

  it('confirmarExcluirEntrega é no-op quando não há entrega alvo', () => {
    const page = criar();
    page.confirmarExcluirEntrega();
    expect(apiSpy.excluirEntrega).not.toHaveBeenCalled();
  });
});
