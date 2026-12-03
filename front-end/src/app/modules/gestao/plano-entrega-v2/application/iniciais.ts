/**
 * Helper de iniciais de nome para exibição em avatares.
 */
export class Iniciais {
  /**
   * Deriva as iniciais de um nome.
   *
   * - Nome com uma única palavra: usa as duas primeiras letras (ex.: "Maria" => "MA").
   * - Nome composto: usa a primeira letra do primeiro e do último sobrenome
   *   (ex.: "João da Silva" => "JS").
   */
  static iniciais(nome: string): string {
    const partes = (nome || '').trim().split(/\s+/);
    if (partes.length === 1) {
      return partes[0].substring(0, 2).toUpperCase();
    }
    return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
  }
}

/** Atalho funcional para {@link Iniciais.iniciais}. */
export function iniciais(nome: string): string {
  return Iniciais.iniciais(nome);
}
