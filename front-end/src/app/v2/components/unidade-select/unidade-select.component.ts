import {
  ChangeDetectionStrategy,
  Component,
  computed,
  EventEmitter,
  forwardRef,
  inject,
  Input,
  Output,
  signal,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { Observable } from 'rxjs';
import { UnidadeService } from 'src/app/v2/services/unidade.service';
import { Unidade } from 'src/app/models/unidade.model';
import { PaginatedSearchFn, PaginatedSelectComponent } from '../paginated-select/paginated-select.component';
import type { Page } from 'src/app/v2/domain/pagination';

export interface UnidadeSelectEvent {
  id: string;
  sigla: string;
  nome: string;
}

export type UnidadeSearchFn = (termo: string | null, page: number, size: number) => Observable<Page<Unidade>>;

/**
 * Wrapper de domínio (fino) sobre `paginated-select` para seleção de unidades.
 * Toda a mecânica (busca, paginação, exibição, teclado, ARIA, separação
 * id/rótulo e ControlValueAccessor) vive no `paginated-select`. Aqui ficam
 * apenas as decisões de domínio: fonte de dados padrão e formato de exibição.
 *
 * Dois modos de uso suportados:
 * - Com formulário: `formControlName` (CVA repassado ao paginated-select).
 * - Controlado por inputs: `unidadeId`/`unidadeSigla`/`unidadeNome` + evento
 *   `unidadeSelected` (ex.: painel de filtros, sem form).
 */
@Component({
  selector: 'unidade-select',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, PaginatedSelectComponent],
  templateUrl: './unidade-select.component.html',
  styleUrls: ['./unidade-select.component.scss'],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => UnidadeSelectComponent),
      multi: true,
    },
  ],
})
export class UnidadeSelectComponent implements ControlValueAccessor {
  private readonly unidadeService = inject(UnidadeService);

  private onChange: (value: string) => void = () => {};
  private onTouched: () => void = () => {};

  @Input() unidadeId = '';
  @Input()
  set unidadeCodigo(valor: string) { this.codigo.set(valor ?? ''); }
  get unidadeCodigo(): string { return this.codigo(); }
  @Input()
  set unidadeSigla(valor: string) { this.sigla.set(valor ?? ''); }
  get unidadeSigla(): string { return this.sigla(); }
  @Input()
  set unidadeNome(valor: string) { this.nome.set(valor ?? ''); }
  get unidadeNome(): string { return this.nome(); }

  @Input() perPage = 20;
  @Input() label = 'Unidade';
  @Input() state?: 'danger' | 'success' | 'warning';
  @Input() searchFn?: UnidadeSearchFn;

  @Output() unidadeSelected = new EventEmitter<UnidadeSelectEvent>();

  private readonly codigo = signal('');
  private readonly sigla = signal('');
  private readonly nome = signal('');

  /** Rótulo exibido do item pré-selecionado (modo edição / controlado por inputs). */
  readonly selectedLabel = computed(() =>
    this.sigla() && this.nome() ? this.formatarRotulo(this.codigo(), this.sigla(), this.nome()) : '',
  );

  readonly search: PaginatedSearchFn<Unidade> = (termo, page, size) => this.fetchData(termo, page, size);

  readonly displayFn = (unidade: Unidade): string => this.formatarRotulo(unidade.codigo, unidade.sigla, unidade.nome);
  readonly idOf = (unidade: Unidade): string => unidade.id;

  /** Monta `codigo - sigla - nome`, omitindo o código quando ausente. */
  private formatarRotulo(codigo: string, sigla: string, nome: string): string {
    const prefixo = codigo ? `${codigo} - ` : '';
    return `${prefixo}${sigla} - ${nome}`;
  }

  onSelected(unidade: Unidade): void {
    this.codigo.set(unidade.codigo ?? '');
    this.sigla.set(unidade.sigla);
    this.nome.set(unidade.nome);
    this.unidadeSelected.emit({ id: unidade.id, sigla: unidade.sigla, nome: unidade.nome });
    this.onChange(unidade.id);
    this.onTouched();
  }

  /** Repassa o "tocado" do paginated-select ao form (exibe erro de obrigatoriedade no blur). */
  onTouchedRelay(): void {
    this.onTouched();
  }

  /** ControlValueAccessor — repassa o estado ao paginated-select via selectedLabel. */
  writeValue(value: string | null): void {
    if (!value) {
      this.sigla.set('');
      this.nome.set('');
    }
  }

  registerOnChange(fn: (value: string) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  private fetchData(termo: string | null, page: number, size: number): Observable<Page<Unidade>> {
    if (this.searchFn) {
      return this.searchFn(termo, page, size);
    }
    return this.unidadeService.index(termo, page, size);
  }
}
