// Mês de "Meus gastos" (`AAAA-MM`) e os filtros que a tela guarda na URL.
// docs/feature/20261206-controle-de-gastos-pessoais/plan.md §1.2 e D3.

import type { SpendingCategoryFilter } from '../types/spending';

/** Primeiro mês que a API aceita (plan D3). */
export const FIRST_SPENDING_MONTH = '2020-01';

const CATEGORY_KEYS: SpendingCategoryFilter[] = ['food', 'housing', 'transport', 'health', 'leisure', 'other', 'none'];

/** O mês de hoje, no relógio do usuário. */
export function currentMonth(now: Date = new Date()): string {
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
}

/** `AAAA-MM` bem formado, dentro da faixa da API: de 2020-01 até o mês atual. */
export function isSelectableMonth(value: string | null, now: Date = new Date()): value is string {
  if (value === null || !/^\d{4}-(0[1-9]|1[0-2])$/.test(value)) return false;
  return value >= FIRST_SPENDING_MONTH && value <= currentMonth(now);
}

/** O mês pedido na URL, ou o mês atual quando ele falta, está mal formado ou fora da faixa. */
export function monthOrCurrent(value: string | null, now: Date = new Date()): string {
  return isSelectableMonth(value, now) ? value : currentMonth(now);
}

/** Soma `delta` meses (negativo volta). */
export function shiftMonth(month: string, delta: number): string {
  const [year, monthNumber] = month.split('-').map(Number);
  const date = new Date(year, monthNumber - 1 + delta, 1);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

/** "dezembro de 2026". */
export function monthLabel(month: string): string {
  const [year, monthNumber] = month.split('-').map(Number);
  return new Date(year, monthNumber - 1, 1).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });
}

/** Origem aceita na URL: `personal` ou `group:{id}`; qualquer outra coisa vale como "todas". */
export function originOrUndefined(value: string | null): string | undefined {
  return value !== null && /^(personal|group:[1-9][0-9]{0,17})$/.test(value) ? value : undefined;
}

/** Categoria aceita na URL: uma chave da lista fixa ou `none`; qualquer outra coisa vale como "todas". */
export function categoryOrUndefined(value: string | null): SpendingCategoryFilter | undefined {
  return CATEGORY_KEYS.find(key => key === value);
}

/** Visão da lista de Meus gastos: por dia (padrão) ou por categoria. */
export type SpendingView = 'dia' | 'categoria';

/** Visão aceita na URL (`?visao=categoria`); ausente ou qualquer outra coisa vale como "dia". */
export function viewOrDefault(value: string | null): SpendingView {
  return value === 'categoria' ? 'categoria' : 'dia';
}
