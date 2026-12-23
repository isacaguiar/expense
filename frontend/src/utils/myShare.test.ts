import { describe, expect, it } from 'vitest';
import type { SummaryExpense, SummarySettlement } from '../hooks/useGroupCycle';
import { filterByResponsibility, idsForResponsibility, paidCentsInScope, shareCents } from './myShare';

// Isac (500) é o logado e paga por Maria (503); 501 e 504 são de fora.
const scope = { ids: [500, 503], payingForIds: [503] };

const settlement = (from: number, amount: number, confirmedAt: string | null, status?: 'awaiting_acceptance') => ({
  from_user_id: from,
  to_user_id: 501,
  amount,
  confirmedProofUrl: null,
  confirmedAt,
  confirmationStatus: status ?? null
}) as SummarySettlement;

const expense = (id: number, valuePerPerson: number, people: number[] | undefined) =>
  ({
    id,
    valuePerPerson,
    participantDetails: people?.map(p => ({ id: p, name: `P${p}`, avatarUrl: null }))
  }) as SummaryExpense;

describe('paidCentsInScope', () => {
  it('soma só os acertos confirmados e aceitos do conjunto', () => {
    const settlements = [
      settlement(500, 40, '2026-08-10T10:00:00-03:00'),
      settlement(503, 10, '2026-08-10T10:00:00-03:00', 'awaiting_acceptance'),
      settlement(504, 40, '2026-08-10T10:00:00-03:00')
    ];

    expect(paidCentsInScope(settlements, scope)).toBe(4000);
  });
});

describe('idsForResponsibility', () => {
  it('separa o conjunto inteiro, só o usuário e só quem ele paga', () => {
    expect(idsForResponsibility(scope, 500, 'all')).toEqual([500, 503]);
    expect(idsForResponsibility(scope, 500, 'mine')).toEqual([500]);
    expect(idsForResponsibility(scope, 500, 'others')).toEqual([503]);
  });
});

describe('shareCents', () => {
  it('R$ 600 entre 4: uma ou duas pessoas do recorte', () => {
    expect(shareCents(expense(1, 150, [500, 501, 503, 504]), [500])).toBe(15000);
    expect(shareCents(expense(1, 150, [500, 501, 503, 504]), [500, 503])).toBe(30000);
  });

  it('R$ 100 entre 3, duas pessoas: 66,66 sem resíduo de ponto flutuante', () => {
    expect(shareCents(expense(1, 33.33, [500, 501, 503]), [500, 503])).toBe(6666);
  });

  it('é null sem ninguém do recorte no rateio e sem participantDetails', () => {
    expect(shareCents(expense(1, 150, [501]), [500])).toBeNull();
    expect(shareCents(expense(1, 150, undefined), [500])).toBeNull();
  });
});

describe('filterByResponsibility', () => {
  const list = [expense(1, 10, [500, 501]), expense(2, 10, [503]), expense(3, 10, [501, 504])];
  const ids = (filtered: SummaryExpense[]) => filtered.map(e => e.id);

  it('mantém tudo em "all" e recorta em "mine" e "others"', () => {
    expect(ids(filterByResponsibility(list, scope, 500, 'all'))).toEqual([1, 2, 3]);
    expect(ids(filterByResponsibility(list, scope, 500, 'mine'))).toEqual([1]);
    expect(ids(filterByResponsibility(list, scope, 500, 'others'))).toEqual([2]);
  });
});
