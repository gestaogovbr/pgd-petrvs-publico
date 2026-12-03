import {
  ChangeDetectionStrategy,
  Component,
  computed,
  EventEmitter,
  forwardRef,
  Input,
  Output,
  signal,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { Observable } from 'rxjs';
import {
  PaginatedSearchFn,
  PaginatedSelectComponent,
} from 'src/app/v2/components/paginated-select/paginated-select.component';
import type { Page } from 'src/app/v2/domain/pagination';

export interface AgentePublicoSelectEvent {
  id: string;
  nome: string;
}

export type AgentePublicoSearchFn = (
  termo: string | null,
  page: number,
  size: number,
) => Observable<Page<AgentePublicoSelectEvent>>;

/**
 * Wrapper de domínio (fino) sobre `paginated-select` para seleção de agente público.
 * A mecânica (busca, paginação, exibição, teclado, ARIA, id/rótulo, opção vazia e
 * ControlValueAccessor) vive no `paginated-select`. Aqui ficam apenas as decisões
 * de domínio: a fonte de dados (`searchFn`) e o formato de exibição.
 *
 * Dois modos de uso:
 * - Com formulário: `formControlName` (CVA repassado ao paginated-select).
 * - Controlado por inputs: `agenteId`/`agenteNome` + evento `agenteSelected`.
 */
@Component({
  selector: 'agente-publico-select',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, PaginatedSelectComponent],
  templateUrl: './agente-publico-select.component.html',
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => AgentePublicoSelectComponent),
      multi: true,
    },
  ],
})
export class AgentePublicoSelectComponent implements ControlValueAccessor {
  private onChange: (value: string) => void = () => {};
  private onTouched: () => void = () => {};

  @Input({ required: true }) searchFn!: AgentePublicoSearchFn;
  @Input() label = 'Agente Público';
  @Input() placeholder = 'Pesquise pelo nome';
  @Input() perPage = 20;
  @Input() agenteId = '';
  @Input()
  set agenteNome(valor: string) { this.nome.set(valor ?? ''); }
  get agenteNome(): string { return this.nome(); }
  /** Rótulo da opção que limpa a seleção (ex.: "Nenhum"). Omitir para não exibir. */
  @Input() opcaoVaziaLabel?: string;
  @Input() state?: 'danger' | 'success' | 'warning';

  @Output() agenteSelected = new EventEmitter<AgentePublicoSelectEvent>();
  /** Emitido quando a opção "vazia" é escolhida (limpa a seleção). */
  @Output() cleared = new EventEmitter<void>();

  private readonly nome = signal('');

  /** Rótulo exibido do item pré-selecionado (edição / controlado por inputs). */
  readonly selectedLabel = computed(() => this.nome());

  readonly search: PaginatedSearchFn<AgentePublicoSelectEvent> = (termo, page, size) => this.searchFn(termo, page, size);

  readonly displayFn = (agente: AgentePublicoSelectEvent): string => agente.nome;
  readonly idOf = (agente: AgentePublicoSelectEvent): string => agente.id;

  onSelected(agente: AgentePublicoSelectEvent): void {
    this.nome.set(agente.nome);
    this.agenteSelected.emit(agente);
    this.onChange(agente.id);
    this.onTouched();
  }

  onCleared(): void {
    this.nome.set('');
    this.cleared.emit();
    this.onChange('');
    this.onTouched();
  }

  /** Repassa o "tocado" do paginated-select ao form (exibe erro de obrigatoriedade no blur). */
  onTouchedRelay(): void {
    this.onTouched();
  }

  /** ControlValueAccessor */
  writeValue(value: string | null): void {
    if (!value) {
      this.nome.set('');
    }
  }

  registerOnChange(fn: (value: string) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }
}
