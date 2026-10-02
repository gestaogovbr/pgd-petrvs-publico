import { LookupTreeNode } from 'src/app/services/lookup.service';
import { AcompanhamentoGrupo } from './types';

export function gruposParaTree(grupos: AcompanhamentoGrupo[]): LookupTreeNode<AcompanhamentoGrupo>[] {
  return grupos.map((grupo) => ({
    key: grupo.id,
    label: grupo.nome,
    data: grupo,
    expanded: true,
    selectable: grupo.entregas.length > 0,
    leaf: grupo.children.length === 0,
    children: gruposParaTree(grupo.children),
  }));
}

export function unidadesParaTree(
  unidades: { id: string; nome: string }[],
): LookupTreeNode[] {
  return unidades.map((unidade) => ({
    key: unidade.id,
    label: unidade.nome,
    leaf: true,
    selectable: true,
    data: { id: unidade.id, nome: unidade.nome },
  }));
}

export function encontrarNo(
  nodes: LookupTreeNode[],
  key: string,
): LookupTreeNode | null {
  for (const node of nodes) {
    if (node.key === key) {
      return node;
    }
    const filho = encontrarNo(node.children ?? [], key);
    if (filho) {
      return filho;
    }
  }
  return null;
}
