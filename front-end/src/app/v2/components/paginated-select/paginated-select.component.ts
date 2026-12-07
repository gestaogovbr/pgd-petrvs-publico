import {
  ChangeDetectionStrategy,
  Component,
  computed,
  ContentChild,
  ElementRef,
  EventEmitter,
  forwardRef,
  HostListener,
  inject,
  Input,
  OnChanges,
  OnDestroy,
  Output,
  signal,
  SimpleChanges,
  TemplateRef,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { Observable, Subject, Subscription, debounceTime, exhaustMap, switchMap, tap } from 'rxjs';
import type { Page } from 'src/app/v2/domain/pagination';

export type PaginatedSearchFn<T> = (
  termo: string | null,
  page: number,
  size: number,
) => Observable<Page<T>>;

/**
 * Select paginado genérico com busca no servidor, debounce, scroll infinito,
 * navegação por teclado, acessibilidade (WAI-ARIA combobox) e integração com
 * formulários (ControlValueAccessor).
 *
 * A mecânica fica aqui. O contexto de domínio (formato de exibição, template do
 * item e fonte de dados) é fornecido pelo consumidor via inputs.
 *
 * Integração com formulários:
 * - Forneça `idOf` para que o valor lógico propagado ao form seja o id do item
 *   (via ControlValueAccessor). Sem `idOf`, o CVA permanece inerte e o componente
 *   opera apenas por `value`/`selected` (modo controlado por inputs/eventos).
 * - `selectedLabel` define o rótulo exibido de um item já selecionado (ex.: edição),
 *   necessário quando o item não está na página carregada.
 */
@Component({
  selector: 'paginated-select',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule],
  templateUrl: './paginated-select.component.html',
  styleUrls: ['./paginated-select.component.scss'],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => PaginatedSelectComponent),
      multi: true,
    },
  ],
})
export class PaginatedSelectComponent<T> implements OnChanges, OnDestroy, ControlValueAccessor {
  private readonly elementRef = inject(ElementRef);

  /** Digitação de busca: cada termo cancela a busca anterior (switchMap). */
  private readonly searchSubject = new Subject<string>();
  /** Scroll infinito: novas páginas são ignoradas enquanto um fetch está em andamento (exhaustMap). */
  private readonly loadMoreSubject = new Subject<void>();
  private readonly subscription = new Subscription();

  /** Callbacks do ControlValueAccessor (inertes até um form registrar). */
  private onChange: (value: string) => void = () => {};
  private onTouched: () => void = () => {};

  /** searchFn é obrigatório: define a fonte de dados paginada. */
  @Input({ required: true }) searchFn!: PaginatedSearchFn<T>;
  /** Função que produz o texto exibido para um item. */
  @Input({ required: true }) displayFn!: (item: T) => string;
  /**
   * Função que produz o id lógico de um item. Necessária para integração com
   * formulários (ControlValueAccessor) e para marcar a opção selecionada.
   */
  @Input() idOf?: (item: T) => string;

  @Input() label = '';
  @Input() placeholder = 'Pesquise por um termo';
  @Input() emptyText = 'Nenhum resultado encontrado';
  @Input() perPage = 20;
  /** Mínimo de caracteres para disparar a busca. 0 = busca sempre (inclusive vazio). */
  @Input() minChars = 0;
  /**
   * Texto inicial exibido (ex.: item pré-selecionado). Compatível com o uso
   * anterior; `selectedLabel` é o nome preferencial para a mesma finalidade.
   */
  @Input() value = '';
  /** Rótulo do item selecionado (edição). Tem precedência sobre `value`. */
  @Input() selectedLabel = '';
  /** Rótulo da opção que limpa a seleção (ex.: "Nenhum"). Omitir para não exibir. */
  @Input() opcaoVaziaLabel?: string;
  /** Estado visual do campo (repassado ao br-input; usado em validação de formulário). */
  @Input() state?: 'danger' | 'success' | 'warning';

  @Output() selected = new EventEmitter<T>();
  /** Emitido quando a opção "vazia" é escolhida (limpa a seleção). */
  @Output() cleared = new EventEmitter<void>();
  /** Emitido quando o campo é "tocado" (seleção ou blur após abertura) — para wrappers propagarem touched ao form. */
  @Output() touched = new EventEmitter<void>();

  @ContentChild('itemTemplate') itemTemplate?: TemplateRef<{ $implicit: T }>;

  readonly items = signal<T[]>([]);
  readonly loading = signal(false);
  readonly isOpen = signal(false);
  readonly displayValue = signal('');
  readonly hasSelection = signal(false);
  /** Id do item selecionado (para marcar aria-selected e propagar ao form). */
  readonly selectedId = signal('');

  /**
   * Rótulo da seleção efetivada (item escolhido ou rótulo inicial vindo do pai).
   * Fonte de verdade do que o campo exibe quando não está em busca ativa: ao
   * abandonar uma busca sem selecionar, a exibição retorna para este valor.
   */
  private readonly committedDisplay = signal('');

  /** Termo atual como signal (para o realce reagir). */
  private readonly termoSig = signal('');

  /** Acessibilidade (padrão ARIA combobox). */
  private static seq = 0;
  private readonly uid = `paginated-select-${PaginatedSelectComponent.seq++}`;
  readonly listboxId = `${this.uid}-listbox`;
  /** Índice da opção ativa via teclado (-1 = nenhuma). Inclui a opção vazia como índice 0 quando presente. */
  readonly activeIndex = signal(-1);

  /** Total de opções navegáveis (opção "vazia" + itens carregados). */
  get totalOpcoes(): number {
    return this.items().length + (this.opcaoVaziaLabel ? 1 : 0);
  }

  /** Mensagem anunciada por leitores de tela (aria-live). */
  readonly ariaMensagem = computed(() => {
    if (!this.isOpen()) return '';
    if (this.loading()) return 'Carregando opções...';
    const n = this.items().length;
    if (n === 0) return 'Nenhum resultado encontrado.';
    return `${n} ${n === 1 ? 'resultado encontrado' : 'resultados encontrados'}.`;
  });

  private page = 1;
  private hasMore = true;
  private currentTermo: string | null = null;

  constructor() {
    this.subscription.add(
      this.searchSubject.pipe(
        debounceTime(300),
        tap(termo => {
          this.currentTermo = termo || null;
          this.termoSig.set(this.currentTermo ?? '');
          this.page = 1;
          this.hasMore = true;
          this.items.set([]);
          this.activeIndex.set(-1);
          this.loading.set(true);
        }),
        switchMap(() => this.searchFn(this.currentTermo, 1, this.perPage)),
      ).subscribe({
        next: (response) => this.handleResponse(response),
        error: () => this.loading.set(false),
      })
    );

    this.subscription.add(
      this.loadMoreSubject.pipe(
        tap(() => this.loading.set(true)),
        exhaustMap(() => this.searchFn(this.currentTermo, this.page + 1, this.perPage)),
      ).subscribe({
        next: (response) => this.handleResponse(response),
        error: () => this.loading.set(false),
      })
    );
  }

  ngOnDestroy(): void {
    this.subscription.unsubscribe();
  }

  ngOnChanges(changes: SimpleChanges): void {
    if (changes['selectedLabel'] || changes['value']) {
      // selectedLabel tem precedência; value mantém compatibilidade retroativa.
      const rotulo = (this.selectedLabel || this.value) ?? '';
      this.committedDisplay.set(rotulo);
      if (!this.isOpen()) {
        this.displayValue.set(rotulo);
      }
      this.hasSelection.set(!!rotulo);
    }

    if (changes['searchFn'] && !changes['searchFn'].firstChange && !this.isOpen()) {
      this.items.set([]);
      this.page = 1;
      this.hasMore = true;
      this.currentTermo = null;
    }
  }

  itemLabel(item: T): string {
    return this.displayFn(item);
  }

  itemId(item: T): string {
    return this.idOf ? this.idOf(item) : '';
  }

  optionId(index: number): string {
    return `${this.uid}-option-${index}`;
  }

  get activeDescendantId(): string | null {
    return this.activeIndex() >= 0 ? this.optionId(this.activeIndex()) : null;
  }

  /** Índice (na lista combinada) da opção correspondente a um item carregado. */
  indiceOpcao(itemIndex: number): number {
    return this.opcaoVaziaLabel ? itemIndex + 1 : itemIndex;
  }

  /**
   * Quebra o rótulo em segmentos, marcando (match=true) o trecho que casa com o
   * termo digitado, para destaque visual. Comparação case/acento-insensível.
   */
  segmentosDestaque(item: T): { texto: string; match: boolean }[] {
    const label = this.displayFn(item);
    const termo = this.termoSig().trim();
    if (!termo) return [{ texto: label, match: false }];

    const normalizar = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const alvo = normalizar(label);
    const busca = normalizar(termo);
    const inicio = alvo.indexOf(busca);
    if (inicio < 0) return [{ texto: label, match: false }];

    const fim = inicio + busca.length;
    const segmentos: { texto: string; match: boolean }[] = [];
    if (inicio > 0) segmentos.push({ texto: label.slice(0, inicio), match: false });
    segmentos.push({ texto: label.slice(inicio, fim), match: true });
    if (fim < label.length) segmentos.push({ texto: label.slice(fim), match: false });
    return segmentos;
  }

  toggleDropdown(): void {
    if (this.isOpen()) {
      this.isOpen.set(false);
      this.displayValue.set(this.committedDisplay());
      return;
    }

    this.isOpen.set(true);
    this.activeIndex.set(-1);
    this.displayValue.set(this.currentTermo ?? '');

    if (this.items().length === 0 && !this.loading()) {
      this.loadFirstPage();
    }
  }

  onInputChange(event: any): void {
    const valor = event?.detail ?? event?.target?.value ?? event ?? '';

    if (valor === this.displayValue()) return;

    this.displayValue.set(valor);

    if (!this.isOpen()) {
      this.isOpen.set(true);
    }

    const termo = String(valor).trim();
    if (termo.length < this.minChars) {
      this.items.set([]);
      return;
    }

    this.searchSubject.next(valor);
  }

  /** Navegação por teclado (WAI-ARIA APG combobox). */
  onKeydown(event: KeyboardEvent): void {
    const total = this.totalOpcoes;

    switch (event.key) {
      case 'ArrowDown':
        event.preventDefault();
        if (!this.isOpen()) { this.abrirParaTeclado(); return; }
        if (total > 0) { this.activeIndex.set((this.activeIndex() + 1) % total); this.rolarParaAtivo(); }
        break;
      case 'ArrowUp':
        event.preventDefault();
        if (!this.isOpen()) { this.abrirParaTeclado(); return; }
        if (total > 0) { this.activeIndex.set((this.activeIndex() - 1 + total) % total); this.rolarParaAtivo(); }
        break;
      case 'Home':
        if (this.isOpen() && total > 0) { event.preventDefault(); this.activeIndex.set(0); this.rolarParaAtivo(); }
        break;
      case 'End':
        if (this.isOpen() && total > 0) { event.preventDefault(); this.activeIndex.set(total - 1); this.rolarParaAtivo(); }
        break;
      case 'Enter':
        if (this.isOpen() && this.activeIndex() >= 0) { event.preventDefault(); this.selecionarAtivo(); }
        break;
      case 'Escape':
        if (this.isOpen()) { event.preventDefault(); this.isOpen.set(false); this.displayValue.set(this.committedDisplay()); }
        break;
      default:
        break;
    }
  }

  onScroll(event: Event): void {
    if (!this.hasMore || this.loading()) return;

    const el = event.target as HTMLElement;
    const threshold = 50;

    if (el.scrollTop + el.clientHeight >= el.scrollHeight - threshold) {
      this.loadMoreSubject.next();
    }
  }

  onItemClick(item: T): void {
    const rotulo = this.displayFn(item);
    this.committedDisplay.set(rotulo);
    this.displayValue.set(rotulo);
    this.hasSelection.set(true);
    this.selectedId.set(this.itemId(item));
    this.isOpen.set(false);
    this.selected.emit(item);
    this.onChange(this.itemId(item));
    this.marcarTocado();
    this.resetBusca();
  }

  /** Limpa a seleção (opção "vazia"). */
  selecionarVazio(): void {
    this.committedDisplay.set('');
    this.displayValue.set('');
    this.hasSelection.set(false);
    this.selectedId.set('');
    this.isOpen.set(false);
    this.cleared.emit();
    this.onChange('');
    this.marcarTocado();
    this.resetBusca();
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (this.elementRef.nativeElement.contains(event.target)) return;

    const estavaAberto = this.isOpen();
    this.isOpen.set(false);
    // Ao fechar sem selecionar, retorna à última seleção efetivada — nunca deixa
    // o termo de busca digitado no campo (que não corresponde ao valor lógico).
    this.displayValue.set(this.committedDisplay());
    if (estavaAberto) this.marcarTocado();
  }

  /** ControlValueAccessor — inerte quando nenhum form registra os callbacks. */
  writeValue(value: string | null): void {
    this.selectedId.set(value ?? '');
    if (!value) {
      this.committedDisplay.set('');
      this.displayValue.set('');
      this.hasSelection.set(false);
    }
  }

  registerOnChange(fn: (value: string) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  private abrirParaTeclado(): void {
    this.isOpen.set(true);
    this.activeIndex.set(-1);
    if (this.items().length === 0 && !this.loading()) {
      this.loadFirstPage();
    }
  }

  private selecionarAtivo(): void {
    const idx = this.activeIndex();
    const temVazia = !!this.opcaoVaziaLabel;
    if (temVazia && idx === 0) {
      this.selecionarVazio();
      return;
    }
    const item = this.items()[temVazia ? idx - 1 : idx];
    if (item) this.onItemClick(item);
  }

  private rolarParaAtivo(): void {
    queueMicrotask(() => {
      const el = this.elementRef.nativeElement.querySelector(`#${this.optionId(this.activeIndex())}`) as HTMLElement | null;
      el?.scrollIntoView({ block: 'nearest' });
    });
  }

  /** Marca o campo como tocado: notifica o form (CVA) e emite para wrappers. */
  private marcarTocado(): void {
    this.onTouched();
    this.touched.emit();
  }

  private loadFirstPage(): void {    this.page = 1;
    this.hasMore = true;
    this.items.set([]);
    this.loading.set(true);
    this.subscription.add(
      this.searchFn(this.currentTermo, 1, this.perPage).subscribe({
        next: (response) => this.handleResponse(response),
        error: () => this.loading.set(false),
      })
    );
  }

  private handleResponse(response: Page<T>): void {
    const current = response.page === 1 ? [] : this.items();
    this.items.set([...current, ...response.items]);
    this.page = response.page;
    this.hasMore = response.page < response.lastPage;
    this.loading.set(false);
  }

  private resetBusca(): void {
    this.activeIndex.set(-1);
    if (this.currentTermo) {
      this.currentTermo = null;
      this.termoSig.set('');
      this.page = 1;
      this.hasMore = true;
      this.items.set([]);
    }
  }
}
