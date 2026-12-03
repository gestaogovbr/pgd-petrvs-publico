import { ContribuicaoPercentualPolicy } from './contribuicao-percentual.policy';

/**
 * Testes da ContribuicaoPercentualPolicy — RN12/RN14 e correção #2494
 * (valores negativos, símbolos e letras são inválidos).
 */
describe('ContribuicaoPercentualPolicy', () => {
  describe('vazio', () => {
    for (const valor of [undefined, null, '', '   ']) {
      it(`"${valor}" é vazio e vale 0`, () => {
        expect(ContribuicaoPercentualPolicy.interpretar(valor)).toEqual({ estado: 'vazio', numero: 0 });
      });
    }
  });

  describe('válidos', () => {
    const casos: [string, number][] = [
      ['0', 0],
      ['10', 10],
      ['150', 150],
      ['10,5', 10.5],
      ['10.5', 10.5],
      ['33,33', 33.33],
      [' 7 ', 7],
      ['9999,99', 9999.99],
    ];
    for (const [valor, numero] of casos) {
      it(`"${valor}" é válido e vale ${numero}`, () => {
        expect(ContribuicaoPercentualPolicy.interpretar(valor)).toEqual({ estado: 'valido', numero });
      });
    }
  });

  describe('inválidos', () => {
    const casos = [
      '-5', // negativo
      '+5', // sinal
      'abc', // letras
      '10a',
      '10%', // símbolo
      '@',
      '1e3', // notação científica
      '0x10', // hexadecimal
      '1.000,5', // separador de milhar
      '10,', // separador sem casas
      ',5', // sem parte inteira
      '12,345', // mais de 2 casas decimais
      '10000', // acima do máximo
    ];
    for (const valor of casos) {
      it(`"${valor}" é inválido e vale 0`, () => {
        expect(ContribuicaoPercentualPolicy.interpretar(valor)).toEqual({ estado: 'invalido', numero: 0 });
        expect(ContribuicaoPercentualPolicy.invalido(valor)).toBeTrue();
      });
    }
  });
});
