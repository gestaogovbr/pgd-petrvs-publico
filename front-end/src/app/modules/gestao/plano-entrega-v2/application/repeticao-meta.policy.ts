import { RepeticaoUnidade } from '../infra/plano-entrega-api.client';

/**
 * Regras puras de negócio da Repetição da Meta (RN35-A, RN36-43).
 *
 * Stateless por definição (guia de arquitetura §3 - policy). Concentra o cálculo
 * dos períodos de repetição para que a UI apenas o consuma.
 *
 * Conversão de unidades (RN36): DIA=1, SEMANA=7, MES=30 dias.
 * Cada período inclui data inicial e final (RN37).
 */

export interface CalculoRepeticao {
  /** Total de dias do período da entrega (inclusivo). */
  diasTotais: number;
  /** Dias em cada período de repetição. */
  diasPorPeriodo: number;
  /** Quantidade de períodos completos. */
  numeroPeriodos: number;
  /** Dias residuais que não formam um período completo. */
  resto: number;
  /** Data prevista para o fim da última repetição (Date local). */
  dataFimUltima: Date;
}

const DIAS_POR_UNIDADE: Record<RepeticaoUnidade, number> = {
  DIA: 1,
  SEMANA: 7,
  MES: 30,
};

const MILISSEGUNDOS_POR_DIA = 1000 * 60 * 60 * 24;

export class RepeticaoMetaPolicy {
  /**
   * RN36: retorna a quantidade de dias equivalente a uma unidade de repetição.
   */
  static diasPorUnidade(unidade: RepeticaoUnidade): number {
    return DIAS_POR_UNIDADE[unidade];
  }

  /**
   * Calcula os períodos de repetição. Retorna null quando a configuração está
   * incompleta ou inválida (valor não positivo, período total não positivo).
   */
  static calcular(
    valor: number,
    unidade: RepeticaoUnidade,
    dataInicio: Date,
    dataFim: Date,
  ): CalculoRepeticao | null {
    if (valor <= 0) return null;

    const inicio = this.normalizarData(dataInicio);
    const fim = this.normalizarData(dataFim);

    const diasPorPeriodo = valor * this.diasPorUnidade(unidade);
    const diasTotais = Math.floor((fim.getTime() - inicio.getTime()) / MILISSEGUNDOS_POR_DIA) + 1;

    if (diasTotais <= 0 || diasPorPeriodo <= 0) return null;

    const numeroPeriodos = Math.floor(diasTotais / diasPorPeriodo);
    const resto = diasTotais % diasPorPeriodo;

    const dataFimUltima = new Date(inicio);
    dataFimUltima.setDate(dataFimUltima.getDate() + numeroPeriodos * diasPorPeriodo - 1);

    return { diasTotais, diasPorPeriodo, numeroPeriodos, resto, dataFimUltima };
  }

  /**
   * RN40-43: indica se a configuração é válida (última repetição coincide com o
   * fim da entrega — sem período residual e sem período maior que o total).
   */
  static isValida(
    valor: number,
    unidade: RepeticaoUnidade,
    dataInicio: Date,
    dataFim: Date,
  ): boolean {
    const calc = this.calcular(valor, unidade, dataInicio, dataFim);
    if (!calc) return false;
    if (calc.diasPorPeriodo > calc.diasTotais) return false;
    return calc.resto === 0;
  }

  /**
   * RN35-A: data prevista para o fim da última repetição, formatada DD/MM/AAAA.
   * Retorna null quando a configuração é inválida/incompleta.
   */
  static dataUltimaRepeticaoFormatada(
    valor: number,
    unidade: RepeticaoUnidade,
    dataInicio: Date,
    dataFim: Date,
  ): string | null {
    const calc = this.calcular(valor, unidade, dataInicio, dataFim);
    if (!calc) return null;
    return this.formatarBR(calc.dataFimUltima);
  }

  private static normalizarData(data: Date): Date {
    return new Date(data.getFullYear(), data.getMonth(), data.getDate());
  }

  private static formatarBR(data: Date): string {
    return data.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' });
  }
}
