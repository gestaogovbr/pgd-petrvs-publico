import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';

/**
 * #2676 — Estado persistível da Modal "Consolidação dos Registros de Execução
 * Individuais" do Plano de Entregas v2.
 *
 * A modal vive dentro da tela da Entrega (`entrega.page`), que é recriada a cada
 * navegação. Para que, ao navegar para a tela do PT (hiperlink) e voltar
 * (`history.back()`), a modal seja reaberta com os filtros preservados, o estado
 * é gravado em `localStorage` via {@link FilterStorageService} — o mesmo mecanismo
 * já usado pelos filtros do Plano de Trabalho v2 (`list.page.ts`).
 *
 * A chave é escopada por usuário + Plano de Entregas + Entrega, de modo que o
 * estado de uma entrega nunca vaze para outra (ou para outro usuário).
 *
 * As datas são `Date | null` (e não string `YYYY-MM-DD`): é o tipo canônico dos
 * `br-datetime-picker` e o valor gravado nos controls do form reativo. A
 * serialização em `localStorage` converte para string ISO (JSON) e o
 * carregamento reconstrói a `Date` — ver {@link carregarRegistrosIndividuaisEstado}.
 */
export interface RegistrosIndividuaisEstado {
  /** Indica que a modal deve ser reaberta ao (re)carregar a tela da Entrega. */
  aberto: boolean;
  /** Filtro de participante aplicado na modal (`''` = todos). */
  participanteId: string;
  /** Filtro de período (início) do Plano de Trabalho (`null` = sem filtro). */
  periodoInicio: Date | null;
  /** Filtro de período (fim) do Plano de Trabalho (`null` = sem filtro). */
  periodoFim: Date | null;
}

/** Prefixo-base da chave; o escopo (usuário/PE/entrega) é acrescentado por {@link registrosIndividuaisStorageKey}. */
export const REGISTROS_INDIVIDUAIS_KEY_PREFIX = 'plano-entrega-v2:registros-individuais';

/**
 * Monta a chave de persistência do estado da modal, escopada por usuário,
 * Plano de Entregas e Entrega.
 *
 * Sem `userId` (usuário ainda não carregado), a chave é degradada para um escopo
 * sem usuário — mesmo comportamento adotado por `list.page.ts` do PT.
 * Centralizar a montagem evita divergência entre a página (que reabre a modal) e
 * a própria modal (que grava/limpa o estado).
 */
export function registrosIndividuaisStorageKey(
  userId: string | undefined | null,
  planoEntregaId: string,
  entregaId: string,
): string {
  const base = `${REGISTROS_INDIVIDUAIS_KEY_PREFIX}:${planoEntregaId}:${entregaId}`;
  return userId ? `${base}:${userId}` : base;
}

/** Grava o estado da modal (a gravação é tolerante a `localStorage` indisponível). */
export function salvarRegistrosIndividuaisEstado(
  storage: FilterStorageService,
  key: string,
  estado: RegistrosIndividuaisEstado,
): void {
  storage.save(key, estado);
}

/**
 * Lê o estado persistido da modal. Retorna `null` quando não há estado ou quando
 * o conteúdo é inválido/ilegível — nesse caso o chamador segue o fluxo padrão
 * (modal fechada / filtros resetados).
 */
export function carregarRegistrosIndividuaisEstado(
  storage: FilterStorageService,
  key: string,
): RegistrosIndividuaisEstado | null {
  // O estado é serializado em JSON (`FilterStorageService.save`), então uma
  // `Date` persistida volta como string ISO. `StoredFilters` descreve esse
  // formato de armazenamento, distinto do `RegistrosIndividuaisEstado` (em
  // memória, já com `Date`).
  type StoredFilters = {
    aberto: boolean;
    participanteId: string;
    periodoInicio: string | null;
    periodoFim: string | null;
  };
  const estado = storage.load<Partial<StoredFilters>>(key);
  if (!estado || typeof estado !== 'object') return null;

  return {
    aberto: estado.aberto === true,
    participanteId: typeof estado.participanteId === 'string' ? estado.participanteId : '',
    periodoInicio: paraDatePersistida(estado.periodoInicio),
    periodoFim: paraDatePersistida(estado.periodoFim),
  };
}

/**
 * Reconstrói a `Date` de um valor persistido (string ISO ou `null`), descartando
 * conteúdo inválido/ilegível como `null` — o filtro fica "sem data" em vez de
 * propagar um `Invalid Date` para o picker e para a API.
 */
function paraDatePersistida(valor: unknown): Date | null {
  if (typeof valor !== 'string' || valor === '') return null;
  const data = new Date(valor);
  return Number.isNaN(data.getTime()) ? null : data;
}

/** Remove o estado persistido (fechamento explícito da modal). */
export function limparRegistrosIndividuaisEstado(storage: FilterStorageService, key: string): void {
  storage.clear(key);
}
