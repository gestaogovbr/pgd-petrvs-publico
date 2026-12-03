import { Component, CUSTOM_ELEMENTS_SCHEMA, ElementRef, ViewChild } from '@angular/core';
import { TestBed, fakeAsync, flush } from '@angular/core/testing';

import { BrDatetimePickerRangeFixDirective, limparPickerRange } from './br-datetime-picker-range-fix.directive';

@Component({
  standalone: true,
  imports: [BrDatetimePickerRangeFixDirective],
  template: `<br-datetime-picker #picker selection-mode="range"></br-datetime-picker>`,
})
class HostComponent {
  @ViewChild('picker', { static: true }) picker!: ElementRef<HTMLBrDatetimePickerElement>;
}

describe('BrDatetimePickerRangeFixDirective', () => {
  type Range = HTMLBrDatetimePickerElement['rangeValue'];

  // Propriedades próprias: se outro spec registrou o componente real, o protótipo não vaza para o stub.
  function stubar(elemento: HTMLBrDatetimePickerElement, inicial: Range): void {
    let valor: Range = inicial;
    Object.defineProperty(elemento, 'rangeValue', { configurable: true, get: () => valor, set: (novo: Range) => (valor = novo) });
    Object.defineProperty(elemento, 'componentOnReady', { configurable: true, value: () => Promise.resolve(elemento) });
  }

  beforeEach(async () => {
    await TestBed.configureTestingModule({ imports: [HostComponent], schemas: [CUSTOM_ELEMENTS_SCHEMA] }).compileComponents();
  });

  it('reatribui o intervalo inicial com nova referência e mesmas datas', fakeAsync(() => {
    const fixture = TestBed.createComponent(HostComponent);
    const picker = fixture.componentInstance.picker.nativeElement;
    const original = { start: new Date(2026, 8, 1), end: new Date(2026, 8, 10) };
    stubar(picker, original);

    fixture.detectChanges();
    flush();

    expect(picker.rangeValue).not.toBe(original);
    expect(picker.rangeValue).toEqual(original);
  }));

  it('sem intervalo inicial, não escreve', fakeAsync(() => {
    const fixture = TestBed.createComponent(HostComponent);
    const picker = fixture.componentInstance.picker.nativeElement;
    stubar(picker, undefined);

    fixture.detectChanges();
    flush();

    expect(picker.rangeValue).toBeUndefined();
  }));
});

describe('limparPickerRange', () => {
  it('limpa via setRange(null, null)', async () => {
    const picker = jasmine.createSpyObj<HTMLBrDatetimePickerElement>('picker', { setRange: Promise.resolve() });
    await limparPickerRange(picker);
    expect(picker.setRange).toHaveBeenCalledOnceWith(null, null);
  });

  it('aceita picker ausente', async () => {
    await expectAsync(limparPickerRange(null)).toBeResolved();
    await expectAsync(limparPickerRange(undefined)).toBeResolved();
  });
});
