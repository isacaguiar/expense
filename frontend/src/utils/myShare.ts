// O que cabe ao usuário nas despesas e nos acertos de um ciclo: funções puras sobre o `summary` já
// carregado. Não dividem `value` (a parte vem de `valuePerPerson`) e somam em centavos inteiros.
// docs/feature/concluidas/202612/20261223-despesas-resumo-e-minha-parte/plan.md §1.

import type { SummaryExpense, SummarySettlement } from '../hooks/useGroupCycle';
import { isSettlementPending, type PersonalScope } from './personalScope';

export type ResponsibilityFilter = 'all' | 'mine' | 'others';

const cents = (value: number): number => Math.round(value * 100) || 0;

/** Acertos já quitados (não pendentes) cujo devedor está no conjunto. */
export const paidCentsInScope = (settlements: readonly SummarySettlement[], scope: PersonalScope): number =>
  settlements
    .filter(settlement => scope.ids.includes(settlement.from_user_id) && !isSettlementPending(settlement))
    .reduce((sum, settlement) => sum + cents(settlement.amount), 0);

export const idsForResponsibility = (
  scope: PersonalScope,
  viewerId: number,
  filter: ResponsibilityFilter
): number[] => (filter === 'mine' ? [viewerId] : filter === 'others' ? scope.payingForIds : scope.ids);

/** Parte das pessoas de `ids` na despesa; `null` sem ninguém no rateio ou em ciclo selado sem os ids. */
export const shareCents = (expense: SummaryExpense, ids: readonly number[]): number | null => {
  const count = expense.participantDetails?.filter(person => ids.includes(person.id)).length ?? 0;
  return count === 0 ? null : cents(expense.valuePerPerson) * count;
};

export const filterByResponsibility = (
  expenses: SummaryExpense[],
  scope: PersonalScope,
  viewerId: number,
  filter: ResponsibilityFilter
): SummaryExpense[] => {
  if (filter === 'all') return expenses;

  const ids = idsForResponsibility(scope, viewerId, filter);
  return expenses.filter(expense => shareCents(expense, ids) !== null);
};
