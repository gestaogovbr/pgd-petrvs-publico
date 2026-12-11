import { iconeEtiqueta } from './etiqueta-icone';

describe('iconeEtiqueta', () => {
  it('retorna null quando não há ícone', () => {
    expect(iconeEtiqueta(null)).toBeNull();
    expect(iconeEtiqueta(undefined)).toBeNull();
    expect(iconeEtiqueta('')).toBeNull();
  });

  it('retorna como está classes de Bootstrap Icons', () => {
    expect(iconeEtiqueta('bi bi-star')).toBe('bi bi-star');
    expect(iconeEtiqueta('bi-star-fill')).toBe('bi-star-fill');
  });

  it('retorna como está classes de Font Awesome com prefixo', () => {
    expect(iconeEtiqueta('fa-solid fa-flag')).toBe('fa-solid fa-flag');
    expect(iconeEtiqueta('fas fa-clone')).toBe('fas fa-clone');
    expect(iconeEtiqueta('far fa-star')).toBe('far fa-star');
  });

  it('assume Font Awesome solid quando não há prefixo reconhecido', () => {
    expect(iconeEtiqueta('estrela')).toBe('fas fa-estrela');
  });

  it('remove espaços das bordas antes de normalizar', () => {
    expect(iconeEtiqueta('  bi-star  ')).toBe('bi-star');
    expect(iconeEtiqueta('  estrela  ')).toBe('fas fa-estrela');
  });
});
