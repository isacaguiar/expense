/**
 * Quanto vale cada parcela de um total dividido em `count` vezes — só uma PRÉVIA para quem digita
 * (a dica "N parcelas de R$ X (a última, R$ Y)" do SpendingExpenseDialog, em Meus gastos).
 *
 * Quem divide de verdade é o servidor: `App\Support\InstallmentSchedule`, na criação e na edição da
 * despesa. Esta conta existe só para a pessoa conferir o valor antes de salvar, e por isso não tem
 * datas nem monta parcelas; devolve apenas as duas pontas, `first` (as `count − 1` primeiras, todas
 * iguais) e `last` (a última, que absorve o resto da divisão). Com uma parcela só, as duas pontas
 * são o total.
 *
 * Feita em centavos inteiros, com a mesma regra do servidor: `floor(total / count)` em cada parcela
 * e a sobra, em centavos, somada à última. Em ponto flutuante a sobra se perderia ou apareceria um
 * centavo a mais (`19,99 × 100` dá `1998,9999…`; o `Math.round` do total em centavos corrige).
 *
 * `count` menor que 1 usa 1: o diálogo só chama com 2 a 120 (`parseInstallments`), e a guarda evita
 * dividir por zero se isso mudar.
 */
export const installmentPreview = (totalValue: number, count: number): { first: number; last: number } => {
  const totalCents = Math.round(totalValue * 100);
  const parts = Math.max(count, 1);
  const baseCents = Math.floor(totalCents / parts);
  const remainderCents = totalCents - baseCents * parts;
  // Com uma parcela só, `baseCents` já é o total e a sobra é 0: as duas pontas saem iguais, sem ramo à parte.
  return { first: baseCents / 100, last: (baseCents + remainderCents) / 100 };
};
