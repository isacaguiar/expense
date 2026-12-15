// Datas curtas da interface. docs/feature/concluidas/202610/20261026-organizacao-despesas-pagamentos/plan.md §2.

/**
 * 'YYYY-MM-DD' → dia com dois dígitos + mês abreviado em pt-BR ("03 de out.").
 *
 * `new Date('YYYY-MM-DD')` interpreta a string como UTC-meia-noite, o que desloca
 * a data em 1 dia para trás em fusos negativos (ex.: America/Sao_Paulo) —
 * construímos a partir dos componentes locais para evitar isso.
 */
export const formatShortDate = (dateStr: string): string => {
  const [year, month, day] = dateStr.split('-').map(Number);
  return new Date(year, month - 1, day).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' });
};

/**
 * 'YYYY-MM-DD' → 'DD/MM' ("05/12"), sem passar por `Date`: `new Date('YYYY-MM-DD')` é UTC e
 * desloca um dia em fusos negativos. Só reordena os componentes da string.
 *
 * Movida do antigo `GroupPositionCard` (removido) sem mudar o comportamento (docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/plan.md §2).
 */
export const formatDayMonth = (dateStr: string): string => {
  const [, month, day] = dateStr.split('-');
  return `${day}/${month}`;
};
