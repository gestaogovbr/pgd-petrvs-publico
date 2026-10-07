import {
  ChangeDetectionStrategy,
  Component,
  computed,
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
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { Observable, Subject, Subscription, debounce, switchMap, tap, timer } from 'rxjs';

/** Página de resultados retornada pela searchFn. */
export interface BuscaSelectPage<T> {
  items: T[];
  total: number;
}

export type BuscaSelectSearchFn<T> = (termo: string | null, page: number, size: number) => Observable<BuscaSelectPage<T>>;

/**
 * Select genérico com busca (typeahead + debounce), rolagem infinita própria e
 * integração com formulários (ControlValueAccessor). Espelha o comportamento do
 * `unidade-select`, mas é parametrizável por `searchFn`, `idOf` e `labelOf`,
 * podendo ser reutilizado para qualquer entidade paginável/buscável.
 */
@Component({
  selector: 'busca-select',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule],
  templateUrl: './busca-select.component.html',
  styleUrls: ['./busca-select.component.scss'],
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => BuscaSelectComponent),
      multi: true,
    },
  ],
})
export class BuscaSelectComponent<T = unknown> implements OnChanges, OnDestroy, ControlValueAccessor {
  private readonly elementRef = inject(ElementRef);

  private readonly searchSubject = new Subject<string>();
  private readonly fetchSubject = new Subject<{ termo: string | null; page: number }>();
  private readonly subscription = new Subscription();

  private onChange: (value: string) => void = () => {};
  private onTouched: () => void = () => {};

  @Input() label = '';
  @Input() placeholder = 'Pesquise...';
  @Input() perPage = 20;
  /** Tempo de espera (ms) do debounce da busca ao digitar. */
  @Input() debounceMs = 500;
  @Input() state?: 'danger' | 'success' | 'warning';
  /** Rótulo do item atualmente selecionado (para exibir o valor mesmo fora da página buscada). */
  @Input() selectedLabel = '';
  /** Rótulo da opção que limpa a seleção (ex.: "Nenhum"). Omitir para não exibir. */
  @Input() opcaoVaziaLabel?: string;

  @Input({ required: true }) searchFn!: BuscaSelectSearchFn<T>;
  @Input({ required: true }) idOf!: (item: T) => string;
  @Input({ required: true }) labelOf!: (item: T) => string;

  @Output() itemSelected = new EventEmitter<T | null>();

  readonly items = signal<T[]>([]);
  readonly loading = signal(false);
  readonly isOpen = signal(false);
  readonly displayValue = signal('');
  readonly selectedId = signal('');

  /** Acessibilidade (padrão ARIA combobox). */
  private static seq = 0;
  private readonly uid = `busca-select-${BuscaSelectComponent.seq++}`;
  readonly listboxId = `${this.uid}-listbox`;
  /** Índice da opção ativa via teclado (-1 = nenhuma). Inclui a opção vazia como índice 0 quando presente. */
  readonly activeIndex = signal(-1);
  /** Termo atual como signal (para o realce e o aria-live reagirem). */
  readonly termoSig = signal('');

  /** Total de opções navegáveis (opção "vazia" + itens carregados). */
  readonly totalOpcoes = computed(() => this.items().length + (this.opcaoVaziaLabel ? 1 : 0));

  /** Mensagem anunciada por leitores de tela (aria-live). */
  readonly ariaMensagem = computed(() => {
    if (!this.isOpen()) { return ''; }
    if (this.loading()) { return 'Carregando opções...'; }
    const n = this.items().length;
    if (n === 0) { return 'Nenhum resultado encontrado.'; }
    return `${n} ${n === 1 ? 'resultado encontrado' : 'resultados encontrados'}.`;
  });

  optionId(index: number): string {
    return `${this.uid}-option-${index}`;
  }

  get activeDescendantId(): string | null {
    return this.activeIndex() >= 0 ? this.optionId(this.activeIndex()) : null;
  }

  private page = 1;
  private hasMore = true;
  private currentTermo: string | null = null;

  constructor() {
    this.subscription.add(
      this.searchSubject.pipe(debounce(() => timer(this.debounceMs))).subscribe(termo => {
        this.currentTermo = termo || null;
        this.termoSig.set(this.currentTermo ?? '');
        this.page = 1;
        this.hasMore = true;
        this.items.set([]);
        this.activeIndex.set(-1);
        this.fetchSubject.next({ termo: this.currentTermo, page: 1 });
      })
    );

    this.subscription.add(
      this.fetchSubject.pipe(
        tap(() => this.loading.set(true)),
        switchMap(cmd => this.searchFn(cmd.termo, cmd.page, this.perPage)),
      ).subscribe({
        next: (response) => this.handleResponse(response),
        error: () => this.loading.set(false),
      })
    );
  }

  ngOnChanges(changes: SimpleChanges): void {
    if (changes['selectedLabel'] && !this.isOpen()) {
      this.displayValue.set(this.selectedLabel ?? '');
    }
  }

  ngOnDestroy(): void {
    this.subscription.unsubscribe();
  }

  itemId(item: T): string {
    return this.idOf(item);
  }

  itemLabel(item: T): string {
    return this.labelOf(item);
  }

  /**
   * Quebra o rótulo em segmentos, marcando (match=true) o trecho que casa com o
   * termo digitado, para destaque visual. Comparação case/acento-insensível.
   */
  segmentosDestaque(item: T): { texto: string; match: boolean }[] {
    const label = this.labelOf(item);
    const termo = this.termoSig().trim();
    if (!termo) {
      return [{ texto: label, match: false }];
    }

    const normalizar = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const alvo = normalizar(label);
    const busca = normalizar(termo);
    const inicio = alvo.indexOf(busca);
    if (inicio < 0) {
      return [{ texto: label, match: false }];
    }

    const fim = inicio + busca.length;
    const segmentos: { texto: string; match: boolean }[] = [];
    if (inicio > 0) { segmentos.push({ texto: label.slice(0, inicio), match: false }); }
    segmentos.push({ texto: label.slice(inicio, fim), match: true });
    if (fim < label.length) { segmentos.push({ texto: label.slice(fim), match: false }); }
    return segmentos;
  }

  toggleDropdown(): void {
    if (this.isOpen()) {
      this.isOpen.set(false);
      this.displayValue.set(this.selectedLabel ?? '');
      return;
    }

    this.isOpen.set(true);
    this.activeIndex.set(-1);
    this.displayValue.set(this.currentTermo ?? '');

    if (this.items().length === 0 && !this.loading()) {
      this.loadPage(1, null);
    }
  }

  onBrInputChange(event: any): void {
    const valor = event?.detail ?? event?.target?.value ?? event ?? '';
    if (valor === this.displayValue()) return;

    this.displayValue.set(valor);
    if (!this.isOpen()) {
      this.isOpen.set(true);
    }
    this.searchSubject.next(valor);
  }

  /** Navegação por teclado (WAI-ARIA APG combobox). */
  onKeydown(event: KeyboardEvent): void {
    const total = this.totalOpcoes();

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
        if (this.isOpen()) { event.preventDefault(); this.isOpen.set(false); this.displayValue.set(this.selectedLabel ?? ''); }
        break;
      default:
        break;
    }
  }

  private abrirParaTeclado(): void {
    this.isOpen.set(true);
    this.activeIndex.set(-1);
    if (this.items().length === 0 && !this.loading()) {
      this.loadPage(1, null);
    }
  }

  private selecionarAtivo(): void {
    const idx = this.activeIndex();
    const temVazia = !!this.opcaoVaziaLabel;
    if (temVazia && idx === 0) {
      this.selecionarVazio();
      return;
    }
    const itemIndex = temVazia ? idx - 1 : idx;
    const item = this.items()[itemIndex];
    if (item) {
      this.onItemClick(item);
    }
  }

  /** Índice (na lista combinada) da opção correspondente a um item carregado. */
  indiceOpcao(itemIndex: number): number {
    return this.opcaoVaziaLabel ? itemIndex + 1 : itemIndex;
  }

  private rolarParaAtivo(): void {
    queueMicrotask(() => {
      const el = this.elementRef.nativeElement.querySelector(`#${this.optionId(this.activeIndex())}`) as HTMLElement | null;
      el?.scrollIntoView({ block: 'nearest' });
    });
  }

  onScroll(event: Event): void {
    if (!this.hasMore || this.loading()) return;

    const el = event.target as HTMLElement;
    const threshold = 50;
    if (el.scrollTop + el.clientHeight >= el.scrollHeight - threshold) {
      this.loadPage(this.page + 1, this.currentTermo);
    }
  }

  selecionarVazio(): void {
    this.selectedId.set('');
    this.selectedLabel = '';
    this.displayValue.set('');
    this.isOpen.set(false);
    this.itemSelected.emit(null);
    this.onChange('');
    this.onTouched();
    this.resetBusca();
  }

  onItemClick(item: T): void {
    const id = this.idOf(item);
    const label = this.labelOf(item);
    this.selectedId.set(id);
    this.selectedLabel = label;
    this.displayValue.set(label);
    this.isOpen.set(false);
    this.itemSelected.emit(item);
    this.onChange(id);
    this.onTouched();
    this.resetBusca();
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (!this.elementRef.nativeElement.contains(event.target)) {
      const estavaAberto = this.isOpen();
      this.isOpen.set(false);
      this.displayValue.set(this.selectedLabel ?? '');
      if (estavaAberto) {
        this.onTouched();
      }
    }
  }

  /** ControlValueAccessor */
  writeValue(value: string | null): void {
    this.selectedId.set(value ?? '');
    if (!value) {
      this.displayValue.set('');
      this.selectedLabel = '';
    }
  }

  registerOnChange(fn: (value: string) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  private loadPage(page: number, termo: string | null): void {
    this.page = page;
    this.currentTermo = termo;
    this.termoSig.set(termo ?? '');
    this.fetchSubject.next({ termo, page });
  }

  private handleResponse(response: BuscaSelectPage<T>): void {
    const current = this.page === 1 ? [] : this.items();
    const acumulado = [...current, ...response.items];
    this.items.set(acumulado);
    this.hasMore = acumulado.length < response.total && response.items.length > 0;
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
