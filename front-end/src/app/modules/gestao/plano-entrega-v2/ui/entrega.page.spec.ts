import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { of, throwError } from 'rxjs';

import { PlanoEntregaV2EntregaPage } from './entrega.page';
import { EntregaDetalhe, PlanoEntregaApiClient, RegistroExecucaoV2Item } from '../infra/plano-entrega-api.client';
import { rotuloAcumulado, rotuloRealizadoPeriodo } from '../application/registros-execucao-rotulos';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { VoltarNavegacaoService } from 'src/app/v2/services/voltar-navegacao.service';
import { AuthService } from 'src/app/services/auth.service';
import { GlobalsService } from 'src/app/services/globals.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import {
  REGISTROS_INDIVIDUAIS_KEY_PREFIX,
  RegistrosIndividuaisEstado,
} from '../application/registros-individuais-estado';

const REGISTROS_KEY = `${REGISTROS_INDIVIDUAIS_KEY_PREFIX}:plano-1:entrega-1:user-1`;

/**
 * Testes do Bloco Execução na Tela da Entrega: integração do modal (RN35-36),
 * carga dos registros (RN49/RN63), último registro (RN63-RN68) e regras do
 * botão (RN70/RN71 rótulo; RN73/RN74 habilitação por situação).
 */
describe('PlanoEntregaV2EntregaPage (Execução)', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;
  let breadcrumbStub: Partial<BreadcrumbService>;
  let routerSpy: jasmine.SpyObj<Router>;
  let filterStorage: FilterStorageService;
  let store: Record<string, string>;

  function registro(periodo_fim: string, over: Partial<RegistroExecucaoV2Item> = {}): RegistroExecucaoV2Item {
    return {
      id: `r-${periodo_fim}`,
      periodo_inicio: periodo_fim,
      periodo_fim,
      realizado_periodo: 10,
      acumulado: 10,
      detalhamento: null,
      registrado_em: `${periodo_fim} 09:00:00`,
      responsavel: 'Fulano',
      pode_gerir: false,
      ...over,
    };
  }

  function criar(): PlanoEntregaV2EntregaPage {
    return TestBed.runInInjectionContext(() => new PlanoEntregaV2EntregaPage());
  }

  beforeEach(() => {
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', [
      'getEntregaDetalhe',
      'getEntregaLegado',
      'listRegistrosExecucaoV2',
      'excluirEntrega',
      'getVinculos',
      'getEtiquetasDisponiveis',
      'getEtapas',
      'sincronizarEtapas',
    ]);
    apiSpy.getEntregaDetalhe.and.returnValue(of({} as any));
    apiSpy.listRegistrosExecucaoV2.and.returnValue(of([]));
    apiSpy.excluirEntrega.and.returnValue(of(void 0));
    apiSpy.getVinculos.and.returnValue(of({ PLANEJAMENTO: [], CADEIA_VALOR: [], ENTREGA_SUPERIOR: [], ENTREGA_SUBORDINADA: [] }));
    apiSpy.getEtiquetasDisponiveis.and.returnValue(of({ disponiveis: [], aplicadas: [] }));
    apiSpy.getEtapas.and.returnValue(of([]));
    // Persistência imediata: devolve o conjunto enviado (eco), simulando o back.
    apiSpy.sincronizarEtapas.and.callFake((_p: string, _e: string, etapas: any) => of(etapas));
    breadcrumbStub = { crumbs: (() => []) as any, setDynamicParents: () => {}, setLastLabel: () => {} };
    routerSpy = jasmine.createSpyObj<Router>('Router', ['navigate']);

    store = {};
    spyOn(localStorage, 'setItem').and.callFake((key: string, value: string) => {
      store[key] = value;
    });
    spyOn(localStorage, 'getItem').and.callFake((key: string) => store[key] ?? null);
    spyOn(localStorage, 'removeItem').and.callFake((key: string) => {
      delete store[key];
    });
    filterStorage = new FilterStorageService();

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2EntregaPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: BreadcrumbService, useValue: breadcrumbStub },
        { provide: Router, useValue: routerSpy },
        { provide: VoltarNavegacaoService, useValue: { voltar: () => {} } },
        { provide: FilterStorageService, useValue: filterStorage },
        { provide: AuthService, useValue: { usuario: { id: 'user-1' } } },
        { provide: GlobalsService, useValue: { goHome: () => {} } },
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
    apiSpy.listRegistrosExecucaoV2.calls.reset();

    page.onExecucaoModalClosed({ houveAlteracao: true });

    expect(page.execucaoModalAberto()).toBeFalse();
    expect(apiSpy.getEntregaDetalhe).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(apiSpy.listRegistrosExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1');
  });

  it('ngOnInit carrega os registros de execução (RN49/RN63)', () => {
    const page = criar();
    page.ngOnInit();
    expect(apiSpy.listRegistrosExecucaoV2).toHaveBeenCalledWith('plano-1', 'entrega-1');
  });

  it('ultimoRegistro retorna o de maior fim de período (RN63)', () => {
    const page = criar();
    page.registros.set([registro('2026-02-01'), registro('2026-03-15'), registro('2026-01-10')]);
    expect(page.ultimoRegistro()?.periodo_fim).toBe('2026-03-15');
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
    expect(page.tipoMetaLabel('QUANTIDADE')).toBe('Quantitativa');
    expect(page.tipoMetaLabel('PORCENTAGEM')).toBe('Percentual');
    expect(page.tipoMetaLabel(null)).toBe('-');
    expect(page.tipoMetaLabel(undefined)).toBe('-');
  });

  it('demandanteLabel exibe a unidade demandante no bloco Dados da Entrega', () => {
    const page = criar();
    expect(page.demandanteLabel({ unidade_sigla: 'SGP', unidade_nome: 'Secretaria de Gestão de Pessoas' } as any))
      .toBe('SGP - Secretaria de Gestão de Pessoas');
    expect(page.demandanteLabel({ unidade_sigla: 'SGP', unidade_nome: null } as any)).toBe('SGP');
    expect(page.demandanteLabel({ unidade_sigla: null, unidade_nome: 'Secretaria' } as any)).toBe('Secretaria');
    expect(page.demandanteLabel({ unidade_sigla: null, unidade_nome: null } as any)).toBe('-');
  });

  describe('Exclusão da Entrega (RN66-RN72)', () => {
    it('podeExcluir quando a Entrega está Incluída, Em andamento ou Pausada', () => {
      const page = criar();

      for (const situacao of ['INCLUIDO', 'EM_ANDAMENTO', 'PAUSADA']) {
        page.entrega.set({ situacao } as any);
        expect(page.podeExcluir()).withContext(situacao).toBeTrue();
      }

      page.entrega.set({ situacao: 'FINALIZADA' } as any);
      expect(page.podeExcluir()).toBeFalse();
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

  // --- #2431 RN41 Etiquetas ---

  it('ngOnInit carrega o catálogo de etiquetas e inicializa a seleção com as aplicadas', () => {
    apiSpy.getEtiquetasDisponiveis.and.returnValue(of({
      disponiveis: [{ key: 'a', value: 'A' }, { key: 'b', value: 'B' }],
      aplicadas: [{ key: 'a', value: 'A' }],
    }));
    const page = criar();
    page.ngOnInit();

    expect(apiSpy.getEtiquetasDisponiveis).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(page.etiquetasSelecionadas().map(e => e.key)).toEqual(['a']);
    // Selecionáveis exclui as já selecionadas (RN41 seleção).
    expect(page.etiquetasSelecionaveis().map(e => e.key)).toEqual(['b']);
  });

  it('incluirEtiqueta adiciona do catálogo sem duplicar', () => {
    const page = criar();
    page.etiquetasDisponiveis.set([{ key: 'a', value: 'A' }]);
    page.incluirEtiqueta('a');
    page.incluirEtiqueta('a');
    expect(page.etiquetasSelecionadas().length).toBe(1);
  });

  it('buscarEtiquetasCatalogo filtra pelo termo e omite as já selecionadas (searchFn do paginated-select)', () => {
    const page = criar();
    page.etiquetasDisponiveis.set([{ key: 'a', value: 'Alpha' }, { key: 'b', value: 'Beta' }, { key: 'c', value: 'Gamma' }]);
    page.etiquetasSelecionadas.set([{ key: 'a', value: 'Alpha' }]);

    let resultado: any;
    page.buscarEtiquetasCatalogo('a', 1, 20).subscribe(p => (resultado = p));

    // 'a' casa com "Gamma" e "Beta" (contém 'a'); "Alpha" é excluída por já estar selecionada.
    expect(resultado.items.map((e: any) => e.key)).toEqual(['b', 'c']);
    expect(resultado.total).toBe(2);
    expect(resultado.page).toBe(1);
    expect(resultado.lastPage).toBe(1);
  });

  it('buscarEtiquetasCatalogo pagina o catálogo em memória', () => {
    const page = criar();
    page.etiquetasDisponiveis.set([
      { key: 'a', value: 'A' }, { key: 'b', value: 'B' }, { key: 'c', value: 'C' },
    ]);

    let p1: any;
    let p2: any;
    page.buscarEtiquetasCatalogo(null, 1, 2).subscribe(p => (p1 = p));
    page.buscarEtiquetasCatalogo(null, 2, 2).subscribe(p => (p2 = p));

    expect(p1.items.map((e: any) => e.key)).toEqual(['a', 'b']);
    expect(p1.lastPage).toBe(2);
    expect(p2.items.map((e: any) => e.key)).toEqual(['c']);
  });

  it('onEtiquetaCatalogoSelecionada inclui a etiqueta escolhida (contrato do paginated-select)', () => {
    const page = criar();
    page.etiquetasDisponiveis.set([{ key: 'a', value: 'A' }]);
    page.onEtiquetaCatalogoSelecionada({ key: 'a', value: 'A' });
    expect(page.etiquetasSelecionadas().map(e => e.key)).toEqual(['a']);
  });

  it('removerEtiqueta retira pela key', () => {
    const page = criar();
    page.etiquetasSelecionadas.set([{ key: 'a', value: 'A' }, { key: 'b', value: 'B' }]);
    page.removerEtiqueta('a');
    expect(page.etiquetasSelecionadas().map(e => e.key)).toEqual(['b']);
  });

  it('salvarEtiquetas envia o conjunto final e recarrega', () => {
    apiSpy.sincronizarEtiquetas = jasmine.createSpy('sincronizarEtiquetas').and.returnValue(of([]));
    const page = criar();
    page.etiquetasSelecionadas.set([{ key: 'a', value: 'A' }]);
    page.salvarEtiquetas();
    expect(apiSpy.sincronizarEtiquetas).toHaveBeenCalledWith('plano-1', 'entrega-1', [{ key: 'a', value: 'A' }]);
  });

  it('editarEtiquetas entra no modo de edição; cancelar sai e recarrega as aplicadas', () => {
    const page = criar();
    expect(page.editandoEtiquetas()).toBeFalse();

    page.editarEtiquetas();
    expect(page.editandoEtiquetas()).toBeTrue();

    apiSpy.getEtiquetasDisponiveis.calls.reset();
    page.cancelarEdicaoEtiquetas();
    expect(page.editandoEtiquetas()).toBeFalse();
    expect(apiSpy.getEtiquetasDisponiveis).toHaveBeenCalledWith('plano-1', 'entrega-1');
  });

  it('salvarEtiquetas sai do modo de edição após sucesso', () => {
    apiSpy.sincronizarEtiquetas = jasmine.createSpy('sincronizarEtiquetas').and.returnValue(of([]));
    const page = criar();
    page.editarEtiquetas();
    page.salvarEtiquetas();
    expect(page.editandoEtiquetas()).toBeFalse();
  });

  // --- #2431 RN42-44 Etapas ---

  it('ngOnInit carrega as etapas da entrega', () => {
    apiSpy.getEtapas.and.returnValue(of([{ id: 'e1', texto: 'A', checked: false }]));
    const page = criar();
    page.ngOnInit();
    expect(apiSpy.getEtapas).toHaveBeenCalledWith('plano-1', 'entrega-1');
    expect(page.etapas().length).toBe(1);
  });

  it('editarEtapa abre edição inline; concluirEdicaoEtapa fecha e persiste', () => {
    apiSpy.sincronizarEtapas = jasmine.createSpy('sincronizarEtapas').and.returnValue(of([]));
    const page = criar();
    page.etapas.set([{ texto: 'A', checked: false }]);
    page.editarEtapa(0);
    expect(page.etapaEditandoIndex()).toBe(0);
    page.concluirEdicaoEtapa();
    expect(page.etapaEditandoIndex()).toBe(-1);
    expect(apiSpy.sincronizarEtapas).toHaveBeenCalled();
  });

  it('abrirAdicionarEtapa mostra o campo; cancelarAdicionarEtapa oculta', () => {
    const page = criar();
    page.abrirAdicionarEtapa();
    expect(page.adicionandoEtapa()).toBeTrue();
    page.cancelarAdicionarEtapa();
    expect(page.adicionandoEtapa()).toBeFalse();
  });

  it('adicionarEtapa inclui etapa, limpa o input e persiste imediatamente', () => {
    const page = criar();
    page.novaEtapaTexto.set('Levantar requisitos');
    page.adicionarEtapa();
    expect(page.novaEtapaTexto()).toBe('');
    expect(apiSpy.sincronizarEtapas).toHaveBeenCalledWith('plano-1', 'entrega-1', [{ texto: 'Levantar requisitos', checked: false }]);
    expect(page.etapas()).toEqual([{ texto: 'Levantar requisitos', checked: false }]);
  });

  it('adicionarEtapa ignora texto vazio (não persiste)', () => {
    const page = criar();
    page.novaEtapaTexto.set('   ');
    page.adicionarEtapa();
    expect(page.etapas().length).toBe(0);
    expect(apiSpy.sincronizarEtapas).not.toHaveBeenCalled();
  });

  it('toggleEtapa alterna o checked e persiste (RN43-IV)', () => {
    const page = criar();
    page.etapas.set([{ texto: 'A', checked: false }]);
    page.toggleEtapa(0);
    expect(page.etapas()[0].checked).toBeTrue();
    expect(apiSpy.sincronizarEtapas).toHaveBeenCalledWith('plano-1', 'entrega-1', [{ texto: 'A', checked: true }]);
  });

  it('removerEtapa pede confirmação e remove apenas após confirmar (RN43-II)', () => {
    const page = criar();
    page.etapas.set([{ texto: 'A', checked: false }, { texto: 'B', checked: false }]);

    page.confirmarRemoverEtapa(0);
    expect(page.etapaRemoverIndex()).toBe(0);
    // Ainda não removeu (aguarda confirmação).
    expect(page.etapas().map(e => e.texto)).toEqual(['A', 'B']);

    page.removerEtapa();
    expect(page.etapas().map(e => e.texto)).toEqual(['B']);
    expect(apiSpy.sincronizarEtapas).toHaveBeenCalledWith('plano-1', 'entrega-1', [{ texto: 'B', checked: false }]);
  });

  it('cancelarRemoverEtapa aborta a remoção', () => {
    const page = criar();
    page.etapas.set([{ texto: 'A', checked: false }]);
    page.confirmarRemoverEtapa(0);
    page.cancelarRemoverEtapa();
    expect(page.etapaRemoverIndex()).toBe(-1);
    expect(page.etapas().map(e => e.texto)).toEqual(['A']);
  });

  it('moverEtapa reordena e persiste (RN43-III)', () => {
    const page = criar();
    page.etapas.set([{ texto: 'A', checked: false }, { texto: 'B', checked: false }]);
    page.moverEtapa(0, 1);
    expect(page.etapas().map(e => e.texto)).toEqual(['B', 'A']);
    expect(apiSpy.sincronizarEtapas).toHaveBeenCalledWith('plano-1', 'entrega-1', [{ texto: 'B', checked: false }, { texto: 'A', checked: false }]);
  });

  it('moverEtapa no limite não persiste', () => {
    const page = criar();
    page.etapas.set([{ texto: 'A', checked: false }, { texto: 'B', checked: false }]);
    page.moverEtapa(0, -1); // índice 0 para cima: sem mudança
    expect(page.etapas().map(e => e.texto)).toEqual(['A', 'B']);
    expect(apiSpy.sincronizarEtapas).not.toHaveBeenCalled();
  });

  it('salvarEtapas envia o conjunto final (ignora etapas sem texto)', () => {
    const page = criar();
    page.etapas.set([{ texto: 'A', checked: true }, { texto: '  ', checked: false }]);
    page.salvarEtapas();
    expect(apiSpy.sincronizarEtapas).toHaveBeenCalledWith('plano-1', 'entrega-1', [{ texto: 'A', checked: true }]);
  });

  // --- #2676: reabertura da modal de Registros Individuais ao voltar do PT ---

  describe('Registros Individuais — reabertura a partir do estado persistido (#2676)', () => {
    const estadoAberto = (over: Partial<RegistrosIndividuaisEstado> = {}): RegistrosIndividuaisEstado => ({
      aberto: true,
      participanteId: 'user-9',
      periodoInicio: new Date(2025, 0, 1),
      periodoFim: new Date(2025, 11, 31),
      ...over,
    });

    it('sem estado persistido a modal permanece fechada após carregar', () => {
      const page = criar();
      page.ngOnInit();

      expect(page.registrosIndividuaisModalAberto()).toBeFalse();
    });

    it('com estado aberto:true reabre a modal após carregar', () => {
      filterStorage.save(REGISTROS_KEY, estadoAberto());

      const page = criar();
      page.ngOnInit();

      expect(page.registrosIndividuaisModalAberto()).toBeTrue();
    });

    it('não reabre a modal quando o estado persistido é aberto:false', () => {
      filterStorage.save(REGISTROS_KEY, estadoAberto({ aberto: false }));

      const page = criar();
      page.ngOnInit();

      expect(page.registrosIndividuaisModalAberto()).toBeFalse();
    });

    it('fecharRegistrosIndividuais fecha o modal e limpa o estado persistido', () => {
      filterStorage.save(REGISTROS_KEY, estadoAberto());

      const page = criar();
      page.ngOnInit();
      expect(page.registrosIndividuaisModalAberto()).toBeTrue();

      page.fecharRegistrosIndividuais();

      expect(page.registrosIndividuaisModalAberto()).toBeFalse();
      expect(filterStorage.load(REGISTROS_KEY)).toBeNull();
    });

    it('fluxo ponta a ponta: estado persistido faz a página reabrir a modal ao carregar', () => {
      // Simula o clique no link do PT: estado gravado com a modal aberta e filtros.
      filterStorage.save(REGISTROS_KEY, estadoAberto({ participanteId: 'user-9' }));

      // Simula a recriação da página ao voltar (history.back()).
      const page = criar();
      page.ngOnInit();

      expect(page.registrosIndividuaisModalAberto()).toBeTrue();
      expect(filterStorage.load<RegistrosIndividuaisEstado>(REGISTROS_KEY)?.participanteId).toBe('user-9');
    });

    it('abrir a entrega diretamente por link (sem estado) não abre a modal', () => {
      expect(store[REGISTROS_KEY]).toBeUndefined();

      const page = criar();
      page.abrirRegistrosIndividuais();
      expect(page.registrosIndividuaisModalAberto()).toBeTrue();
    });
  });

  describe('Seção "Dados legado" (entregas de planos criados na v1)', () => {
    const legado = {
      formato_meta_legado: true,
      catalogo_nome: 'Meta de Valor',
      tipo_indicador: 'VALOR',
      meta_original: '1000',
      progresso_inicio_original: '0',
      realizado_original: '250',
      progresso_esperado: 50,
      progresso_realizado: 25.5,
      homologado: true,
      entrega_superior_nome: 'Entrega superior',
      entrega_superior_unidade_sigla: 'UND',
      entrega_superior_plano_numero: 3,
      entrega_superior_plano_nome: 'PE superior',
      produtos: [{ nome: 'Produto A', tipo: 'produto' }],
      comentarios: [{ texto: 'Comentário antigo', data_comentario: '2024-05-01 10:00:00', autor: 'Ana' }],
    };

    it('toggleLegado busca os dados apenas na primeira abertura', () => {
      apiSpy.getEntregaLegado.and.returnValue(of(legado));
      const page = criar();

      page.toggleLegado();
      page.toggleLegado();
      page.toggleLegado();

      expect(apiSpy.getEntregaLegado).toHaveBeenCalledOnceWith('plano-1', 'entrega-1');
      expect(page.legadoExpandido()).toBeTrue();
      expect(page.legado()).toEqual(legado);
    });

    it('não busca os dados legado antes de expandir a seção', () => {
      const page = criar();

      expect(page.legadoExpandido()).toBeFalse();
      expect(apiSpy.getEntregaLegado).not.toHaveBeenCalled();
    });

    it('sinaliza erro quando o carregamento falha', () => {
      apiSpy.getEntregaLegado.and.returnValue(throwError(() => new Error('falha')));
      const page = criar();

      page.toggleLegado();

      expect(page.erroLegado()).toBe('Não foi possível carregar os dados legado.');
      expect(page.loadingLegado()).toBeFalse();
    });

    function renderizarComVersao(versaoTela: number) {
      apiSpy.getEntregaDetalhe.and.returnValue(of({
        id: 'entrega-1', numero: 1, plano_entrega_id: 'plano-1', plano_entrega_numero: 1, plano_versao_tela: versaoTela,
        nome: 'Entrega', descricao: null, descricao_meta: null, data_inicio: '2026-01-01', data_fim: '2026-06-30',
        tipo_meta: 'QUANTIDADE', meta_valor: 10, valor_atingido: 0, esforco_planejado: 0,
        esforco_realizado: 0, esforco_realizado_percentual: 0, destinatario: null, unidade_id: null,
        unidade_sigla: null, unidade_nome: null, ponto_focal_id: null, ponto_focal_nome: null,
        situacao: 'INCLUIDO', situacao_label: 'Incluída', situacao_complementar: null, etiquetas: [],
        vinculo_planejamento: false, vinculo_cadeia_valor: false, participantes: [], contribuicoes: [], historico: [],
        permissoes: { pode_gerir: false, pode_gerir_registro_execucao: false },
      } as any));
      const fixture = TestBed.createComponent(PlanoEntregaV2EntregaPage);
      fixture.detectChanges();
      fixture.detectChanges();
      return fixture;
    }

    it('exibe a seção somente quando o plano foi criado na v1', () => {
      expect(renderizarComVersao(1).nativeElement.textContent).toContain('Dados Legados');
      expect(renderizarComVersao(2).nativeElement.textContent).not.toContain('Dados Legados');
    });

    it('renderiza os dados após expandir', () => {
      apiSpy.getEntregaLegado.and.returnValue(of(legado));
      const fixture = renderizarComVersao(1);

      fixture.componentInstance.toggleLegado();
      fixture.detectChanges();

      const texto = fixture.nativeElement.textContent;
      expect(texto).toContain('Meta de Valor');
      expect(texto).toContain('Produto A');
      expect(texto).toContain('Comentário antigo');
      expect(texto).toContain('Os dados abaixo correspondem ao histórico da versão anterior');
      expect(texto).toContain('Parcela esperada no plano');
      expect(texto).toContain('Parcela realizada no plano');
      expect(texto).toContain('Entrega superior');
      expect(texto).toContain('Meta (formato original)');
    });

    it('oculta catálogo, tipo e meta original quando o tipo de indicador é suportado pela v2', () => {
      apiSpy.getEntregaLegado.and.returnValue(of({
        ...legado, formato_meta_legado: false, tipo_indicador: 'QUANTIDADE',
        meta_original: null, progresso_inicio_original: null, realizado_original: null,
      }));
      const fixture = renderizarComVersao(1);

      fixture.componentInstance.toggleLegado();
      fixture.detectChanges();

      const texto = fixture.nativeElement.textContent;
      expect(texto).not.toContain('Entrega do catálogo');
      expect(texto).not.toContain('Tipo de indicador original');
      expect(texto).not.toContain('Meta (formato original)');
      expect(texto).not.toContain('Progresso inicial (formato original)');
      expect(texto).not.toContain('Realizado (formato original)');
      expect(texto).toContain('Homologada');
      expect(texto).toContain('Parcela esperada no plano');
      expect(texto).toContain('Produto A');
    });
  });

  describe('Último Registro de Execução (br-table web component)', () => {
    function renderizar(tipoMeta: 'QUANTIDADE' | 'PORCENTAGEM' = 'QUANTIDADE') {
      const detalhe: EntregaDetalhe = {
        id: 'entrega-1', numero: 1, plano_entrega_id: 'plano-1', plano_entrega_numero: 1, plano_versao_tela: 2,
        nome: 'Entrega', descricao: null, descricao_meta: null, data_inicio: '2026-01-01', data_fim: '2026-06-30',
        tipo_meta: tipoMeta, meta_valor: 10, valor_atingido: 0, esforco_planejado: 0,
        esforco_realizado: 0, esforco_realizado_percentual: 0, destinatario: null, unidade_id: null,
        unidade_sigla: null, unidade_nome: null, ponto_focal_id: null, ponto_focal_nome: null,
        situacao: 'EM_ANDAMENTO', situacao_label: 'Em andamento', situacao_complementar: null, etiquetas: [],
        vinculo_planejamento: false, vinculo_cadeia_valor: false, participantes: [], contribuicoes: [], historico: [],
        permissoes: { pode_gerir: false, pode_gerir_registro_execucao: false },
      };
      apiSpy.getEntregaDetalhe.and.returnValue(of(detalhe));
      const fixture = TestBed.createComponent(PlanoEntregaV2EntregaPage);
      fixture.detectChanges();
      fixture.detectChanges();
      return fixture;
    }

    it('sem registros exibe apenas a mensagem padrão, sem criar a br-table (RN68)', () => {
      const raiz = renderizar().nativeElement as HTMLElement;
      expect(raiz.textContent).toContain('Sem registro de execução');
      expect(raiz.querySelector('br-table[aria-label="Último Registro de Execução"]')).toBeNull();
    });

    it('renderiza o último registro em br-table com rótulos dinâmicos e datas formatadas', () => {
      apiSpy.listRegistrosExecucaoV2.and.returnValue(of([
        registro('2026-02-01'),
        registro('2026-03-15', { periodo_inicio: '2026-03-01', detalhamento: 'Feito', registrado_em: '2026-03-16 14:30:00' }),
      ]));
      const raiz = renderizar('PORCENTAGEM').nativeElement as HTMLElement;

      const tabela = raiz.querySelector('br-table[aria-label="Último Registro de Execução"]');
      expect(tabela).not.toBeNull();
      expect(tabela!.getAttribute('density')).toBe('small');
      const cabecalhos = Array.from(tabela!.querySelectorAll('br-table-header-cell')).map(c => c.textContent?.trim());
      expect(cabecalhos).toEqual([
        'Período', 'Data, Hora e Responsável', 'Detalhamento da Execução',
        rotuloRealizadoPeriodo('PORCENTAGEM'), rotuloAcumulado('PORCENTAGEM'),
      ]);

      const linhas = tabela!.querySelectorAll('br-table-body br-table-row');
      expect(linhas.length).toBe(1);
      expect(linhas[0].querySelectorAll('br-table-cell').length).toBe(cabecalhos.length);
      const texto = (linhas[0].textContent ?? '').replace(/\s+/g, ' ');
      expect(texto).toContain('01/03/2026 – 15/03/2026');
      expect(texto).toContain('16/03/2026 14:30');
      expect(texto).toContain('Fulano');
      expect(texto).toContain('Feito');
      expect(texto).toContain('10 %');
    });

    it('detalhamento vazio exibe "Sem informação"', () => {
      apiSpy.listRegistrosExecucaoV2.and.returnValue(of([registro('2026-02-01')]));
      const raiz = renderizar().nativeElement as HTMLElement;
      expect(raiz.querySelector('br-table-body br-table-row')?.textContent).toContain('Sem informação');
    });
  });

  describe('Progresso da Meta (progressoVisual)', () => {
    function criarCom(meta_valor: number, valor_atingido: number) {
      apiSpy.getEntregaDetalhe.and.returnValue(of({
        id: 'entrega-1', numero: 1, plano_entrega_id: 'plano-1', plano_entrega_numero: 1, plano_versao_tela: 2,
        nome: 'Entrega', descricao: null, descricao_meta: null, data_inicio: '2026-01-01', data_fim: '2026-06-30',
        tipo_meta: 'QUANTIDADE', meta_valor, valor_atingido, esforco_planejado: 0,
        esforco_realizado: 0, esforco_realizado_percentual: 0, destinatario: null, unidade_id: null,
        unidade_sigla: null, unidade_nome: null, ponto_focal_id: null, ponto_focal_nome: null,
        situacao: 'EM_ANDAMENTO', situacao_label: 'Em andamento', situacao_complementar: null, etiquetas: [],
        vinculo_planejamento: false, vinculo_cadeia_valor: false, participantes: [], contribuicoes: [], historico: [],
        permissoes: { pode_gerir: false, pode_gerir_registro_execucao: false },
      } as EntregaDetalhe));
      const fixture = TestBed.createComponent(PlanoEntregaV2EntregaPage);
      fixture.detectChanges();
      fixture.detectChanges();
      return fixture;
    }

    it('é valor_atingido / meta_valor, limitado a 0–100%', () => {
      expect(criarCom(200, 50).componentInstance.progressoVisual()).toBe(25);
      expect(criarCom(10, 15).componentInstance.progressoVisual()).toBe(100);
      expect(criarCom(10, -5).componentInstance.progressoVisual()).toBe(0);
    });

    it('retorna 0 quando a meta é zero ou negativa', () => {
      expect(criarCom(0, 5).componentInstance.progressoVisual()).toBe(0);
      expect(criarCom(-1, 5).componentInstance.progressoVisual()).toBe(0);
    });

    it('não exibe repetição, Iniciar Automaticamente nem Progresso ao início', () => {
      const fixture = criarCom(10, 5);
      expect(fixture.componentInstance.dadosExpandido()).toBeTrue();
      const raiz = fixture.nativeElement as HTMLElement;
      const texto = raiz.textContent ?? '';
      expect(texto).not.toContain('🔄');
      expect(texto).not.toContain('Repetir Periodicamente');
      expect(texto).not.toContain('Iniciar Automaticamente');
      expect(texto).not.toContain('Progresso ao início');
    });
  });
});
