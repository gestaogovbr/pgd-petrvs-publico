import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { of, throwError } from 'rxjs';

import { PlanoEntregaV2EntregaPage } from './entrega.page';
import { PlanoEntregaApiClient, RegistroExecucaoItem } from '../infra/plano-entrega-api.client';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';

/**
 * Testes do Bloco Execução na Tela da Entrega: integração do modal (RN35-36),
 * carga dos registros (RN49/RN63), último registro (RN63-RN68) e regras do
 * botão (RN70/RN71 rótulo; RN73/RN74 habilitação por situação).
 */
describe('PlanoEntregaV2EntregaPage (Execução)', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let breadcrumbStub: Partial<BreadcrumbService>;
  let routerSpy: jasmine.SpyObj<Router>;

  function registro(data: string, over: Partial<RegistroExecucaoItem> = {}): RegistroExecucaoItem {
    return {
      id: `r-${data}`,
      data_referencia: data,
      valor_atingido: 10,
      detalhamento: '',
      registrado_em: `${data} 09:00:00`,
      responsavel: 'Fulano',
      pode_editar_valor: false,
      pode_editar_detalhamento: false,
      ...over,
    };
  }

  function criar(): PlanoEntregaV2EntregaPage {
    return TestBed.runInInjectionContext(() => new PlanoEntregaV2EntregaPage());
  }

  beforeEach(() => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'getEntregaDetalhe',
      'listRegistrosExecucao',
      'excluirEntrega',
    ]);
    apiSpy.getEntregaDetalhe.and.returnValue(of({} as any));
    apiSpy.listRegistrosExecucao.and.returnValue(of([]));
    apiSpy.excluirEntrega.and.returnValue(of(void 0));
    breadcrumbStub = { setDynamicParents: () => {}, setLastLabel: () => {} };
    routerSpy = jasmine.createSpyObj<Router>('Router', ['navigate']);

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2EntregaPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: BreadcrumbService, useValue: breadcrumbStub },
        { provide: Router, useValue: routerSpy },
        { provide: ActivatedRoute, useValue: { snapshot: { params: { peId: 'plano-1', entregaId: 'entrega-1' }, queryParams: {} } } },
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

  it('onExecucaoModalClosed com alteração recarrega detalhe e registros (RN35-36/RN49)', () => {
    const page = criar();
    page.abrirExecucao();
    apiSpy.getEntregaDetalhe.calls.reset();
    apiSpy.listRegistrosExecucao.calls.reset();

    page.onExecucaoModalClosed({ houveAlteracao: true });

    expect(page.execucaoModalAberto()).toBeFalse();
    expect(apiSpy.getEntregaDetalhe).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(apiSpy.listRegistrosExecucao).toHaveBeenCalledWith('plano-1', 'entrega-1');
  });

  it('ngOnInit carrega os registros de execução (RN49/RN63)', () => {
    const page = criar();
    page.ngOnInit();
    expect(apiSpy.listRegistrosExecucao).toHaveBeenCalledWith('plano-1', 'entrega-1');
  });

  it('ultimoRegistro retorna o de maior data de referência (RN63)', () => {
    const page = criar();
    page.registros.set([registro('2026-02-01'), registro('2026-03-15'), registro('2026-01-10')]);
    expect(page.ultimoRegistro()?.data_referencia).toBe('2026-03-15');
  });

  it('ultimoRegistro é null quando não há registros (RN68)', () => {
    const page = criar();
    page.registros.set([]);
    expect(page.ultimoRegistro()).toBeNull();
  });

  it('rotuloBotaoExecucao: Incluir sem registros, Gerenciar com registros (RN70/RN71)', () => {
    const page = criar();
    expect(page.rotuloBotaoExecucao()).toBe('Incluir Registro de Execução');
    page.registros.set([registro('2026-02-01')]);
    expect(page.rotuloBotaoExecucao()).toBe('Gerenciar Registros de Execução');
  });

  it('botaoExecucaoHabilitado só quando Em andamento (RN73/RN74)', () => {
    const page = criar();
    page.entrega.set({ situacao: 'EM_ANDAMENTO' } as any);
    expect(page.botaoExecucaoHabilitado()).toBeTrue();

    for (const situacao of ['INCLUIDO', 'PAUSADA', 'FINALIZADA']) {
      page.entrega.set({ situacao } as any);
      expect(page.botaoExecucaoHabilitado()).withContext(situacao).toBeFalse();
    }
  });

  it('tipoMetaLabel traduz os tipos de meta e trata vazio (Dados da Entrega)', () => {
    const page = criar();
    expect(page.tipoMetaLabel('QUANTIDADE')).toBe('Quantidade');
    expect(page.tipoMetaLabel('PORCENTAGEM')).toBe('Percentual');
    expect(page.tipoMetaLabel(null)).toBe('-');
    expect(page.tipoMetaLabel(undefined)).toBe('-');
  });

  describe('Exclusão da Entrega (RN66-RN72)', () => {
    it('podeExcluir só quando a Entrega está Incluída (RN67)', () => {
      const page = criar();
      page.entrega.set({ situacao: 'INCLUIDO' } as any);
      expect(page.podeExcluir()).toBeTrue();

      for (const situacao of ['EM_ANDAMENTO', 'PAUSADA', 'FINALIZADA']) {
        page.entrega.set({ situacao } as any);
        expect(page.podeExcluir()).withContext(situacao).toBeFalse();
      }
    });

    it('abrirExcluir abre o modal e limpa erro', () => {
      const page = criar();
      page.erroAcao.set('erro antigo');
      page.abrirExcluir();
      expect(page.excluirModalAberto()).toBeTrue();
      expect(page.erroAcao()).toBeNull();
    });

    it('fecharExcluir fecha o modal', () => {
      const page = criar();
      page.abrirExcluir();
      page.fecharExcluir();
      expect(page.excluirModalAberto()).toBeFalse();
    });

    it('confirmarExcluir chama a API e navega de volta ao PE no sucesso (RN71)', () => {
      const page = criar();
      page.abrirExcluir();

      page.confirmarExcluir();

      expect(apiSpy.excluirEntrega).toHaveBeenCalledWith('plano-1', 'entrega-1');
      expect(page.excluirModalAberto()).toBeFalse();
      expect(routerSpy.navigate).toHaveBeenCalledWith(['/gestao/plano-entrega-v2/consultar', 'plano-1']);
    });

    it('confirmarExcluir exibe mensagem do backend e mantém o modal no erro (RN68)', () => {
      const page = criar();
      apiSpy.excluirEntrega.and.returnValue(
        throwError(() => ({ error: { error: 'A Entrega não pode ser excluída porque possui contribuições registradas em Planos de Trabalho.' } })),
      );
      page.abrirExcluir();

      page.confirmarExcluir();

      expect(page.erroAcao()).toBe('A Entrega não pode ser excluída porque possui contribuições registradas em Planos de Trabalho.');
      expect(page.excluirModalAberto()).toBeTrue();
      expect(routerSpy.navigate).not.toHaveBeenCalled();
    });
  });
});
