import { RepeticaoMetaPolicy } from './repeticao-meta.policy';

/**
 * Testes da RepeticaoMetaPolicy — regras puras de Repetição da Meta.
 * Ancorados em RN35-A (data da última repetição) e RN36-43 (cálculo/validação).
 * Escritos a partir das regras, para revelar desacordos.
 */
describe('RepeticaoMetaPolicy', () => {

  // ── RN36: conversão de unidades ─────────────────────────────────────
  describe('RN36 - conversão de unidades', () => {
    it('DIA equivale a 1 dia', () => {
      expect(RepeticaoMetaPolicy.diasPorUnidade('DIA')).toBe(1);
    });
    it('SEMANA equivale a 7 dias', () => {
      expect(RepeticaoMetaPolicy.diasPorUnidade('SEMANA')).toBe(7);
    });
    it('MES equivale a 30 dias', () => {
      expect(RepeticaoMetaPolicy.diasPorUnidade('MES')).toBe(30);
    });
  });

  // ── RN37: períodos inclusivos ───────────────────────────────────────
  describe('RN37 - período inclui data inicial e final', () => {
    it('10 dias corridos (01 a 10) contam como 10 dias', () => {
      const calc = RepeticaoMetaPolicy.calcular('DIA' === 'DIA' ? 5 : 5, 'DIA', new Date(2026, 0, 1), new Date(2026, 0, 10));
      expect(calc?.diasTotais).toBe(10);
    });
  });

  // ── RN40-43: validação da configuração ──────────────────────────────
  describe('RN40-43 - validação da configuração', () => {

    it('config válida - 01/01/2026 a 30/01/2026 com 1+MES (30 dias inclusivos) é VÁLIDO', () => {
      // RN36: MES = 30 dias; RN37: contagem inclusiva (01 a 30/01 = 30 dias).
      const valida = RepeticaoMetaPolicy.isValida(1, 'MES', new Date(2026, 0, 1), new Date(2026, 0, 30));
      expect(valida).toBeTrue();
    });

    it('config válida - 6 repetições mensais em 180 dias (01/01 a 29/06/2026) é VÁLIDO', () => {
      // 6 * 30 = 180 dias; contagem inclusiva → 01/01 + 180 - 1 = 29/06/2026.
      const valida = RepeticaoMetaPolicy.isValida(1, 'MES', new Date(2026, 0, 1), new Date(2026, 5, 29));
      expect(valida).toBeTrue();
    });

    it('RN43 - 01/01/2026 a 30/06/2026 com 4+MES é INVÁLIDO (período residual)', () => {
      const valida = RepeticaoMetaPolicy.isValida(4, 'MES', new Date(2026, 0, 1), new Date(2026, 5, 30));
      expect(valida).toBeFalse();
    });

    it('RN41 - período único maior que o total é INVÁLIDO', () => {
      // 2 meses = 60 dias; entrega de 30 dias
      const valida = RepeticaoMetaPolicy.isValida(2, 'MES', new Date(2026, 0, 1), new Date(2026, 0, 30));
      expect(valida).toBeFalse();
    });

    it('RN37/RN40 - 28 dias com 2+SEMANA é VÁLIDO', () => {
      const valida = RepeticaoMetaPolicy.isValida(2, 'SEMANA', new Date(2026, 0, 1), new Date(2026, 0, 28));
      expect(valida).toBeTrue();
    });

    it('RN37/RN40 - 10 dias com 5+DIA é VÁLIDO', () => {
      const valida = RepeticaoMetaPolicy.isValida(5, 'DIA', new Date(2026, 0, 1), new Date(2026, 0, 10));
      expect(valida).toBeTrue();
    });

    it('valor não positivo é inválido', () => {
      const valida = RepeticaoMetaPolicy.isValida(0, 'MES', new Date(2026, 0, 1), new Date(2026, 5, 30));
      expect(valida).toBeFalse();
    });
  });

  // ── RN35-A: data prevista do fim da última repetição ────────────────
  describe('RN35-A - data prevista do fim da última repetição', () => {

    it('01/01/2026 + 1+MES (30 dias) termina em 30/01/2026', () => {
      const data = RepeticaoMetaPolicy.dataUltimaRepeticaoFormatada(1, 'MES', new Date(2026, 0, 1), new Date(2026, 0, 30));
      expect(data).toBe('30/01/2026');
    });

    it('01/01/2026 + 1+MES em 180 dias termina em 29/06/2026', () => {
      const data = RepeticaoMetaPolicy.dataUltimaRepeticaoFormatada(1, 'MES', new Date(2026, 0, 1), new Date(2026, 5, 29));
      expect(data).toBe('29/06/2026');
    });

    it('01/01/2026 + 5+DIA em 10 dias termina em 10/01/2026', () => {
      const data = RepeticaoMetaPolicy.dataUltimaRepeticaoFormatada(5, 'DIA', new Date(2026, 0, 1), new Date(2026, 0, 10));
      expect(data).toBe('10/01/2026');
    });

    it('retorna null quando configuração é inválida (valor 0)', () => {
      const data = RepeticaoMetaPolicy.dataUltimaRepeticaoFormatada(0, 'MES', new Date(2026, 0, 1), new Date(2026, 5, 30));
      expect(data).toBeNull();
    });
  });
});
