import { describe, expect, it } from 'vitest';
import { valuePerPersonFallback } from './valuePerPerson';

// O fallback precisa dar o mesmo centavo que o `round(valor / max(pagadores, 1), 2)` do PHP
// (`ExpenseController::appendValuePerPerson`). Os vetores abaixo são os casos de meio centavo e de
// ponto flutuante que a conta `Math.round(valor / n * 100) / 100` errava; a conferência em massa
// contra o PHP (1.600.008 combinações) roda na TASK-861 com um script fora do repositório e fica
// registrada em docs/feature/concluidas/202612/20261215-web-usa-rateio-do-backend/implementation.md.
describe('valuePerPersonFallback', () => {
  it.each([
    // [valor, pagadores, esperado, por quê]
    [0.29, 2, 0.15, 'meio centavo sobe (0,145 → 0,15)'],
    [0.01, 2, 0.01, 'meio centavo de 1 centavo sobe para 1 centavo'],
    [1.0, 8, 0.13, '0,125 → 0,13'],
    [100, 3, 33.33, 'dízima: 33,333… → 33,33'],
    [1200, 2, 600, 'divisão exata'],
    [100, 1, 100, 'um pagador fica com tudo'],
    [19.99, 3, 6.66, '6,6633… → 6,66'],
    [1.15, 1, 1.15, 'ruído de ponto flutuante (1,15 × 100 = 114,999…) não perde centavo'],
    [0.07, 1, 0.07, 'ruído de ponto flutuante (0,07 × 100 = 7,000…01) não ganha centavo'],
  ])('divide %s entre %s pagador(es) e dá %s (%s)', (value, payersCount, expected) => {
    expect(valuePerPersonFallback(value, payersCount)).toBe(expected);
  });

  it('usa divisor 1 quando não há pagador, como o max(…, 1) do backend', () => {
    expect(valuePerPersonFallback(50, 0)).toBe(50);
    expect(valuePerPersonFallback(0.29, 0)).toBe(0.29);
    expect(valuePerPersonFallback(50, -1)).toBe(50);
  });

  it('dá 0 para valor 0, sem NaN nem Infinity', () => {
    expect(valuePerPersonFallback(0, 3)).toBe(0);
    expect(valuePerPersonFallback(0, 0)).toBe(0);
  });

  it('devolve um número finito de no máximo duas casas', () => {
    const result = valuePerPersonFallback(1234.56, 7);

    expect(Number.isFinite(result)).toBe(true);
    expect(Number(result.toFixed(2))).toBe(result);
  });
});
