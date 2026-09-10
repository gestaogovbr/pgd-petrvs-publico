import { AcompanhamentoEntregaRow, AcompanhamentoGrupo, AcompanhamentoSortColumn } from './types';

export function filtrarEOrdenarGrupos(
  grupos: AcompanhamentoGrupo[],
  filters: Partial<Record<AcompanhamentoSortColumn, string>>,
  orderBy: AcompanhamentoSortColumn,
  orderDir: 'asc' | 'desc',
): AcompanhamentoGrupo[] {
  return grupos
    .map((grupo) => {
      const entregas = ordenarLinhas(
        (grupo.entregas ?? []).filter((row) => linhaCorresponde(row, filters)),
        orderBy,
        orderDir,
      );
      const children = filtrarEOrdenarGrupos(grupo.children ?? [], filters, orderBy, orderDir);
      return { ...grupo, entregas, children };
    })
    .filter((grupo) => grupo.entregas.length > 0 || grupo.children.length > 0);
}

export function linhaCorresponde(
  row: AcompanhamentoEntregaRow,
  filters: Partial<Record<AcompanhamentoSortColumn, string>>,
): boolean {
  for (const [column, raw] of Object.entries(filters)) {
    const termo = (raw ?? '').trim().toLowerCase();
    if (!termo) continue;
    const valor = textoColuna(row, column as AcompanhamentoSortColumn);
    const bate =
      column === 'situacao' || column === 'categoria_nome'
        ? valor === termo
        : column === 'entregaNome'
          ? likeEsquerdaEDireita(valor, termo)
          : valor.includes(termo);
    if (!bate) {
      return false;
    }
  }
  return true;
}

export function textoColuna(row: AcompanhamentoEntregaRow, column: AcompanhamentoSortColumn): string {
  switch (column) {
    case 'entregaNome':
      return normalizar(row.entregaNome);
    case 'demandanteHierarquia':
      return normalizar(row.demandanteHierarquia);
    case 'destinatario':
      return normalizar(row.destinatario);
    case 'data_inicio':
      return textoData(row.data_inicio);
    case 'data_fim':
      return textoData(row.data_fim);
    case 'meta_planejado':
      return `${normalizar(row.meta_planejado)} ${normalizar(row.meta_alcancado)}`;
    case 'meta_alcancado':
      return normalizar(row.meta_alcancado);
    case 'situacao':
      return normalizar(row.situacao);
    case 'plano_rotulo':
      return `${normalizar(row.plano_rotulo)} ${normalizar(row.plano_numero)} ${normalizar(row.plano_nome)}`;
    case 'categoria_nome':
      return normalizar(row.categoria_nome) || 'sem categoria';
    default:
      return '';
  }
}

function ordenarLinhas(
  rows: AcompanhamentoEntregaRow[],
  orderBy: AcompanhamentoSortColumn,
  orderDir: 'asc' | 'desc',
): AcompanhamentoEntregaRow[] {
  const copy = [...rows];
  copy.sort((a, b) => {
    const cmp = textoColuna(a, orderBy).localeCompare(textoColuna(b, orderBy), 'pt-BR', {
      numeric: true,
      sensitivity: 'base',
    });
    return orderDir === 'desc' ? -cmp : cmp;
  });
  return copy;
}

function textoData(valor: string | null | undefined): string {
  if (!valor) return '';
  const iso = String(valor);
  const exibicao = formatarDataExibicao(iso);
  return `${exibicao} ${iso}`.toLowerCase();
}

export function formatarDataExibicao(valor: string | null | undefined): string {
  if (!valor) return '';
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(valor));
  if (!match) return String(valor);
  return `${match[3]}/${match[2]}/${match[1]}`;
}

function likeEsquerdaEDireita(valor: string, termo: string): boolean {
  const haystack = prepararLike(valor);
  const padrao = '%' + prepararLike(termo).replace(/ /g, '%') + '%';
  return aplicarLike(haystack, padrao);
}

function aplicarLike(texto: string, padrao: string): boolean {
  let regex = '^';
  for (const caractere of padrao) {
    if (caractere === '%') {
      regex += '.*';
    } else if (caractere === '_') {
      regex += '.';
    } else {
      regex += caractere.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }
  }
  regex += '$';
  return new RegExp(regex).test(texto);
}

function prepararLike(valor: string): string {
  return valor
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase();
}

function normalizar(valor: string | number | null | undefined): string {
  return String(valor ?? '').toLowerCase();
}
