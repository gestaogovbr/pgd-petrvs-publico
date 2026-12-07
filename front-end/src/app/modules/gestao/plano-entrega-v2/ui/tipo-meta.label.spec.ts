import { TIPO_META_LABELS, tipoMetaLabel } from './tipo-meta.label';

describe('tipoMetaLabel', () => {
  it('mapeia QUANTIDADE para Quantitativa', () => {
    expect(TIPO_META_LABELS.QUANTIDADE).toBe('Quantitativa');
    expect(tipoMetaLabel('QUANTIDADE')).toBe('Quantitativa');
  });

  it('mapeia PORCENTAGEM para Percentual', () => {
    expect(TIPO_META_LABELS.PORCENTAGEM).toBe('Percentual');
    expect(tipoMetaLabel('PORCENTAGEM')).toBe('Percentual');
  });

  it('devolve "-" quando o tipo é nulo ou undefined', () => {
    expect(tipoMetaLabel(null)).toBe('-');
    expect(tipoMetaLabel(undefined)).toBe('-');
  });
});
