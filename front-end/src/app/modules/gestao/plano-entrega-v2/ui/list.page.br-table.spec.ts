/**
 * Listagem com o `<br-table>` real registrado. Cobre o que o CUSTOM_ELEMENTS_SCHEMA
 * não exercita: recriação do host, paginação e restauração da ordenação.
 */
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router } from '@angular/router';
import { of } from 'rxjs';
import { defineCustomElements } from '@govbr-ds/webcomponents/loader';

import { PlanoEntregaV2ListPage } from './list.page';
import { PlanoEntregaApiClient, PlanoEntregaListItem, PlanoEntregaPage, PlanoEntregaQueryParams } from '../infra/plano-entrega-api.client';
import { AuthService } from 'src/app/services/auth.service';
import { GlobalsService } from 'src/app/services/globals.service';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { UnidadeService } from 'src/app/v2/services/unidade.service';

const STORAGE_KEY = 'plano-entrega-v2:filters:user-1';

function item(n: number): PlanoEntregaListItem {
  return {
    id: `p-${n}`, numero: n, nome: `Plano ${n}`, unidade_id: 'u-1',
    unidade: { id: 'u-1', nome: 'Unidade', sigla: 'U1' }, programa: null,
    data_inicio: '2026-01-01', data_fim: '2026-12-31', data_arquivamento: null,
    status: 'INCLUIDO', entregas_count: n, planos_trabalho_count: n,
    esforco_planejado: n, esforco_realizado: n,
    participantes_da_unidade: n, participantes_de_outras_unidades: n,
  };
}

/** Página 1 com 15 itens e página 2 (última) com 3. */
function pagina(page: number): PlanoEntregaPage {
  const quantos = page === 2 ? 3 : 15;
  const inicio = (page - 1) * 15;
  return {
    current_page: page,
    data: Array.from({ length: quantos }, (_, i) => item(inicio + i + 1)),
    last_page: 2,
    per_page: 15,
    total: 18,
  };
}

describe('PlanoEntregaV2ListPage com br-table real', () => {
  let apiSpy: jasmine.SpyObj<PlanoEntregaApiClient>;

  beforeAll(async () => {
    defineCustomElements();
    await customElements.whenDefined('br-table');
  });

  beforeEach(() => {
    // FilterStorageService real: limpa o estado para os testes não vazarem página/ordem.
    localStorage.removeItem(STORAGE_KEY);
    apiSpy = jasmine.createSpyObj<PlanoEntregaApiClient>('PlanoEntregaApiClient', ['listagem', 'listagemPorOrigem']);
    apiSpy.listagem.and.callFake((params: PlanoEntregaQueryParams) => of(pagina(params.page ?? 1)));
  });

  afterEach(() => localStorage.removeItem(STORAGE_KEY));

  function montar(): { fixture: ComponentFixture<PlanoEntregaV2ListPage>; page: PlanoEntregaV2ListPage } {
    TestBed.configureTestingModule({
      imports: [PlanoEntregaV2ListPage],
      providers: [
        { provide: PlanoEntregaApiClient, useValue: apiSpy },
        { provide: UnidadeService, useValue: { minhasUnidades: () => of([]) } },
        {
          provide: AuthService,
          useValue: {
            isUsuarioConsulta: () => false,
            isUsuarioParticipante: () => false,
            isGestorAlgumaAreaTrabalho: () => true,
            hasPermissionTo: () => false,
            usuario: { id: 'user-1' },
          },
        },
        { provide: MessageService, useValue: { success: () => undefined, error: () => undefined } },
        { provide: FilterStorageService, useValue: new FilterStorageService() },
        { provide: Router, useValue: { navigate: () => undefined } },
        { provide: ActivatedRoute, useValue: { snapshot: { queryParamMap: { get: () => null } } } },
        { provide: BreadcrumbService, useValue: { crumbs: () => [] } },
        { provide: GlobalsService, useValue: { goHome: () => undefined } },
      ],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });

    const fixture = TestBed.createComponent(PlanoEntregaV2ListPage);
    fixture.detectChanges();
    return { fixture, page: fixture.componentInstance };
  }

  /** Aguarda a hidratação do br-table e a sincronização assíncrona da página. */
  async function estabilizar(fixture: ComponentFixture<PlanoEntregaV2ListPage>): Promise<void> {
    fixture.detectChanges();
    await fixture.whenStable();
    const host = (fixture.nativeElement as HTMLElement).querySelector('br-table') as HTMLBrTableElement | null;
    await host?.componentOnReady();
    await new Promise(r => setTimeout(r, 50));
    fixture.detectChanges();
  }

  function tabela(fixture: ComponentFixture<PlanoEntregaV2ListPage>): HTMLElement {
    const tabelas = (fixture.nativeElement as HTMLElement).querySelectorAll('br-table');
    expect(tabelas.length).withContext('apenas um host de br-table').toBe(1);
    return tabelas[0] as HTMLElement;
  }

  function idsExibidos(fixture: ComponentFixture<PlanoEntregaV2ListPage>): string[] {
    return Array.from(tabela(fixture).querySelectorAll('br-table-body br-table-row'))
      .map(r => r.getAttribute('data-plano-id') ?? '?');
  }

  function direcao(fixture: ComponentFixture<PlanoEntregaV2ListPage>, coluna: 'numero' | 'nome'): string | null {
    return tabela(fixture).querySelector(`br-table-header-cell[data-coluna="${coluna}"]`)?.getAttribute('sort-direction') ?? null;
  }

  /** Clica no botão de ordenação (shadow DOM) do cabeçalho, como o usuário. */
  function clicarOrdenacao(fixture: ComponentFixture<PlanoEntregaV2ListPage>, coluna: 'numero' | 'nome'): void {
    const cabecalho = tabela(fixture).querySelector(`br-table-header-cell[data-coluna="${coluna}"]`);
    const botao = cabecalho?.shadowRoot?.querySelector('button') as HTMLButtonElement | null;
    expect(botao).withContext(`botão de ordenação de ${coluna}`).not.toBeNull();
    botao?.click();
  }

  it('exibe as 15 linhas da página 1', async () => {
    const { fixture } = montar();
    await estabilizar(fixture);

    const ids = idsExibidos(fixture);
    expect(ids.length).toBe(15);
    expect(ids[0]).toBe('p-1');
  });

  it('renderiza a célula de esforço a partir de esforco_planejado', async () => {
    const { fixture } = montar();
    await estabilizar(fixture);

    const celulas = Array.from(tabela(fixture).querySelectorAll('br-table-body br-table-row:first-of-type br-table-cell'));
    const esforco = celulas.map(c => c.textContent?.replace(/\s+/g, ' ').trim() ?? '')
      .find(texto => texto.startsWith('Planejado:'));
    // Separador decimal depende do locale do TestBed (pt ou en-US); spans em
    // bloco não produzem espaço entre as duas linhas do textContent.
    expect(esforco).withContext('célula de esforço').toMatch(/Planejado: 1[.,]0h\s*Realizado: 1[.,]0h/);
  });

  it('troca de página sem erro e exibe as linhas novas', async () => {
    const { fixture, page } = montar();
    await estabilizar(fixture);

    page.onPageChange({ detail: { page: 2 } } as never);
    await estabilizar(fixture);

    expect(page.page()).toBe(2);
    expect(idsExibidos(fixture)).toEqual(['p-16', 'p-17', 'p-18']);

    // E volta: o host é recriado em cada carga.
    page.onPageChange({ detail: { page: 1 } } as never);
    await estabilizar(fixture);
    expect(idsExibidos(fixture).length).toBe(15);
  });

  it('o clique no cabeçalho ordena no servidor e mantém o indicador no host novo', async () => {
    const { fixture, page } = montar();
    await estabilizar(fixture);
    apiSpy.listagem.calls.reset();

    clicarOrdenacao(fixture, 'numero');
    await estabilizar(fixture);

    expect(apiSpy.listagem).toHaveBeenCalledTimes(1);
    expect(apiSpy.listagem.calls.mostRecent().args[0]).toEqual(jasmine.objectContaining({ orderBy: 'numero', orderDir: 'asc', page: 1 }));
    expect(direcao(fixture, 'numero')).toBe('asc');

    clicarOrdenacao(fixture, 'numero');
    await estabilizar(fixture);

    expect(page.orderDir()).toBe('desc');
    expect(apiSpy.listagem).toHaveBeenCalledTimes(2);
    expect(direcao(fixture, 'numero')).toBe('desc');
  });

  it('o indicador sobrevive à troca de página', async () => {
    const { fixture, page } = montar();
    await estabilizar(fixture);

    clicarOrdenacao(fixture, 'nome');
    await estabilizar(fixture);
    page.onPageChange({ detail: { page: 2 } } as never);
    await estabilizar(fixture);

    expect(direcao(fixture, 'nome')).toBe('asc');
    expect(direcao(fixture, 'numero')).toBeNull();
  });

  it('restaura a ordenação salva com o indicador, sem carga extra', async () => {
    localStorage.setItem(STORAGE_KEY, JSON.stringify({ orderBy: 'nome', orderDir: 'desc', page: 1 }));

    const { fixture, page } = montar();
    await estabilizar(fixture);
    await aguardar(fixture, () => direcao(fixture, 'nome') === 'desc');

    expect(page.orderBy()).toBe('nome');
    expect(apiSpy.listagem).toHaveBeenCalledTimes(1);
    expect(apiSpy.listagem.calls.mostRecent().args[0]).toEqual(jasmine.objectContaining({ orderBy: 'nome', orderDir: 'desc' }));
    expect(direcao(fixture, 'nome')).toBe('desc');
  });

  it('renderiza o rodapé de paginação do br-table', async () => {
    const { fixture } = montar();
    await estabilizar(fixture);

    expect(tabela(fixture).shadowRoot?.querySelector('br-table-footer')).not.toBeNull();
  });

  /** Página exibida no rodapé (prop repassada pela tabela ao br-table-footer). */
  function paginaNoRodape(fixture: ComponentFixture<PlanoEntregaV2ListPage>): unknown {
    const host = tabela(fixture) as HTMLElement & { currentPage?: number };
    const footer = host.shadowRoot?.querySelector('br-table-footer') as (HTMLElement & { currentPage?: number }) | null;
    return { tabela: host.currentPage, footer: footer?.currentPage };
  }

  /** Aguarda (com polling) até a condição valer ou estourar o tempo. */
  async function aguardar(fixture: ComponentFixture<PlanoEntregaV2ListPage>, condicao: () => boolean, timeoutMs = 2000): Promise<void> {
    const inicio = Date.now();
    while (!condicao() && Date.now() - inicio < timeoutMs) {
      await new Promise(r => setTimeout(r, 25));
      fixture.detectChanges();
    }
  }

  it('o rodapé mostra a página carregada depois de trocar de página', async () => {
    const { fixture, page } = montar();
    await estabilizar(fixture);

    page.onPageChange({ detail: { page: 2 } } as never);
    await estabilizar(fixture);
    await aguardar(fixture, () => (tabela(fixture) as HTMLElement & { currentPage?: number }).currentPage === 2);

    expect(paginaNoRodape(fixture)).toEqual({ tabela: 2, footer: 2 });
  });

  it('o rodapé mostra a página restaurada do storage', async () => {
    localStorage.setItem(STORAGE_KEY, JSON.stringify({ page: 2 }));

    const { fixture } = montar();
    await estabilizar(fixture);
    await aguardar(fixture, () => (tabela(fixture) as HTMLElement & { currentPage?: number }).currentPage === 2);

    expect(paginaNoRodape(fixture)).toEqual({ tabela: 2, footer: 2 });
  });
});
