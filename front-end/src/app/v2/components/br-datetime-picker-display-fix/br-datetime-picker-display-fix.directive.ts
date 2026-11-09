import { Directive, ElementRef, Injector, afterNextRender, inject } from '@angular/core';

/**
 * Contrato mínimo do `<br-datetime-picker>` usado por esta diretiva.
 *
 * O `lib.dom` do TypeScript declara `HTMLElementTagNameMap` e, por ser declarado
 * depois do `declare global` do govbr-ds, sobrepõe o mapeamento do DS — por isso
 * as props do componente não são inferidas em `document.createElement`. Como só
 * o `value` e o `componentOnReady` são necessários aqui, o contrato é local e
 * `componentOnReady` é opcional: em testes (`CUSTOM_ELEMENTS_SCHEMA`), o host é
 * um stub sem o método.
 */
interface BrDatetimePickerElement extends HTMLElement {
  /**
   * Valor selecionado no picker.
   *
   * O tipo canônico é `Date`, mas o CVA (`TextValueAccessor`) repassa o que o
   * control/evento entregar — inclusive string `YYYY-MM-DD` —, então a diretiva
   * aceita os dois formatos e os normaliza.
   */
  value: Date | string | null;
  /** Resolve quando o shadow DOM interno do custom element montou. */
  componentOnReady?(): Promise<unknown>;
}

/**
 * #2676 Corrige a exibição do valor inicial de qualquer `br-datetime-picker`.
 *
 * @remarks
 * Bug do próprio `br-datetime-picker` (govbr-ds 2.6): quando a prop `value` é
 * escrita programaticamente (pelo `writeValue` do CVA ou por binding) antes de o
 * shadow DOM interno montar (`br-datetime-picker` → `br-datetime-input` →
 * `br-input` → `input`), o estado lógico fica correto — o calendário marca a
 * data — mas o texto não aparece no `<input>` interno, e nenhum re-render
 * reconcilia depois.
 *
 * Após `componentOnReady()`, reescrever a prop `value` com uma **nova referência**
 * `Date` força o Stencil a reconciliar o valor e renderizar o texto. É o único
 * passo necessário. O clone é obrigatório porque o watcher do Stencil compara
 * por identidade: reatribuir o mesmo objeto não dispara nada.
 *
 * A diretiva é global (`br-datetime-picker`) porque o bug é do componente, não
 * de um uso específico — qualquer picker que receba valor inicial antes da
 * montagem precisa da correção.
 *
 * ## Gatilho único, sem loop
 * O gatilho é {@link afterNextRender}, que dispara uma única vez, logo após o
 * primeiro render do app — momento em que o picker e o CVA já assentaram. Como
 * não há observação contínua de `value` nem re-render, não existe reatribuição
 * em cadeia: a correção roda no máximo uma vez por elemento.
 *
 * ## Valor ausente
 * Pickers sem valor inicial (caso comum em formulários de cadastro/limpeza) são
 * ignorados: reescrever `null` não corrigiria nada e poderia interferir no estado
 * do CVA.
 *
 * @example
 * ```html
 * <br-datetime-picker mode="date" formControlName="data_inicio"></br-datetime-picker>
 * ```
 * Basta o componente importar `BrDatetimePickerDisplayFixDirective` — nenhum
 * `document.querySelector` ou `componentOnReady` explícito é necessário.
 */
@Directive({
  selector: 'br-datetime-picker',
  standalone: true,
})
export class BrDatetimePickerDisplayFixDirective {
  private readonly injector = inject(Injector);

  private readonly el =
    inject<ElementRef<BrDatetimePickerElement>>(ElementRef);

  constructor() {
    // O elemento pode ter recebido `value` (pelo CVA/binding) antes de o shadow
    // DOM montar. Agendar para depois do próximo render garante que ambos já
    // assentaram, sem concorrer com a fase de criação do componente.
    afterNextRender(() => void this.reexibir(), { injector: this.injector });
  }

  /** Reescreve o valor do picker, se houver, para forçar a renderização do texto. */
  private async reexibir(): Promise<void> {
    const picker = this.el.nativeElement;
    const atual = picker.value;

    // Sem valor inicial não há exibição a corrigir (a guarda também estreita o
    // tipo para não-nulo antes da normalização).
    if (atual === null || atual === undefined || atual === '') return;

    // Aguarda a montagem do shadow DOM interno (optional chaining: em testes o
    // host pode ser um stub sem `componentOnReady`).
    await picker.componentOnReady?.();

    const data = this.paraDate(atual);
    if (!data) return;

    // Clone: o watcher do Stencil compara por identidade — reatribuir o mesmo
    // objeto não dispara a reconciliação do texto.
    picker.value = new Date(data.getTime());
  }

  /**
   * Normaliza o valor do picker para `Date` local (sem deslocamento de
   * timezone): aceita `Date` ou string `YYYY-MM-DD` — os dois formatos que o
   * CVA pode entregar. Retorna `null` para `Date` inválido ou string fora do
   * formato. É a mesma conversão usada pelos modais `plano-entrega-v2`,
   * centralizada aqui.
   */
  private paraDate(valor: Date | string): Date | null {
    if (valor instanceof Date) {
      return Number.isNaN(valor.getTime()) ? null : valor;
    }

    const match = valor.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return null;

    const [, ano, mes, dia] = match;
    return new Date(Number(ano), Number(mes) - 1, Number(dia));
  }
}
