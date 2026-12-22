// "Meu conjunto" e recortes de apresentação da Minha visão: o usuário logado + quem ele paga
// ("quem paga por quem"). Funções puras sobre dados que o backend já devolveu
// (`GET /members`, `summary.balances`, `summary.settlements`): só filtram e somam o que existe,
// não recalculam, não compensam e nunca alteram o argumento. Dinheiro em centavos inteiros.
// docs/feature/concluidas/202612/20261222-visao-financeira-personalizada/plan.md §1, §2.

import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';

/** Só o que o recorte precisa de um membro de `GET /api/groups/{id}/members`. */
export type ScopeMember = { id: number; responsibles?: ReadonlyArray<{ id: number }> };

export type PersonalScope = {
  /** O usuário + quem ele paga, sem repetição (R3). */
  ids: number[];
  /** Só quem ele paga (membros cuja lista `responsibles` contém o usuário). */
  payingForIds: number[];
};

export type PendingByPerson = { userId: number; cents: number };

const cents = (value: number): number => Math.round(value * 100) || 0;

/**
 * Escopo do usuário. Sem `viewerId` devolve `null`: a tela cai na Visão do grupo, nunca numa
 * Minha visão incompleta (specify CA-10).
 */
export const buildPersonalScope = (
  members: readonly ScopeMember[],
  viewerId: number | null | undefined
): PersonalScope | null => {
  if (viewerId == null) return null;

  const payingFor = new Set<number>();
  for (const member of members) {
    if (member.id !== viewerId && (member.responsibles ?? []).some(r => r.id === viewerId)) {
      payingFor.add(member.id);
    }
  }

  return { ids: [viewerId, ...payingFor], payingForIds: [...payingFor] };
};

/** Saldos só de quem está no conjunto. */
export const filterBalancesToScope = (
  balances: readonly SummaryBalance[],
  scope: PersonalScope
): SummaryBalance[] => balances.filter(balance => scope.ids.includes(balance.user_id));

/**
 * Acertos que dizem respeito ao usuário (R2): o devedor está no conjunto **ou** o credor é o
 * próprio usuário. Acerto entre terceiros fica de fora.
 */
export const filterSettlementsToScope = (
  settlements: readonly SummarySettlement[],
  scope: PersonalScope,
  viewerId: number
): SummarySettlement[] =>
  settlements.filter(
    settlement => scope.ids.includes(settlement.from_user_id) || settlement.to_user_id === viewerId
  );

/**
 * Ainda a pagar: sem comprovante confirmado, ou com o comprovante enviado por quem paga por
 * outra pessoa e ainda sem aceite do credor (`awaiting_acceptance`). O recusado já vem sem
 * `confirmedAt` do servidor.
 */
export const isSettlementPending = (
  settlement: Pick<SummarySettlement, 'confirmedAt' | 'confirmationStatus'>
): boolean => !settlement.confirmedAt || settlement.confirmationStatus === 'awaiting_acceptance';

/**
 * O que cada pessoa do conjunto ainda deve, em centavos, a partir dos acertos já compensados.
 * Uma linha por membro do conjunto (valor 0 incluso), o usuário primeiro e depois por `names`
 * (`localeCompare('pt-BR')`, como `cycleOrdering.ts`). O total é a soma desta lista: a mesma função
 * alimenta o valor e o detalhe, o que garante a igualdade (R10) por construção.
 */
export const pendingByPerson = (
  settlements: readonly SummarySettlement[],
  scope: PersonalScope,
  viewerId: number,
  names: Readonly<Record<number, string>> = {}
): PendingByPerson[] => {
  const owed = new Map<number, number>(scope.ids.map(id => [id, 0]));

  for (const settlement of settlements) {
    if (owed.has(settlement.from_user_id) && isSettlementPending(settlement)) {
      owed.set(settlement.from_user_id, owed.get(settlement.from_user_id)! + cents(settlement.amount));
    }
  }

  const nameOf = (id: number): string => names[id] ?? '';

  return [...owed.entries()]
    .map(([userId, total]) => ({ userId, cents: total }))
    .sort((a, b) => {
      if (a.userId === viewerId) return -1;
      if (b.userId === viewerId) return 1;
      return nameOf(a.userId).localeCompare(nameOf(b.userId), 'pt-BR') || a.userId - b.userId;
    });
};

/** Total em centavos do que o conjunto ainda deve: a soma de `pendingByPerson`. */
export const pendingTotalCents = (
  settlements: readonly SummarySettlement[],
  scope: PersonalScope,
  viewerId: number
): number => pendingByPerson(settlements, scope, viewerId).reduce((sum, row) => sum + row.cents, 0);
