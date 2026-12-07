import { formatNumber } from '@angular/common';
import { TipoMeta } from '../infra/plano-entrega-api.client';

// Mesma precisão do back-end (RegraValorRegistroExecucao::CASAS_DECIMAIS).
const CASAS_DECIMAIS = 2;

export function rotuloRealizadoPeriodo(tipoMeta: TipoMeta): string {
  return tipoMeta === 'PORCENTAGEM'
    ? 'Percentual realizado no período'
    : 'Quantidade realizada no período';
}

export function rotuloAcumulado(tipoMeta: TipoMeta): string {
  return tipoMeta === 'PORCENTAGEM'
    ? 'Percentual acumulado nesta entrega'
    : 'Quantidade acumulada nesta entrega';
}

/** Valor de Registro de Execução para exibição: até duas casas e " %" em meta percentual. */
export function formatarValorRegistro(valor: number, tipoMeta: TipoMeta, locale: string): string {
  const numero = formatNumber(valor, locale, `1.0-${CASAS_DECIMAIS}`);
  return tipoMeta === 'PORCENTAGEM' ? `${numero} %` : numero;
}

function arredondar(valor: number): number {
  return Math.round(valor * 10 ** CASAS_DECIMAIS) / 10 ** CASAS_DECIMAIS;
}

export interface PreCalculoRegistro {
  realizado_periodo: number | null;
  acumulado: number | null;
}

/** Deriva o campo não informado a partir do acumulado anterior (prévia; o servidor recalcula). */
export function preCalcularRegistro(
  entrada: { realizado_periodo?: number | null; acumulado?: number | null },
  acumuladoAnterior: number,
): PreCalculoRegistro {
  const campo = typeof entrada.realizado_periodo === 'number' ? 'realizado_periodo' : 'acumulado';

  if (campo === 'realizado_periodo') {
    const realizado = arredondar(entrada.realizado_periodo as number);
    return { realizado_periodo: realizado, acumulado: arredondar(acumuladoAnterior + realizado) };
  }

  const acumulado = arredondar(entrada.acumulado as number);
  return { realizado_periodo: arredondar(acumulado - acumuladoAnterior), acumulado };
}
