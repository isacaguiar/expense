import { describe, expect, it } from 'vitest';
import type { SummaryExpense } from '../hooks/useGroupCycle';
import { prepaymentDebtors } from './prepayment';

/**
 * Feature 20261129-adiantamento-de-parcela (TASK-703): quem o usuário pode oferecer para "Adiantar" numa
 * despesa. A permissão é o `canPrepay` do servidor; aqui só se escolhe o devedor.
 */

const ME = 700;
const JOAO = 501;
const PEDRO = 502;
const MARIA = 999;

const expense = (overrides: Partial<SummaryExpense> = {}): SummaryExpense =>
  ({
    id: 9,
    description: 'Aluguel',
    date: '2026-08-05',
    value: 200,
    valuePerPerson: 50,
    paid: true,
    paymentProofUrl: null,
    payerName: 'Maria',
    participants: ['Isac', 'João', 'Pedro', 'Maria'],
    participantDetails: [
      { id: ME, name: 'Isac', avatarUrl: null },
      { id: JOAO, name: 'João', avatarUrl: null },
      { id: PEDRO, name: 'Pedro', avatarUrl: null },
      { id: MARIA, name: 'Maria', avatarUrl: null }
    ],
    isFixed: false,
    userPayerId: MARIA,
    userCreatorId: MARIA,
    canPrepay: true,
    ...overrides
  }) as SummaryExpense;

const ids = (list: { id: number }[]) => list.map(item => item.id);

describe('prepaymentDebtors', () => {
  it('offers the user and the dependents, in the order of the participants, never the creditor or a third party', () => {
    expect(ids(prepaymentDebtors(expense(), ME, [JOAO]))).toEqual([ME, JOAO]);
  });

  it('offers nothing without canPrepay, even with a dependent in the list', () => {
    expect(prepaymentDebtors(expense({ canPrepay: undefined }), ME, [JOAO])).toEqual([]);
    expect(prepaymentDebtors(expense({ canPrepay: false }), ME, [JOAO])).toEqual([]);
  });

  it('offers nothing while the user is unknown', () => {
    expect(prepaymentDebtors(expense(), null, [JOAO])).toEqual([]);
  });

  it('skips who already has an accepted or pending prepayment', () => {
    const prepayments = [
      { userId: ME, userName: 'Isac', amount: 50, status: 'accepted' as const, sentBy: null, proofUrl: null, note: null, refusalReason: null },
      { userId: JOAO, userName: 'João', amount: 50, status: 'pending' as const, sentBy: null, proofUrl: null, note: null, refusalReason: null }
    ];

    expect(prepaymentDebtors(expense({ prepayments }), ME, [JOAO])).toEqual([]);
  });

  it('offers again who has a refused, withdrawn or expired one', () => {
    const base = { userName: 'x', amount: 50, sentBy: null, proofUrl: null, note: null, refusalReason: null };
    const prepayments = [
      { ...base, userId: ME, status: 'refused' as const },
      { ...base, userId: JOAO, status: 'withdrawn' as const }
    ];

    expect(ids(prepaymentDebtors(expense({ prepayments }), ME, [JOAO]))).toEqual([ME, JOAO]);
  });

  it('never offers the creditor, even when the user pays for them', () => {
    expect(ids(prepaymentDebtors(expense(), ME, [MARIA]))).toEqual([ME]);
  });

  it('offers nothing when the participants come without details (old snapshot)', () => {
    expect(prepaymentDebtors(expense({ participantDetails: undefined }), ME, [JOAO])).toEqual([]);
  });
});
