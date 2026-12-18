/**
 * Quanto cabe a cada pagador de um valor dividido igualmente — só para EXIBIÇÃO.
 *
 * TRANSITÓRIO. A conta oficial é do backend: `value_per_person` na resposta de
 * `GET /api/expenses/{id}`, em cada quota e no nível da despesa
 * (`ExpenseController::appendValuePerPerson`, que faz `round(valor / max(pagadores, 1), 2)`).
 * A tela usa o valor da API sempre que ele vem — `??`, então um `0` da API também vence — e
 * esta função só entra quando o campo está ausente, na janela de deploy em que o web novo
 * conversa com um backend que ainda não o devolve. Pode ser removida quando o campo for
 * garantido em toda resposta.
 *
 * Feita em centavos inteiros, com meio centavo para cima, para dar o mesmo centavo que o
 * `round()` do PHP: dividir em ponto flutuante (`Math.round(valor / n * 100) / 100`) erra
 * casos de meio centavo (0,29 ÷ 2 vira 14,4999… centavos e cai para 0,14 em vez de 0,15).
 * Conferida contra o PHP de R$ 0,00 a R$ 2.000,00 com 1 a 8 pagadores
 * (docs/feature/concluidas/202612/20261215-web-usa-rateio-do-backend/implementation.md, TASK-861).
 *
 * `payersCount` menor que 1 (despesa sem pagador) usa divisor 1, como o `max(…, 1)` do backend.
 */
export const valuePerPersonFallback = (value: number, payersCount: number): number => {
  const cents = Math.round(value * 100);
  const n = Math.max(payersCount, 1);
  return Math.floor((2 * cents + n) / (2 * n)) / 100;
};
