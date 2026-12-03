import { TipoMeta } from '../infra/plano-entrega-api.client';

/**
 * Rótulos do Tipo de Meta (RN24-A) — fonte única usada pela Tela da Entrega,
 * pelo select do modal de Dados e pelo cabeçalho padrão dos modais.
 */
export const TIPO_META_LABELS: Record<TipoMeta, string> = {
  QUANTIDADE: 'Quantitativa',
  PORCENTAGEM: 'Percentual',
};

/**
 * Rótulo do tipo de meta; devolve '-' quando o tipo é nulo/undefined.
 */
export function tipoMetaLabel(tipo: TipoMeta | null | undefined): string {
  return tipo ? TIPO_META_LABELS[tipo] ?? tipo : '-';
}
