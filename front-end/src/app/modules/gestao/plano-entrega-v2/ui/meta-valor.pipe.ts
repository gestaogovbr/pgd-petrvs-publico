import { Pipe, PipeTransform, inject, LOCALE_ID } from '@angular/core';
import { formatNumber } from '@angular/common';
import { TipoMeta } from '../infra/plano-entrega-api.client';

/**
 * Formata um valor de meta/progresso/valor atingido com até uma casa decimal e,
 * quando o tipo de meta for PORCENTAGEM, anexa o símbolo " %" (RN24-B).
 *
 * Uso: `{{ valor | metaValor:tipoMeta }}`
 *
 * Puro (memoizável), adequado para uso em listas (`@for`).
 */
@Pipe({
  name: 'metaValor',
  standalone: true,
})
export class MetaValorPipe implements PipeTransform {
  private readonly locale = inject(LOCALE_ID);

  transform(valor: number | null | undefined, tipoMeta: TipoMeta | null | undefined): string {
    if (valor === null || valor === undefined) return '';

    const formatado = formatNumber(valor, this.locale, '1.0-1');

    // Espaço não-quebrável (NBSP) entre o número e o símbolo para evitar quebra de linha.
    return tipoMeta === 'PORCENTAGEM' ? `${formatado}\u00A0%` : formatado;
  }
}
