import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router } from '@angular/router';
import { of } from 'rxjs';
import { PlanoTrabalhoV2ShowPage } from './show.page';
import { PlanoApiClient } from '../infra/plano-api.client';
import { ArquivarPlanoUseCase } from '../application/arquivar-plano.usecase';
import { EncerrarPlanoUseCase } from '../application/encerrar-plano.usecase';
import { PlanoTrabalhoPolicy } from '../application/plano-trabalho.policy';
import { ConsolidacaoPolicy } from '../application/consolidacao.policy';
import { ConsolidacaoFacade } from '../application/consolidacao.facade';
import { AssinarPlanoUseCase } from '../application/assinar-plano.usecase';
import { AuthService } from 'src/app/services/auth.service';
import { UnidadeService } from 'src/app/v2/services/unidade.service';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { ContribuicaoExecucao, Consolidacao, PlanoTrabalho } from '../domain/types';

describe('PlanoTrabalhoV2ShowPage', () => {
  let component: PlanoTrabalhoV2ShowPage;

  const contribuicao = (data: Partial<ContribuicaoExecucao> = {}): ContribuicaoExecucao =>
    ({
      id: 'c-1',
      plano_trabalho_consolidacao_id: 'cons-1',
      plano_trabalho_entrega_id: null,
      plano_entrega_entrega_id: null,
      orgao: null,
      descricao: null,
      esforco_executado: 0,
      registrado_at: null,
      ...data,
    }) as ContribuicaoExecucao;

  const consolidacao = (contribuicoes: ContribuicaoExecucao[] = []): Consolidacao =>
    ({
      id: 'cons-1',
      data_inicio: '2026-01-01',
      data_fim: '2026-01-31',
      status: 'INCLUIDO',
      contribuicoes,
    }) as unknown as Consolidacao;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [PlanoTrabalhoV2ShowPage],
      providers: [
        { provide: ActivatedRoute, useValue: { paramMap: of({ get: () => 'p-1' }), fragment: of(null) } },
        { provide: Router, useValue: { navigate: () => {} } },
        { provide: PlanoApiClient, useValue: { getById: () => of({} as PlanoTrabalho), unarchive: () => of({} as PlanoTrabalho) } },
        { provide: ArquivarPlanoUseCase, useValue: { execute: () => of({}) } },
        { provide: EncerrarPlanoUseCase, useValue: { execute: () => of({}) } },
        { provide: AuthService, useValue: { usuario: { id: 'u-1' } } },
        { provide: UnidadeService, useValue: { isGestorUnidade: () => false } },
        { provide: BreadcrumbService, useValue: { setLastLabel: () => {} } },
        { provide: MessageService, useValue: { success: () => {} } },
        { provide: PlanoTrabalhoPolicy, useValue: {} },
        { provide: ConsolidacaoPolicy, useValue: { podeGerenciarContribuicoes: () => true, podeRegistrar: () => true } },
        { provide: ConsolidacaoFacade, useValue: { getEsforcoExecutado: () => 0, init: () => {}, loadConsolidacoes: () => {}, loadDispensas: () => {} } },
        { provide: AssinarPlanoUseCase, useValue: { init: () => {} } },
      ],
    }).overrideTemplate(PlanoTrabalhoV2ShowPage, '');

    const fixture = TestBed.createComponent(PlanoTrabalhoV2ShowPage);
    component = fixture.componentInstance;
  });

  describe('chPlanejada', () => {
    it('retorna o valor quando há entrega planejada', () => {
      expect(component.chPlanejada(contribuicao({ plano_trabalho_entrega: { id: 'e-1', forca_trabalho: 40, descricao: null } }))).toBe(40);
    });

    it('retorna null quando plano_trabalho_entrega é null ou undefined', () => {
      expect(component.chPlanejada(contribuicao({ plano_trabalho_entrega: null }))).toBeNull();
      expect(component.chPlanejada(contribuicao())).toBeNull();
    });
  });

  describe('totalForcaTrabalho', () => {
    it('soma as entregas do plano', () => {
      component.planoTrabalho.set({
        entregas: [{ forca_trabalho: 40 }, { forca_trabalho: 60 }, { forca_trabalho: null }],
      } as unknown as PlanoTrabalho);
      expect(component.totalForcaTrabalho()).toBe(100);
    });

    it('retorna 0 quando não há plano', () => {
      expect(component.totalForcaTrabalho()).toBe(0);
    });
  });

  describe('podeAdicionarContribuicao', () => {
    it('é false quando o formulário daquela consolidação está aberto', () => {
      component.planoTrabalho.set({ id: 'p-1' } as PlanoTrabalho);
      component.formContribuicaoConsolidacaoId.set('cons-1');
      expect(component.podeAdicionarContribuicao(consolidacao())).toBeFalse();
    });

    it('é false quando a policy nega', () => {
      component.planoTrabalho.set({ id: 'p-1' } as PlanoTrabalho);
      const policy = TestBed.inject(ConsolidacaoPolicy) as jasmine.SpyObj<ConsolidacaoPolicy>;
      (policy as any).podeGerenciarContribuicoes = () => false;
      expect(component.podeAdicionarContribuicao(consolidacao())).toBeFalse();
    });

    it('é true quando a policy permite e o formulário está fechado', () => {
      component.planoTrabalho.set({ id: 'p-1' } as PlanoTrabalho);
      expect(component.podeAdicionarContribuicao(consolidacao())).toBeTrue();
    });
  });

  describe('mostrarRodapeRegistro', () => {
    it('é false quando só a adição é permitida e não é possível concluir', () => {
      component.planoTrabalho.set({ id: 'p-1' } as PlanoTrabalho);
      expect(component.mostrarRodapeRegistro(consolidacao([contribuicao({ registrado_at: null })]))).toBeFalse();
    });

    it('é verdadeiro quando é possível concluir', () => {
      component.planoTrabalho.set({ id: 'p-1' } as PlanoTrabalho);
      const facade = TestBed.inject(ConsolidacaoFacade) as any;
      facade.getEsforcoExecutado = () => 100;
      expect(component.mostrarRodapeRegistro(consolidacao([contribuicao({ registrado_at: '2026-01-05' })]))).toBeTrue();
    });
  });
});
