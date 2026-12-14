import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { SpendingCategoryFilter, SpendingCategoryOption, SpendingOrigin } from '../types/spending';
import SpendingFilters from './SpendingFilters';

const origins: SpendingOrigin[] = [
  { type: 'personal', group_id: null, name: 'Pessoal' },
  { type: 'group', group_id: 1, name: 'Viagem' }
];
const categories: SpendingCategoryOption[] = [
  { key: 'food', label: 'Alimentação' },
  { key: 'housing', label: 'Moradia' }
];

const setup = (props: { origin?: string; category?: SpendingCategoryFilter; origins?: SpendingOrigin[] } = {}) => {
  const onChange = vi.fn();
  render(
    <SpendingFilters origins={props.origins ?? origins} categories={categories} origin={props.origin} category={props.category} onChange={onChange} />
  );
  return { onChange, user: userEvent.setup() };
};

describe('SpendingFilters', () => {
  it('shows two plain chips and no warning, no "Limpar filtros", when nothing is filtered', () => {
    setup();

    expect(screen.getByRole('button', { name: 'Origem' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Categoria' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Limpar filtros' })).not.toBeInTheDocument();
    expect(screen.queryByText(/Filtro ativo/)).not.toBeInTheDocument();
  });

  it('opens the origin menu and emits the chosen origin', async () => {
    const { user, onChange } = setup();

    await user.click(screen.getByRole('button', { name: 'Origem' }));
    const menu = await screen.findByRole('menu');
    expect(within(menu).getAllByRole('menuitem').map(entry => entry.textContent)).toEqual(['Todas', 'Pessoal', 'Viagem']);
    await user.click(within(menu).getByRole('menuitem', { name: 'Viagem' }));

    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange).toHaveBeenCalledWith({ origem: 'group:1' });
  });

  it('lists the categories plus "Categoria não informada" and emits "none" for it', async () => {
    const { user, onChange } = setup();

    await user.click(screen.getByRole('button', { name: 'Categoria' }));
    const menu = await screen.findByRole('menu');
    expect(within(menu).getAllByRole('menuitem').map(entry => entry.textContent)).toEqual([
      'Todas',
      'Alimentação',
      'Moradia',
      'Categoria não informada'
    ]);
    await user.click(within(menu).getByRole('menuitem', { name: 'Categoria não informada' }));

    expect(onChange).toHaveBeenCalledWith({ categoria: 'none' });
  });

  it('closes the menu after a choice', async () => {
    const { user } = setup();

    await user.click(screen.getByRole('button', { name: 'Categoria' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    await waitFor(() => expect(screen.queryByRole('menu')).not.toBeInTheDocument());
  });

  it('emits a category key as chosen', async () => {
    const { user, onChange } = setup();

    await user.click(screen.getByRole('button', { name: 'Categoria' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    expect(onChange).toHaveBeenCalledWith({ categoria: 'housing' });
  });

  it('clears the filter with "Todas"', async () => {
    const { user, onChange } = setup({ origin: 'personal' });

    await user.click(screen.getByRole('button', { name: /Origem: Pessoal/ }));
    await user.click(await screen.findByRole('menuitem', { name: 'Todas' }));

    expect(onChange.mock.calls[0][0]).toStrictEqual({ origem: undefined });
  });

  it('shows the choice in the chip, the warning and "Limpar filtros" when a filter is active', () => {
    setup({ origin: 'group:1', category: 'none' });

    expect(screen.getByRole('button', { name: /Origem: Viagem/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Categoria: Categoria não informada/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Limpar filtros' })).toBeInTheDocument();
    expect(screen.getByText('Filtro ativo: os valores abaixo contam só o que passa nele.')).toBeInTheDocument();
  });

  it('clears only the origin through the x of its chip', async () => {
    const { user, onChange } = setup({ origin: 'group:1', category: 'food' });

    const chip = screen.getByRole('button', { name: /Origem: Viagem/ });
    await user.click(within(chip).getByTestId('CancelIcon'));

    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange.mock.calls[0][0]).toStrictEqual({ origem: undefined });
  });

  it('clears only the category through the x of its chip', async () => {
    const { user, onChange } = setup({ origin: 'group:1', category: 'food' });

    const chip = screen.getByRole('button', { name: /Categoria: Alimentação/ });
    await user.click(within(chip).getByTestId('CancelIcon'));

    expect(onChange.mock.calls[0][0]).toStrictEqual({ categoria: undefined });
  });

  it('clears both filters with "Limpar filtros"', async () => {
    const { user, onChange } = setup({ origin: 'group:1', category: 'food' });

    await user.click(screen.getByRole('button', { name: 'Limpar filtros' }));

    expect(onChange.mock.calls[0][0]).toStrictEqual({ origem: undefined, categoria: undefined });
  });

  it('keeps a selected origin that the month does not have, with a fallback name', async () => {
    const { user } = setup({ origin: 'group:9', origins: [origins[0]] });

    expect(screen.getByRole('button', { name: /Origem: Grupo sem gastos no mês/ })).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Origem:/ }));
    const menu = await screen.findByRole('menu');
    expect(within(menu).getByRole('menuitem', { name: 'Grupo sem gastos no mês' })).toHaveClass('Mui-selected');
  });

  it('names a selected personal origin that the month does not have', () => {
    setup({ origin: 'personal', origins: [origins[1]] });

    expect(screen.getByRole('button', { name: /Origem: Pessoal/ })).toBeInTheDocument();
  });

  it('marks the current choice in the menu, and "Todas" when there is none', async () => {
    const { user } = setup();

    await user.click(screen.getByRole('button', { name: 'Origem' }));
    const menu = await screen.findByRole('menu');
    expect(within(menu).getByRole('menuitem', { name: 'Todas' })).toHaveClass('Mui-selected');
    expect(within(menu).getAllByRole('menuitem').filter(entry => entry.classList.contains('Mui-selected'))).toHaveLength(1);
  });
});
