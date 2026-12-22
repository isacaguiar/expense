import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it } from 'vitest';
import SummarySidePanel from './SummarySidePanel';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import { buildPersonalScope } from '../utils/personalScope';

// Ana (1) é a logada e paga por Bruno (2); Carla (3), Diego (4) e Eva (5) são de fora.
const balances: SummaryBalance[] = [
  { user_id: 1, name: 'Ana', balance: -50 },
  { user_id: 2, name: 'Bruno', balance: -20 },
  { user_id: 3, name: 'Carla', balance: 100 },
  { user_id: 4, name: 'Diego', balance: -30 },
  { user_id: 5, name: 'Eva', balance: 0 }
];

const settle = (from: number, to: number, amount: number): SummarySettlement => ({
  from_user_id: from,
  to_user_id: to,
  amount,
  confirmedProofUrl: null,
  confirmedAt: null
});

const settlements = [settle(1, 3, 50), settle(2, 3, 20), settle(4, 3, 30), settle(4, 5, 1), settle(5, 1, 7)];

const scope = buildPersonalScope([{ id: 1 }, { id: 2, responsibles: [{ id: 1 }] }, { id: 3 }, { id: 4 }, { id: 5 }], 1);

const NAMES = /^(Ana|Bruno|Carla|Diego|Eva)$/;
const shownNames = () => screen.getAllByText(NAMES).map(el => el.textContent);

const panel = (props: Partial<React.ComponentProps<typeof SummarySidePanel>> = {}) => (
  <SummarySidePanel
    balances={balances}
    settlements={settlements}
    cycleStatus="open"
    currentUserId={1}
    scope={scope}
    groupId="7"
    {...props}
  />
);

describe('SummarySidePanel - Minha visão', () => {
  beforeEach(() => localStorage.clear());

  it('abre na Minha visão e mostra só os saldos do usuário e de quem ele paga', () => {
    render(panel());

    expect(screen.getByRole('button', { name: 'Minha visão' })).toHaveAttribute('aria-pressed', 'true');
    expect(shownNames()).toEqual(['Ana', 'Bruno']);
    expect(screen.getByText('Seus valores e os de quem você paga')).toBeInTheDocument();
  });

  it('mostra "Meu total a pagar" só na Minha visão', async () => {
    const user = userEvent.setup();
    render(panel());

    expect(screen.getByText('Meu total a pagar')).toBeInTheDocument();
    expect(screen.getByText(/70,00/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Visão do grupo' }));
    expect(screen.queryByText('Meu total a pagar')).not.toBeInTheDocument();
  });

  it('na Visão do grupo mostra todos, como antes, e lembra a escolha por grupo', async () => {
    const user = userEvent.setup();
    const { unmount } = render(panel());

    await user.click(screen.getByRole('button', { name: 'Visão do grupo' }));
    expect(shownNames()).toHaveLength(5);
    expect(screen.getByText('Valores de todos os membros')).toBeInTheDocument();
    expect(localStorage.getItem('expense.summaryView.7')).toBe('group');

    unmount();
    render(panel());
    expect(screen.getByRole('button', { name: 'Visão do grupo' })).toHaveAttribute('aria-pressed', 'true');
    expect(shownNames()).toHaveLength(5);
  });

  it('a escolha de um grupo não vale para outro', () => {
    localStorage.setItem('expense.summaryView.7', 'group');
    render(panel({ groupId: '8' }));

    expect(screen.getByRole('button', { name: 'Minha visão' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('valor inválido no localStorage cai no padrão, sem quebrar', () => {
    localStorage.setItem('expense.summaryView.7', '{lixo');
    render(panel());

    expect(shownNames()).toEqual(['Ana', 'Bruno']);
  });

  it('na aba À pagar mantém o que devo, o de quem pago e o que me devem; esconde terceiros', async () => {
    const user = userEvent.setup();
    render(panel());

    await user.click(screen.getByRole('tab', { name: 'À pagar' }));
    expect(screen.queryByText(/Diego/)).not.toBeInTheDocument();
    expect(screen.getAllByText(/Ana/).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Bruno/).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Eva/).length).toBeGreaterThan(0); // Eva deve a Ana (a receber)
  });

  it('sem vínculo carregado (scope nulo) fica na Visão do grupo e o seletor desabilitado', () => {
    render(panel({ scope: null }));

    expect(shownNames()).toHaveLength(5);
    expect(screen.getByRole('button', { name: 'Minha visão' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Visão do grupo' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('sem a prop scope (Relatório de Fechamento) não mostra seletor e não recorta', () => {
    render(<SummarySidePanel balances={balances} settlements={settlements} cycleStatus="open" currentUserId={1} />);

    expect(screen.queryByRole('button', { name: 'Minha visão' })).not.toBeInTheDocument();
    expect(shownNames()).toHaveLength(5);
  });

  it('o seletor opera por teclado', async () => {
    const user = userEvent.setup();
    render(panel());

    screen.getByRole('button', { name: 'Visão do grupo' }).focus();
    await user.keyboard('{Enter}');
    expect(screen.getByRole('button', { name: 'Visão do grupo' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('mostra "Nenhuma pendência sua" quando os acertos existem mas nenhum é do usuário', async () => {
    const user = userEvent.setup();
    render(panel({ settlements: [settle(4, 3, 30)] }));

    await user.click(screen.getByRole('tab', { name: 'À pagar' }));
    expect(screen.getByText('Nenhuma pendência sua neste ciclo.')).toBeInTheDocument();
  });
});
