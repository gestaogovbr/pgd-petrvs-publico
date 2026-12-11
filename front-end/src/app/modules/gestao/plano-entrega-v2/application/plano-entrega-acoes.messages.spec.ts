import { mensagemAcao, MENSAGEM_DISPENSA_HOMOLOGACAO, TITULOS_ACAO } from './plano-entrega-acoes.messages';
import { PlanoEntregaAcao } from './plano-entrega-acoes.policy';

/**
 * Garante que a mensagem de confirmação de cada ação do PE v2 (#2498) vem de uma
 * fonte única, incluindo a regra de dispensa de homologação (RN35) embutida na
 * função, consumida igualmente por show.page e list.page.
 */
describe('plano-entrega-acoes.messages', () => {

  const acoes: PlanoEntregaAcao[] = [
    'editar',
    'excluir',
    'enviar-homologacao',
    'cancelar-homologacao',
    'homologar',
    'enviar-avaliacao',
    'cancelar-envio-avaliacao',
    'cancelar-avaliacao',
    'arquivar',
    'desarquivar',
  ];

  it('retorna mensagem para toda ação (exceto editar, que não confirma)', () => {
    acoes
      .filter(a => a !== 'editar')
      .forEach(acao => expect(mensagemAcao(acao).length).toBeGreaterThan(0));
  });

  it('define título para toda ação', () => {
    acoes.forEach(acao => expect(TITULOS_ACAO[acao].length).toBeGreaterThan(0));
  });

  // RN45: texto exato da confirmação de homologação.
  it('RN45 - mensagem de homologar é o texto da regra', () => {
    expect(mensagemAcao('homologar')).toBe(
      'O Plano de Entregas passará à fase de execução e ficará disponível para vinculação de Planos de Trabalho. Deseja confirmar?',
    );
  });

  describe('RN34/RN35 - dispensa de homologação', () => {
    it('usa a mensagem de dispensa quando enviar-homologacao e dispensado', () => {
      expect(mensagemAcao('enviar-homologacao', { dispensadoHomologacao: true }))
        .toBe(MENSAGEM_DISPENSA_HOMOLOGACAO);
    });

    it('usa a mensagem padrão quando enviar-homologacao e NÃO dispensado', () => {
      const padrao = mensagemAcao('enviar-homologacao');
      expect(padrao).not.toBe(MENSAGEM_DISPENSA_HOMOLOGACAO);
      expect(padrao).toContain('apreciação do nível hierárquico superior');
    });

    it('ignora o contexto de dispensa para ações diferentes de enviar-homologacao', () => {
      expect(mensagemAcao('homologar', { dispensadoHomologacao: true }))
        .not.toBe(MENSAGEM_DISPENSA_HOMOLOGACAO);
    });
  });

  it('mensagens de arquivar/desarquivar refletem consultas (não "listagem")', () => {
    expect(mensagemAcao('arquivar')).toContain('consultas padrão');
    expect(mensagemAcao('desarquivar')).toContain('consultas do sistema');
  });
});
