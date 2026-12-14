import { useState } from 'react';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mySpendingFixture, personalItemFixture, sharedItemFixture } from '../types/spending.fixtures';
import type { SpendingCategoryTotal } from '../types/spending';
import SpendingCategorySection from './SpendingCategorySection';

vi.mock('axios');

const row: SpendingCategoryTotal = { category: 'food', label: 'Alimentação', total: 160 };
const categories = [{ key: 'food' as const, label: 'Alimentação' }];

type HarnessProps = { startOpen?: boolean; signal?: number; origin?: string; share?: number; onClassify?: () => void };

const Harness = ({ startOpen = false, signal = 0, origin, share = 0.25, onClassify = () => {} }: HarnessProps) => {
  const [open, setOpen] = useState(startOpen);
  return (
    <MemoryRouter>
      <SpendingCategorySection
        row={row}
        month="2026-12"
        origin={origin}
        share={share}
        open={open}
        onToggle={() => setOpen(value => !value)}
        categories={categories}
        classifyingKey={null}
        onEdit={() => {}}
        onClassify={onClassify}
        reloadSignal={signal}
      />
    </MemoryRouter>
  );
};

const page = (items = [personalItemFixture({ category: 'food', category_label: 'Alimentação' })], extra = {}) =>
  mySpendingFixture({ items, total_items: items.length, ...extra });

describe('SpendingCategorySection', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    localStorage.removeItem('accessToken');
    vi.restoreAllMocks();
  });

  it('never calls the API while closed, and shows the name, the subtotal and a closed header', () => {
    render(<Harness />);

    const header = screen.getByRole('button', { name: /Alimentação/ });
    expect(header).toHaveAttribute('aria-expanded', 'false');
    expect(header).toHaveTextContent('R$ 160,00');
    expect(axios.get).not.toHaveBeenCalled();
  });

  it('fetches once on the first opening, with the category and the screen origin', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: page() });
    const user = userEvent.setup();
    render(<Harness origin="group:1" />);

    await user.click(screen.getByRole('button', { name: /Alimentação/ }));

    await screen.findByText('Padaria');
    expect(axios.get).toHaveBeenCalledTimes(1);
    expect(vi.mocked(axios.get).mock.calls[0][1]).toMatchObject({
      params: { month: '2026-12', page: 1, category: 'food', origin: 'group:1' }
    });
    expect(screen.getByRole('button', { name: /Alimentação/ })).toHaveAttribute('aria-expanded', 'true');
  });

  it('does not fetch again when it is closed and reopened', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: page() });
    const user = userEvent.setup();
    render(<Harness />);
    const header = screen.getByRole('button', { name: /Alimentação/ });

    await user.click(header);
    await screen.findByText('Padaria');
    await user.click(header);
    expect(header).toHaveAttribute('aria-expanded', 'false');
    await user.click(header);

    expect(header).toHaveAttribute('aria-expanded', 'true');
    expect(axios.get).toHaveBeenCalledTimes(1);
  });

  it('fetches right away when it starts open', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: page() });
    render(<Harness startOpen />);

    await screen.findByText('Padaria');
    expect(axios.get).toHaveBeenCalledTimes(1);
  });

  it('links the header to the region it opens', () => {
    render(<Harness />);

    const header = screen.getByRole('button', { name: /Alimentação/ });
    expect(document.getElementById(header.getAttribute('aria-controls') as string)).not.toBeNull();
  });

  it('shows each row with its date, since the section is not grouped by day', async () => {
    vi.mocked(axios.get).mockResolvedValue({
      data: page([personalItemFixture({ date: '2026-12-03' }), sharedItemFixture({ date: '2026-12-05' })])
    });
    render(<Harness startOpen />);

    await screen.findByText('Padaria');
    expect(screen.getAllByRole('listitem')).toHaveLength(2);
    expect(screen.getByText('Padaria').closest('li')).toHaveTextContent('03 de dez.');
  });

  it('loads more without repeating an item', async () => {
    const first = page([personalItemFixture()], { total_items: 2, per_page: 1 });
    const second = page([personalItemFixture({ key: 'p:8', personal_id: 8, description: 'Café' })], {
      total_items: 2,
      per_page: 1,
      page: 2
    });
    vi.mocked(axios.get).mockResolvedValueOnce({ data: first }).mockResolvedValueOnce({ data: second });
    const user = userEvent.setup();
    render(<Harness startOpen />);

    await user.click(await screen.findByRole('button', { name: 'Carregar mais' }));

    await screen.findByText('Café');
    expect(vi.mocked(axios.get).mock.calls[1][1]).toMatchObject({ params: { page: 2, category: 'food' } });
    expect(screen.getAllByRole('listitem')).toHaveLength(2);
    expect(screen.queryByRole('button', { name: 'Carregar mais' })).not.toBeInTheDocument();
  });

  it('shows the error with "Tentar novamente", which fetches again', async () => {
    vi.mocked(axios.get).mockRejectedValueOnce(new Error('rede')).mockResolvedValueOnce({ data: page() });
    const user = userEvent.setup();
    render(<Harness startOpen />);

    expect(await screen.findByText('Falha ao carregar seus gastos.')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Tentar novamente' }));

    await screen.findByText('Padaria');
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('refetches an opened section when the reload signal changes, and does nothing for one never opened', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: page() });
    const closed = render(<Harness signal={0} />);
    closed.rerender(<Harness signal={1} />);
    expect(axios.get).not.toHaveBeenCalled();
    closed.unmount();

    const opened = render(<Harness startOpen signal={0} />);
    await screen.findByText('Padaria');
    expect(axios.get).toHaveBeenCalledTimes(1);

    opened.rerender(<Harness startOpen signal={1} />);
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(2));
  });

  it('draws the proportion bar with the width it was given, clamped to 0–100%', () => {
    const { rerender } = render(<Harness share={0.25} />);
    expect(screen.getByTestId('section-bar-food')).toHaveStyle({ width: '25%' });

    rerender(<Harness share={0} />);
    expect(screen.getByTestId('section-bar-food')).toHaveStyle({ width: '0%' });

    rerender(<Harness share={3} />);
    expect(screen.getByTestId('section-bar-food')).toHaveStyle({ width: '100%' });
  });

  it('passes the category choice of a row to onClassify', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: page([sharedItemFixture({ category: 'food', category_label: 'Alimentação' })]) });
    const onClassify = vi.fn();
    const user = userEvent.setup();
    render(<Harness startOpen onClassify={onClassify} />);

    await user.click(await screen.findByRole('button', { name: /Alterar categoria de Mercado/ }));
    await user.click(within(await screen.findByRole('menu')).getByRole('menuitem', { name: 'Categoria não informada' }));

    expect(onClassify).toHaveBeenCalledWith(expect.objectContaining({ expense_id: 10 }), 'none');
  });
});
