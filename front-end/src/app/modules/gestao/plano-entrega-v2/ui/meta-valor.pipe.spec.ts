import { TestBed } from '@angular/core/testing';
import { registerLocaleData } from '@angular/common';
import localePt from '@angular/common/locales/pt';
import { LOCALE_ID } from '@angular/core';
import { MetaValorPipe } from './meta-valor.pipe';

describe('MetaValorPipe', () => {
  let pipe: MetaValorPipe;

  beforeAll(() => registerLocaleData(localePt));

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [MetaValorPipe, { provide: LOCALE_ID, useValue: 'pt-BR' }],
    });
    pipe = TestBed.inject(MetaValorPipe);
  });

  it('cria o pipe', () => {
    expect(pipe).toBeTruthy();
  });

  it('QUANTIDADE: formata sem símbolo de porcentagem', () => {
    expect(pipe.transform(20, 'QUANTIDADE')).toBe('20');
  });

  it('QUANTIDADE: mantém uma casa decimal', () => {
    expect(pipe.transform(20.5, 'QUANTIDADE')).toBe('20,5');
  });

  it('PORCENTAGEM: anexa " %"', () => {
    expect(pipe.transform(80, 'PORCENTAGEM')).toBe('80\u00A0%');
  });

  it('PORCENTAGEM: com decimal e símbolo', () => {
    expect(pipe.transform(12.5, 'PORCENTAGEM')).toBe('12,5\u00A0%');
  });

  it('retorna string vazia para null/undefined', () => {
    expect(pipe.transform(null, 'QUANTIDADE')).toBe('');
    expect(pipe.transform(undefined, 'PORCENTAGEM')).toBe('');
  });

  it('trata tipo ausente como não-percentual', () => {
    expect(pipe.transform(10, null)).toBe('10');
  });
});
