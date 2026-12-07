import { Injectable, computed, inject, signal } from '@angular/core';
import { finalize } from 'rxjs/operators';
import { AcompanhamentoEspecialApiClient } from '../infra/acompanhamento-especial-api.client';
import { LookupTreeNode } from 'src/app/services/lookup.service';
import { gruposParaTree, unidadesParaTree } from '../domain/tree';
import {
  AcompanhamentoGrupo,
  AcompanhamentoIndexResult,
  AcompanhamentoSortColumn,
  AgrupamentoEspecial,
  CategoriaTematica,
  FiltroUnidade,
} from '../domain/types';

@Injectable()
export class AcompanhamentoEspecialFacade {
  private readonly api = inject(AcompanhamentoEspecialApiClient);
  private debounceGrid: ReturnType<typeof setTimeout> | null = null;

  readonly agrupamento = signal<AgrupamentoEspecial>('unidade');
  readonly unidadeId = signal<string | null>(null);
  readonly categoriaId = signal<string | null>(null);
  readonly orderBy = signal<AcompanhamentoSortColumn>('entregaNome');
  readonly orderDir = signal<'asc' | 'desc'>('asc');
  readonly columnFilters = signal<Partial<Record<AcompanhamentoSortColumn, string>>>({});
  readonly tabelaFiltrosKey = signal(0);

  readonly grupos = signal<AcompanhamentoGrupo[]>([]);
  readonly categorias = signal<CategoriaTematica[]>([]);
  readonly filtroUnidades = signal<FiltroUnidade[]>([]);
  readonly arvoreFiltroUnidades = signal<LookupTreeNode[]>([]);
  readonly totalEntregas = signal(0);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly possuiMarcacoes = signal(false);

  readonly temEntregas = computed(() => this.contarEntregas(this.grupos()) > 0);
  readonly exibirLista = computed(() => this.possuiMarcacoes() || this.temEntregas());

  load(opcoes?: { silencioso?: boolean }): void {
    const silencioso = !!opcoes?.silencioso && this.exibirLista();
    if (!silencioso) {
      this.loading.set(true);
    }
    this.error.set(null);
    const temFiltroGrid = this.temFiltroGrid();
    this.api
      .index({
        agrupamento: this.agrupamento(),
        unidade_id: this.unidadeId(),
        categoria_id: this.categoriaId(),
        order_by: this.orderBy(),
        order_dir: this.orderDir(),
        filters: this.columnFilters(),
      })
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: (result: AcompanhamentoIndexResult) => {
          this.grupos.set(result.grupos ?? []);
          this.categorias.set(result.categorias ?? []);
          this.filtroUnidades.set(result.filtros?.unidades ?? []);
          this.totalEntregas.set(result.totalEntregas ?? 0);
          if (!temFiltroGrid) {
            this.possuiMarcacoes.set(this.contarEntregas(result.grupos ?? []) > 0);
          }
          this.atualizarArvoreFiltro(result, temFiltroGrid);
        },
        error: (err) => {
          const msg = err?.error?.error ?? err?.message ?? 'Não foi possível carregar o Acompanhamento Especial.';
          this.error.set(typeof msg === 'string' ? msg : String(msg));
          this.grupos.set([]);
        },
      });
  }

  setAgrupamento(valor: AgrupamentoEspecial): void {
    if (this.agrupamento() === valor) {
      return;
    }
    this.agrupamento.set(valor);
    this.load();
  }

  setUnidade(id: string | null): void {
    this.unidadeId.set(id);
  }

  setCategoriaFiltro(id: string | null): void {
    this.categoriaId.set(id);
  }

  setColumnFilter(column: AcompanhamentoSortColumn, value: string): void {
    this.columnFilters.update((atual) => {
      const next = { ...atual };
      if (!value.trim()) {
        delete next[column];
      } else {
        next[column] = value;
      }
      return next;
    });
    this.agendarReloadGrid(this.filtroImediato(column) ? 0 : 400);
  }

  private filtroImediato(column: AcompanhamentoSortColumn): boolean {
    return column === 'situacao' || column === 'categoria_nome' || column === 'data_inicio' || column === 'data_fim';
  }

  limparFiltros(): void {
    if (this.debounceGrid) {
      clearTimeout(this.debounceGrid);
      this.debounceGrid = null;
    }
    this.unidadeId.set(null);
    this.categoriaId.set(null);
    this.columnFilters.set({});
    this.tabelaFiltrosKey.update((key) => key + 1);
    this.load();
  }

  toggleSort(column: AcompanhamentoSortColumn): void {
    if (this.orderBy() === column) {
      this.orderDir.set(this.orderDir() === 'asc' ? 'desc' : 'asc');
    } else {
      this.orderBy.set(column);
      this.orderDir.set('asc');
    }
    this.load({ silencioso: true });
  }

  private agendarReloadGrid(delayMs: number): void {
    if (this.debounceGrid) {
      clearTimeout(this.debounceGrid);
    }
    this.debounceGrid = setTimeout(() => this.load({ silencioso: true }), delayMs);
  }

  private temFiltroGrid(): boolean {
    return Object.values(this.columnFilters()).some((valor) => (valor ?? '').trim() !== '');
  }

  private atualizarArvoreFiltro(result: AcompanhamentoIndexResult, temFiltroGrid: boolean): void {
    if (this.agrupamento() === 'unidade') {
      if (this.unidadeId() === null && !temFiltroGrid) {
        this.arvoreFiltroUnidades.set(gruposParaTree(result.grupos ?? []));
      }
      return;
    }

    this.arvoreFiltroUnidades.set(unidadesParaTree(result.filtros?.unidades ?? []));
  }

  private contarEntregas(grupos: AcompanhamentoGrupo[]): number {
    return grupos.reduce(
      (acc, grupo) => acc + (grupo.entregas?.length ?? 0) + this.contarEntregas(grupo.children ?? []),
      0,
    );
  }
}
