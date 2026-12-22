import { useState } from 'react';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import PaymentSettlementsPanel, { SettlementsTab } from './PaymentSettlementsPanel';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import { buildPersonalScope } from '../utils/personalScope';

// A logada é a Carla (3), que paga por Diego (4). Ana (1), Bruno (2) e Eva (5) são de fora.
const balances: SummaryBalance[] = [
  { user_id: 1, name: 'Ana', balance: 0 },
  { user_id: 2, name: 'Bruno', balance: 0 },
  { user_id: 3, name: 'Carla', balance: 0 },
  { user_id: 4, name: 'Diego', balance: 0 },
  { user_id: 5, name: 'Eva', balance: 0 }
];

const CONFIRMED_AT = '2026-10-20T10:00:00-03:00';
const make = (from: number, to: number, amount: number, paid = false): SummarySettlement => ({
  from_user_id: from,
  to_user_id: to,
  amount,
  confirmedProofUrl: paid ? 'http://api/proof' : null,
  confirmedAt: paid ? CONFIRMED_AT : null
});

const settlements: SummarySettlement[] = [
  make(5, 2, 70), // terceiros, a pagar
  make(2, 4, 10, true), // terceiros, pago (credor é o Diego, não a logada)
  make(4, 3, 40), // Diego deve à logada
  make(5, 3, 20, true), // Eva pagou à logada
  make(3, 1, 60), // a logada deve à Ana
  make(3, 2, 25, true), // a logada pagou ao Bruno
  make(4, 1, 90), // Diego (que ela paga) deve à Ana
  make(5, 1, 30, true) // terceiros, pago
];

const scope = buildPersonalScope([{ id: 3 }, { id: 4, responsibles: [{ id: 3 }] }], 3);

const noop = () => {};

const Harness = (props: Partial<React.ComponentProps<typeof PaymentSettlementsPanel>>) => {
  const [tab, setTab] = useState<SettlementsTab>('toPay');
  return (
    <PaymentSettlementsPanel
      settlements={settlements}
      balances={balances}
      currentUserId={3}
      canConfirm
      cycleSettled={false}
      tab={tab}
      onTabChange={setTab}
      onPayWithPix={noop}
      onSendProof={noop}
      payForUserIds={[4]}
      {...props}
    />
  );
};

describe('PaymentSettlementsPanel - Minha visão', () => {
  it('mostra o que devo, o que quem pago deve e o que me devem; esconde terceiros, com as contagens do que aparece (CA-1 a CA-4)', async () => {
    const user = userEvent.setup();
    render(<Harness scope={scope} view="mine" />);

    expect(screen.getByRole('tab', { name: 'Valores a pagar (3)' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'Valores pagos (2)' })).toBeInTheDocument();
    expect(screen.queryByText(/70,00/)).not.toBeInTheDocument(); // Eva → Bruno (terceiros)

    await user.click(screen.getByRole('tab', { name: 'Valores pagos (2)' }));
    expect(screen.queryByText(/10,00/)).not.toBeInTheDocument(); // Bruno → Diego (terceiros)
    expect(screen.queryByText(/30,00/)).not.toBeInTheDocument(); // Eva → Ana (terceiros)
    expect(screen.getByText(/20,00/)).toBeInTheDocument();
    expect(screen.getByText(/25,00/)).toBeInTheDocument();
  });

  it('na Visão do grupo e sem scope é o painel de sempre, com todas as contagens (CA-6)', () => {
    const { rerender } = render(<Harness scope={scope} view="group" />);
    expect(screen.getByRole('tab', { name: 'Valores a pagar (4)' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'Valores pagos (4)' })).toBeInTheDocument();

    rerender(<Harness view="mine" />);
    expect(screen.getByRole('tab', { name: 'Valores a pagar (4)' })).toBeInTheDocument();

    rerender(<Harness scope={null} view="mine" />);
    expect(screen.getByRole('tab', { name: 'Valores a pagar (4)' })).toBeInTheDocument();
  });

  it('sem acerto meu, diz "Nenhum acerto seu neste ciclo."; sem nenhum no ciclo, a frase de sempre (R8)', () => {
    const { rerender } = render(<Harness scope={scope} view="mine" settlements={[make(5, 2, 70)]} />);
    expect(screen.getByText('Nenhum acerto seu neste ciclo.')).toBeInTheDocument();

    rerender(<Harness scope={scope} view="mine" settlements={[]} />);
    expect(screen.getByText('Ninguém deve nada a ninguém neste ciclo.')).toBeInTheDocument();
  });

  it('o acerto aguardando aceite de quem pago segue na aba de pagos, repartido por confirmedAt (R4)', async () => {
    const user = userEvent.setup();
    const awaiting: SummarySettlement = { ...make(4, 3, 55, true), confirmationStatus: 'awaiting_acceptance' };
    render(<Harness scope={scope} view="mine" settlements={[awaiting]} />);

    expect(screen.getByRole('tab', { name: 'Valores a pagar (0)' })).toBeInTheDocument();
    await user.click(screen.getByRole('tab', { name: 'Valores pagos (1)' }));
    expect(screen.getByText(/55,00/)).toBeInTheDocument();
  });
});
