import { describe, expect, it } from 'vitest';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import {
  buildPersonalScope,
  filterBalancesToScope,
  filterSettlementsToScope,
  isSettlementPending,
  pendingByPerson,
  pendingTotalCents,
  type ScopeMember,
} from './personalScope';

const settlement = (from: number, to: number, amount: number, extra: Partial<SummarySettlement> = {}): SummarySettlement => ({
  from_user_id: from,
  to_user_id: to,
  amount,
  confirmedProofUrl: null,
  confirmedAt: null,
  ...extra,
});

const balance = (user_id: number, name: string, value = 0): SummaryBalance => ({ user_id, name, balance: value });

const ME = 1;
const members: ScopeMember[] = [
  { id: 1, responsibles: [] },
  { id: 2, responsibles: [{ id: 1 }] },
  { id: 3, responsibles: [{ id: 1 }, { id: 9 }] },
  { id: 4, responsibles: [{ id: 9 }] },
  { id: 5 },
];
const names = { 1: 'Você', 2: 'Bruno', 3: 'Alice', 4: 'Davi', 5: 'Eva' };

describe('buildPersonalScope', () => {
  it('sem vínculos, o conjunto é só o usuário (CA-1)', () => {
    expect(buildPersonalScope([{ id: 1 }, { id: 5 }], ME)).toEqual({ ids: [1], payingForIds: [] });
  });

  it('inclui quem indicou o usuário, uma vez só mesmo com dois responsáveis (CA-8)', () => {
    const scope = buildPersonalScope(members, ME);
    expect(scope).toEqual({ ids: [1, 2, 3], payingForIds: [2, 3] });
  });

  it('não repete o usuário nem se ele se indicar', () => {
    expect(buildPersonalScope([{ id: 1, responsibles: [{ id: 1 }] }], ME)?.ids).toEqual([1]);
  });

  it('sem usuário logado devolve null (a tela cai na Visão do grupo)', () => {
    expect(buildPersonalScope(members, null)).toBeNull();
    expect(buildPersonalScope(members, undefined)).toBeNull();
  });

  it('grupo sem membros (CA-12)', () => {
    expect(buildPersonalScope([], ME)).toEqual({ ids: [1], payingForIds: [] });
  });
});

describe('filtros', () => {
  const scope = buildPersonalScope(members, ME)!;

  it('saldos só de quem está no conjunto', () => {
    const result = filterBalancesToScope([balance(1, 'Você'), balance(2, 'Bruno'), balance(4, 'Davi')], scope);
    expect(result.map(b => b.user_id)).toEqual([1, 2]);
  });

  it('mantém o que devo, o que quem pago deve e o que me devem; exclui terceiros (CA-3, CA-7)', () => {
    const all = [settlement(1, 9, 10), settlement(2, 9, 20), settlement(4, 1, 30), settlement(4, 5, 40), settlement(5, 4, 50)];
    const result = filterSettlementsToScope(all, scope, ME);
    expect(result.map(s => [s.from_user_id, s.to_user_id])).toEqual([[1, 9], [2, 9], [4, 1]]);
  });

  it('não altera o argumento', () => {
    const all = Object.freeze([settlement(4, 5, 40)]);
    expect(() => filterSettlementsToScope(all, scope, ME)).not.toThrow();
    expect(() => filterBalancesToScope(Object.freeze([balance(4, 'Davi')]), scope)).not.toThrow();
  });
});

describe('isSettlementPending', () => {
  it('sem comprovante é pendente; confirmado não', () => {
    expect(isSettlementPending({ confirmedAt: null })).toBe(true);
    expect(isSettlementPending({ confirmedAt: '2026-12-01T10:00:00Z', confirmationStatus: 'accepted' })).toBe(false);
  });

  it('aguardando aceite continua pendente', () => {
    expect(isSettlementPending({ confirmedAt: '2026-12-01T10:00:00Z', confirmationStatus: 'awaiting_acceptance' })).toBe(true);
  });
});

describe('total e detalhe a pagar', () => {
  const scope = buildPersonalScope(members, ME)!;

  it('210 + 90 + 50 = 350 (CA-2) e o total é a soma do detalhe (R10)', () => {
    const settlements = [settlement(1, 9, 210), settlement(2, 9, 90), settlement(3, 9, 50), settlement(4, 9, 999)];
    const rows = pendingByPerson(settlements, scope, ME, names);
    expect(rows).toEqual([
      { userId: 1, cents: 21000 },
      { userId: 3, cents: 5000 },
      { userId: 2, cents: 9000 },
    ]);
    expect(pendingTotalCents(settlements, scope, ME)).toBe(35000);
    expect(rows.reduce((s, r) => s + r.cents, 0)).toBe(35000);
  });

  it('o que me devem não entra no total a pagar (CA-7)', () => {
    expect(pendingTotalCents([settlement(4, 1, 80)], scope, ME)).toBe(0);
  });

  it('quitado não conta; aguardando aceite conta', () => {
    const settlements = [
      settlement(1, 9, 10, { confirmedAt: '2026-12-01T10:00:00Z', confirmationStatus: 'accepted' }),
      settlement(2, 9, 20, { confirmedAt: '2026-12-01T10:00:00Z', confirmationStatus: 'awaiting_acceptance' }),
    ];
    expect(pendingTotalCents(settlements, scope, ME)).toBe(2000);
  });

  it('centavos em inteiros: 0,10 + 0,20 = 0,30', () => {
    expect(pendingTotalCents([settlement(1, 9, 0.1), settlement(2, 9, 0.2)], scope, ME)).toBe(30);
  });

  it('inclui quem deve zero, para o detalhe mostrar a pessoa', () => {
    const rows = pendingByPerson([], scope, ME, names);
    expect(rows.map(r => r.userId)).toEqual([1, 3, 2]);
    expect(rows.every(r => r.cents === 0)).toBe(true);
  });

  it('grupo vazio: total zero, só o usuário (CA-12)', () => {
    const empty = buildPersonalScope([], ME)!;
    expect(pendingTotalCents([], empty, ME)).toBe(0);
    expect(pendingByPerson([], empty, ME)).toEqual([{ userId: 1, cents: 0 }]);
  });
});
