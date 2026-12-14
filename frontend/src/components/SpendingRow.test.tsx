import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { personalItemFixture, sharedItemFixture } from '../types/spending.fixtures';
import type { SpendingCategoryOption } from '../types/spending';
import SpendingRow from './SpendingRow';

const categories: SpendingCategoryOption[] = [
  { key: 'food', label: 'Alimentação' },
  { key: 'housing', label: 'Moradia' },
  { key: 'transport', label: 'Transporte' },
  { key: 'health', label: 'Saúde' },
  { key: 'leisure', label: 'Lazer' },
  { key: 'other', label: 'Outros' }
];

const setup = (item = sharedItemFixture(), extra: { classifying?: boolean; showDate?: boolean } = {}) => {
  const onEdit = vi.fn();
  const onClassify = vi.fn();
  render(
    <ul>
      <SpendingRow item={item} categories={categories} classifying={extra.classifying ?? false} onEdit={onEdit} onClassify={onClassify} showDate={extra.showDate} />
    </ul>
  );
  return { onEdit, onClassify, user: userEvent.setup() };
};

describe('SpendingRow', () => {
  it('shows a group share without category with the "?" circle, the written name and the amount', () => {
    setup();

    expect(screen.getByRole('listitem')).toBeInTheDocument();
    expect(screen.getByText('Mercado')).toBeInTheDocument();
    expect(screen.getByText('Categoria não informada')).toBeInTheDocument();
    expect(screen.getByText('R$ 100,00')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Definir categoria de Mercado' })).toBeInTheDocument();
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  });

  it('calls the button "Alterar" and shows the category name in writing when there is one', () => {
    setup(sharedItemFixture({ category: 'food', category_label: 'Alimentação' }));

    expect(screen.getByRole('button', { name: 'Alterar categoria de Mercado' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Definir categoria de Mercado' })).not.toBeInTheDocument();
    expect(screen.getByText('Alimentação')).toBeInTheDocument();
  });

  it('lists the six categories and "Categoria não informada" in the menu and classifies with the key', async () => {
    const { user, onClassify } = setup(sharedItemFixture({ category: 'food', category_label: 'Alimentação' }));

    await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
    const menu = await screen.findByRole('menu');
    expect(within(menu).getAllByRole('menuitem').map(entry => entry.textContent)).toEqual([
      'Categoria não informada',
      'Alimentação',
      'Moradia',
      'Transporte',
      'Saúde',
      'Lazer',
      'Outros'
    ]);
    expect(within(menu).getByRole('menuitem', { name: 'Alimentação' })).toHaveClass('Mui-selected');

    await user.click(within(menu).getByRole('menuitem', { name: 'Lazer' }));

    expect(onClassify).toHaveBeenCalledTimes(1);
    expect(onClassify).toHaveBeenCalledWith(expect.objectContaining({ expense_id: 10 }), 'leisure');
  });

  it('marks "Categoria não informada" as the current choice for an item without category, and nothing else', async () => {
    const { user } = setup();

    await user.click(screen.getByRole('button', { name: 'Definir categoria de Mercado' }));
    const menu = await screen.findByRole('menu');

    expect(within(menu).getByRole('menuitem', { name: 'Categoria não informada' })).toHaveClass('Mui-selected');
    expect(within(menu).getAllByRole('menuitem').filter(entry => entry.classList.contains('Mui-selected'))).toHaveLength(1);
  });

  it('classifies with "none" when "Categoria não informada" is chosen (blank on purpose, never null)', async () => {
    const { user, onClassify } = setup(sharedItemFixture({ category: 'housing', category_label: 'Moradia' }));

    await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Categoria não informada' }));

    expect(onClassify).toHaveBeenCalledTimes(1);
    expect(onClassify).toHaveBeenCalledWith(expect.objectContaining({ expense_id: 10 }), 'none');
  });

  describe('categoria sugerida (feature 20261211-categoria-sugerida-da-despesa)', () => {
    const withSuggestion = (extra = {}) =>
      sharedItemFixture({ suggested_category: 'food', suggested_category_label: 'Alimentação', ...extra });

    it('offers "Voltar à sugerida" with the category name, last, only when the expense has a suggestion (CA-05, CA-15)', async () => {
      const { user } = setup(withSuggestion({ category: 'transport', category_label: 'Transporte' }));

      await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
      const items = within(await screen.findByRole('menu')).getAllByRole('menuitem');

      expect(items.map(entry => entry.textContent)).toEqual([
        'Categoria não informada',
        'Alimentação',
        'Moradia',
        'Transporte',
        'Saúde',
        'Lazer',
        'Outros',
        'Voltar à sugerida: Alimentação'
      ]);
    });

    it('classifies with null when "Voltar à sugerida" is chosen', async () => {
      const { user, onClassify } = setup(withSuggestion({ category: 'transport', category_label: 'Transporte' }));

      await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
      await user.click(await screen.findByRole('menuitem', { name: 'Voltar à sugerida: Alimentação' }));

      expect(onClassify).toHaveBeenCalledTimes(1);
      expect(onClassify).toHaveBeenCalledWith(expect.objectContaining({ expense_id: 10 }), null);
    });

    it('keeps the blank choice as "none" even when there is a suggestion (CA-04)', async () => {
      const { user, onClassify } = setup(withSuggestion({ category: 'food', category_label: 'Alimentação' }));

      await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
      await user.click(await screen.findByRole('menuitem', { name: 'Categoria não informada' }));

      expect(onClassify).toHaveBeenCalledWith(expect.objectContaining({ expense_id: 10 }), 'none');
    });

    it('does not offer "Voltar à sugerida" without a suggestion', async () => {
      const { user } = setup(sharedItemFixture({ category: 'food', category_label: 'Alimentação' }));

      await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
      await screen.findByRole('menu');

      expect(screen.queryByRole('menuitem', { name: /Voltar à sugerida/ })).not.toBeInTheDocument();
    });
  });

  it('disables the icon while the category is being saved', () => {
    setup(sharedItemFixture(), { classifying: true });

    expect(screen.getByRole('button', { name: 'Definir categoria de Mercado' })).toBeDisabled();
  });

  it('opens the edit for a private expense through the icon, with no category menu', async () => {
    const { user, onEdit, onClassify } = setup(personalItemFixture());

    await user.click(screen.getByRole('button', { name: 'Editar Padaria' }));

    expect(onEdit).toHaveBeenCalledWith(expect.objectContaining({ personal_id: 7 }));
    expect(onClassify).not.toHaveBeenCalled();
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /categoria de/i })).not.toBeInTheDocument();
  });

  it('shows the origin, the type with the installment and, when asked, the short date', () => {
    setup(
      sharedItemFixture({
        installment: { number: 2, total: 3 },
        date: '2026-12-10',
        expense_type: 'IN_INSTALLMENTS',
        expense_type_label: 'Parcelada'
      }),
      { showDate: true }
    );

    const line = screen.getByText(/Parcelada 2\/3/);
    expect(line).toHaveTextContent('10 de dez.');
    expect(line).toHaveTextContent('Casa');
    expect(line).toHaveTextContent('Parcelada 2/3');
    expect(line.textContent).toMatch(/^10 de dez\. · Casa · Parcelada 2\/3/);
  });

  it('shows "À Vista" right after the origin of a group quota', () => {
    setup(sharedItemFixture());

    expect(screen.getByText(/Casa/).textContent).toMatch(/^Casa · À Vista/);
  });

  it('shows "Fixa" right after the origin of a personal expense', () => {
    setup(personalItemFixture({ expense_type: 'FIXED', expense_type_label: 'Fixa' }));

    expect(screen.getByText(/Pessoal/).textContent).toMatch(/^Pessoal · Fixa/);
  });

  it('shows no type when the server does not recognise it, keeping the origin', () => {
    setup(sharedItemFixture({ expense_type: null, expense_type_label: null }));

    const line = screen.getByText(/Casa/).textContent ?? '';
    expect(line).toMatch(/^Casa/);
    expect(line).not.toMatch(/À Vista|Fixa|Parcelada/);
  });

  it('hides the date when not asked', () => {
    setup(sharedItemFixture({ date: '2026-12-10' }));

    expect(screen.getByText(/Casa/)).not.toHaveTextContent('dez');
  });

  it('truncates a long description instead of breaking the line', () => {
    setup(sharedItemFixture({ description: 'Compra muito longa '.repeat(8) }));

    const description = screen.getByText(/Compra muito longa/);
    expect(description).toHaveClass('MuiTypography-noWrap');
  });

  it('does not offer a menu for a group share without an expense id, but still names its category', () => {
    setup(sharedItemFixture({ expense_id: null, category: 'food', category_label: 'Alimentação' }));

    expect(screen.queryByRole('button')).not.toBeInTheDocument();
    expect(screen.getByLabelText('Alimentação')).toBeInTheDocument();
  });
});
