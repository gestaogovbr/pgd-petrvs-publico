import { TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { BrTableCustomEvent, TableActionClickDetail } from '@govbr-ds/webcomponents';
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
    return { id: 'entrega-1', situacao: 'INCLUIDO', ...over } as PlanoEntregaEntregaItem;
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
      'iniciarEntrega',
      'continuarEntrega',
      'finalizarEntrega',
      'cancelarFinalizacaoEntrega',
      'pausarEntrega',
      'enviarHomologacao',
    ]);
    apiSpy.getById.and.returnValue(of({
      plano: { status: 'INCLUIDO' },
      permissoes: { pode_gerir: false, pode_tramitar: false, pode_homologar_avaliar: false, pode_cancelar_avaliacao: false },
    } as any));
    apiSpy.listEntregas.and.returnValue(of([]));
    apiSpy.excluirEntrega.and.returnValue(of(void 0));
    apiSpy.iniciarEntrega.and.returnValue(of(void 0));
    apiSpy.continuarEntrega.and.returnValue(of(void 0));
    apiSpy.finalizarEntrega.and.returnValue(of(void 0));
    apiSpy.cancelarFinalizacaoEntrega.and.returnValue(of(void 0));
    apiSpy.pausarEntrega.and.returnValue(of(void 0));
    apiSpy.enviarHomologacao.and.returnValue(of(void 0));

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

  it('entregaPodeExcluir quando a Entrega está Incluída, Em andamento ou Pausada', () => {
    const page = criar();

    for (const situacao of ['INCLUIDO', 'EM_ANDAMENTO', 'PAUSADA']) {
      expect(page.entregaPodeExcluir(entrega({ situacao }))).withContext(situacao).toBeTrue();
    }

    expect(page.entregaPodeExcluir(entrega({ situacao: 'FINALIZADA' }))).toBeFalse();
  });

  it('abrirExcluirEntrega define a entrega alvo e limpa erro', () => {
    const page = criar();
    page.erroEntrega.set('erro antigo');

    page.abrirExcluirEntrega(entrega({ id: 'entrega-1' }));

    expect(page.excluirEntregaId()).toBe('entrega-1');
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

  describe('Tramitação (RN29/37/47/52)', () => {
    function carregarCom(status: string, podeGerir: boolean, podeTramitar: boolean): PlanoEntregaV2ShowPage {
      apiSpy.getById.and.returnValue(of({
        plano: { status },
        permissoes: { pode_gerir: podeGerir, pode_tramitar: podeTramitar, pode_homologar_avaliar: false, pode_cancelar_avaliacao: false },
      } as any));
      const page = criar();
      page.ngOnInit();
      return page;
    }

    it('delegado (pode_gerir sem pode_tramitar) não vê Enviar/Cancelar envio para homologação', () => {
      expect(carregarCom('INCLUIDO', true, false).podeEnviarHomologacao()).toBeFalse();
      expect(carregarCom('HOMOLOGANDO', true, false).podeCancelarHomologacao()).toBeFalse();
    });

    it('delegado não vê Enviar/Cancelar envio para avaliação', () => {
      expect(carregarCom('ATIVO', true, false).podeEnviarAvaliacao()).toBeFalse();
      expect(carregarCom('CONCLUIDO', true, false).podeCancelarEnvioAvaliacao()).toBeFalse();
    });

    it('delegado continua podendo editar', () => {
      expect(carregarCom('INCLUIDO', true, false).podeEditar()).toBeTrue();
    });

    it('chefia titular/substituta vê as ações de tramitação', () => {
      expect(carregarCom('INCLUIDO', true, true).podeEnviarHomologacao()).toBeTrue();
      expect(carregarCom('HOMOLOGANDO', true, true).podeCancelarHomologacao()).toBeTrue();
      expect(carregarCom('ATIVO', true, true).podeEnviarAvaliacao()).toBeTrue();
      expect(carregarCom('CONCLUIDO', true, true).podeCancelarEnvioAvaliacao()).toBeTrue();
    });
  });

  describe('Tela específica v2 (refatoração visual)', () => {
    function carregarDetalhe(): PlanoEntregaV2ShowPage {
      apiSpy.getById.and.returnValue(of({
        plano: {
          numero: 7,
          nome: 'PE Teste',
          status: 'ATIVO',
          data_inicio: '2026-01-01',
          data_fim: '2026-12-31',
          unidade: { id: 'u-1', nome: 'Unidade', sigla: 'UND' },
          programa: { id: 'p-1', nome: 'PGD' },
        },
        indicadores: {
          quantidade_entregas: 4,
          esforco_planejado: 10.5,
          esforco_realizado: 3.0,
          quantidade_planos_trabalho_vinculados: 2,
          quantidade_participantes: 3,
          entregas_vinculadas_planejamento: 1,
          entregas_vinculadas_cadeia_valor: 1,
          entregas_vinculadas_outras: 1,
          entregas_sem_vinculacao: 1,
        },
        permissoes: { pode_gerir: true, pode_tramitar: true, pode_homologar_avaliar: false, pode_cancelar_avaliacao: false },
      } as any));
      const page = criar();
      page.ngOnInit();
      return page;
    }

    it('exibe o detalhe e os indicadores de vinculação (incluindo Outras/Sem vinculação)', () => {
      const page = carregarDetalhe();
      const indicadores = page.detalhe()!.indicadores;

      expect(indicadores.quantidade_entregas).toBe(4);
      expect(indicadores.entregas_vinculadas_planejamento).toBe(1);
      expect(indicadores.entregas_vinculadas_cadeia_valor).toBe(1);
      expect(indicadores.entregas_vinculadas_outras).toBe(1);
      expect(indicadores.entregas_sem_vinculacao).toBe(1);
    });

    it('statusLabel/statusColor mantêm os rótulos usados na tag de status', () => {
      const page = carregarDetalhe();

      expect(page.statusLabel('ATIVO')).toBe('Em Execução');
      expect(page.statusLabel('INCLUIDO')).toBe('Rascunho');
      expect(page.statusColor('ATIVO')).toBeTruthy();
    });

    it('abrirContribuicoes abre o modal do bloco Entregas do Plano', () => {
      const page = carregarDetalhe();

      page.abrirContribuicoes();

      expect(page.contribuicoesModalAberto()).toBeTrue();
    });

    it('editar navega para a tela de edição do PE', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = carregarDetalhe();

      page.editar();

      expect(router.navigate).toHaveBeenCalledWith(['gestao', 'plano-entrega-v2', 'editar', 'plano-1']);
    });
  });

  describe('Ordenação da tabela de Entregas (br-table)', () => {
    it('sortValueNome normaliza caixa e acentos para coincidir com a collation do back', () => {
      const page = criar();

      expect(page.sortValueNome(entrega({ nome: 'Análise de Dados' })))
        .toBe(page.sortValueNome(entrega({ nome: 'analise de dados' })));
      expect(page.sortValueNome(entrega({ nome: 'Árduo' })))
        .toBe(page.sortValueNome(entrega({ nome: 'arduo' })));
    });

    it('sortValueNome coloca nome ausente no fim da ordem crescente', () => {
      const page = criar();

      const vazio = page.sortValueNome(entrega({ nome: '' }));
      const nomeado = page.sortValueNome(entrega({ nome: 'Zebra' }));

      expect(vazio > nomeado).toBeTrue();
    });

    it('sortValueData converte a data ISO em timestamp e ordena cronologicamente', () => {
      const page = criar();

      const antes = page.sortValueData(entrega({ data_inicio: '2026-01-10' }));
      const depois = page.sortValueData(entrega({ data_inicio: '2026-06-01' }));

      expect(antes).toBeLessThan(depois);
      expect(antes).toBe(new Date('2026-01-10').getTime());
    });

    it('sortValueData mantém entregas sem data no mesmo extremo', () => {
      const page = criar();

      const semData = page.sortValueData(entrega({ data_inicio: null }));
      const comData = page.sortValueData(entrega({ data_inicio: '2026-06-01' }));

      expect(semData).toBe(page.sortValueData(entrega({ data_inicio: null })));
      expect(semData).toBeGreaterThan(comData);
    });
  });

  describe('Ações da linha (brTableActionClick)', () => {
    /**
     * Monta um br-table com o cabeçalho (que também usa br-table-row) e as linhas
     * de dados na ordem exibida. Reproduz o DOM real: o rowIndex do evento conta
     * apenas as linhas do corpo.
     */
    function montarTabela(ids: string[]): HTMLElement {
      const tabela = document.createElement('br-table');

      const header = document.createElement('br-table-header');
      header.appendChild(document.createElement('br-table-row'));
      tabela.appendChild(header);

      const body = document.createElement('br-table-body');
      ids.forEach(id => {
        const row = document.createElement('br-table-row');
        row.setAttribute('data-entrega-id', id);
        body.appendChild(row);
      });
      tabela.appendChild(body);

      document.body.appendChild(tabela);
      return tabela;
    }

    function evento(tabela: HTMLElement, label: string, rowIndex: number): BrTableCustomEvent<TableActionClickDetail> {
      const origem = document.createElement('br-table-action');
      tabela.querySelectorAll('br-table-body br-table-row')[rowIndex]?.appendChild(origem);
      const ev = new CustomEvent<TableActionClickDetail>('brTableActionClick', {
        detail: { type: 'row', label, rowIndex },
      });
      Object.defineProperty(ev, 'composedPath', { value: () => [origem] });
      return ev as BrTableCustomEvent<TableActionClickDetail>;
    }

    afterEach(() => {
      document.querySelectorAll('br-table').forEach(t => t.remove());
    });

    it('resolve a entrega pelo data-entrega-id da linha exibida, e não pela ordem original', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criar();
      page.entregas.set([entrega({ id: 'a' }), entrega({ id: 'b' })]);

      // A tabela exibe a ordem invertida (usuário ordenou por nome desc).
      const tabela = montarTabela(['b', 'a']);
      page.onAcaoLinha(evento(tabela, 'Editar', 1));

      expect(router.navigate).toHaveBeenCalledWith(
        ['gestao', 'plano-entrega-v2', 'consultar', 'plano-1', 'entrega', 'a'],
        { queryParams: { editar: 1 } },
      );
    });

    it('não sofre off-by-one: a primeira linha de dados age na primeira entrega', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criar();
      page.entregas.set([entrega({ id: 'a' }), entrega({ id: 'b' }), entrega({ id: 'c' })]);

      const tabela = montarTabela(['a', 'b', 'c']);

      // rowIndex 0 = primeira linha do corpo (o header não conta).
      page.onAcaoLinha(evento(tabela, 'Editar', 0));

      expect(router.navigate).toHaveBeenCalledWith(
        ['gestao', 'plano-entrega-v2', 'consultar', 'plano-1', 'entrega', 'a'],
        { queryParams: { editar: 1 } },
      );
    });

    it('cada linha do corpo resolve a sua própria entrega', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criar();
      page.entregas.set([entrega({ id: 'a' }), entrega({ id: 'b' }), entrega({ id: 'c' })]);

      const tabela = montarTabela(['a', 'b', 'c']);
      page.onAcaoLinha(evento(tabela, 'Editar', 2));

      expect(router.navigate).toHaveBeenCalledWith(
        ['gestao', 'plano-entrega-v2', 'consultar', 'plano-1', 'entrega', 'c'],
        { queryParams: { editar: 1 } },
      );
    });

    it('despacha Iniciar para a entrega da linha clicada', () => {
      const page = criar();
      page.entregas.set([entrega({ id: 'a' }), entrega({ id: 'b', situacao: 'INCLUIDO' })]);

      const tabela = montarTabela(['b', 'a']);
      page.onAcaoLinha(evento(tabela, 'Iniciar', 0));

      expect(apiSpy.iniciarEntrega).toHaveBeenCalledWith('plano-1', 'b');
    });

    it('Excluir abre o modal da entrega da linha clicada', () => {
      const page = criar();
      page.entregas.set([entrega({ id: 'a' }), entrega({ id: 'b' })]);

      const tabela = montarTabela(['b', 'a']);
      page.onAcaoLinha(evento(tabela, 'Excluir', 0));

      expect(page.excluirEntregaId()).toBe('b');
    });

    it('ignora label desconhecido e rowIndex sem linha correspondente', () => {
      const router = TestBed.inject(Router) as jasmine.SpyObj<Router>;
      const page = criar();
      page.entregas.set([entrega({ id: 'a' })]);

      const tabela = montarTabela(['a']);
      page.onAcaoLinha(evento(tabela, 'Inexistente', 0));
      page.onAcaoLinha(evento(tabela, 'Editar', 5));

      expect(router.navigate).not.toHaveBeenCalled();
    });
  });

  describe('Erros de ação agrupados por Entrega (envio para homologação)', () => {
    it('agrupa os erros por Entrega a partir do payload estruturado do back-end', () => {
      const page = criar();
      page.entregas.set([entrega({ id: 'e1', nome: 'Entrega A' }), entrega({ id: 'e2', nome: 'Entrega B' })]);
      page.solicitarAcao('enviar-homologacao');
      apiSpy.enviarHomologacao.and.returnValue(throwError(() => ({
        error: {
          error: 'Existem Entregas incompletas.',
          errors: {
            e1: ['A data de fim previsto é obrigatória.', 'A descrição da meta é obrigatória.'],
            e2: ['O progresso ao início deste plano é obrigatório.'],
          },
        },
      })));

      page.confirmarAcao();

      expect(page.erroAcao()).toBe('Existem Entregas incompletas.');
      expect(page.erroAcaoGrupos()).toEqual([
        { titulo: 'A Entrega "Entrega A" está incompleta:', itens: ['A data de fim previsto é obrigatória.', 'A descrição da meta é obrigatória.'] },
        { titulo: 'A Entrega "Entrega B" está incompleta:', itens: ['O progresso ao início deste plano é obrigatório.'] },
      ]);
    });

    it('usa o id quando a Entrega não está na listagem carregada', () => {
      const page = criar();
      page.entregas.set([]);
      page.solicitarAcao('enviar-homologacao');
      apiSpy.enviarHomologacao.and.returnValue(throwError(() => ({
        error: { error: 'Existem Entregas incompletas.', errors: { 'entrega-x': ['A data de fim previsto é obrigatória.'] } },
      })));

      page.confirmarAcao();

      expect(page.erroAcaoGrupos()).toEqual([
        { titulo: 'A Entrega "entrega-x" está incompleta:', itens: ['A data de fim previsto é obrigatória.'] },
      ]);
    });

    it('mantém apenas a mensagem quando não há erros estruturados', () => {
      const page = criar();
      page.solicitarAcao('enviar-homologacao');
      apiSpy.enviarHomologacao.and.returnValue(throwError(() => ({ error: { error: 'Ação não permitida.' } })));

      page.confirmarAcao();

      expect(page.erroAcao()).toBe('Ação não permitida.');
      expect(page.erroAcaoGrupos()).toEqual([]);
    });

    it('limpa os grupos ao abrir uma nova ação', () => {
      const page = criar();
      page.erroAcaoGrupos.set([{ titulo: 'A Entrega "X" está incompleta:', itens: ['erro'] }]);
      page.solicitarAcao('homologar');
      expect(page.erroAcaoGrupos()).toEqual([]);
    });
  });
});
