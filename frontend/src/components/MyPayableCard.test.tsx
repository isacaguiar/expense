import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import MyPayableCard from './MyPayableCard';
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

const card = (props: Partial<React.ComponentProps<typeof MyPayableCard>> = {}) => (
  <MyPayableCard settlements={settlements} balances={balances} scope={withLinks} viewerId={1} {...props} />
);

describe('MyPayableCard', () => {
  it('soma o conjunto: 210 + 90 + 50 = 350, sem contar terceiros (CA-2)', () => {
    render(card());

    expect(screen.getByText('Meu total a pagar')).toBeInTheDocument();
    expect(screen.getByText(/350,00/)).toBeInTheDocument();
    expect(screen.queryByText(/999/)).not.toBeInTheDocument();
  });

  it('mostra a legenda só quando há quem pague por você', () => {
    const { rerender } = render(card());
    expect(screen.getByText('Inclui quem paga por você')).toBeInTheDocument();

    rerender(card({ scope: alone, settlements: [settle(1, 4, 40)] }));
    expect(screen.queryByText('Inclui quem paga por você')).not.toBeInTheDocument();
  });

  it('o detalhe expande por teclado e as linhas somam o total (R5, R10)', async () => {
    const user = userEvent.setup();
    render(card());

    const toggle = screen.getByRole('button', { name: 'Detalhar' });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    toggle.focus();
    await user.keyboard('{Enter}');

    expect(screen.getByRole('button', { name: 'Ocultar detalhe' })).toHaveAttribute('aria-expanded', 'true');
    const detail = document.getElementById(toggle.getAttribute('aria-controls')!)!;
    expect(within(detail).getByText('Ana')).toBeInTheDocument();
    expect(within(detail).getByText('Você')).toBeInTheDocument();
    expect(within(detail).getAllByText('Paga por você')).toHaveLength(2);
    expect(within(detail).getByText(/210,00/)).toBeInTheDocument();
    expect(within(detail).getByText(/90,00/)).toBeInTheDocument();
    expect(within(detail).getByText(/50,00/)).toBeInTheDocument();
    // O usuário primeiro, depois quem ele paga por nome.
    expect(within(detail).getAllByText(/^(Ana|Bruno|Carla)$/).map(el => el.textContent)).toEqual(['Ana', 'Bruno', 'Carla']);
  });

  it('acerto quitado deixa de entrar no total (CA-11)', () => {
    render(
      card({
        settlements: [
          settle(1, 4, 210, { confirmedAt: '2026-12-01T10:00:00Z', confirmationStatus: 'accepted' }),
          settle(2, 4, 90)
        ]
      })
    );

    expect(screen.getByText(/90,00/)).toBeInTheDocument();
    expect(screen.queryByText(/300,00/)).not.toBeInTheDocument();
  });

  it('sem nada a pagar mostra o estado vazio, sem valores nem detalhe (R12, CA-12)', () => {
    render(card({ settlements: [settle(4, 1, 80)] }));

    expect(screen.getByText('Você não tem valores a pagar neste ciclo.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Detalhar' })).not.toBeInTheDocument();
    expect(screen.queryByText(/R\$/)).not.toBeInTheDocument();
  });
});
