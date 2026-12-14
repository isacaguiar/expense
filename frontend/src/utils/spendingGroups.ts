import type { SpendingItem } from '../types/spending';

/** Os itens de um mesmo dia, na ordem recebida. `subtotal` é `null` enquanto o dia pode ter itens ainda não carregados. */
export type SpendingDayGroup = {
  /** `AAAA-MM-DD`. */
  date: string;
  items: SpendingItem[];
  /** Soma em reais do que está na lista, só quando o dia está completo. */
  subtotal: number | null;
};

/**
 * Agrupa a lista de Meus gastos por dia, na ordem em que os dias aparecem (a API entrega data decrescente).
 *
 * O subtotal soma em centavos inteiros, como o servidor, para `0,10 + 0,20` dar `0,30` e não
 * `0,30000000000000004`. Um dia está **completo** quando já existe, depois dele na lista, um dia mais antigo,
 * ou quando não há mais páginas (`hasMore` falso). Como a página corta a lista em N itens, o último dia pode
 * vir partido: enquanto houver mais páginas ele fica sem subtotal (`null`) em vez de mostrar um número parcial.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §3
 */
export function groupByDay(items: SpendingItem[], hasMore: boolean): SpendingDayGroup[] {
  const byDate = new Map<string, SpendingItem[]>();
  for (const item of items) {
    const bucket = byDate.get(item.date);
    if (bucket) bucket.push(item);
    else byDate.set(item.date, [item]);
  }

  const dates = [...byDate.keys()];
  return dates.map((date, index) => {
    const dayItems = byDate.get(date) as SpendingItem[];
    const complete = !hasMore || dates.slice(index + 1).some(later => later < date);
    const cents = dayItems.reduce((sum, item) => sum + Math.round(item.amount * 100), 0);
    return { date, items: dayItems, subtotal: complete ? cents / 100 : null };
  });
}
