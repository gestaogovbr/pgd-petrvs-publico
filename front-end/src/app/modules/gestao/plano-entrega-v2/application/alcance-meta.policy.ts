/**
 * Cálculo puro do Alcance da Meta (RN26-28).
 *
 * Alcance da Meta = (Valor Atingido ÷ Meta) × 100.
 * Pode ultrapassar 100% quando o Valor Atingido superar a Meta (RN28).
 * Retorna 0 quando a Meta é menor ou igual a zero.
 */
export class AlcanceMetaPolicy {
  private static readonly PERCENTUAL_BASE = 100;

  static calcular(valorAtingido: number, meta: number): number {
    if (!Number.isFinite(valorAtingido) || !Number.isFinite(meta) || meta <= 0) {
      return 0;
    }

    return Math.round((valorAtingido / meta) * this.PERCENTUAL_BASE * 10) / 10;
  }
}
