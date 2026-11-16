import {
  ChangeDetectionStrategy,
  Component,
  computed,
  input,
  output,
  signal,
} from '@angular/core';
import { CommonModule, NgTemplateOutlet } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { LookupTreeNode } from 'src/app/services/lookup.service';
import { CategoriaCelulaComponent } from './categoria-celula.component';
import { filtrarEOrdenarGrupos, formatarDataExibicao } from '../../domain/filtrar-grupos';
import { gruposParaTree } from '../../domain/tree';
import {
  ACOMPANHAMENTO_SEM_CATEGORIA,
  ACOMPANHAMENTO_SITUACOES,
  AcompanhamentoEntregaRow,
  AcompanhamentoGrupo,
  AcompanhamentoSortColumn,
  AgrupamentoEspecial,
  CategoriaTematica,
  EtiquetaEntrega,
} from '../../domain/types';

@Component({
  selector: 'acompanhamento-grupo-lista',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule, NgTemplateOutlet, CategoriaCelulaComponent],
  templateUrl: './grupo-lista.component.html',
  styleUrls: ['../list.page.scss'],
})
export class AcompanhamentoGrupoListaComponent {
  readonly grupos = input<AcompanhamentoGrupo[]>([]);
  readonly categorias = input<CategoriaTematica[]>([]);
  readonly agrupamento = input<AgrupamentoEspecial>('unidade');
  readonly tooltipCategoria = input('');
  readonly filtrosKey = input(0);
  readonly situacoes = ACOMPANHAMENTO_SITUACOES;
  readonly semCategoria = ACOMPANHAMENTO_SEM_CATEGORIA;
  readonly columnFilters = input<Partial<Record<AcompanhamentoSortColumn, string>>>({});

  readonly agrupamentoChange = output<AgrupamentoEspecial>();
  readonly sort = output<AcompanhamentoSortColumn>();
  readonly columnFilter = output<{ column: AcompanhamentoSortColumn; value: string }>();
  readonly abrirEntrega = output<AcompanhamentoEntregaRow>();
  readonly abrirPlano = output<AcompanhamentoEntregaRow>();
  readonly desmarcar = output<AcompanhamentoEntregaRow>();
  readonly alterado = output<void>();

  readonly collapsed = signal<Set<string>>(new Set());
  readonly orderBy = signal<AcompanhamentoSortColumn>('entregaNome');
  readonly orderDir = signal<'asc' | 'desc'>('asc');

  readonly nodes = computed(() =>
    gruposParaTree(
      filtrarEOrdenarGrupos(this.grupos(), {}, this.orderBy(), this.orderDir()),
    ),
  );

  onAgrupamento(valor: string): void {
    this.agrupamentoChange.emit(valor as AgrupamentoEspecial);
  }

  valorFiltro(column: AcompanhamentoSortColumn): string {
    return this.columnFilters()[column] ?? '';
  }

  onFiltroColuna(column: AcompanhamentoSortColumn, value: string): void {
    this.columnFilter.emit({ column, value });
  }

  onSort(column: AcompanhamentoSortColumn): void {
    if (this.orderBy() === column) {
      this.orderDir.set(this.orderDir() === 'asc' ? 'desc' : 'asc');
    } else {
      this.orderBy.set(column);
      this.orderDir.set('asc');
    }
    this.sort.emit(column);
  }

  sortIcon(column: AcompanhamentoSortColumn): string {
    if (this.orderBy() !== column) {
      return 'bi bi-arrow-down-up text-muted';
    }
    return this.orderDir() === 'asc' ? 'bi bi-sort-down' : 'bi bi-sort-up';
  }

  ariaSort(column: AcompanhamentoSortColumn): 'ascending' | 'descending' | 'none' {
    if (this.orderBy() !== column) {
      return 'none';
    }
    return this.orderDir() === 'asc' ? 'ascending' : 'descending';
  }

  etiquetaLabel(etiqueta: EtiquetaEntrega): string {
    return etiqueta.value || etiqueta.key || '';
  }

  formatarData(valor: string | null | undefined): string {
    return formatarDataExibicao(valor);
  }

  temFilhos(node: LookupTreeNode<AcompanhamentoGrupo>): boolean {
    return (node.children?.length ?? 0) > 0;
  }

  podeExpandir(node: LookupTreeNode<AcompanhamentoGrupo>): boolean {
    return this.temFilhos(node) || (node.data?.entregas.length ?? 0) > 0;
  }

  isExpanded(node: LookupTreeNode<AcompanhamentoGrupo>): boolean {
    return !this.collapsed().has(node.key ?? '');
  }

  toggle(node: LookupTreeNode<AcompanhamentoGrupo>, event: Event): void {
    event.stopPropagation();
    const key = node.key ?? '';
    if (!key || !this.podeExpandir(node)) {
      return;
    }
    this.collapsed.update((atual) => {
      const next = new Set(atual);
      if (next.has(key)) {
        next.delete(key);
      } else {
        next.add(key);
      }
      return next;
    });
  }

  expandirTudo(): void {
    this.collapsed.set(new Set());
  }

  recolherTudo(): void {
    this.collapsed.set(new Set(this.ids(this.nodes())));
  }

  private ids(nodes: LookupTreeNode<AcompanhamentoGrupo>[]): string[] {
    return nodes.flatMap((node) => [node.key ?? '', ...this.ids(node.children ?? [])]).filter(Boolean);
  }
}
