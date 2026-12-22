// Percentual do total já pago, para os cartões de totais e a barra de ciclos
// pendentes. `Math.round` puro mostrava "100%" com R$ 8,00 ainda pendentes em
// R$ 13.976,62 (99,94%): enquanto sobrar pendência o número nunca chega a 100,
// e enquanto houver pendência o "A pagar" nunca mostra 0%.
// docs/bugfix/20261222-percentual-pago-arredonda-para-100.md

// Centavos inteiros: diferença menor que um centavo não decide se "sobrou" pendência.
const cents = (value: number): number => Math.round(value * 100) || 0;

/** Parcela do total já paga, de 0 a 100; só vale 100 quando nada ficou pendente. Total zero ou negativo vale 0. */
export const paidPercent = (paid: number, total: number): number => {
  if (cents(total) <= 0) return 0;
  const rounded = Math.round((cents(paid) / cents(total)) * 100);
  if (cents(paid) >= cents(total)) return 100;
  return Math.min(rounded, 99);
};

/** Parcela do total ainda pendente, de 0 a 100, com a mesma regra: só vale 0 sem pendência e só vale 100 sem nada pago. */
export const pendingPercent = (pending: number, total: number, paid: number): number => {
  if (cents(total) <= 0 || cents(pending) <= 0) return 0;
  const rounded = Math.round((cents(pending) / cents(total)) * 100);
  const nothingPaid = cents(paid) <= 0;
  return nothingPaid ? Math.min(rounded, 100) : Math.min(Math.max(rounded, 1), 99);
};
