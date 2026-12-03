import { registerLocaleData } from '@angular/common';
import localePt from '@angular/common/locales/pt';

import {
  formatarValorRegistro,
  preCalcularRegistro,
  rotuloAcumulado,
  rotuloRealizadoPeriodo,
} from './registros-execucao-rotulos';

registerLocaleData(localePt);

describe('Registros de Execução v2 — formatação do valor', () => {
  it('QUANTIDADE: vírgula decimal, até duas casas, sem símbolo', () => {
    expect(formatarValorRegistro(50.5, 'QUANTIDADE', 'pt')).toBe('50,5');
    expect(formatarValorRegistro(10.256, 'QUANTIDADE', 'pt')).toBe('10,26');
  });

  it('PORCENTAGEM: anexa " %"', () => {
    expect(formatarValorRegistro(50, 'PORCENTAGEM', 'pt')).toBe('50 %');
  });
});

describe('Registros de Execução v2 — rótulos por tipo de meta', () => {
  it('rótulo do realizado no período para meta QUANTIDADE', () => {
    expect(rotuloRealizadoPeriodo('QUANTIDADE')).toBe('Quantidade realizada no período');
  });

  it('rótulo do realizado no período para meta PORCENTAGEM', () => {
    expect(rotuloRealizadoPeriodo('PORCENTAGEM')).toBe('Percentual realizado no período');
  });

  it('rótulo do acumulado para meta QUANTIDADE', () => {
    expect(rotuloAcumulado('QUANTIDADE')).toBe('Quantidade acumulada nesta entrega');
  });

  it('rótulo do acumulado para meta PORCENTAGEM', () => {
    expect(rotuloAcumulado('PORCENTAGEM')).toBe('Percentual acumulado nesta entrega');
  });
});

describe('Registros de Execução v2 — pré-cálculo do outro campo', () => {
  it('informar realizado calcula acumulado = anterior + realizado', () => {
    expect(preCalcularRegistro({ realizado_periodo: 30 }, 50)).toEqual({
      realizado_periodo: 30,
      acumulado: 80,
    });
  });

  it('informar acumulado calcula realizado = acumulado - anterior', () => {
    expect(preCalcularRegistro({ acumulado: 80 }, 50)).toEqual({
      realizado_periodo: 30,
      acumulado: 80,
    });
  });

  it('sem acumulado anterior, realizado informado é o próprio acumulado', () => {
    expect(preCalcularRegistro({ realizado_periodo: 10 }, 0)).toEqual({
      realizado_periodo: 10,
      acumulado: 10,
    });
  });

  it('acumulado menor que o anterior resulta ajuste negativo (tolerado em registros legados)', () => {
    expect(preCalcularRegistro({ acumulado: 40 }, 50)).toEqual({
      realizado_periodo: -10,
      acumulado: 40,
    });
  });

  it('arredonda para 2 casas decimais (precisão do back-end)', () => {
    expect(preCalcularRegistro({ realizado_periodo: 0.1 }, 0.2)).toEqual({
      realizado_periodo: 0.1,
      acumulado: 0.3,
    });
  });

  it('entrada por acumulado preserva o acumulado informado e deriva o realizado', () => {
    expect(preCalcularRegistro({ acumulado: 125.5 }, 100.25)).toEqual({
      realizado_periodo: 25.25,
      acumulado: 125.5,
    });
  });
});
