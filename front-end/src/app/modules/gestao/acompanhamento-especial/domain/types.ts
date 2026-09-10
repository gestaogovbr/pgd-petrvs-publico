export const ACOMPANHAMENTO_MENSAGEM_INFORMATIVA =
  'Para acompanhar uma Entrega nesta tela, marque-a na Tela Específica do Plano de Entregas. O Acompanhamento Especial é individual e as Entregas marcadas por você não são visualizadas pelos demais usuários.';

export const ACOMPANHAMENTO_MENSAGEM_SEM_DADOS = 'Sem dados para exibir.';

export const ACOMPANHAMENTO_CONFIRMAR_REMOCAO =
  'Deseja remover esta Entrega do Acompanhamento Especial?';

export const ACOMPANHAMENTO_TOOLTIP_CATEGORIA =
  'Classifique as Entregas em Acompanhamento Especial para facilitar sua gestão. As categorias são de uso exclusivo de cada usuário.';

export const ACOMPANHAMENTO_CATEGORIA_DUPLICADA = 'Já existe uma categoria com esse nome.';

export const ACOMPANHAMENTO_SELECIONE = 'Selecione...';

export const ACOMPANHAMENTO_SEM_CATEGORIA = 'Sem categoria';

export const ACOMPANHAMENTO_CRIAR_CATEGORIA = 'Criar nova categoria';

export const ACOMPANHAMENTO_SITUACOES = ['Incluída', 'Em andamento', 'Finalizada'] as const;

export const NOME_CATEGORIA_MAX = 100;

export type AgrupamentoEspecial = 'unidade' | 'categoria';

export interface CategoriaTematica {
  id: string;
  nome: string;
  cor: string;
}

export interface EtiquetaEntrega {
  key?: string;
  value?: string;
  color?: string;
  icon?: string;
}

export interface AcompanhamentoEntregaRow {
  id: string;
  entregaNome: string;
  unidade_id: string;
  unidadeNome: string;
  unidadeSigla?: string;
  demandanteHierarquia: string;
  destinatario: string;
  etiquetas: EtiquetaEntrega[];
  data_inicio: string | null;
  data_fim: string | null;
  meta_planejado: string;
  meta_alcancado: string;
  meta_tipo: string;
  situacao: string;
  plano_id: string;
  plano_numero: string;
  plano_nome: string;
  plano_rotulo: string;
  categoria_id: string | null;
  categoria_nome: string | null;
  categoria_cor: string | null;
}

export interface AcompanhamentoGrupo {
  id: string;
  nome: string;
  tipo: AgrupamentoEspecial;
  cor: string | null;
  entregas: AcompanhamentoEntregaRow[];
  children: AcompanhamentoGrupo[];
}

export interface FiltroUnidade {
  id: string;
  nome: string;
}

export interface AcompanhamentoIndexResult {
  agrupamento: AgrupamentoEspecial;
  grupos: AcompanhamentoGrupo[];
  filtros: {
    unidades: FiltroUnidade[];
    categorias: CategoriaTematica[];
  };
  categorias: CategoriaTematica[];
  totalEntregas: number;
}

export interface AcompanhamentoIndexParams {
  agrupamento?: AgrupamentoEspecial;
  unidade_id?: string | null;
  categoria_id?: string | null;
  order_by?: string;
  order_dir?: 'asc' | 'desc';
  filters?: Partial<Record<AcompanhamentoSortColumn, string>>;
}

export type AcompanhamentoSortColumn =
  | 'entregaNome'
  | 'demandanteHierarquia'
  | 'destinatario'
  | 'data_inicio'
  | 'data_fim'
  | 'meta_planejado'
  | 'meta_alcancado'
  | 'situacao'
  | 'plano_rotulo'
  | 'categoria_nome';
