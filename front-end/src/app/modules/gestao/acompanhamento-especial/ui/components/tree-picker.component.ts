import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  HostListener,
  computed,
  inject,
  input,
  output,
  signal,
} from '@angular/core';
import { CommonModule, NgTemplateOutlet } from '@angular/common';
import { LookupTreeNode } from 'src/app/services/lookup.service';
import { encontrarNo } from '../../domain/tree';

@Component({
  selector: 'acompanhamento-tree-picker',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, NgTemplateOutlet],
  templateUrl: './tree-picker.component.html',
  styleUrls: ['./tree-picker.component.scss'],
})
export class AcompanhamentoTreePickerComponent {
  private readonly host = inject(ElementRef<HTMLElement>);

  readonly nodes = input<LookupTreeNode[]>([]);
  readonly selectedKey = input<string | null>(null);
  readonly label = input('Unidade');
  readonly itemTodos = input('Todas');

  readonly selected = output<string | null>();

  readonly aberto = signal(false);
  readonly collapsed = signal<Set<string>>(new Set());

  readonly rotuloSelecionado = computed(() => {
    const key = this.selectedKey();
    if (!key) {
      return this.itemTodos();
    }
    return encontrarNo(this.nodes(), key)?.label ?? this.itemTodos();
  });

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (!this.host.nativeElement.contains(event.target as Node)) {
      this.aberto.set(false);
    }
  }

  toggleDropdown(): void {
    this.aberto.update((aberto) => !aberto);
  }

  selecionarTodas(): void {
    this.selected.emit(null);
    this.aberto.set(false);
  }

  selecionar(node: LookupTreeNode, event: Event): void {
    event.stopPropagation();
    if (node.selectable === false) {
      this.toggleNo(node, event);
      return;
    }
    this.selected.emit(node.key ?? null);
    this.aberto.set(false);
  }

  temFilhos(node: LookupTreeNode): boolean {
    return (node.children?.length ?? 0) > 0;
  }

  isExpanded(node: LookupTreeNode): boolean {
    return !this.collapsed().has(node.key ?? '');
  }

  toggleNo(node: LookupTreeNode, event: Event): void {
    event.stopPropagation();
    const key = node.key ?? '';
    if (!key || !this.temFilhos(node)) {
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
}
