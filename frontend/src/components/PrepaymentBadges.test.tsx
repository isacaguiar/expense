import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { ExpensePrepayment, PrepaymentStatus } from '../types/prepayment';
import PrepaymentBadges from './PrepaymentBadges';

/** Feature 20261129-adiantamento-de-parcela (TASK-703): um selo por devedor, com o texto de cada estado. */

const row = (userId: number, userName: string, status: PrepaymentStatus, extra: Partial<ExpensePrepayment> = {}): ExpensePrepayment => ({
  userId,
  userName,
  amount: 50,
  status,
  sentBy: null,
  proofUrl: null,
  note: null,
  refusalReason: null,
  ...extra
});

const LABELS: [PrepaymentStatus, string][] = [
  ['pending', 'Aguardando aceite'],
  ['accepted', 'Aceito'],
  ['refused', 'Recusado'],
  ['withdrawn', 'Retirado'],
  ['expired', 'Expirou']
];

describe('PrepaymentBadges', () => {
  it.each(LABELS)('shows the %s state as "%s"', (status, label) => {
    render(<PrepaymentBadges prepayments={[row(1, 'Ana', status)]} currentUserId={7} />);

    expect(screen.getByText(label)).toBeInTheDocument();
  });

  it('says "Sua parte" for the user and the name for the others, with the amount in reais', () => {
    render(
      <PrepaymentBadges
        prepayments={[row(7, 'Isac', 'pending', { amount: 1234.5 }), row(1, 'Ana', 'accepted')]}
        currentUserId={7}
      />
    );

    expect(screen.getByText('Adiantamento · Sua parte: R$ 1.234,50')).toBeInTheDocument();
    expect(screen.getByText('Adiantamento · Parte de Ana: R$ 50,00')).toBeInTheDocument();
    expect(screen.getAllByTestId('prepayment-badge')).toHaveLength(2);
  });

  it('shows the refusal reason only on a refused one', () => {
    render(
      <PrepaymentBadges
        prepayments={[
          row(1, 'Ana', 'refused', { refusalReason: 'Foto cortada' }),
          row(2, 'Davi', 'pending', { refusalReason: 'resto de uma recusa antiga' })
        ]}
        currentUserId={7}
      />
    );

    expect(screen.getByText('Motivo: Foto cortada')).toBeInTheDocument();
    expect(screen.queryByText(/resto de uma recusa antiga/)).not.toBeInTheDocument();
  });

  it('shows no reason line when the server hid it (not a party)', () => {
    render(<PrepaymentBadges prepayments={[row(1, 'Ana', 'refused')]} currentUserId={7} />);

    expect(screen.queryByText(/Motivo/)).not.toBeInTheDocument();
  });

  it('renders nothing for an empty list', () => {
    const { container } = render(<PrepaymentBadges prepayments={[]} currentUserId={7} />);

    expect(container).toBeEmptyDOMElement();
  });

  it('falls back to a neutral name when the user name is missing', () => {
    render(<PrepaymentBadges prepayments={[{ ...row(1, 'x', 'pending'), userName: null }]} currentUserId={7} />);

    expect(screen.getByText(/Parte de participante/)).toBeInTheDocument();
  });
});
