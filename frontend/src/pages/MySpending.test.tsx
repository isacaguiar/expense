import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import MySpending from './MySpending';
import { mySpendingFixture } from '../types/spending.fixtures';

vi.mock('axios');

function Where() {
  const location = useLocation();
  return <p data-testid="where">{location.pathname + location.search}</p>;
}

function renderAt(entry: string) {
  return render(
    <MemoryRouter initialEntries={[entry]}>
      <Routes>
        <Route
          path="/meus-gastos"
          element={
            <>
              <MySpending />
              <Where />
            </>
          }
        />
      </Routes>
    </MemoryRouter>
  );
}

const lastParams = () => {
  const calls = vi.mocked(axios.get).mock.calls;
  return (calls[calls.length - 1][1] as { params: Record<string, unknown> }).params;
};

describe('MySpending (TASK-722)', () => {
  beforeEach(() => {
    // Só a data: os temporizadores reais continuam, para o `waitFor` funcionar.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2026, 11, 15, 12));
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.get).mockResolvedValue({ data: mySpendingFixture() });
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    vi.useRealTimers();
    localStorage.removeItem('accessToken');
    vi.restoreAllMocks();
  });

  it('opens on the current month with no next-month button, and shows the total and the subtotals from the API', async () => {
    renderAt('/meus-gastos');

    expect(await screen.findByTestId('spending-total')).toHaveTextContent('R$ 150,00');
    expect(screen.getByText('dezembro de 2026')).toBeInTheDocument();
    expect(lastParams()).toEqual({ month: '2026-12', page: 1 });
    expect(screen.queryByRole('button', { name: 'Próximo mês' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Mês anterior' })).toBeEnabled();

    const subtotals = within(screen.getByLabelText('Totais por categoria'));
    expect(subtotals.getByText('Alimentação: R$ 50,00')).toBeInTheDocument();
    expect(subtotals.getByText('Sem categoria: R$ 100,00')).toBeInTheDocument();
    expect(screen.queryByText(/Filtro ativo/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Limpar filtros' })).not.toBeInTheDocument();
  });

  it('changes month through the buttons: the URL and the query follow, and next-month comes back', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Mês anterior' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-11', page: 1 }));
    expect(screen.getByTestId('where')).toHaveTextContent('/meus-gastos?mes=2026-11');
    expect(screen.getByText('novembro de 2026')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Próximo mês' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-12', page: 1 }));
    expect(screen.getByTestId('where')).toHaveTextContent(/^\/meus-gastos$/);
    expect(screen.queryByRole('button', { name: 'Próximo mês' })).not.toBeInTheDocument();
  });

  it('reads the month and the filters from the URL, so a reload keeps them', async () => {
    renderAt('/meus-gastos?mes=2026-03&origem=group:1&categoria=food');

    await screen.findByTestId('spending-total');

    expect(lastParams()).toEqual({ month: '2026-03', page: 1, origin: 'group:1', category: 'food' });
    expect(screen.getByText('março de 2026')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Próximo mês' })).toBeInTheDocument();
    expect(screen.getByRole('combobox', { name: 'Origem' })).toHaveTextContent('Casa');
    expect(screen.getByRole('combobox', { name: 'Categoria' })).toHaveTextContent('Alimentação');
  });

  it('ignores an invalid month, origin or category in the URL', async () => {
    renderAt('/meus-gastos?mes=2030-01&origem=group:abc&categoria=comida');

    await screen.findByTestId('spending-total');

    expect(lastParams()).toEqual({ month: '2026-12', page: 1 });
    expect(screen.getByText('dezembro de 2026')).toBeInTheDocument();
  });

  it('stops at January 2020, where the previous-month button is disabled', async () => {
    renderAt('/meus-gastos?mes=2020-01');

    await screen.findByTestId('spending-total');

    expect(screen.getByRole('button', { name: 'Mês anterior' })).toBeDisabled();
  });

  it('puts the origin filter in the URL and the query, shows the active-filter notice and clears it', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('combobox', { name: 'Origem' }));
    await user.click(await screen.findByRole('option', { name: 'Pessoal' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-12', page: 1, origin: 'personal' }));
    expect(screen.getByTestId('where')).toHaveTextContent('/meus-gastos?origem=personal');
    expect(screen.getByText(/Filtro ativo/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Limpar filtros' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-12', page: 1 }));
    expect(screen.getByTestId('where')).toHaveTextContent(/^\/meus-gastos$/);
    expect(screen.queryByText(/Filtro ativo/)).not.toBeInTheDocument();
  });

  it('filters by category, including "Sem categoria", keeping the month in the URL', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos?mes=2026-11');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('combobox', { name: 'Categoria' }));
    await user.click(await screen.findByRole('option', { name: 'Sem categoria' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-11', page: 1, category: 'none' }));
    expect(screen.getByTestId('where')).toHaveTextContent('/meus-gastos?mes=2026-11&categoria=none');
  });

  it('shows the total the API returned for the filter, not a client-side sum', async () => {
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({
        total: 50,
        by_category: [{ category: 'food', label: 'Alimentação', total: 50 }]
      })
    });

    renderAt('/meus-gastos?origem=personal');

    expect(await screen.findByTestId('spending-total')).toHaveTextContent('R$ 50,00');
    expect(screen.getByText('Alimentação: R$ 50,00')).toBeInTheDocument();
    expect(screen.queryByText(/Sem categoria: /)).not.toBeInTheDocument();
  });

  it('keeps the selected origin in the selector even when the month has no item from it', async () => {
    renderAt('/meus-gastos?origem=group:99');

    await screen.findByTestId('spending-total');

    expect(screen.getByRole('combobox', { name: 'Origem' })).toHaveTextContent('Grupo sem gastos no mês');
  });
});
