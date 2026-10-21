import { PlanoEntregaAcoesPolicy } from './plano-entrega-acoes.policy';

describe('PlanoEntregaAcoesPolicy.podeIncluirEntrega', () => {
  const STATUS_PERMITIDOS = ['INCLUIDO', 'HOMOLOGANDO', 'ATIVO'];
  const STATUS_BLOQUEADOS = ['CONCLUIDO', 'AVALIADO', 'SUSPENSO', 'CANCELADO'];

  it('permite incluir entrega nos status Rascunho, Aguardando Homologação e Em Execução quando o usuário gere a unidade', () => {
    for (const status of STATUS_PERMITIDOS) {
      expect(PlanoEntregaAcoesPolicy.podeIncluirEntrega(status, true)).toBe(true);
    }
  });

  it('não permite incluir entrega nos demais status, mesmo com gestão', () => {
    for (const status of STATUS_BLOQUEADOS) {
      expect(PlanoEntregaAcoesPolicy.podeIncluirEntrega(status, true)).toBe(false);
    }
  });

  it('não permite incluir entrega quando o usuário não gere a unidade, independentemente do status', () => {
    for (const status of [...STATUS_PERMITIDOS, ...STATUS_BLOQUEADOS]) {
      expect(PlanoEntregaAcoesPolicy.podeIncluirEntrega(status, false)).toBe(false);
    }
  });
});
