import type { PlanoEntregaAcao } from './plano-entrega-acoes.policy';

/**
 * Fonte única das mensagens de confirmação das ações de ciclo de vida do Plano
 * de Entregas (#2498). Consumidas pela Tela Específica (show.page) e pela Tela
 * Geral/listagem (list.page) via {@link mensagemAcao}, evitando divergência de
 * texto e centralizando a regra de dispensa de homologação (RN34/RN35).
 */
const MENSAGENS_ACAO: Record<PlanoEntregaAcao, string> = {
  'editar': '',
  'excluir': 'Ao excluir este Plano de Entregas, ele será removido definitivamente do sistema. Essa ação é irreversível. Deseja confirmar?',
  'enviar-homologacao': 'O Plano de Entregas será encaminhado para apreciação do nível hierárquico superior e não poderá mais ser excluído. Deseja confirmar?',
  'cancelar-homologacao': 'O Plano de Entregas retornará à etapa de planejamento e será necessário novo encaminhamento à apreciação do nível hierárquico superior. Deseja confirmar?',
  // #2498 RN45.
  'homologar': 'O Plano de Entregas passará à fase de execução e ficará disponível para vinculação de Planos de Trabalho. Deseja confirmar?',
  'enviar-avaliacao': 'O Plano de Entregas será encaminhado para avaliação do nível hierárquico superior. Após o envio, não será possível realizar alterações. Deseja confirmar?',
  'cancelar-envio-avaliacao': 'O Plano de Entregas retornará à fase de execução, permitindo a realização de novos ajustes. Será necessário novo encaminhamento para avaliação. Deseja confirmar?',
  'cancelar-avaliacao': 'O Plano de Entregas voltará ao status Aguardando Avaliação. Deseja confirmar?',
  'arquivar': 'Ao arquivar este Plano de Entregas, ele deixará de ser apresentado nas consultas padrão, ficando disponível quando incluída a consulta de Planos de Entregas arquivados. Deseja confirmar?',
  'desarquivar': 'Ao desarquivar este Plano de Entregas, ele voltará a ser apresentado normalmente nas consultas do sistema. Deseja confirmar?',
};

/**
 * #2498 RN34/RN35: quando a Unidade Executora é imediatamente subordinada à
 * Unidade máxima do órgão, o envio dispensa homologação e o plano passa direto
 * para execução. Nesse caso, a confirmação de "Enviar para Homologação" exibe
 * esta mensagem específica no lugar da mensagem padrão de `enviar-homologacao`.
 */
export const MENSAGEM_DISPENSA_HOMOLOGACAO =
  'Este Plano de Entregas está dispensado de homologação, por isso ele passará imediatamente para a fase de execução. Ao confirmar esta ação, o Plano de Entregas não poderá mais ser excluído. Deseja continuar?';

/** Títulos das ações exibidos no modal de confirmação da Tela Geral (listagem). */
export const TITULOS_ACAO: Record<PlanoEntregaAcao, string> = {
  'editar': 'Editar Plano de Entregas',
  'excluir': 'Excluir Plano de Entregas',
  'enviar-homologacao': 'Enviar para Homologação',
  'cancelar-homologacao': 'Cancelar Homologação',
  'homologar': 'Homologar Plano de Entregas',
  'enviar-avaliacao': 'Enviar para Avaliação',
  'cancelar-envio-avaliacao': 'Cancelar Envio para Avaliação',
  'cancelar-avaliacao': 'Cancelar Avaliação',
  'arquivar': 'Arquivar Plano de Entregas',
  'desarquivar': 'Desarquivar Plano de Entregas',
};

/** Contexto que altera a mensagem de uma ação conforme o estado do plano. */
export interface MensagemAcaoContexto {
  /** #2498 RN34: envio dispensa homologação (unidade imediatamente subordinada à unidade máxima). */
  dispensadoHomologacao?: boolean;
}

/**
 * Retorna a mensagem de confirmação de uma ação, aplicando a regra de dispensa
 * de homologação (RN35): quando a ação é `enviar-homologacao` e o plano é
 * dispensado, usa a mensagem de dispensa no lugar da mensagem padrão.
 */
export function mensagemAcao(acao: PlanoEntregaAcao, ctx: MensagemAcaoContexto = {}): string {
  if (acao === 'enviar-homologacao' && ctx.dispensadoHomologacao) {
    return MENSAGEM_DISPENSA_HOMOLOGACAO;
  }
  return MENSAGENS_ACAO[acao];
}
