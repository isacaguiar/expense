import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SpendingExpenseDialog, { parseInstallments, validateSpendingForm } from './SpendingExpenseDialog';
import { personalItemFixture } from '../types/spending.fixtures';
import { INVALID_MONEY_MESSAGE } from '../utils/money';
import type { SpendingItem } from '../types/spending';

const categories = [{ key: 'food' as const, label: 'Alimentação' }];

/** "Hoje" é 15/12/2026, no relógio do usuário. */
beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(new Date(2026, 11, 15, 12));
});
afterEach(() => vi.useRealTimers());

function setup(item: SpendingItem | null, month = '2026-12') {
  const onSave = vi.fn();
  const onDelete = vi.fn();
  render(
    <SpendingExpenseDialog
      open
      item={item}
      categories={categories}
      busy={false}
      error={null}
      onClose={vi.fn()}
      onSave={onSave}
      onDelete={onDelete}
      month={month}
    />
  );
  return { onSave, onDelete, user: userEvent.setup({ advanceTimers: vi.advanceTimersByTime }) };
}

async function chooseType(user: ReturnType<typeof userEvent.setup>, label: string) {
  await user.click(screen.getByRole('combobox', { name: 'Tipo' }));
  await user.click(await screen.findByRole('option', { name: label }));
}

function stored(overrides: Partial<NonNullable<SpendingItem['personal']>>, item: Partial<SpendingItem> = {}) {
  const base = personalItemFixture();
  return personalItemFixture({ personal: { ...base.personal!, ...overrides }, ...item });
}

describe('parseInstallments and the form validation (TASK-817)', () => {
  it('accepts only an integer from 2 to 120', () => {
    expect(parseInstallments('2')).toBe(2);
    expect(parseInstallments(' 120 ')).toBe(120);
    for (const bad of ['', '1', '0', '121', '2,5', '2.5', 'abc', '-3']) expect(parseInstallments(bad)).toBeNull();
  });

  it('asks for the installments only on the installment type', () => {
    const form = { description: 'TV', date: '2026-12-05', amount: '900' };
    expect(validateSpendingForm(form)).toEqual({});
    expect(validateSpendingForm({ ...form, expense_type: 'FIXED', installments: '' })).toEqual({});
    expect(validateSpendingForm({ ...form, expense_type: 'IN_INSTALLMENTS', installments: '' })).toHaveProperty('installments');
    expect(validateSpendingForm({ ...form, expense_type: 'IN_INSTALLMENTS', installments: '121' })).toHaveProperty('installments');
    expect(validateSpendingForm({ ...form, expense_type: 'IN_INSTALLMENTS', installments: '10' })).toEqual({});
  });
});

describe('SpendingExpenseDialog, create (TASK-817)', () => {
  it('starts as À Vista, without the installments field, and sends expense_type', async () => {
    const { onSave, user } = setup(null);

    expect(screen.getByRole('combobox', { name: 'Tipo' })).toHaveTextContent('À Vista');
    expect(screen.queryByLabelText(/^Parcelas/)).not.toBeInTheDocument();
    expect(screen.getByLabelText(/^Valor \(R\$\)/)).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText(/^Descrição/), { target: { value: 'Mercado' } });
    fireEvent.change(screen.getByLabelText(/^Valor/), { target: { value: '12,50' } });
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(onSave).toHaveBeenCalledWith(expect.objectContaining({ expense_type: 'IN_CASH', amount: 12.5 }));
    expect(onSave.mock.calls[0][0]).not.toHaveProperty('installments');
  });

  it('installment: asks for the number, relabels the value as total and shows each installment', async () => {
    const { onSave, user } = setup(null);
    await chooseType(user, 'Parcelada');

    expect(screen.getByLabelText(/^Valor total \(R\$\)/)).toBeInTheDocument();
    expect(screen.getByLabelText(/^Data da 1ª parcela/)).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText(/^Descrição/), { target: { value: 'TV' } });
    fireEvent.change(screen.getByLabelText(/^Valor total/), { target: { value: '100' } });

    await user.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(onSave).not.toHaveBeenCalled();
    expect(screen.getByText('Informe de 2 a 120 parcelas.')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText(/^Parcelas/), { target: { value: '3' } });
    expect(screen.getByText(/3 parcelas de R\$ 33,33 \(a última, R\$ 33,34\)/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(onSave).toHaveBeenCalledWith(expect.objectContaining({ expense_type: 'IN_INSTALLMENTS', installments: 3, amount: 100 }));
  });

  // docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §6: `1.200,00` é o formato que o app mostra.
  it('installment: reads the thousand separator, shows the hint and sends the total', async () => {
    const { onSave, user } = setup(null);
    await chooseType(user, 'Parcelada');

    fireEvent.change(screen.getByLabelText(/^Descrição/), { target: { value: 'Notebook' } });
    fireEvent.change(screen.getByLabelText(/^Valor total/), { target: { value: '1.200,00' } });
    fireEvent.change(screen.getByLabelText(/^Parcelas/), { target: { value: '12' } });
    expect(screen.getByText('12 parcelas de R$ 100,00')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(onSave).toHaveBeenCalledWith(expect.objectContaining({ expense_type: 'IN_INSTALLMENTS', installments: 12, amount: 1200 }));
  });

  it('refuses an ambiguous amount after Salvar and says how to write it', async () => {
    const { onSave, user } = setup(null);

    fireEvent.change(screen.getByLabelText(/^Descrição/), { target: { value: 'Mercado' } });
    fireEvent.change(screen.getByLabelText(/^Valor/), { target: { value: '1.234' } });
    expect(screen.queryByText(INVALID_MONEY_MESSAGE)).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(onSave).not.toHaveBeenCalled();
    expect(screen.getByText(INVALID_MONEY_MESSAGE)).toBeInTheDocument();
  });

  it('fixed: the value is monthly and no installments are sent', async () => {
    const { onSave, user } = setup(null);
    await chooseType(user, 'Fixa');

    expect(screen.getByLabelText(/^Valor mensal \(R\$\)/)).toBeInTheDocument();
    expect(screen.getByLabelText(/^Data de início/)).toBeInTheDocument();
    expect(screen.queryByLabelText(/^Parcelas/)).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText(/^Descrição/), { target: { value: 'Aluguel' } });
    fireEvent.change(screen.getByLabelText(/^Valor mensal/), { target: { value: '1500' } });
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(onSave.mock.calls[0][0]).toMatchObject({ expense_type: 'FIXED', amount: 1500 });
    expect(onSave.mock.calls[0][0]).not.toHaveProperty('installments');
  });
});

describe('SpendingExpenseDialog, edit (TASK-817)', () => {
  it('locks the type and the installments and resends the stored total and start date, not the month occurrence', async () => {
    // Em dezembro a lista mostra a parcela 2 (R$ 33,33 em 05/12); o gravado é R$ 100 desde 05/11.
    const item = stored(
      { start_date: '2026-11-05', total_amount: 100, installments: 3, can_delete: true, edit_locked: false },
      { expense_type: 'IN_INSTALLMENTS', expense_type_label: 'Parcelada', amount: 33.33, date: '2026-12-05', installment: { number: 2, total: 3 } }
    );
    const { onSave, user } = setup(item);

    expect(screen.getByRole('combobox', { name: 'Tipo' })).toHaveAttribute('aria-disabled', 'true');
    expect(screen.getByLabelText(/^Parcelas/)).toBeDisabled();
    expect(screen.getByLabelText(/^Parcelas/)).toHaveValue('3');
    expect(screen.getByLabelText(/^Valor total/)).toHaveValue('100,00');
    expect(screen.getByLabelText(/^Data da 1ª parcela/)).toHaveValue('2026-11-05');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(onSave).toHaveBeenCalledWith({
      description: 'Padaria',
      date: '2026-11-05',
      amount: 100,
      category: 'food',
      expense_type: 'IN_INSTALLMENTS',
      installments: 3
    });
  });

  it('a started installment keeps value and date locked, warns, and offers no "Excluir"', () => {
    const item = stored(
      { start_date: '2026-10-05', total_amount: 100, installments: 3, can_delete: false, edit_locked: true },
      { expense_type: 'IN_INSTALLMENTS', expense_type_label: 'Parcelada' }
    );
    setup(item);

    expect(screen.getByLabelText(/^Valor total/)).toBeDisabled();
    expect(screen.getByLabelText(/^Data da 1ª parcela/)).toBeDisabled();
    expect(screen.getByLabelText(/^Descrição/)).toBeEnabled();
    expect(screen.getByText(/já começou: ela não pode ser excluída/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Excluir' })).not.toBeInTheDocument();
  });

  it('an installment still in its first month can be edited and deleted', () => {
    const item = stored(
      { start_date: '2026-12-05', total_amount: 100, installments: 3, can_delete: true, edit_locked: false },
      { expense_type: 'IN_INSTALLMENTS', expense_type_label: 'Parcelada' }
    );
    setup(item);

    expect(screen.getByLabelText(/^Valor total/)).toBeEnabled();
    expect(screen.getByRole('button', { name: 'Excluir' })).toBeInTheDocument();
  });

  it('deleting a fixed expense says it ends from the month on the screen', async () => {
    const item = stored({ start_date: '2026-08-10', total_amount: 20 }, { expense_type: 'FIXED', expense_type_label: 'Fixa' });
    const { onDelete, user } = setup(item, '2026-11');

    await user.click(screen.getByRole('button', { name: 'Excluir' }));

    const dialog = screen.getByRole('dialog');
    expect(within(dialog).getByText(/deixa de aparecer de novembro de 2026 em diante; os meses anteriores continuam/)).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Confirmar exclusão' }));
    expect(onDelete).toHaveBeenCalledTimes(1);
  });

  it('deleting a fixed expense in its start month uses the plain text', async () => {
    const item = stored({ start_date: '2026-11-10', total_amount: 20 }, { expense_type: 'FIXED', expense_type_label: 'Fixa' });
    const { user } = setup(item, '2026-11');

    await user.click(screen.getByRole('button', { name: 'Excluir' }));

    expect(screen.getByText(/Ele sai do seu mês e não aparece mais nos totais/)).toBeInTheDocument();
  });

  it('deleting a cash expense keeps the plain text', async () => {
    const { user } = setup(personalItemFixture());

    await user.click(screen.getByRole('button', { name: 'Excluir' }));

    expect(screen.getByText(/Excluir .Padaria.\? Ele sai do seu mês/)).toBeInTheDocument();
  });
});
