/**
 * Regras puras do percentual digitado numa célula do modal "Definir
 * Contribuições dos Participantes" (#2461, RN12/RN14, #2494).
 *
 * Aceita apenas número não negativo, com vírgula ou ponto como separador
 * decimal, até 2 casas decimais e no máximo 9999,99 (limite da coluna
 * decimal(6,2), também validado no back-end). Notação científica, hexadecimal,
 * sinais, letras e símbolos são inválidos.
 */

export type EstadoPercentual = 'vazio' | 'valido' | 'invalido';

export interface PercentualInterpretado {
  estado: EstadoPercentual;
  /** Valor numérico; 0 quando vazio ou inválido. */
  numero: number;
}

/** Até 4 dígitos inteiros (máx. 9999) e, opcionalmente, 1 ou 2 casas decimais. */
const FORMATO_PERCENTUAL = /^\d{1,4}([.,]\d{1,2})?$/;

export class ContribuicaoPercentualPolicy {
  static interpretar(valor: string | null | undefined): PercentualInterpretado {
    const texto = (valor ?? '').trim();
    if (texto === '') {
      return { estado: 'vazio', numero: 0 };
    }
    if (!FORMATO_PERCENTUAL.test(texto)) {
      return { estado: 'invalido', numero: 0 };
    }
    return { estado: 'valido', numero: Number(texto.replace(',', '.')) };
  }

  static invalido(valor: string | null | undefined): boolean {
    return this.interpretar(valor).estado === 'invalido';
  }
}
