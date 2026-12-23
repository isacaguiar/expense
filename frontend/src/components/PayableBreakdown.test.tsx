import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import PayableBreakdown from './PayableBreakdown';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import { buildPersonalScope } from '../utils/personalScope';

const balances: SummaryBalance[] = [
  { user_id: 1, name: 'Ana', balance: -210 },
  { user_id: 2, name: 'Bruno', balance: -90 },
  { user_id: 3, name: 'Carla', balance: -50 },
  { user_id: 4, name: 'Diego', balance: 350 },
  { user_id: 5, name: 'Eva', balance: -999 }
];

const settle = (from: number, to: number, amount: number, extra: Partial<SummarySettlement> = {}): SummarySettlement => ({
  from_user_id: from,
  to_user_id: to,
  amount,
  confirmedProofUrl: null,
  confirmedAt: null,
  ...extra
});

const withLinks = buildPersonalScope(
  [{ id: 1 }, { id: 2, responsibles: [{ id: 1 }] }, { id: 3, responsibles: [{ id: 1 }] }, { id: 4 }, { id: 5 }],
  1
)!;
const alone = buildPersonalScope([{ id: 1 }, { id: 4 }], 1)!;

const settlements = [settle(1, 4, 210), settle(2, 4, 90), settle(3, 4, 50), settle(5, 4, 999)];

const breakdown = (props: Partial<React.ComponentProps<typeof PayableBreakdown>> = {}) => (
  <PayableBreakdown
    settlements={settlements}
    balances={balances}
    scope={withLinks}
    viewerId={1}
    onShowExpenses={() => {}}
    {...props}
  />
);

const rows = () => screen.getAllByRole('listitem').map(item => item.textContent);
const segments = (container: HTMLElement) => container.querySelectorAll('[aria-hidden="true"] > span').length;

describe('PayableBreakdown', () => {
  it('soma 210 + 90 + 50 = 350 em três linhas, sem terceiros (CA-1)', () => {
    const { container } = render(breakdown());

    expect(rows()).toHaveLength(3);
    expect(rows()[0]).toMatch(/Ana Você.*210,00/);
    expect(rows()[1]).toMatch(/Bruno Você paga por essa pessoa.*90,00/);
    expect(rows()[2]).toMatch(/Carla Você paga por essa pessoa.*50,00/);
    expect(screen.getByText('Total').parentElement).toHaveTextContent('350,00');
    expect(segments(container)).toBe(3);
    expect(screen.queryByText(/999/)).not.toBeInTheDocument();
  });

  it('acerto quitado sai do total, e quem deve zero fica na lista sem segmento na barra', () => {
    const { container } = render(
      breakdown({
        settlements: [
          settle(1, 4, 210, { confirmedAt: '2026-12-01T10:00:00Z', confirmationStatus: 'accepted' }),
          settle(2, 4, 90)
        ]
      })
    );

    expect(screen.getByText('Total').parentElement).toHaveTextContent('90,00');
    expect(rows()[0]).toMatch(/Ana.*0,00/);
    expect(segments(container)).toBe(1);
  });

  it('diz "Você paga por essa pessoa" e "inclui quem você paga", só quando há quem', () => {
    const { rerender } = render(breakdown());
    expect(screen.getByText('Acertos pendentes · inclui quem você paga')).toBeInTheDocument();
    expect(screen.queryByText(/paga por você/i)).not.toBeInTheDocument();

    rerender(breakdown({ scope: alone, settlements: [settle(1, 4, 40)] }));
    expect(screen.getByText('Acertos pendentes')).toBeInTheDocument();
    expect(screen.getByText('"Meu pago" soma os acertos já confirmados.')).toBeInTheDocument();
  });

  it('"Ver na lista" chama onShowExpenses', async () => {
    const onShowExpenses = vi.fn();
    const user = userEvent.setup();
    render(breakdown({ onShowExpenses }));

    await user.click(screen.getByRole('button', { name: 'Ver na lista' }));

    expect(onShowExpenses).toHaveBeenCalledTimes(1);
  });
});
