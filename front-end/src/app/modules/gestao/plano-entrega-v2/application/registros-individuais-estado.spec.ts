import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import {
  REGISTROS_INDIVIDUAIS_KEY_PREFIX,
  RegistrosIndividuaisEstado,
  carregarRegistrosIndividuaisEstado,
  limparRegistrosIndividuaisEstado,
  registrosIndividuaisStorageKey,
  salvarRegistrosIndividuaisEstado,
} from './registros-individuais-estado';

/**
 * #2676 — Estado persistível da modal de Registros Individuais.
 *
 * Cobre a montagem da chave escopada e o round-trip save/load/clear usando um
 * FilterStorageService real sobre um mock de localStorage.
 */
describe('registros-individuais-estado (#2676)', () => {
  let storage: FilterStorageService;
  let store: Record<string, string>;

  const estado = (over: Partial<RegistrosIndividuaisEstado> = {}): RegistrosIndividuaisEstado => ({
    aberto: true,
    participanteId: 'user-9',
    periodoInicio: new Date(2025, 0, 1),
    periodoFim: new Date(2025, 11, 31),
    ...over,
  });

  beforeEach(() => {
    store = {};
    spyOn(localStorage, 'setItem').and.callFake((key: string, value: string) => {
      store[key] = value;
    });
    spyOn(localStorage, 'getItem').and.callFake((key: string) => store[key] ?? null);
    spyOn(localStorage, 'removeItem').and.callFake((key: string) => {
      delete store[key];
    });

    storage = new FilterStorageService();
  });

  describe('registrosIndividuaisStorageKey', () => {
    it('inclui usuário, plano de entregas e entrega quando há userId', () => {
      const key = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-1');
      expect(key).toBe(`${REGISTROS_INDIVIDUAIS_KEY_PREFIX}:pe-1:entrega-1:user-1`);
    });

    it('degrada o escopo sem usuário (userId ausente)', () => {
      expect(registrosIndividuaisStorageKey(undefined, 'pe-1', 'entrega-1')).toBe(
        `${REGISTROS_INDIVIDUAIS_KEY_PREFIX}:pe-1:entrega-1`,
      );
      expect(registrosIndividuaisStorageKey(null, 'pe-1', 'entrega-1')).toBe(
        `${REGISTROS_INDIVIDUAIS_KEY_PREFIX}:pe-1:entrega-1`,
      );
    });

    it('escopa por entrega: chaves de entregas distintas não colidem', () => {
      const a = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-1');
      const b = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-2');
      expect(a).not.toBe(b);
    });
  });

  describe('round-trip save/load/clear', () => {
    it('recarrega exatamente os mesmos filtros + flag que foram salvos', () => {
      const key = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-1');

      salvarRegistrosIndividuaisEstado(storage, key, estado());
      const lido = carregarRegistrosIndividuaisEstado(storage, key);

      expect(lido).toEqual(estado());
      expect(lido?.periodoInicio).toEqual(new Date(2025, 0, 1));
      expect(lido?.periodoFim).toEqual(new Date(2025, 11, 31));
      expect(lido?.aberto).toBeTrue();
    });

    it('clear remove o estado persistido', () => {
      const key = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-1');
      salvarRegistrosIndividuaisEstado(storage, key, estado());

      limparRegistrosIndividuaisEstado(storage, key);

      expect(carregarRegistrosIndividuaisEstado(storage, key)).toBeNull();
      expect(store[key]).toBeUndefined();
    });

    it('load devolve null quando não há estado', () => {
      const key = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-1');
      expect(carregarRegistrosIndividuaisEstado(storage, key)).toBeNull();
    });

    it('normaliza conteúdo inválido/parcial para um estado seguro', () => {
      const key = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-1');
      store[key] = JSON.stringify({ aberto: 'sim', participanteId: 42 });

      const lido = carregarRegistrosIndividuaisEstado(storage, key);

      expect(lido).toEqual({ aberto: false, participanteId: '', periodoInicio: null, periodoFim: null });
    });

    it('não abre a modal quando o flag salvo é false', () => {
      const key = registrosIndividuaisStorageKey('user-1', 'pe-1', 'entrega-1');
      salvarRegistrosIndividuaisEstado(storage, key, estado({ aberto: false }));

      expect(carregarRegistrosIndividuaisEstado(storage, key)?.aberto).toBeFalse();
    });
  });
});
