/**
 * Regras de habilitação das ações de ciclo de vida do Plano de Entregas na
 * Tela Específica (#2498). Decide quais ações são aplicáveis a partir
 * do status e da marcação de arquivamento. Stateless (guia de arquitetura §3).
 *
 * Status persistidos: INCLUIDO (Rascunho), HOMOLOGANDO (Aguardando Homologação),
 * ATIVO (Em Execução), CONCLUIDO (Aguardando Avaliação), AVALIADO.
 */
export type PlanoEntregaAcao =
  | 'editar'
  | 'excluir'
  | 'enviar-homologacao'
  | 'cancelar-homologacao'
  | 'homologar'
  | 'enviar-avaliacao'
  | 'cancelar-envio-avaliacao'
  | 'cancelar-avaliacao'
  | 'arquivar'
  | 'desarquivar';

export class PlanoEntregaAcoesPolicy {
  /** RN14/RN16: edição por quem gere a unidade, em Rascunho ou Em Execução. */
  static podeEditar(status: string, podeGerir: boolean): boolean {
    return podeGerir && (status === 'INCLUIDO' || status === 'ATIVO');
  }

  /** RN24/RN26: exclusão por quem gere a unidade, apenas em Rascunho. */
  static podeExcluir(status: string, podeGerir: boolean): boolean {
    return podeGerir && status === 'INCLUIDO';
  }

  /**
   * RN25: definir contribuições — chefia recursiva ou participante da unidade
   * (permissoes.pode_definir_contribuicoes), apenas em Rascunho (INCLUIDO) ou
   * Em execução (ATIVO). Oculta nos demais status.
   */
  static podeDefinirContribuicoes(status: string, podeDefinirContribuicoes: boolean): boolean {
    return podeDefinirContribuicoes && (status === 'INCLUIDO' || status === 'ATIVO');
  }

  /**
   * RN10: inclusão de Entrega por quem gere a unidade (chefia titular/substituta/
   * delegado, de forma recursiva), restrita aos status em que o planejamento ainda
   * pode receber entregas: Rascunho (INCLUIDO), Aguardando Homologação (HOMOLOGANDO)
   * e Em Execução (ATIVO). Oculta nos demais (Aguardando Avaliação, Avaliado,
   * Suspenso, Cancelado) e para quem não tem gestão.
   */
  static podeIncluirEntrega(status: string, podeGerir: boolean): boolean {
    const statusPermitido = status === 'INCLUIDO' || status === 'HOMOLOGANDO' || status === 'ATIVO';
    return podeGerir && statusPermitido;
  }

  /** RN29/RN31: enviar para homologação por chefia da unidade, apenas em Rascunho. */
  static podeEnviarHomologacao(status: string, podeGerir: boolean): boolean {
    return podeGerir && status === 'INCLUIDO';
  }

  /** RN37/RN39: cancelar envio por chefia da unidade, em Aguardando Homologação. */
  static podeCancelarHomologacao(status: string, podeGerir: boolean): boolean {
    return podeGerir && status === 'HOMOLOGANDO';
  }

  /** RN42/RN44: homologar por chefia de unidade superior, em Aguardando Homologação. */
  static podeHomologar(status: string, podeHomologarAvaliar: boolean): boolean {
    return podeHomologarAvaliar && status === 'HOMOLOGANDO';
  }

  /** #2461 RN64: avaliar por chefia de unidade superior, em Aguardando Avaliação. */
  static podeAvaliar(status: string, podeHomologarAvaliar: boolean): boolean {
    return podeHomologarAvaliar && status === 'CONCLUIDO';
  }

  /** RN47/RN49: enviar para avaliação por chefia da unidade, em Em Execução. */
  static podeEnviarAvaliacao(status: string, podeGerir: boolean): boolean {
    return podeGerir && status === 'ATIVO';
  }

  /** RN52/RN54: cancelar envio por chefia da unidade, em Aguardando Avaliação. */
  static podeCancelarEnvioAvaliacao(status: string, podeGerir: boolean): boolean {
    return podeGerir && status === 'CONCLUIDO';
  }

  /** #2498 RN63/RN65: cancelar avaliação pelo Administrador Master, apenas em Avaliado. */
  static podeCancelarAvaliacao(status: string, podeCancelarAvaliacao: boolean): boolean {
    return podeCancelarAvaliacao && status === 'AVALIADO';
  }

  /** RN69/RN71: arquivar por quem gere a unidade, apenas Avaliado e não arquivado. */
  static podeArquivar(status: string, arquivado: boolean, podeGerir: boolean): boolean {
    return podeGerir && status === 'AVALIADO' && !arquivado;
  }

  /** RN75/RN77: desarquivar por quem gere a unidade, apenas quando arquivado. */
  static podeDesarquivar(arquivado: boolean, podeGerir: boolean): boolean {
    return podeGerir && arquivado;
  }
}
