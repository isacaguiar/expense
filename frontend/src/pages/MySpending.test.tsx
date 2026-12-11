import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import MySpending from './MySpending';
import { mySpendingFixture, personalItemFixture, sharedItemFixture } from '../types/spending.fixtures';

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
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.put).mockReset();
    vi.mocked(axios.delete).mockReset();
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

    expect(screen.getByRole('img', { name: /^Totais por categoria:/ })).toBeInTheDocument();
    expect(screen.getByText('Alimentação: R$ 50,00')).toBeInTheDocument();
    expect(screen.getByText('Categoria não informada: R$ 100,00')).toBeInTheDocument();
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
    expect(screen.getByRole('button', { name: /Origem: Casa/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Categoria: Alimentação/ })).toBeInTheDocument();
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

    await user.click(screen.getByRole('button', { name: 'Origem' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Pessoal' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-12', page: 1, origin: 'personal' }));
    expect(screen.getByTestId('where')).toHaveTextContent('/meus-gastos?origem=personal');
    expect(screen.getByText(/Filtro ativo/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Limpar filtros' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-12', page: 1 }));
    expect(screen.getByTestId('where')).toHaveTextContent(/^\/meus-gastos$/);
    expect(screen.queryByText(/Filtro ativo/)).not.toBeInTheDocument();
  });

  it('filters by category, including "Categoria não informada", keeping the month in the URL', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos?mes=2026-11');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Categoria' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Categoria não informada' }));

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
    expect(screen.queryByText(/Categoria não informada: /)).not.toBeInTheDocument();
  });

  it('keeps the selected origin in the chip even when the month has no item from it', async () => {
    renderAt('/meus-gastos?origem=group:99');

    await screen.findByTestId('spending-total');

    expect(screen.getByRole('button', { name: /Origem: Grupo sem gastos no mês/ })).toBeInTheDocument();
  });

  // --- controle de visão (TASK-740) ------------------------------------------------------------

  it('opens on "Por dia" with no visao in the URL, and the control marks it pressed', async () => {
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    const group = screen.getByRole('group', { name: 'Visão dos gastos' });
    expect(within(group).getByRole('button', { name: 'Por dia' })).toHaveAttribute('aria-pressed', 'true');
    expect(within(group).getByRole('button', { name: 'Por categoria' })).toHaveAttribute('aria-pressed', 'false');
    expect(screen.getByTestId('where')).toHaveTextContent(/^\/meus-gastos$/);
  });

  it('keeps "Por categoria" from ?visao=categoria, and any other value opens "Por dia"', async () => {
    const first = renderAt('/meus-gastos?visao=categoria');
    await screen.findByTestId('spending-total');
    expect(screen.getByRole('button', { name: 'Por categoria' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: 'Por dia' })).toHaveAttribute('aria-pressed', 'false');
    first.unmount();

    renderAt('/meus-gastos?visao=x');
    await screen.findByTestId('spending-total');
    expect(screen.getByRole('button', { name: 'Por dia' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('switches the view through the URL without touching the month or the filters, and "Por dia" drops the parameter', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos?mes=2026-11&origem=group:1&categoria=food');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Por categoria' }));

    expect(screen.getByTestId('where')).toHaveTextContent('/meus-gastos?mes=2026-11&origem=group%3A1&categoria=food&visao=categoria');
    expect(screen.getByRole('button', { name: 'Por categoria' })).toHaveAttribute('aria-pressed', 'true');

    await user.click(screen.getByRole('button', { name: 'Por dia' }));

    expect(screen.getByTestId('where')).toHaveTextContent(/^\/meus-gastos\?mes=2026-11&origem=group%3A1&categoria=food$/);
    expect(screen.getByRole('button', { name: 'Por dia' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('does not unselect the view when the pressed button is clicked again', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos?visao=categoria');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Por categoria' }));

    expect(screen.getByRole('button', { name: 'Por categoria' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByTestId('where')).toHaveTextContent('visao=categoria');
  });

  it('keeps the view when the month changes', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos?visao=categoria');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Mês anterior' }));

    expect(screen.getByTestId('where')).toHaveTextContent('/meus-gastos?visao=categoria&mes=2026-11');
    expect(screen.getByRole('button', { name: 'Por categoria' })).toHaveAttribute('aria-pressed', 'true');
  });

  // --- lista, estados e paginação (TASK-723) ---------------------------------------------------

  it('shows a visible loading state while the month is being fetched', async () => {
    vi.mocked(axios.get).mockReturnValue(new Promise(() => {}));

    renderAt('/meus-gastos');

    expect(await screen.findByRole('progressbar')).toBeInTheDocument();
    expect(screen.queryByTestId('spending-total')).not.toBeInTheDocument();
  });

  it('shows each item with description, date, amount, category and origin, in the order the API sent', async () => {
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({
        items: [
          personalItemFixture(),
          sharedItemFixture({
            key: 's:11:2026-12-02',
            expense_id: 11,
            description: 'Sofá',
            date: '2026-12-02',
            amount: 40,
            installment: { number: 2, total: 3 },
            origin: { type: 'group', group_id: 1, name: 'Casa' }
          })
        ],
        total_items: 2
      })
    });

    renderAt('/meus-gastos');

    const list = await screen.findByRole('group', { name: 'Gastos do mês' });
    const rows = within(list).getAllByRole('listitem');
    expect(rows).toHaveLength(2);
    // Um título por dia, do mais novo ao mais velho, com o subtotal do dia.
    expect(within(list).getAllByRole('heading', { level: 3 }).map(heading => heading.textContent)).toEqual([
      '05 de dez.',
      '02 de dez.'
    ]);
    expect(screen.getByTestId('day-subtotal-2026-12-05')).toHaveTextContent('R$ 50,00');
    expect(screen.getByTestId('day-subtotal-2026-12-02')).toHaveTextContent('R$ 40,00');

    expect(within(rows[0]).getByText('Padaria')).toBeInTheDocument();
    expect(rows[0]).toHaveTextContent('R$ 50,00');
    expect(rows[0]).toHaveTextContent('Pessoal');
    expect(rows[0]).toHaveTextContent('Alimentação');

    expect(within(rows[1]).getByText('Sofá')).toBeInTheDocument();
    expect(rows[1]).toHaveTextContent('R$ 40,00');
    expect(rows[1]).toHaveTextContent('Casa');
    expect(rows[1]).toHaveTextContent('Categoria não informada');
    expect(rows[1]).toHaveTextContent('parcela 2/3');
  });

  it('shows a dash for the last day while more pages exist, and the subtotal once everything is loaded', async () => {
    const user = userEvent.setup();
    const extra = personalItemFixture({ key: 'p:8', personal_id: 8, description: 'Café', amount: 5, date: '2026-12-03' });
    vi.mocked(axios.get)
      .mockResolvedValueOnce({
        data: mySpendingFixture({ items: [personalItemFixture(), sharedItemFixture()], total_items: 3, per_page: 2 })
      })
      .mockResolvedValueOnce({
        data: mySpendingFixture({ items: [extra], total_items: 3, per_page: 2, page: 2 })
      });

    renderAt('/meus-gastos');
    await screen.findByRole('group', { name: 'Gastos do mês' });

    expect(screen.getByTestId('day-subtotal-2026-12-05')).toHaveTextContent('R$ 50,00');
    expect(screen.getByTestId('day-subtotal-2026-12-03')).toHaveTextContent('—');
    expect(screen.getByTestId('day-subtotal-2026-12-03')).not.toHaveTextContent('R$');

    await user.click(screen.getByRole('button', { name: 'Carregar mais' }));

    await waitFor(() => expect(screen.getByTestId('day-subtotal-2026-12-03')).toHaveTextContent('R$ 105,00'));
  });

  it('shows the error with "Tentar novamente", which fetches the month again (CA-09)', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get).mockRejectedValueOnce(new Error('Network Error'));

    renderAt('/meus-gastos');

    expect(await screen.findByText('Falha ao carregar seus gastos.')).toBeInTheDocument();
    expect(screen.queryByTestId('spending-total')).not.toBeInTheDocument();
    expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Tentar novamente' }));

    expect(await screen.findByTestId('spending-total')).toHaveTextContent('R$ 150,00');
    expect(screen.queryByText('Falha ao carregar seus gastos.')).not.toBeInTheDocument();
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('offers "Adicionar despesa" in an empty month, also for a user with no groups', async () => {
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({ total: 0, by_category: [], items: [], total_items: 0, origins: [] })
    });

    renderAt('/meus-gastos');

    expect(await screen.findByText('Você ainda não tem gastos neste mês.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Adicionar despesa' })).toBeInTheDocument();
    expect(screen.getByTestId('spending-total')).toHaveTextContent('R$ 0,00');
    expect(screen.queryByRole('list', { name: 'Gastos do mês' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Carregar mais' })).not.toBeInTheDocument();
  });

  it('says so when a filter leaves the month empty, and still offers to add', async () => {
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({ total: 0, by_category: [], items: [], total_items: 0 })
    });

    renderAt('/meus-gastos?categoria=health');

    expect(await screen.findByText('Nenhum gasto com esse filtro neste mês.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Adicionar despesa' })).toBeInTheDocument();
  });

  it('loads more without duplicating an item and hides the button when everything is in', async () => {
    const user = userEvent.setup();
    const extra = personalItemFixture({ key: 'p:8', personal_id: 8, description: 'Café', amount: 5 });
    vi.mocked(axios.get)
      .mockResolvedValueOnce({
        data: mySpendingFixture({ items: [personalItemFixture(), sharedItemFixture()], total_items: 3, per_page: 2 })
      })
      .mockResolvedValueOnce({
        data: mySpendingFixture({ items: [sharedItemFixture(), extra], total_items: 3, per_page: 2, page: 2 })
      });

    renderAt('/meus-gastos');
    await screen.findByRole('group', { name: 'Gastos do mês' });
    expect(screen.getAllByRole('listitem')).toHaveLength(2);

    await user.click(screen.getByRole('button', { name: 'Carregar mais' }));

    await waitFor(() => expect(screen.getAllByRole('listitem')).toHaveLength(3));
    expect(screen.getAllByText('Mercado')).toHaveLength(1);
    expect(screen.getByText('Café')).toBeInTheDocument();
    expect(lastParams()).toEqual({ month: '2026-12', page: 2 });
    expect(screen.queryByRole('button', { name: 'Carregar mais' })).not.toBeInTheDocument();
    // O total vem do mês inteiro e não muda com a página.
    expect(screen.getByTestId('spending-total')).toHaveTextContent('R$ 150,00');
  });

  it('keeps the loaded items and offers to retry when loading more fails', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get)
      .mockResolvedValueOnce({
        data: mySpendingFixture({ items: [personalItemFixture(), sharedItemFixture()], total_items: 3, per_page: 2 })
      })
      .mockRejectedValueOnce(new Error('Network Error'));

    renderAt('/meus-gastos');
    await screen.findByRole('group', { name: 'Gastos do mês' });

    await user.click(screen.getByRole('button', { name: 'Carregar mais' }));

    expect(await screen.findByText('Falha ao carregar mais gastos.')).toBeInTheDocument();
    expect(screen.getAllByRole('listitem')).toHaveLength(2);
    expect(screen.getByRole('button', { name: 'Tentar novamente' })).toBeEnabled();
  });

  // --- criar, editar e excluir lançamento (TASK-724) -------------------------------------------

  const fillForm = (values: { description?: string; amount?: string; date?: string }) => {
    if (values.description !== undefined) {
      fireEvent.change(screen.getByLabelText(/^Descrição/), { target: { value: values.description } });
    }
    if (values.amount !== undefined) {
      fireEvent.change(screen.getByLabelText(/^Valor/), { target: { value: values.amount } });
    }
    if (values.date !== undefined) {
      fireEvent.change(screen.getByLabelText(/^Data/), { target: { value: values.date } });
    }
  };

  const personalSaved = (overrides = {}) => ({ data: personalItemFixture(overrides) });

  it('creates an expense: sends the body, closes the dialog and reloads the month', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockResolvedValue(personalSaved({ date: '2026-12-10' }));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    const dialog = await screen.findByRole('dialog', { name: 'Adicionar despesa' });
    fillForm({ description: '  Mercado  ', amount: '12,50', date: '2026-12-10' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    const [url, body] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/personal-expenses$/);
    expect(body).toEqual({ description: 'Mercado', date: '2026-12-10', amount: 12.5, category: null });
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('offers "Categoria não informada" in the dialog and sends category null when none is picked', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockResolvedValue(personalSaved({ date: '2026-12-10' }));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    const dialog = await screen.findByRole('dialog', { name: 'Adicionar despesa' });
    await user.click(within(dialog).getByRole('combobox', { name: 'Categoria' }));
    expect(await screen.findByRole('option', { name: 'Categoria não informada' })).toBeInTheDocument();
    await user.keyboard('{Escape}');

    fillForm({ description: 'Padaria', amount: '12,50', date: '2026-12-10' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    expect(vi.mocked(axios.post).mock.calls[0][1]).toMatchObject({ description: 'Padaria', category: null });
  });

  it('clears the filters when a new expense is created, so it does not vanish from the list', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockResolvedValue(personalSaved({ date: '2026-11-10' }));
    renderAt('/meus-gastos?mes=2026-11&origem=group:1&categoria=food');
    await screen.findByTestId('spending-total');
    expect(lastParams()).toMatchObject({ origin: 'group:1', category: 'food' });

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    const dialog = await screen.findByRole('dialog', { name: 'Adicionar despesa' });
    fillForm({ description: 'Padaria', amount: '12,50', date: '2026-11-10' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(screen.getByTestId('where')).toHaveTextContent(/^\/meus-gastos\?mes=2026-11$/));
    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-11', page: 1 }));
    expect(screen.queryByText('Filtro ativo', { exact: false })).not.toBeInTheDocument();
  });

  it('keeps the filters when an existing expense is edited', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue(personalSaved({ date: '2026-12-05', amount: 60 }));
    renderAt('/meus-gastos?mes=2026-12&origem=personal');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Editar Padaria' }));
    const dialog = await screen.findByRole('dialog', { name: 'Editar despesa' });
    fillForm({ amount: '60' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(1));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(screen.getByTestId('where')).toHaveTextContent('origem=personal');
    expect(lastParams()).toMatchObject({ origin: 'personal' });
  });

  it('blocks a wrong value with the message on the field and sends nothing', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    const dialog = await screen.findByRole('dialog');
    fillForm({ description: 'Mercado', amount: '0' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    expect(await within(dialog).findByText(/maior que zero/)).toBeInTheDocument();
    expect(axios.post).not.toHaveBeenCalled();
    expect(screen.getByRole('dialog')).toBeInTheDocument();
  });

  it('keeps the form filled and shows the error when saving fails, and the user can repeat (CA-06)', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockRejectedValueOnce(new Error('Network Error'));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    const dialog = await screen.findByRole('dialog');
    fillForm({ description: 'Mercado', amount: '30', date: '2026-12-10' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    expect(await within(dialog).findByText('Não foi possível salvar o lançamento.')).toBeInTheDocument();
    expect(screen.getByLabelText(/^Descrição/)).toHaveValue('Mercado');
    expect(screen.getByLabelText(/^Valor/)).toHaveValue('30');
    expect(screen.getByLabelText(/^Data/)).toHaveValue('2026-12-10');
    expect(axios.get).toHaveBeenCalledTimes(1);

    vi.mocked(axios.post).mockResolvedValueOnce(personalSaved({ date: '2026-12-10' }));
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(axios.post).toHaveBeenCalledTimes(2);
  });

  it('shows the month of the saved expense when its date is in another month', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockResolvedValue(personalSaved({ date: '2026-11-05' }));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    await screen.findByRole('dialog');
    fillForm({ description: 'Mercado', amount: '30', date: '2026-11-05' });
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-11', page: 1 }));
    expect(screen.getByTestId('where')).toHaveTextContent('/meus-gastos?mes=2026-11');
  });

  it('edits a personal expense and follows it to the new month when the date changes (CA-06)', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue(personalSaved({ date: '2026-11-05', amount: 60 }));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Editar Padaria' }));
    const dialog = await screen.findByRole('dialog', { name: 'Editar despesa' });
    expect(screen.getByLabelText(/^Descrição/)).toHaveValue('Padaria');
    expect(screen.getByLabelText(/^Valor/)).toHaveValue('50,00');
    fillForm({ amount: '60', date: '2026-11-05' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(1));
    const [url, body] = vi.mocked(axios.put).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/personal-expenses\/7$/);
    expect(body).toEqual({ description: 'Padaria', date: '2026-11-05', amount: 60, category: 'food' });
    await waitFor(() => expect(lastParams()).toEqual({ month: '2026-11', page: 1 }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('asks for confirmation before deleting, then deletes and reloads the month', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'ok' } });
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Editar Padaria' }));
    const dialog = await screen.findByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: 'Excluir' }));

    expect(within(dialog).getByText(/Excluir .Padaria.\?/)).toBeInTheDocument();
    expect(axios.delete).not.toHaveBeenCalled();

    await user.click(within(dialog).getByRole('button', { name: 'Confirmar exclusão' }));

    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.delete).mock.calls[0][0]).toMatch(/\/api\/me\/personal-expenses\/7$/);
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('can back out of the delete confirmation without deleting', async () => {
    const user = userEvent.setup();
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Editar Padaria' }));
    const dialog = await screen.findByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: 'Excluir' }));
    await user.click(within(dialog).getByRole('button', { name: 'Voltar' }));

    expect(within(dialog).getByRole('button', { name: 'Salvar' })).toBeInTheDocument();
    expect(axios.delete).not.toHaveBeenCalled();
  });

  it('only personal expenses have an edit button; a group share does not', async () => {
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    expect(screen.getByRole('button', { name: 'Editar Padaria' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Editar Mercado' })).not.toBeInTheDocument();
  });

  // --- categoria dos itens de grupo (TASK-725) -------------------------------------------------

  it('gives a group share a category menu on its icon and a personal expense the edit', async () => {
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    expect(screen.getByRole('button', { name: 'Definir categoria de Mercado' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /categoria de Padaria/ })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Editar Padaria' })).toBeInTheDocument();
    expect(screen.queryAllByRole('combobox', { name: /Categoria de/ })).toEqual([]);
  });

  it('changes the category through the route, then reloads so the item and the totals come from the server', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue({
      data: { expense_id: 10, category: 'housing', category_label: 'Moradia' }
    });
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({
        items: [personalItemFixture(), sharedItemFixture({ category: 'housing', category_label: 'Moradia' })],
        by_category: [
          { category: 'food', label: 'Alimentação', total: 50 },
          { category: 'housing', label: 'Moradia', total: 100 }
        ]
      })
    });

    await user.click(screen.getByRole('button', { name: 'Definir categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(1));
    const [url, body] = vi.mocked(axios.put).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/spending\/classifications\/10$/);
    expect(body).toEqual({ category: 'housing' });

    await waitFor(() => expect(screen.getByRole('button', { name: 'Alterar categoria de Mercado' })).toBeInTheDocument());
    expect(screen.getByText('Mercado').closest('li')).toHaveTextContent('Moradia');
    expect(screen.getByText('Moradia: R$ 100,00')).toBeInTheDocument();
    expect(screen.queryByText('Categoria não informada: R$ 100,00')).not.toBeInTheDocument();
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('disables only the icon of the row being classified while the request is pending', async () => {
    const user = userEvent.setup();
    let resolvePut: (value: unknown) => void = () => {};
    vi.mocked(axios.put).mockReturnValue(new Promise(resolve => (resolvePut = resolve)));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Definir categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    await waitFor(() => expect(screen.getByRole('button', { name: 'Definir categoria de Mercado' })).toBeDisabled());
    expect(screen.getByRole('button', { name: 'Editar Padaria' })).toBeEnabled();

    resolvePut({ data: { expense_id: 10, category: 'housing', category_label: 'Moradia' } });
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(2));
  });

  it('removes the category with "Categoria não informada", sending null', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({
        items: [personalItemFixture(), sharedItemFixture({ category: 'leisure', category_label: 'Lazer' })]
      })
    });
    vi.mocked(axios.put).mockResolvedValue({
      data: { expense_id: 10, category: null, category_label: 'Categoria não informada' }
    });
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Categoria não informada' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.put).mock.calls[0][1]).toEqual({ category: null });
  });

  it('puts the item back on its previous category and shows the error when the change fails', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({
        items: [personalItemFixture(), sharedItemFixture({ category: 'leisure', category_label: 'Lazer' })]
      })
    });
    vi.mocked(axios.put).mockRejectedValue(new Error('Network Error'));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Alterar categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    expect(await screen.findByText('Não foi possível trocar a categoria.')).toBeInTheDocument();
    expect(screen.getByText('Mercado').closest('li')).toHaveTextContent('Lazer');
    expect(axios.get).toHaveBeenCalledTimes(1);
    expect(screen.getByRole('button', { name: 'Alterar categoria de Mercado' })).toBeEnabled();
  });

  it('shows the server message when the expense can no longer be classified (404 of an old sealed cycle)', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockRejectedValue({ response: { status: 404, data: { message: 'Despesa não encontrada.' } } });
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Definir categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    expect(await screen.findByText('Despesa não encontrada.')).toBeInTheDocument();
    expect(screen.getByText('Mercado').closest('li')).toHaveTextContent('Categoria não informada');
  });
});
