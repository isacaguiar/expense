import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { personalItemFixture, sharedItemFixture } from '../types/spending.fixtures';
import type { SpendingCategoryOption, SpendingItem } from '../types/spending';
import SpendingDayList from './SpendingDayList';

const categories: SpendingCategoryOption[] = [
  { key: 'food', label: 'Alimentação' },
  { key: 'housing', label: 'Moradia' }
];

const items: SpendingItem[] = [
  personalItemFixture({ key: 'p:1', personal_id: 1, description: 'Filtro limpo', date: '2026-12-11', amount: 10 }),
  sharedItemFixture({ key: 's:9:2026-12-11', expense_id: 9, description: 'Mercado', date: '2026-12-11', amount: 33.33 }),
  personalItemFixture({ key: 'p:3', personal_id: 3, description: 'Hotel', date: '2026-12-10', amount: 240 }),
  personalItemFixture({ key: 'p:4', personal_id: 4, description: 'Combustível', date: '2026-12-10', amount: 100 }),
  personalItemFixture({ key: 'p:5', personal_id: 5, description: 'Jantar', date: '2026-12-09', amount: 75 })
];

const setup = (props: { items?: SpendingItem[]; hasMore?: boolean; classifyingKey?: string | null } = {}) => {
  const onEdit = vi.fn();
  const onClassify = vi.fn();
  render(
    <SpendingDayList
      items={props.items ?? items}
      hasMore={props.hasMore ?? false}
      categories={categories}
      classifyingKey={props.classifyingKey ?? null}
      onEdit={onEdit}
      onClassify={onClassify}
    />
  );
  return { onEdit, onClassify, user: userEvent.setup() };
};

describe('SpendingDayList', () => {
  it('makes one titled section per day, newest first, each with its own rows', () => {
    setup();

    const titles = screen.getAllByRole('heading', { level: 3 }).map(heading => heading.textContent);
    expect(titles).toEqual(['11 de dez.', '10 de dez.', '09 de dez.']);

    const [first, second, third] = screen.getAllByRole('region');
    expect(within(first).getAllByRole('listitem')).toHaveLength(2);
    expect(within(first).getByText('Mercado')).toBeInTheDocument();
    expect(within(second).getAllByRole('listitem')).toHaveLength(2);
    expect(within(second).getByText('Hotel')).toBeInTheDocument();
    expect(within(third).getAllByRole('listitem')).toHaveLength(1);
    expect(screen.getByRole('group', { name: 'Gastos do mês' })).toBeInTheDocument();
  });

  it('shows the subtotal of every day when nothing else is coming', () => {
    setup();

    expect(screen.getByTestId('day-subtotal-2026-12-11')).toHaveTextContent('R$ 43,33');
    expect(screen.getByTestId('day-subtotal-2026-12-10')).toHaveTextContent('R$ 340,00');
    expect(screen.getByTestId('day-subtotal-2026-12-09')).toHaveTextContent('R$ 75,00');
  });

  it('shows a dash instead of a partial subtotal for the last day while more pages exist', () => {
    setup({ hasMore: true });

    expect(screen.getByTestId('day-subtotal-2026-12-11')).toHaveTextContent('R$ 43,33');
    expect(screen.getByTestId('day-subtotal-2026-12-10')).toHaveTextContent('R$ 340,00');
    const last = screen.getByTestId('day-subtotal-2026-12-09');
    expect(last).toHaveTextContent('—');
    expect(last).not.toHaveTextContent('R$');
    expect(last).toHaveTextContent('Subtotal do dia ainda não disponível');
  });

  it('passes the category choice of a group share through to onClassify', async () => {
    const { user, onClassify } = setup({ classifyingKey: 'p:1' });

    await user.click(screen.getByRole('button', { name: 'Definir categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    expect(onClassify).toHaveBeenCalledWith(expect.objectContaining({ key: 's:9:2026-12-11' }), 'housing');
  });

  it('disables the icon of the item being classified, and only that one', () => {
    setup({ classifyingKey: 's:9:2026-12-11' });

    expect(screen.getByRole('button', { name: 'Definir categoria de Mercado' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Editar Hotel' })).toBeEnabled();
  });

  it('opens the edit of a private expense from its icon', async () => {
    const { user, onEdit } = setup();

    await user.click(screen.getByRole('button', { name: 'Editar Jantar' }));

    expect(onEdit).toHaveBeenCalledWith(expect.objectContaining({ key: 'p:5' }));
  });

  it('renders nothing but the group for an empty list', () => {
    setup({ items: [] });

    expect(screen.queryByRole('heading')).not.toBeInTheDocument();
    expect(screen.queryByRole('listitem')).not.toBeInTheDocument();
  });
});
