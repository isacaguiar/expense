import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import MyItemsList from './MyItemsList';
import type { OverviewItem } from '../types/overview';
import type { PrepaymentStatus } from '../types/prepayment';

/**
 * TASK-705 (feature 20261129-adiantamento-de-parcela, plan §8): o Painel mostra o adiantamento do próprio
 * usuário e o que já foi aceito, sem mudar o "Paga/Pendente" do credor.
 */
function item(overrides: Partial<OverviewItem> = {}): OverviewItem {
  return {
    expense_id: 51,
    description: 'Construção parede',
    date: '2026-09-10',
    value: 543,
    my_share: 135.75,
    my_share_prepaid: 0,
    prepayment: null,
    paid: false,
    role: 'debtor',
    creditor: { id: 9, name: 'Nádia' },
    installment: null,
    can_pay: false,
    can_unpay: false,
    ...overrides
  };
}

function renderList(items: OverviewItem[]) {
  render(<MyItemsList items={items} busyExpenseId={null} onPay={vi.fn()} onUnpay={vi.fn()} />);

  return screen.getByTestId('my-item-51');
}

describe('MyItemsList: adiantamento', () => {
  it('shows nothing about prepayment when there is none', () => {
    const row = renderList([item()]);

    expect(within(row).queryByTestId('my-item-prepayment')).not.toBeInTheDocument();
    expect(within(row).queryByText(/Já adiantado/)).not.toBeInTheDocument();
  });

  const labels: Array<[PrepaymentStatus, string]> = [
    ['pending', 'Aguardando aceite'],
    ['accepted', 'Aceito'],
    ['refused', 'Recusado'],
    ['withdrawn', 'Retirado'],
    ['expired', 'Expirou']
  ];

  it.each(labels)('shows the %s prepayment with its amount and label', (status, label) => {
    const row = renderList([item({ prepayment: { status, amount: 50 } })]);

    const box = within(row).getByTestId('my-item-prepayment');
    expect(within(box).getByText('Adiantamento R$ 50,00')).toBeInTheDocument();
    expect(within(box).getByText(label)).toBeInTheDocument();
  });

  it('shows the accepted amount already discounted from the share', () => {
    const row = renderList([
      item({ my_share: 85.75, my_share_prepaid: 50, prepayment: { status: 'accepted', amount: 50 } })
    ]);

    expect(within(row).getByText('Sua parte R$ 85,75')).toBeInTheDocument();
    expect(within(row).getByText('Já adiantado e aceito: R$ 50,00')).toBeInTheDocument();
  });

  it('reads the accepted amount from my_share_prepaid, not from the prepayment block', () => {
    const row = renderList([item({ my_share: 105.75, my_share_prepaid: 30, prepayment: null })]);

    expect(within(row).getByText('Já adiantado e aceito: R$ 30,00')).toBeInTheDocument();
  });

  it('does not claim an amount was accepted while it is only pending', () => {
    const row = renderList([item({ prepayment: { status: 'pending', amount: 50 } })]);

    expect(within(row).queryByText(/Já adiantado e aceito/)).not.toBeInTheDocument();
    expect(within(row).getByText('Sua parte R$ 135,75')).toBeInTheDocument();
  });

  it('keeps the creditor payment chip untouched by the prepayment', () => {
    const row = renderList([item({ paid: false, prepayment: { status: 'accepted', amount: 50 } })]);

    expect(within(row).getByText('Pendente')).toBeInTheDocument();
    expect(within(row).queryByText('Paga')).not.toBeInTheDocument();
  });

  it('does not show a prepayment block to the creditor', () => {
    const row = renderList([item({ role: 'creditor', creditor: { id: 7, name: 'Isac' } })]);

    expect(within(row).queryByTestId('my-item-prepayment')).not.toBeInTheDocument();
    expect(within(row).getByText(/Você pagou/)).toBeInTheDocument();
  });
});
