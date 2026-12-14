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

  it('keeps the name of the origin in the chip while the new filter is loading', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get).mockResolvedValueOnce({ data: mySpendingFixture() });
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    // A resposta do filtro nunca chega: a tela fica em "carregando" com o filtro já escolhido.
    vi.mocked(axios.get).mockReturnValue(new Promise(() => {}));
    await user.click(screen.getByRole('button', { name: 'Origem' }));
    await user.click(screen.getByRole('menuitem', { name: 'Casa' }));

    expect(await screen.findByRole('progressbar')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Origem: Casa/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Grupo sem gastos no mês/ })).not.toBeInTheDocument();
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

  // --- visão "Por categoria" (TASK-742) ---------------------------------------------------------

  type GetConfig = { params: Record<string, unknown> };
  /** O topo (sem `category`) devolve o mês; cada seção (com `category`) devolve os itens dela. */
  const byCategoryApi = (sections: Record<string, ReturnType<typeof mySpendingFixture>>, top = mySpendingFixture()) => {
    vi.mocked(axios.get).mockImplementation(async (_url: string, config?: unknown) => {
      const params = (config as GetConfig).params;
      const category = params.category as string | undefined;
      return { data: category ? sections[category] ?? mySpendingFixture({ items: [], total_items: 0 }) : top };
    });
  };
  const sectionHeader = (name: RegExp) => screen.getByRole('button', { name });
  const calls = () => vi.mocked(axios.get).mock.calls.map(call => (call[1] as GetConfig).params);

  it('lists the sections in order, opens only the largest and asks the API for its items with the screen origin', async () => {
    // O topo vem com mais páginas por carregar: nesta visão o botão do modo "Por dia" não existe.
    byCategoryApi(
      { none: mySpendingFixture({ items: [sharedItemFixture()], total_items: 1 }) },
      mySpendingFixture({ total_items: 9 })
    );
    renderAt('/meus-gastos?visao=categoria&origem=personal');

    await screen.findByText('Mercado');

    const headers = screen.getAllByRole('button').filter(button => button.hasAttribute('aria-controls'));
    expect(headers.map(button => button.textContent?.replace(/R\$.*/, '').trim())).toEqual([
      'Alimentação',
      'Categoria não informada'
    ]);
    expect(headers.map(button => button.getAttribute('aria-expanded'))).toEqual(['false', 'true']);
    expect(calls()).toEqual([
      { month: '2026-12', page: 1, origin: 'personal' },
      { month: '2026-12', page: 1, origin: 'personal', category: 'none' }
    ]);
    // A lista do modo "Por dia" não aparece junto.
    expect(screen.queryByRole('group', { name: 'Gastos do mês' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Carregar mais' })).not.toBeInTheDocument();
  });

  it('opens another section with one query that carries its category', async () => {
    const user = userEvent.setup();
    byCategoryApi({
      none: mySpendingFixture({ items: [sharedItemFixture()], total_items: 1 }),
      food: mySpendingFixture({ items: [personalItemFixture()], total_items: 1 })
    });
    renderAt('/meus-gastos?visao=categoria');
    await screen.findByText('Mercado');

    await user.click(sectionHeader(/^Alimentação/));

    expect(await screen.findByText('Padaria')).toBeInTheDocument();
    expect(calls().filter(params => params.category === 'food')).toEqual([{ month: '2026-12', page: 1, category: 'food' }]);
  });

  it('"Classificar" filters the screen by "Categoria não informada" through the URL', async () => {
    const user = userEvent.setup();
    byCategoryApi({ none: mySpendingFixture({ items: [sharedItemFixture()], total_items: 1 }) });
    renderAt('/meus-gastos?visao=categoria&mes=2026-11');
    await screen.findByText('R$ 100,00 sem categoria');

    await user.click(screen.getByRole('button', { name: 'Classificar' }));

    await waitFor(() => expect(screen.getByTestId('where')).toHaveTextContent('categoria=none'));
    expect(screen.getByTestId('where')).toHaveTextContent('visao=categoria');
    expect(screen.getByTestId('where')).toHaveTextContent('mes=2026-11');
  });

  it('after classifying inside a section, reloads the top and the open sections (the reload signal)', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue({ data: { expense_id: 10, category: 'housing', category_label: 'Moradia' } });
    byCategoryApi({ none: mySpendingFixture({ items: [sharedItemFixture()], total_items: 1 }) });
    renderAt('/meus-gastos?visao=categoria');
    await screen.findByText('Mercado');
    expect(axios.get).toHaveBeenCalledTimes(2);

    await user.click(screen.getByRole('button', { name: 'Definir categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalledTimes(1));
    // Topo uma vez e a seção aberta uma vez: 2 consultas novas.
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(4));
    expect(calls().slice(2).map(params => params.category)).toEqual(expect.arrayContaining([undefined, 'none']));
  });

  it('does not refetch a section that was never opened after an action', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue({ data: { expense_id: 10, category: 'housing', category_label: 'Moradia' } });
    byCategoryApi({ none: mySpendingFixture({ items: [sharedItemFixture()], total_items: 1 }) });
    renderAt('/meus-gastos?visao=categoria');
    await screen.findByText('Mercado');

    await user.click(screen.getByRole('button', { name: 'Definir categoria de Mercado' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Moradia' }));
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(4));

    expect(calls().some(params => params.category === 'food')).toBe(false);
  });

  it('refetches the sections when the month changes', async () => {
    const user = userEvent.setup();
    byCategoryApi({ none: mySpendingFixture({ items: [sharedItemFixture()], total_items: 1 }) });
    renderAt('/meus-gastos?visao=categoria');
    await screen.findByText('Mercado');

    await user.click(screen.getByRole('button', { name: 'Mês anterior' }));

    await waitFor(() =>
      expect(calls().some(params => params.month === '2026-11' && params.category === 'none')).toBe(true)
    );
  });

  it('leaves the "load more" failure of "Por dia" behind when the view changes', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get)
      .mockResolvedValueOnce({
        data: mySpendingFixture({ items: [personalItemFixture(), sharedItemFixture()], total_items: 3, per_page: 2 })
      })
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockResolvedValue({ data: mySpendingFixture() });
    renderAt('/meus-gastos');
    await user.click(await screen.findByRole('button', { name: 'Carregar mais' }));
    expect(await screen.findByText('Falha ao carregar mais gastos.')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Por categoria' }));

    expect(screen.queryByText('Falha ao carregar mais gastos.')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Tentar novamente' })).not.toBeInTheDocument();
  });

  it('shows the empty message in this view too', async () => {
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({ items: [], total: 0, total_items: 0, by_category: [], origins: [] })
    });
    renderAt('/meus-gastos?visao=categoria');

    expect(await screen.findByText('Você ainda não tem gastos neste mês.')).toBeInTheDocument();
  });

  // --- largura e estados nas duas visões (TASK-743) ---------------------------------------------

  it.each([
    ['Por dia', '/meus-gastos'],
    ['Por categoria', '/meus-gastos?visao=categoria']
  ])('limits the content to 720px, centered, in "%s"', async (_name, entry) => {
    renderAt(entry);
    await screen.findByTestId('spending-total');

    const content = screen.getByTestId('my-spending-content');
    expect(content).toHaveStyle({ maxWidth: '720px', width: '100%', marginLeft: 'auto', marginRight: 'auto' });
    // Sem `contain: inline-size` uma descrição longa alarga o <main> do shell e a tela rola na horizontal (achado da TASK-745).
    expect(getComputedStyle(content).getPropertyValue('contain')).toBe('inline-size');
    expect(within(content).getByTestId('spending-total')).toBeInTheDocument();
    expect(within(content).getByRole('button', { name: 'Adicionar despesa' })).toBeInTheDocument();
  });

  it.each([
    ['Por dia', ''],
    ['Por categoria', '?visao=categoria']
  ])('shows the empty message and no list in "%s", with or without a filter', async (_name, query) => {
    vi.mocked(axios.get).mockResolvedValue({
      data: mySpendingFixture({ items: [], total: 0, total_items: 0, by_category: [], origins: [] })
    });
    const first = renderAt(`/meus-gastos${query}`);
    expect(await screen.findByText('Você ainda não tem gastos neste mês.')).toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'Gastos do mês' })).not.toBeInTheDocument();
    expect(screen.queryByRole('listitem')).not.toBeInTheDocument();
    first.unmount();

    renderAt(`/meus-gastos${query}${query ? '&' : '?'}origem=personal`);
    expect(await screen.findByText('Nenhum gasto com esse filtro neste mês.')).toBeInTheDocument();
  });

  it.each([
    ['Por dia', ''],
    ['Por categoria', '?visao=categoria']
  ])('shows the loading indicator and then the error with "Tentar novamente" in "%s"', async (_name, query) => {
    const user = userEvent.setup();
    let rejectGet: (reason: unknown) => void = () => {};
    vi.mocked(axios.get)
      .mockReturnValueOnce(new Promise((_resolve, reject) => (rejectGet = reject)))
      .mockResolvedValue({ data: mySpendingFixture() });
    renderAt(`/meus-gastos${query}`);

    expect(await screen.findByRole('progressbar')).toBeInTheDocument();
    rejectGet(new Error('Network Error'));
    expect(await screen.findByText('Falha ao carregar seus gastos.')).toBeInTheDocument();
    expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Tentar novamente' }));

    expect(await screen.findByTestId('spending-total')).toBeInTheDocument();
    expect(screen.queryByText('Falha ao carregar seus gastos.')).not.toBeInTheDocument();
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
            expense_type: 'IN_INSTALLMENTS',
            expense_type_label: 'Parcelada',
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
    expect(rows[1]).toHaveTextContent('Parcelada 2/3');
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
    expect(body).toEqual({ description: 'Mercado', date: '2026-12-10', amount: 12.5, category: null, expense_type: 'IN_CASH' });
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
    expect(body).toEqual({ description: 'Padaria', date: '2026-11-05', amount: 60, category: 'food', expense_type: 'IN_CASH' });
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

  // --- tipo da despesa e exclusão por mês (feature 20261213-meus-gastos-tipo-de-despesa, TASK-819) ---

  const typedMonth = (item: ReturnType<typeof personalItemFixture>) =>
    mySpendingFixture({ items: [item], total_items: 1, total: item.amount });

  const fixedItem = (overrides = {}) =>
    personalItemFixture({
      key: 'p:9:2026-11-08',
      personal_id: 9,
      description: 'Aluguel',
      amount: 1500,
      date: '2026-11-08',
      expense_type: 'FIXED',
      expense_type_label: 'Fixa',
      personal: { start_date: '2026-08-08', total_amount: 1500, installments: 1, recurrence_ends_at: null, can_delete: true, edit_locked: false },
      ...overrides
    });

  const chooseType = async (user: ReturnType<typeof userEvent.setup>, dialog: HTMLElement, label: string) => {
    await user.click(within(dialog).getByRole('combobox', { name: 'Tipo' }));
    await user.click(await screen.findByRole('option', { name: label }));
  };

  it('creates an installment expense: sends the type and the number of installments, then reloads the month', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockResolvedValue(personalSaved({ date: '2026-12-10', expense_type: 'IN_INSTALLMENTS' }));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    const dialog = await screen.findByRole('dialog', { name: 'Adicionar despesa' });
    await chooseType(user, dialog, 'Parcelada');
    fireEvent.change(screen.getByLabelText(/^Parcelas/), { target: { value: '6' } });
    fillForm({ description: 'Geladeira', amount: '3000', date: '2026-12-10' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.post).mock.calls[0][1]).toEqual({
      description: 'Geladeira',
      date: '2026-12-10',
      amount: 3000,
      category: null,
      expense_type: 'IN_INSTALLMENTS',
      installments: 6
    });
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('creates a fixed expense without installments', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockResolvedValue(personalSaved({ date: '2026-12-05', expense_type: 'FIXED' }));
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Adicionar despesa' }));
    const dialog = await screen.findByRole('dialog', { name: 'Adicionar despesa' });
    await chooseType(user, dialog, 'Fixa');
    fillForm({ description: 'Internet', amount: '99,90', date: '2026-12-05' });
    await user.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.post).mock.calls[0][1]).toEqual({
      description: 'Internet',
      date: '2026-12-05',
      amount: 99.9,
      category: null,
      expense_type: 'FIXED'
    });
  });

  it('ends a fixed expense from the month on the screen and the same month is reloaded', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get).mockResolvedValue({ data: typedMonth(fixedItem()) });
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'Despesa fixa encerrada a partir de 11/2026.' } });
    renderAt('/meus-gastos?mes=2026-11');
    await screen.findByTestId('spending-total');
    expect(screen.getByText(/Fixa/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Editar Aluguel' }));
    const dialog = await screen.findByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: 'Excluir' }));
    expect(within(dialog).getByText(/deixa de aparecer de novembro de 2026 em diante/)).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Confirmar exclusão' }));

    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    const [url, config] = vi.mocked(axios.delete).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/personal-expenses\/9$/);
    expect(config).toMatchObject({ params: { month: '2026-11' } });
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(lastParams()).toEqual({ month: '2026-11', page: 1 });
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('always sends the month of the screen when deleting, also for a cash expense', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'ok' } });
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Editar Padaria' }));
    const dialog = await screen.findByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: 'Excluir' }));
    await user.click(within(dialog).getByRole('button', { name: 'Confirmar exclusão' }));

    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.delete).mock.calls[0][1]).toMatchObject({ params: { month: '2026-12' } });
  });

  it('keeps the dialog open and shows the server message when a delete is refused', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.get).mockResolvedValue({ data: typedMonth(fixedItem()) });
    vi.mocked(axios.delete).mockRejectedValue({
      response: { status: 422, data: { message: 'x', errors: { month: ['Esse mês está fora do período desta despesa fixa.'] } } }
    });
    renderAt('/meus-gastos?mes=2026-11');
    await screen.findByTestId('spending-total');

    await user.click(screen.getByRole('button', { name: 'Editar Aluguel' }));
    const dialog = await screen.findByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: 'Excluir' }));
    await user.click(within(dialog).getByRole('button', { name: 'Confirmar exclusão' }));

    expect(await within(dialog).findByText('Esse mês está fora do período desta despesa fixa.')).toBeInTheDocument();
    expect(screen.getByRole('dialog')).toBeInTheDocument();
    expect(axios.get).toHaveBeenCalledTimes(1);
  });

  it('a started installment opens locked and with no "Excluir"', async () => {
    const user = userEvent.setup();
    const started = personalItemFixture({
      key: 'p:11:2026-12-05',
      personal_id: 11,
      description: 'Sofá',
      amount: 500,
      date: '2026-12-05',
      installment: { number: 3, total: 6 },
      expense_type: 'IN_INSTALLMENTS',
      expense_type_label: 'Parcelada',
      personal: { start_date: '2026-10-05', total_amount: 3000, installments: 6, recurrence_ends_at: null, can_delete: false, edit_locked: true }
    });
    vi.mocked(axios.get).mockResolvedValue({ data: typedMonth(started) });
    renderAt('/meus-gastos');
    await screen.findByTestId('spending-total');
    expect(screen.getByText(/Parcelada 3\/6/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Editar Sofá' }));
    const dialog = await screen.findByRole('dialog');

    expect(within(dialog).queryByRole('button', { name: 'Excluir' })).not.toBeInTheDocument();
    expect(within(dialog).getByLabelText(/^Valor total/)).toBeDisabled();
    expect(within(dialog).getByLabelText(/^Valor total/)).toHaveValue('3000,00');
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

  it('removes the category with "Categoria não informada", sending "none"', async () => {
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
    expect(vi.mocked(axios.put).mock.calls[0][1]).toEqual({ category: 'none' });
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
