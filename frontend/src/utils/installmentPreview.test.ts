import { describe, expect, it } from 'vitest';
import { installmentPreview } from './installmentPreview';

// A prévia da dica de parcelas em Meus gastos (SpendingExpenseDialog) é o único ponto em que o
// cliente ainda divide um total em parcelas — o servidor (`App\Support\InstallmentSchedule`) é quem
// divide de verdade. Por isso a regra "o resto vai na última parcela" continua com teste aqui:
// o ExpenseForm deixou de calcular parcelas (feature 20261215-web-usa-rateio-do-backend, D7).
describe('installmentPreview', () => {
  it.each([
    // [total, parcelas, primeira, última, por quê]
    [100, 3, 33.33, 33.34, 'dízima: o centavo que sobra vai para a última (o vetor do teste que saiu do ExpenseForm)'],
    [10, 2, 5, 5, 'divisão exata: as duas pontas iguais'],
    [0.1, 3, 0.03, 0.04, '10 centavos em 3: 3, 3 e 4'],
    [1, 3, 0.33, 0.34, '100 centavos em 3: 33, 33 e 34'],
    [1200, 12, 100, 100, 'doze parcelas exatas'],
    [100, 7, 14.28, 14.32, 'resto de 4 centavos na última: 6 × 14,28 + 14,32 = 100,00'],
    [0.05, 2, 0.02, 0.03, '5 centavos em 2: 2 e 3'],
    [0.02, 2, 0.01, 0.01, '2 centavos em 2: 1 e 1'],
    [19.99, 3, 6.66, 6.67, 'ruído de ponto flutuante: 19,99 × 100 = 1998,9999… precisa dar 1999 centavos'],
  ])('divide %s em %sx: primeira %s, última %s (%s)', (total, count, first, last) => {
    expect(installmentPreview(total, count)).toEqual({ first, last });
  });

  it('com uma parcela só, o total está nas duas pontas', () => {
    expect(installmentPreview(100, 1)).toEqual({ first: 100, last: 100 });
    expect(installmentPreview(0.07, 1)).toEqual({ first: 0.07, last: 0.07 });
  });

  it('a soma de (count − 1) primeiras mais a última fecha o total em centavos', () => {
    // Conferência por centavos inteiros, para o ruído de ponto flutuante não esconder uma sobra.
    for (const [total, count] of [[100, 3], [100, 7], [0.1, 3], [19.99, 3], [1234.56, 11], [0.29, 2]] as const) {
      const { first, last } = installmentPreview(total, count);
      const sumCents = Math.round(first * 100) * (count - 1) + Math.round(last * 100);
      expect(sumCents).toBe(Math.round(total * 100));
    }
  });

  it('a última nunca é menor que a primeira (o resto é somado, nunca subtraído)', () => {
    for (const [total, count] of [[100, 3], [0.1, 3], [0.01, 2], [999.99, 120], [5, 120]] as const) {
      const { first, last } = installmentPreview(total, count);
      expect(last).toBeGreaterThanOrEqual(first);
    }
  });

  it('quantidade menor que 1 trata como uma parcela, sem NaN nem Infinity', () => {
    // O diálogo só chama com 2 a 120 (`parseInstallments`); a guarda evita dividir por zero se isso mudar.
    for (const count of [0, -1, -5]) {
      const preview = installmentPreview(100, count);
      expect(preview).toEqual({ first: 100, last: 100 });
    }
  });

  it('valor 0 dá zero nas duas pontas', () => {
    expect(installmentPreview(0, 3)).toEqual({ first: 0, last: 0 });
  });
});
