import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mySpendingFixture, personalItemFixture } from '../types/spending.fixtures';
import type { MySpending, SpendingCategoryFilter, SpendingCategoryTotal } from '../types/spending';
import SpendingCategoryView from './SpendingCategoryView';

vi.mock('axios');

const rows: SpendingCategoryTotal[] = [
  { category: 'food', label: 'Alimentação', total: 160 },
  { category: 'housing', label: 'Moradia', total: 240 },
  { category: 'none', label: 'Categoria não informada', total: 300 },
  { category: 'health', label: 'Saúde', total: 100 }
];

const spending = (over: Partial<MySpending> = {}) => mySpendingFixture({ total: 800, by_category: rows, ...over });

type Props = {
  data?: MySpending;
  month?: string;
  origin?: string;
  category?: SpendingCategoryFilter;
  onChange?: (changes: object) => void;
};

const view = ({ data = spending(), month = '2026-12', origin, category, onChange = () => {} }: Props = {}) => (
  <MemoryRouter>
    <SpendingCategoryView
      data={data}
      month={month}
      origin={origin}
      category={category}
      classifyingKey={null}
      onEdit={() => {}}
      onClassify={() => {}}
      onChange={onChange}
      reloadSignal={0}
    />
  </MemoryRouter>
);

const sectionHeaders = () => screen.queryAllByRole('button').filter(button => button.hasAttribute('aria-expanded'));
const names = () => sectionHeaders().map(button => button.textContent ?? '');

describe('SpendingCategoryView', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.get).mockResolvedValue({ data: mySpendingFixture({ items: [personalItemFixture()], total_items: 1 }) });
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    localStorage.removeItem('accessToken');
    vi.restoreAllMocks();
  });

  it('orders the sections by value, with "Categoria não informada" last even when it is the largest', () => {
    render(view());

    const order = names().map(text => text.replace(/R\$.*/, '').trim());
    expect(order).toEqual(['Moradia', 'Alimentação', 'Saúde', 'Categoria não informada']);
  });

  it('opens only the section of the largest value, even when it is "Categoria não informada"', async () => {
    render(view());

    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.get).mock.calls[0][1]).toMatchObject({ params: { category: 'none' } });
    const expanded = sectionHeaders().filter(button => button.getAttribute('aria-expanded') === 'true');
    expect(expanded).toHaveLength(1);
    expect(expanded[0]).toHaveTextContent('Categoria não informada');
  });

  it('opens the largest real category when "Categoria não informada" is not the largest', async () => {
    render(view({ data: spending({ by_category: [rows[0], rows[1], { ...rows[2], total: 10 }, rows[3]] }) }));

    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.get).mock.calls[0][1]).toMatchObject({ params: { category: 'housing' } });
  });

  it('draws each bar as the category total over the month total', () => {
    render(view());

    expect(screen.getByTestId('section-bar-housing')).toHaveStyle({ width: '30%' });
    expect(screen.getByTestId('section-bar-food')).toHaveStyle({ width: '20%' });
    expect(screen.getByTestId('section-bar-health')).toHaveStyle({ width: '12.5%' });
  });

  it('draws empty bars when the month total is zero', () => {
    render(view({ data: spending({ total: 0 }) }));

    expect(screen.getByTestId('section-bar-housing')).toHaveStyle({ width: '0%' });
  });

  it('shows the value, not a count, in the triage notice and applies the "none" filter on "Classificar"', async () => {
    const onChange = vi.fn();
    const user = userEvent.setup();
    render(view({ onChange }));

    expect(screen.getByText('R$ 300,00 sem categoria')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Classificar' }));

    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange).toHaveBeenCalledWith({ categoria: 'none' });
  });

  it('hides the triage notice when nothing is uncategorized or the amount is zero', () => {
    const { rerender } = render(view({ data: spending({ by_category: [rows[0], rows[1]] }) }));
    expect(screen.queryByRole('button', { name: 'Classificar' })).not.toBeInTheDocument();

    rerender(view({ data: spending({ by_category: [rows[0], { ...rows[2], total: 0 }] }) }));
    expect(screen.queryByRole('button', { name: 'Classificar' })).not.toBeInTheDocument();
  });

  it('hides the triage notice when the screen is already filtered by "none"', () => {
    render(view({ category: 'none', data: spending({ by_category: [rows[2]] }) }));

    expect(screen.queryByRole('button', { name: 'Classificar' })).not.toBeInTheDocument();
    expect(sectionHeaders()).toHaveLength(1);
  });

  it('shows a single, already open section when filtered by a category', async () => {
    render(view({ category: 'food', data: spending({ by_category: [rows[0]] }) }));

    expect(sectionHeaders()).toHaveLength(1);
    expect(screen.getByRole('button', { name: /Alimentação/ })).toHaveAttribute('aria-expanded', 'true');
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(1));
  });

  it('keeps only the filtered category even if the data carries others', () => {
    render(view({ category: 'food' }));

    expect(sectionHeaders()).toHaveLength(1);
  });

  it('lets the user open another section and close the first, one query per first opening', async () => {
    const user = userEvent.setup();
    render(view());
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(1));

    await user.click(screen.getByRole('button', { name: /Moradia/ }));
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(2));
    expect(screen.getByRole('button', { name: /Moradia/ })).toHaveAttribute('aria-expanded', 'true');

    await user.click(screen.getByRole('button', { name: /Categoria não informada/ }));
    expect(screen.getByRole('button', { name: /Categoria não informada/ })).toHaveAttribute('aria-expanded', 'false');
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('forgets what was opened and reopens the largest when the month changes', async () => {
    const user = userEvent.setup();
    const { rerender } = render(view());
    await user.click(screen.getByRole('button', { name: /Moradia/ }));
    expect(screen.getByRole('button', { name: /Moradia/ })).toHaveAttribute('aria-expanded', 'true');

    rerender(view({ month: '2026-11' }));

    expect(screen.getByRole('button', { name: /Moradia/ })).toHaveAttribute('aria-expanded', 'false');
    expect(screen.getByRole('button', { name: /Categoria não informada/ })).toHaveAttribute('aria-expanded', 'true');
  });

  it('shows nothing but the empty list when there are no categories', () => {
    render(view({ data: spending({ total: 0, by_category: [] }) }));

    expect(sectionHeaders()).toHaveLength(0);
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });
});
