import { Component, CUSTOM_ELEMENTS_SCHEMA, ElementRef, ViewChild } from '@angular/core';
import { ComponentFixture, TestBed, fakeAsync, flush } from '@angular/core/testing';
import { By } from '@angular/platform-browser';

import { BrDatetimePickerDisplayFixDirective } from './br-datetime-picker-display-fix.directive';

/**
 * Testes da correção de exibição do `br-datetime-picker` (#2676).
 */
@Component({
  standalone: true,
  imports: [BrDatetimePickerDisplayFixDirective],
  template: `
    <br-datetime-picker #comValor></br-datetime-picker>
    <br-datetime-picker #semValor></br-datetime-picker>
    <br-datetime-picker #semReady></br-datetime-picker>
    <br-datetime-picker #invalido></br-datetime-picker>
  `,
})
class HostComponent {
  @ViewChild('comValor', { static: true }) comValor!: ElementRef<HTMLBrDatetimePickerElement>;
  @ViewChild('semValor', { static: true }) semValor!: ElementRef<HTMLBrDatetimePickerElement>;
  @ViewChild('semReady', { static: true }) semReady!: ElementRef<HTMLBrDatetimePickerElement>;
  @ViewChild('invalido', { static: true }) invalido!: ElementRef<HTMLBrDatetimePickerElement>;
}

describe('BrDatetimePickerDisplayFixDirective', () => {
  it('não se aplica a pickers em selection-mode="range"', async () => {
    @Component({
      standalone: true,
      imports: [BrDatetimePickerDisplayFixDirective],
      template: `<br-datetime-picker selection-mode="range"></br-datetime-picker>`,
    })
    class RangeHostComponent {}

    await TestBed.configureTestingModule({ imports: [RangeHostComponent], schemas: [CUSTOM_ELEMENTS_SCHEMA] }).compileComponents();
    const rangeFixture = TestBed.createComponent(RangeHostComponent);
    expect(rangeFixture.debugElement.query(By.directive(BrDatetimePickerDisplayFixDirective))).toBeNull();
  });
});

describe('BrDatetimePickerDisplayFixDirective (data única)', () => {
  let fixture: ComponentFixture<HostComponent>;
  let host: HostComponent;
  /** viagens de ida do `componentOnReady` (uma por picker com valor). */
  let readyCalls: number;

  /** Stub de picker com `value` observável e `componentOnReady` controlável. */
  function criarStub(elemento: HTMLElement, comReady = true): HTMLBrDatetimePickerElement {
    const stub = elemento as HTMLBrDatetimePickerElement;
    let valorInterno: Date | null = null;

    Object.defineProperty(stub, 'value', {
      configurable: true,
      get: () => valorInterno,
      set: (novo: Date | null) => {
        valorInterno = novo;
      },
    });

    if (comReady) {
      stub.componentOnReady = () => {
        readyCalls++;
        return Promise.resolve(stub);
      };
    } else {
      // Propriedade própria: se outro spec registrou o componente real, o
      // `componentOnReady` do protótipo não pode vazar para este stub.
      Object.defineProperty(stub, 'componentOnReady', { configurable: true, value: undefined });
    }

    return stub;
  }

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [HostComponent],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    }).compileComponents();

    readyCalls = 0;
  });

  /** Cria o host já com os valores iniciais definidos (antes do primeiro render). */
  function renderizar(valores: {
    comValor?: Date | string | null;
    invalido?: Date | string | null;
  } = {}): void {
    fixture = TestBed.createComponent(HostComponent);
    host = fixture.componentInstance;

    // Simula o CVA/binding escrevendo a prop antes de o shadow DOM montar.
    const comValor = criarStub(host.comValor.nativeElement);
    const semValor = criarStub(host.semValor.nativeElement);
    const semReady = criarStub(host.semReady.nativeElement, false);
    const invalido = criarStub(host.invalido.nativeElement);

    if (valores.comValor !== undefined) comValor.value = valores.comValor as Date | null;
    semValor.value = null;
    semReady.value = new Date(2025, 5, 10);
    if (valores.invalido !== undefined) invalido.value = valores.invalido as Date | null;
  }

  it('com valor definido, reescreve o value com novo Date de mesmo instante', fakeAsync(() => {
    renderizar({ comValor: new Date(2025, 0, 1) });

    const picker = host.comValor.nativeElement;
    const original = picker.value;

    fixture.detectChanges();
    flush();

    expect(picker.value).toEqual(new Date(2025, 0, 1));
    expect(picker.value).withContext('deve ser uma nova referência').not.toBe(original);
    expect(picker.value?.getTime()).toBe(original?.getTime());
    expect(readyCalls).toBe(1);
  }));

  it('aceita string YYYY-MM-DD e normaliza para Date local (sem timezone)', fakeAsync(() => {
    renderizar({ comValor: '2025-03-10' });

    fixture.detectChanges();
    flush();

    expect(host.comValor.nativeElement.value).toEqual(new Date(2025, 2, 10));
  }));

  it('com value nulo, não reescreve e não aguarda componentOnReady', fakeAsync(() => {
    // Só o picker de `comValor` tem valor; `semValor` está nulo.
    renderizar({ comValor: new Date(2025, 0, 1) });

    const picker = host.semValor.nativeElement;
    let readyDoSemValor = 0;
    picker.componentOnReady = () => {
      readyDoSemValor++;
      return Promise.resolve(picker);
    };

    fixture.detectChanges();
    flush();

    expect(picker.value).toBeNull();
    expect(readyDoSemValor).withContext('picker sem valor não deve aguardar a montagem').toBe(0);
    expect(readyCalls).withContext('só o picker com valor aguarda').toBe(1);
  }));

  it('tolera componentOnReady ausente (stub/CUSTOM_ELEMENTS_SCHEMA)', fakeAsync(() => {
    renderizar({ comValor: new Date(2025, 0, 1) });

    const semReady = host.semReady.nativeElement;
    const original = semReady.value;

    // Não deve lançar mesmo sem o método; a reescrita acontece sem espera.
    expect(() => {
      fixture.detectChanges();
      flush();
    }).not.toThrow();

    expect(semReady.value).withContext('nova referência mesmo sem componentOnReady').not.toBe(original);
    expect(semReady.value?.getTime()).toBe(original?.getTime());
  }));

  it('com valor inválido (Date/string malformada), não reescreve', fakeAsync(() => {
    renderizar({ comValor: new Date(2025, 0, 1), invalido: new Date(NaN) });

    const invalido = host.invalido.nativeElement;
    const original = invalido.value;

    fixture.detectChanges();
    flush();

    expect(invalido.value).toBe(original);
  }));

  it('executa a reescrita apenas uma vez por elemento', fakeAsync(() => {
    renderizar({ comValor: new Date(2025, 0, 1) });

    const picker = host.comValor.nativeElement;
    let escritas = 0;
    const aposPrimeira = picker.value;
    let valorObservado = aposPrimeira;

    Object.defineProperty(picker, 'value', {
      configurable: true,
      get: () => valorObservado,
      set: (novo: Date | null) => {
        escritas++;
        valorObservado = novo;
      },
    });

    fixture.detectChanges();
    flush();

    // Cycles extras de detecção não devem disparar novas reescritas (gatilho único).
    fixture.detectChanges();
    fixture.detectChanges();
    flush();

    expect(escritas).toBe(1);
  }));
});
