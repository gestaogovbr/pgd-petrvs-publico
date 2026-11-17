/**
 * Tooltip da ação (`br-table-action`) da tabela de Entregas, com o
 * `<br-table>` real registrado. O DS não registra o gatilho do tooltip
 * embutido em cada ação de célula: sem `setTriggerElement`, o tooltip existe
 * mas não abre no hover. Cobre o registro feito pela página e a abertura.
 */
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute } from '@angular/router';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { defineCustomElements } from '@govbr-ds/webcomponents/loader';

import { PlanoEntregaV2ShowPage } from './show.page';
import { PlanoEntregaApiClient, PlanoEntregaDetalhe, PlanoEntregaEntregaItem } from '../infra/plano-entrega-api.client';
import { AcompanhamentoEspecialApiClient } from '../../acompanhamento-especial/infra/acompanhamento-especial-api.client';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';

function detalhe(): PlanoEntregaDetalhe {
  return {
    plano: {
      id: 'p-1', numero: 1, nome: 'Plano', status: 'ATIVO', data_arquivamento: null,
      unidade: { id: 'u-1', nome: 'Unidade', sigla: 'U1' }, programa: null,
    },
    indicadores: {} as Record<string, never>,
    avaliacao: null,
    permissoes: { pode_gerir: true, pode_tramitar: true, pode_homologar_avaliar: false, pode_cancelar_avaliacao: false },
    dispensado_homologacao: false,
  } as unknown as PlanoEntregaDetalhe;
}

function entrega(n: number): PlanoEntregaEntregaItem {
  return {
    id: `e-${n}`, nome: `Entrega ${n}`, situacao: 'INCLUIDO', situacao_label: 'Rascunho',
    data_inicio: '2026-01-01', data_fim: '2026-12-31',
    esforco_planejado: n, esforco_realizado: 0,
    meta_valor: 100, progresso_inicio: 0, valor_atingido: 0, tipo_meta: 'QUANTITATIVO',
    participantes: [], ponto_focal_nome: null,
    etiquetas: [], repeticao_ativa: false,
  } as unknown as PlanoEntregaEntregaItem;
}

describe('Tooltip da ação da tabela de Entregas (br-table real)', () => {
  let fixture: ComponentFixture<PlanoEntregaV2ShowPage>;

  beforeAll(async () => {
    defineCustomElements();
    await customElements.whenDefined('br-table');
  });

  beforeEach(async () => {
    const apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient',
      ['getById', 'listEntregas', 'getNotasAvaliacao']);
    apiSpy.getById.and.returnValue(of(detalhe()));
    apiSpy.listEntregas.and.returnValue(of([entrega(1), entrega(2)]));
    const acompSpy = jasmine.createSpyObj<AcompanhamentoEspecialApiClient>('AcompanhamentoEspecialApiClient',
      ['marcar', 'desmarcar', 'marcacoes']);
    acompSpy.marcacoes.and.returnValue(of([]));

    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2ShowPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: AcompanhamentoEspecialApiClient, useValue: acompSpy },
        { provide: ActivatedRoute, useValue: { snapshot: { params: { id: 'p-1' } } } },
        provideRouter([]),
        { provide: BreadcrumbService, useValue: { crumbs: () => [] } },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });
    fixture = TestBed.createComponent(PlanoEntregaV2ShowPage);
    fixture.autoDetectChanges();
    // As entidades só entram no DOM após a resposta HTTP; aguarda o ciclo
    // assíncrono completo (inclui as rotinas do DS via requestAnimationFrame).
    await new Promise(r => setTimeout(r, 300));
    fixture.detectChanges();
    await fixture.whenStable();
  });

  it('exibe o tooltip da ação no hover', async () => {
    const host = (fixture.nativeElement as HTMLElement).querySelector('br-table') as HTMLBrTableElement | null;
    expect(host).withContext('br-table ausente no DOM').toBeTruthy();
    if (!host) return;
    await host.componentOnReady();

    const acao = document.querySelector<HTMLBrTableActionElement>('br-table br-table-cell br-table-action');
    expect(acao).withContext('br-table-action da célula ausente').toBeTruthy();
    if (!acao) return;
    await acao.componentOnReady();

    const tooltip = acao.shadowRoot?.querySelector('br-tooltip');
    expect(tooltip).withContext('br-tooltip ausente no shadow DOM da ação').toBeTruthy();
    if (!tooltip) return;
    await tooltip.componentOnReady();

    // Hover no gatilho registrado pela página: o conteúdo fica visível.
    // componentOnReady resolve antes de o DS aplicar setTriggerElement
    // (ele agenda a interação via requestAnimationFrame interno); reagenda
    // a interação antes do hover para o estado estar garantido.
    await tooltip.setTriggerElement(acao);
    const conteudo = tooltip.shadowRoot?.querySelector('.content');
    expect(conteudo).withContext('.content ausente no shadow DOM do tooltip').toBeTruthy();
    acao.dispatchEvent(new Event('mouseenter'));
    await new Promise(r => setTimeout(r, 50));
    expect(conteudo!.classList.contains('is-visible'))
      .withContext('tooltip da ação não ficou visível no hover')
      .toBeTrue();
  });
});
