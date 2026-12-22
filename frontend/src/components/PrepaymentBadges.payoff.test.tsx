import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { ExpensePrepayment, PrepaymentStatus } from '../types/prepayment';
import PrepaymentBadges, { payoffStatus } from './PrepaymentBadges';

/**
 * Feature 20261222-quitacao-antecipada-despesa-parcelada (TASK-979, plan §6): as linhas com o mesmo `batchId`
 * viram um bloco com um só conjunto de ações; linha de lote não mostra os botões de linha; a avulsa da 075 segue.
 */

const CREDITOR = 9;
const DEBTOR = 3;

const row = (status: PrepaymentStatus, extra: Partial<ExpensePrepayment> = {}): ExpensePrepayment => ({
  userId: DEBTOR,
  userName: 'Ana',
  amount: 50,
  status,
  sentBy: null,
  proofUrl: null,
  note: null,
  refusalReason: null,
  batchId: 'b1',
  ...extra
});

const batch = (status: PrepaymentStatus) => [row(status), row(status), row(status)];

function renderBadges(rows: ExpensePrepayment[], viewer: number) {
  const handlers = { onAcceptPayoff: vi.fn(), onRefusePayoff: vi.fn(), onWithdrawPayoff: vi.fn(), onAccept: vi.fn(), onWithdraw: vi.fn() };
  render(<PrepaymentBadges prepayments={rows} currentUserId={viewer} creditorId={CREDITOR} {...handlers} />);
  return handlers;
}

describe('PrepaymentBadges: quitação em bloco', () => {
  it('groups the rows of one batch into a single block with the count and the total', () => {
    renderBadges(batch('pending'), CREDITOR);

    expect(screen.getAllByTestId('payoff-block')).toHaveLength(1);
    expect(screen.queryByTestId('prepayment-badge')).not.toBeInTheDocument();
    expect(screen.getByText('Quitação de 3 parcelas · Parte de Ana: R$ 150,00')).toBeInTheDocument();
    expect(screen.getByText('Aguardando aceite')).toBeInTheDocument();
  });

  it('gives the creditor one set of batch actions and no row action', async () => {
    const user = userEvent.setup();
    const handlers = renderBadges(batch('pending'), CREDITOR);

    expect(screen.getAllByRole('button')).toHaveLength(2);
    expect(screen.queryByRole('button', { name: 'Aceitar adiantamento' })).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Aceitar quitação' }));
    await user.click(screen.getByRole('button', { name: 'Recusar quitação' }));

    expect(handlers.onAcceptPayoff).toHaveBeenCalledWith(DEBTOR);
    expect(handlers.onRefusePayoff).toHaveBeenCalledWith(DEBTOR);
    expect(handlers.onAccept).not.toHaveBeenCalled();
  });

  it('lets the debtor withdraw the pending or refused batch, but not decide it', async () => {
    const user = userEvent.setup();
    const handlers = renderBadges(batch('pending'), DEBTOR);

    expect(screen.queryByRole('button', { name: 'Aceitar quitação' })).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Retirar quitação' }));
    expect(handlers.onWithdrawPayoff).toHaveBeenCalledWith(DEBTOR);
    expect(handlers.onWithdraw).not.toHaveBeenCalled();
  });

  it('shows "Quitada" with no action once accepted', () => {
    renderBadges(batch('accepted'), CREDITOR);

    expect(screen.getByText('Quitada')).toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('shows the refusal reason and the withdraw action for a refused batch', () => {
    const rows = batch('refused').map((r, i) => (i === 0 ? { ...r, refusalReason: 'Foto cortada' } : r));
    renderBadges(rows, DEBTOR);

    expect(screen.getByText('Recusado')).toBeInTheDocument();
    expect(screen.getByText('Motivo: Foto cortada')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Retirar quitação' })).toBeInTheDocument();
  });

  it('keeps the single 075 row as it was, next to a batch block', async () => {
    const user = userEvent.setup();
    const single = row('pending', { userId: 4, userName: 'Bia', batchId: null });
    const handlers = renderBadges([...batch('pending'), single], CREDITOR);

    expect(screen.getAllByTestId('payoff-block')).toHaveLength(1);
    expect(screen.getAllByTestId('prepayment-badge')).toHaveLength(1);
    await user.click(screen.getByRole('button', { name: 'Aceitar adiantamento' }));
    expect(handlers.onAccept).toHaveBeenCalledWith(single);
  });

  it('puts the actions only on the pending batch when the debtor also has an old leftover one', () => {
    const old = [row('refused', { batchId: 'old' })];
    renderBadges([...old, ...batch('pending')], CREDITOR);

    expect(screen.getAllByTestId('payoff-block')).toHaveLength(2);
    expect(screen.getAllByRole('button', { name: 'Aceitar quitação' })).toHaveLength(1);
  });
});

describe('payoffStatus', () => {
  it.each([
    [['pending', 'expired'], 'pending'],
    [['accepted', 'expired'], 'accepted'],
    [['refused', 'expired'], 'refused'],
    [['withdrawn', 'withdrawn'], 'withdrawn'],
    [['expired', 'withdrawn'], 'expired']
  ] as [PrepaymentStatus[], PrepaymentStatus][])('%j is %s', (statuses, expected) => {
    expect(payoffStatus(statuses.map(s => row(s)))).toBe(expected);
  });
});
