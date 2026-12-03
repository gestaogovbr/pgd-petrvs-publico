import { Directive, ElementRef, Injector, afterNextRender, inject } from '@angular/core';

/**
 * `br-datetime-picker` em range não exibe o intervalo escrito antes de o shadow DOM montar: a diretiva
 * reatribui `rangeValue` com nova referência após o primeiro render. Reavaliar ao atualizar @govbr-ds/webcomponents (> 2.6.0).
 */
@Directive({
  selector: 'br-datetime-picker[selection-mode="range"]',
  standalone: true,
})
export class BrDatetimePickerRangeFixDirective {
  private readonly injector = inject(Injector);

  private readonly el =
    inject<ElementRef<HTMLBrDatetimePickerElement>>(ElementRef);

  constructor() {
    afterNextRender(() => void this.reconciliar(), { injector: this.injector });
  }

  private async reconciliar(): Promise<void> {
    const picker = this.el.nativeElement;

    // Em testes o host pode ser um stub sem `componentOnReady`.
    await picker.componentOnReady?.();

    const range = picker.rangeValue;

    if (!range) return;

    // Nova referência: o watcher do Stencil compara por identidade.
    picker.rangeValue = {
      start: range.start === null ? null : new Date(range.start.getTime()),
      end: range.end === null ? null : new Date(range.end.getTime()),
    };
  }
}

/** `form.reset()`/`setValue(null)` não limpam o picker em range (govbr-ds 2.6.0); só `setRange(null, null)` limpa. */
export async function limparPickerRange(picker: HTMLBrDatetimePickerElement | null | undefined): Promise<void> {
  if (!picker) return;
  await picker.setRange(null, null);
}
