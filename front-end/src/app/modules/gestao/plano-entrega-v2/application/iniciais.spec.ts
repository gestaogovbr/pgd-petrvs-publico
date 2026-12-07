import { Iniciais, iniciais } from './iniciais';

/**
 * Testes do helper Iniciais.iniciais() — derivação das iniciais do nome para avatares.
 */
describe('Iniciais.iniciais', () => {
  it('usa as duas primeiras letras de um nome de palavra única', () => {
    expect(Iniciais.iniciais('Maria')).toBe('MA');
  });

  it('usa a primeira letra do primeiro e do último sobrenome de um nome composto', () => {
    expect(Iniciais.iniciais('João da Silva')).toBe('JS');
  });

  it('ignora espaços extras nas extremidades e no meio', () => {
    expect(Iniciais.iniciais('  João   da   Silva  ')).toBe('JS');
  });

  it('retorna as duas letras mesmo quando a palavra única tem apenas uma letra', () => {
    expect(Iniciais.iniciais('X')).toBe('X');
  });

  it('converte para maiúsculas', () => {
    expect(Iniciais.iniciais('ana paula')).toBe('AP');
  });

  it('retorna string vazia para nome vazio', () => {
    expect(Iniciais.iniciais('')).toBe('');
  });
});

describe('iniciais', () => {
  it('delega para Iniciais.iniciais', () => {
    expect(iniciais('João da Silva')).toBe(Iniciais.iniciais('João da Silva'));
  });
});
