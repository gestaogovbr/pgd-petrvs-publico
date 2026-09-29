import { AlcanceMetaPolicy } from './alcance-meta.policy';

describe('AlcanceMetaPolicy', () => {
  it('calcula (valor / meta) * 100 (RN27)', () => {
    expect(AlcanceMetaPolicy.calcular(50, 200)).toBe(25);
  });

  it('permite percentual acima de 100% (RN28)', () => {
    expect(AlcanceMetaPolicy.calcular(250, 200)).toBe(125);
  });

  it('retorna 0 quando a meta é zero ou negativa', () => {
    expect(AlcanceMetaPolicy.calcular(50, 0)).toBe(0);
    expect(AlcanceMetaPolicy.calcular(50, -10)).toBe(0);
  });

  it('arredonda para uma casa decimal', () => {
    expect(AlcanceMetaPolicy.calcular(1, 3)).toBe(33.3);
  });
});
