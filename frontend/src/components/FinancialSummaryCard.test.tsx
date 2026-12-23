import { useState } from 'react';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import FinancialSummaryCard from './FinancialSummaryCard';
import type { SummaryBalance, SummarySettlement } from '../hooks/useGroupCycle';
import type { PersonalView } from '../hooks/usePersonalView';
import { buildPersonalScope } from '../utils/personalScope';

// Ana (1) é a logada e paga por Bruno (2); Carla (3), Diego (4) e Eva (5) são de fora.
const balances: SummaryBalance[] = [
  { user_id: 3, name: 'Carla', balance: 100 },
  { user_id: 1, name: 'Ana', balance: -50 },
  { user_id: 2, name: 'Bruno', balance: -20 },
  { user_id: 4, name: 'Diego', balance: -30 },
  { user_id: 5, name: 'Eva', balance: 0 }
];

const settle = (from: number, to: number, amount: number, extra: Partial<SummarySettlement> = {}): SummarySettlement => ({
  from_user_id: from,
  to_user_id: to,
  amount,
  confirmedProofUrl: null,
  confirmedAt: null,
  ...extra
});

const settlements = [settle(1, 3, 50), settle(2, 3, 20), settle(4, 3, 30), settle(5, 1, 7)];
const scope = buildPersonalScope([{ id: 1 }, { id: 2, responsibles: [{ id: 1 }] }, { id: 3 }, { id: 4 }, { id: 5 }], 1);

type Props = React.ComponentProps<typeof FinancialSummaryCard>;

const Card = (props: Partial<Props>) => {
  const [view, setView] = useState<PersonalView>(props.view ?? 'mine');
  const [collapsed, setCollapsed] = useState(props.collapsed ?? false);

  return (
    <FinancialSummaryCard
      totals={{ total: 400, paid: 100, pending: 300 }}
      balances={balances}
      settlements={settlements}
      cycleStatus="open"
      currentUserId={1}
      scope={scope}
      isViewAvailable
      onShowMyPayable={() => {}}
      {...props}
      view={view}
      onViewChange={setView}
      collapsed={collapsed}
      onToggleCollapsed={() => setCollapsed(value => !value)}
    />
  );
};

const cell = (label: string) => screen.getByText(label).closest('[data-cell]') as HTMLElement;
const NAMES = /^(Ana|Bruno|Carla|Diego|Eva)$/;
const shownNames = () => screen.getAllByText(NAMES).map(el => el.textContent);

describe('FinancialSummaryCard - faixa', () => {
  it('na Minha visão mostra o total do grupo e os valores do usuário', () => {
    render(<Card />);

    expect(cell('Total do grupo')).toHaveTextContent('R$ 400,00');
    expect(cell('Meu pago')).toHaveTextContent('R$ 0,00');
    expect(cell('Meu a pagar')).toHaveTextContent('R$ 70,00');
    expect(cell('Meu saldo · a pagar')).toHaveTextContent('− R$ 50,00');
  });

  it('na Visão do grupo mostra os totais do grupo, sem composição', async () => {
    const user = userEvent.setup();
    render(<Card />);

    await user.click(screen.getByRole('button', { name: 'Visão do grupo' }));

    expect(cell('Pago pelo grupo')).toHaveTextContent('R$ 100,00');
    expect(cell('A pagar pelo grupo')).toHaveTextContent('R$ 300,00');
    expect(screen.queryByRole('button', { name: /pagar pelo grupo/ })).not.toBeInTheDocument();
    expect(cell('Saldos · o seu, a pagar')).toHaveTextContent('− R$ 50,00');
  });

  it('um acerto aceito sai do a pagar e entra no pago (CA-2)', () => {
    render(
      <Card
        settlements={[
          settle(1, 3, 50, { confirmedAt: '2026-12-01T10:00:00Z', confirmationStatus: 'accepted' }),
          settle(2, 3, 20)
        ]}
      />
    );

    expect(cell('Meu pago')).toHaveTextContent('R$ 50,00');
    expect(cell('Meu a pagar')).toHaveTextContent('R$ 20,00');
  });

  it('sem nada a pagar a frase fica no painel expansível, sem esticar a célula (R7)', async () => {
    const user = userEvent.setup();
    render(<Card settlements={[]} />);
    const message = 'Você não tem valores a pagar neste ciclo.';

    expect(cell('Meu a pagar')).not.toHaveTextContent(message);
    const toggle = screen.getByRole('button', { name: /Meu a pagar/ });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');

    await user.click(toggle);

    expect(toggle).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByText(message)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Ver na lista' })).not.toBeInTheDocument();
  });

  it('usuário sem linha nos saldos vê só o título do saldo', () => {
    render(<Card balances={balances.filter(b => b.user_id !== 1)} />);

    expect(cell('Meu saldo').textContent).toBe('Meu saldo');
  });

  it.each([
    ['closed', 'Definitivo'],
    ['closed_manually', 'Definitivo'],
    ['open', 'Prévia'],
    ['future', 'Prévia']
  ] as const)('com o ciclo %s mostra o selo "%s"', (status, badge) => {
    render(<Card cycleStatus={status} />);

    expect(screen.getByText(badge)).toBeInTheDocument();
  });

  it('sem o vínculo carregado, o seletor fica desabilitado', () => {
    render(<Card scope={null} view="group" isViewAvailable={false} />);

    expect(screen.getByRole('button', { name: 'Minha visão' })).toBeDisabled();
  });
});

describe('FinancialSummaryCard - painéis e recolher', () => {
  it('a composição abre por teclado e fecha ao trocar de visão', async () => {
    const onShowMyPayable = vi.fn();
    const user = userEvent.setup();
    render(<Card onShowMyPayable={onShowMyPayable} />);

    const toggle = screen.getByRole('button', { name: /Meu a pagar/ });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    toggle.focus();
    await user.keyboard('{Enter}');
    expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await user.click(screen.getByRole('button', { name: 'Ver na lista' }));
    expect(onShowMyPayable).toHaveBeenCalledTimes(1);

    await user.click(screen.getByRole('button', { name: 'Visão do grupo' }));
    expect(screen.queryByRole('button', { name: 'Ver na lista' })).not.toBeInTheDocument();
  });

  it('o saldo abre com os saldos do conjunto, o usuário primeiro', async () => {
    const user = userEvent.setup();
    render(<Card />);
    expect(screen.queryByRole('tab', { name: 'Saldo' })).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /Meu saldo/ }));

    expect(shownNames()).toEqual(['Ana', 'Bruno']);
  });

  it('na Visão do grupo o saldo traz todos', async () => {
    const user = userEvent.setup();
    render(<Card view="group" />);

    await user.click(screen.getByRole('button', { name: /Saldos/ }));

    expect(shownNames()).toEqual(['Ana', 'Carla', 'Eva', 'Bruno', 'Diego']);
  });

  it('a aba À pagar esconde o acerto entre terceiros', async () => {
    const user = userEvent.setup();
    render(<Card />);

    await user.click(screen.getByRole('button', { name: /Meu saldo/ }));
    await user.click(screen.getByRole('tab', { name: 'À pagar' }));

    expect(screen.getAllByText(/deve pagar/)).toHaveLength(3);
    expect(screen.queryByText('Diego')).not.toBeInTheDocument();
  });

  it.each([
    [[settle(4, 3, 30)], 'Nenhuma pendência sua neste ciclo.'],
    [[], 'Nenhuma pendência entre os membros neste ciclo.']
  ])('mostra a mensagem vazia da aba À pagar', async (list, message) => {
    const user = userEvent.setup();
    render(<Card settlements={list} />);

    await user.click(screen.getByRole('button', { name: /Meu saldo/ }));
    await user.click(screen.getByRole('tab', { name: 'À pagar' }));

    expect(screen.getByText(message)).toBeInTheDocument();
  });

  it('recolhido mostra só o a pagar e o saldo, e mantém o seletor', async () => {
    const user = userEvent.setup();
    render(<Card />);
    await user.click(screen.getByRole('button', { name: /Meu saldo/ }));

    await user.click(screen.getByRole('button', { name: 'Recolher resumo' }));

    const header = screen.getByRole('region', { name: 'Resumo financeiro' });
    expect(within(header).getByTestId('resumo-recolhido')).toHaveTextContent('A pagar R$ 70,00 · Saldo − R$ 50,00');
    expect(screen.queryByText('Total do grupo')).not.toBeInTheDocument();
    expect(screen.queryByRole('tab', { name: 'Saldo' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Visão do grupo' })).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Mostrar resumo' }));
    expect(screen.queryByRole('tab', { name: 'Saldo' })).not.toBeInTheDocument();
  });
});
