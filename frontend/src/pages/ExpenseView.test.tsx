import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ExpenseView from './ExpenseView';
import { INVALID_MONEY_MESSAGE } from '../utils/money';

vi.mock('axios');

const navigateMock = vi.fn();

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return {
    ...actual,
    useNavigate: () => navigateMock,
    useParams: () => ({ id: '1', expenseId: '9' }),
  };
});

const members = [
  { id: 500, name: 'Isac' },
  { id: 501, name: 'João' },
];

const expenseDetail = {
  id: 9,
  description: 'Aluguel',
  total_value: '1200.00',
  date_payment: '2026-08-01',
  expense_type: 'FIXED' as const,
  user_payer_id: 500,
  payers: [{ id: 500, name: 'Isac' }, { id: 501, name: 'João' }],
};

function mockGetResponses(overrides: { expense?: unknown; members?: unknown } = {}) {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.includes('/expenses/9')) {
      return Promise.resolve({ data: overrides.expense ?? expenseDetail });
    }
    if (url.includes('/members')) {
      return Promise.resolve({ data: overrides.members ?? members });
    }
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
}

describe('ExpenseView', () => {
  beforeEach(() => {
    navigateMock.mockClear();
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.put).mockReset();
    mockGetResponses();
  });

  it('shows the expense details fetched by id', async () => {
    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    expect(await screen.findByText('Aluguel')).toBeInTheDocument();
    expect(screen.getByText('R$ 1.200,00')).toBeInTheDocument();
    expect(screen.getByText('Fixa')).toBeInTheDocument();
    expect(await screen.findByText('Credor:')).toBeInTheDocument();
    expect(screen.getAllByText('Isac').length).toBeGreaterThan(0);

    expect(vi.mocked(axios.get).mock.calls.some(call => (call[0] as string).includes('/api/expenses/9'))).toBe(true);
  });

  // Uma parcelada era rotulada "Variável", indistinguível de uma à vista, e o
  // modal da listagem dizia "Parcelada n/N" para a mesma despesa. Backlog 039 /
  // docs/feature/concluidas/202609/20260912-expense-view-tipo-e-pagadores/plan.md §1.
  it('labels an IN_INSTALLMENTS expense with the number of installments', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        expense_type: 'IN_INSTALLMENTS',
        installments: 6,
        total_value: '1754.40',
        quotas: [{ number: 1, date_expected: '2026-06-01', paid: false, payment_proof_url: null, value_quota: '292.40' }],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    expect(await screen.findByText('Parcelada (6x)')).toBeInTheDocument();
    expect(screen.queryByText('Variável')).not.toBeInTheDocument();
  });

  it('labels an IN_CASH expense as "À Vista"', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        expense_type: 'IN_CASH',
        installments: 1,
        total_value: '100.00',
        quotas: [{ number: 1, date_expected: '2026-08-01', paid: false, payment_proof_url: null, value_quota: '100.00' }],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    expect(await screen.findByText('À Vista')).toBeInTheDocument();
    expect(screen.queryByText('Variável')).not.toBeInTheDocument();
  });

  // `show()` devolve o model cru, e o cast `date` do Laravel serializa em
  // ISO-8601 com Z — verificado no próprio model: `new Expense(['date_payment'
  // => '2026-08-01'])->toJson()` dá "2026-08-01T00:00:00.000000Z". `new Date()`
  // dessa string é meia-noite UTC e cai no dia anterior em fuso negativo (bug
  // do item de backlog 013). Este assert só guarda o bug porque a suíte roda
  // fixada em America/Sao_Paulo — ver src/suiteTimezone.test.ts.
  it('shows the payment date without shifting a day back when the API sends ISO-8601', async () => {
    mockGetResponses({ expense: { ...expenseDetail, date_payment: '2026-08-01T00:00:00.000000Z' } });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    expect(await screen.findByText('01/08/2026')).toBeInTheDocument();
    expect(screen.queryByText('31/07/2026')).not.toBeInTheDocument();
  });

  it('shows the payment date when the API sends the short YYYY-MM-DD form', async () => {
    mockGetResponses({ expense: { ...expenseDetail, date_payment: '2026-08-01' } });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    expect(await screen.findByText('01/08/2026')).toBeInTheDocument();
  });

  // 6 x R$ 292,40 = R$ 1.754,40 exatos; as quotas vêm fora de ordem de
  // propósito, para provar a ordenação por `number` (as datas de uma parcelada
  // podem ter sido deslocadas em massa em produção — ver as TASK-003/004 de
  // docs/feature/concluidas/202609/20260904-detalhe-despesa-tipo-parcela-valores/).
  const installmentsExpense = {
    ...expenseDetail,
    expense_type: 'IN_INSTALLMENTS' as const,
    installments: 6,
    total_value: '1754.40',
    value_per_person: 877.2,
    quotas: [
      { number: 3, date_expected: '2026-07-01T00:00:00.000000Z', paid: false, payment_proof_url: null, value_quota: '292.40', value_per_person: 146.2 },
      { number: 1, date_expected: '2026-05-01T00:00:00.000000Z', paid: true, payment_proof_url: null, value_quota: '292.40', value_per_person: 146.2 },
      { number: 6, date_expected: '2026-10-01T00:00:00.000000Z', paid: false, payment_proof_url: null, value_quota: '292.40', value_per_person: 146.2 },
      { number: 2, date_expected: '2026-06-01T00:00:00.000000Z', paid: true, payment_proof_url: null, value_quota: '292.40', value_per_person: 146.2 },
      { number: 5, date_expected: '2026-09-01T00:00:00.000000Z', paid: false, payment_proof_url: null, value_quota: '292.40', value_per_person: 146.2 },
      { number: 4, date_expected: '2026-08-01T00:00:00.000000Z', paid: false, payment_proof_url: null, value_quota: '292.40', value_per_person: 146.2 },
    ],
  };

  it('lists every installment in order, with month, value, per-person share and paid status', async () => {
    mockGetResponses({ expense: installmentsExpense });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    expect(await screen.findByText('Parcelas')).toBeInTheDocument();
    expect(screen.getByText(/Total da despesa: R\$ 1\.754,40 em 6x/)).toBeInTheDocument();

    // Ordenado por `number`, não pela ordem em que o payload chegou.
    expect(screen.getAllByText(/^[1-6]\/6$/).map(el => el.textContent)).toEqual([
      '1/6',
      '2/6',
      '3/6',
      '4/6',
      '5/6',
      '6/6',
    ]);

    // Meses: a parcela 1 é 2026-05-01 em ISO-8601 (meia-noite UTC). Em fuso
    // negativo, `new Date(string)` daria 04/2026 — ver backlog 013.
    ['05/2026', '06/2026', '07/2026', '08/2026', '09/2026', '10/2026'].forEach(month => {
      expect(screen.getByText(month)).toBeInTheDocument();
    });
    expect(screen.queryByText('04/2026')).not.toBeInTheDocument();

    expect(screen.getAllByText('R$ 292,40')).toHaveLength(6);
    // 2 pagadores na fixture → 292,40 / 2; o valor vem da API (value_per_person da quota).
    expect(screen.getAllByText(/R\$ 146,20 por pessoa/)).toHaveLength(6);

    expect(screen.getAllByText('Paga')).toHaveLength(2);
    expect(screen.getAllByText('Pendente')).toHaveLength(4);
  });

  // No modo de visualização os pagadores não apareciam em lugar nenhum — só no
  // modo de edição, como checkboxes. Backlog 039 / specify.md §3.3.
  it('lists each payer with their share of the total and marks only the creditor', async () => {
    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    // Escopado na seção: "Isac" também aparece na linha do credor, acima.
    const section = (await screen.findByText('Pagadores')).parentElement as HTMLElement;

    expect(within(section).getByText('Isac')).toBeInTheDocument();
    expect(within(section).getByText('João')).toBeInTheDocument();

    // total_value 1200,00 / 2 pagadores
    expect(within(section).getAllByText('R$ 600,00')).toHaveLength(2);

    // user_payer_id é 500 (Isac) — só a linha dele leva a marcação.
    expect(within(section).getAllByText(/\(credor\)/)).toHaveLength(1);
    expect(within(section).getByText('Isac').textContent).toMatch(/\(credor\)/);
    expect(within(section).getByText('João').textContent).not.toMatch(/\(credor\)/);
  });

  it('splits the share by the number of payers, not by a fixed pair', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        total_value: '900.00',
        payers: [
          { id: 500, name: 'Isac' },
          { id: 501, name: 'João' },
          { id: 502, name: 'Ana' },
        ],
      },
      members: [...members, { id: 502, name: 'Ana' }],
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    const section = (await screen.findByText('Pagadores')).parentElement as HTMLElement;
    expect(within(section).getAllByText('R$ 300,00')).toHaveLength(3);
  });

  // O servidor devolve o valor por pessoa (`value_per_person`, por quota e na despesa) e a tela o
  // usa sempre que ele vem — inclusive `0`. O cálculo local (`valuePerPersonFallback`) só cobre o
  // campo ausente (janela de deploy em que o web novo fala com um backend ainda sem o campo).
  describe('valor por pessoa: a API manda, o cálculo local só cobre o campo ausente (feature 20261215-web-usa-rateio-do-backend)', () => {
    const renderView = () =>
      render(
        <MemoryRouter>
          <ExpenseView />
        </MemoryRouter>
      );

    const payersSection = async () => (await screen.findByText('Pagadores')).parentElement as HTMLElement;

    // 2 parcelas de R$ 292,40 e 2 pagadores; `perPerson` entra nas quotas só quando informado.
    const twoInstallments = (perPerson?: number, valueQuota = '292.40', total = '584.80') => ({
      ...expenseDetail,
      expense_type: 'IN_INSTALLMENTS' as const,
      installments: 2,
      total_value: total,
      quotas: [1, 2].map(number => ({
        number,
        date_expected: `2026-0${number + 4}-01T00:00:00.000000Z`,
        paid: false,
        payment_proof_url: null,
        value_quota: valueQuota,
        ...(perPerson === undefined ? {} : { value_per_person: perPerson }),
      })),
    });

    it('shows the value_per_person of the expense for every payer, even when it differs from the local split', async () => {
      mockGetResponses({ expense: { ...expenseDetail, total_value: '1200.00', value_per_person: 0.2 } });

      renderView();

      const section = await payersSection();
      expect(within(section).getAllByText('R$ 0,20')).toHaveLength(2);
      expect(within(section).queryByText('R$ 600,00')).not.toBeInTheDocument();
    });

    it('keeps a value_per_person of 0 sent by the API instead of falling back to the local split', async () => {
      mockGetResponses({ expense: { ...expenseDetail, total_value: '1200.00', value_per_person: 0 } });

      renderView();

      const section = await payersSection();
      expect(within(section).getAllByText('R$ 0,00')).toHaveLength(2);
      expect(within(section).queryByText('R$ 600,00')).not.toBeInTheDocument();
    });

    it('falls back to the local split when the API sends no value_per_person, rounding half a cent up like the server', async () => {
      // 0,29 / 2 = 0,145 → o servidor (round() do PHP) dá 0,15; a conta em ponto flutuante dava 0,14.
      mockGetResponses({ expense: { ...expenseDetail, total_value: '0.29' } });

      renderView();

      const section = await payersSection();
      expect(within(section).getAllByText('R$ 0,15')).toHaveLength(2);
      expect(within(section).queryByText('R$ 0,14')).not.toBeInTheDocument();
      expect(document.body.textContent).not.toContain('NaN');
    });

    it('shows the value_per_person of each installment from the API, even when it differs from the local split', async () => {
      mockGetResponses({ expense: twoInstallments(0.2) });

      renderView();

      await screen.findByText('Parcelas');
      expect(screen.getAllByText(/R\$ 0,20 por pessoa/)).toHaveLength(2);
      expect(screen.queryByText(/R\$ 146,20 por pessoa/)).not.toBeInTheDocument();
    });

    it('keeps a value_per_person of 0 on an installment instead of falling back to the local split', async () => {
      mockGetResponses({ expense: twoInstallments(0) });

      renderView();

      await screen.findByText('Parcelas');
      expect(screen.getAllByText(/R\$ 0,00 por pessoa/)).toHaveLength(2);
      expect(screen.queryByText(/R\$ 146,20 por pessoa/)).not.toBeInTheDocument();
    });

    it('falls back to the local split per installment when the API sends no value_per_person', async () => {
      mockGetResponses({ expense: twoInstallments(undefined, '0.29', '0.58') });

      renderView();

      await screen.findByText('Parcelas');
      expect(screen.getAllByText(/R\$ 0,15 por pessoa/)).toHaveLength(2);
      expect(screen.queryByText(/R\$ 0,14 por pessoa/)).not.toBeInTheDocument();
      expect(document.body.textContent).not.toContain('NaN');
    });
  });

  it('does not list installments for an IN_CASH expense', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        expense_type: 'IN_CASH',
        installments: 1,
        total_value: '100.00',
        quotas: [{ number: 1, date_expected: '2026-08-01T00:00:00.000000Z', paid: false, payment_proof_url: null, value_quota: '100.00' }],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('À Vista');
    expect(screen.queryByText('Parcelas')).not.toBeInTheDocument();
    expect(screen.queryByText(/Total da despesa/)).not.toBeInTheDocument();
  });

  // Despesa FIXED nasce sem Quota na competência (ExpenseController::pay()
  // materializa sob demanda), então seu `quotas[]` é esparso — os meses pagos,
  // não um cronograma. Listar aquilo como "Parcelas" seria mentira de tela.
  it('does not list installments for a FIXED expense even when it has quotas', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        quotas: [
          { number: 1, date_expected: '2026-07-01T00:00:00.000000Z', paid: true, payment_proof_url: null, value_quota: '1200.00' },
          { number: 2, date_expected: '2026-08-01T00:00:00.000000Z', paid: true, payment_proof_url: null, value_quota: '1200.00' },
        ],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Fixa');
    expect(screen.queryByText('Parcelas')).not.toBeInTheDocument();
    expect(screen.queryByText(/Total da despesa/)).not.toBeInTheDocument();
  });

  it('shows "não encontrada" with a link back when the expense does not exist or is not accessible', async () => {
    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/expenses/9')) {
        return Promise.reject({ response: { status: 404 } });
      }
      return Promise.resolve({ data: members });
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    expect(await screen.findByText('Despesa não encontrada')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Voltar para a listagem' })).toHaveAttribute(
      'href',
      '/groups/1/expenses'
    );
  });

  it('redirects to login on a 401', async () => {
    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/expenses/9')) {
        return Promise.reject({ response: { status: 401 } });
      }
      return Promise.resolve({ data: members });
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await waitFor(() => {
      expect(navigateMock).toHaveBeenCalledWith('/', { replace: true });
    });
  });

  describe('categoria sugerida na edição (feature 20261211-categoria-sugerida-da-despesa)', () => {
    const categoryField = () => screen.getByRole('combobox', { name: /categoria \(sugerida\)/i });

    async function openEditing(expense: unknown) {
      const user = userEvent.setup();
      vi.mocked(axios.put).mockResolvedValue({ data: {} });
      mockGetResponses({ expense });
      render(
        <MemoryRouter>
          <ExpenseView />
        </MemoryRouter>
      );
      await screen.findByText('Aluguel');
      await user.click(screen.getByRole('button', { name: 'Editar' }));
      await screen.findByText('Editar despesa');
      return user;
    }

    const savedPayload = async () => {
      await waitFor(() => expect(axios.put).toHaveBeenCalled());
      return vi.mocked(axios.put).mock.calls[0][1] as Record<string, unknown>;
    };

    it('opens with the current suggestion and sends it back unchanged', async () => {
      const user = await openEditing({ ...expenseDetail, suggested_category: 'housing' });

      expect(categoryField()).toHaveTextContent('Moradia');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect((await savedPayload()).suggested_category).toBe('housing');
    });

    it('changes the suggestion and sends the new key', async () => {
      const user = await openEditing({ ...expenseDetail, suggested_category: 'housing' });

      await user.click(categoryField());
      await user.click(await screen.findByRole('option', { name: 'Lazer' }));
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect((await savedPayload()).suggested_category).toBe('leisure');
    });

    it('clears the suggestion with "Sem sugestão" and sends null', async () => {
      const user = await openEditing({ ...expenseDetail, suggested_category: 'housing' });

      await user.click(categoryField());
      await user.click(await screen.findByRole('option', { name: 'Sem sugestão' }));
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect((await savedPayload()).suggested_category).toBeNull();
    });

    it('opens on "Sem sugestão" when the expense has none or an unknown key, and sends null', async () => {
      for (const suggested of [undefined, null, 'categoria-removida']) {
        vi.mocked(axios.put).mockReset();
        vi.mocked(axios.put).mockResolvedValue({ data: {} });
        const { unmount } = (() => {
          mockGetResponses({ expense: { ...expenseDetail, suggested_category: suggested } });
          return render(
            <MemoryRouter>
              <ExpenseView />
            </MemoryRouter>
          );
        })();
        const user = userEvent.setup();
        await screen.findByText('Aluguel');
        await user.click(screen.getByRole('button', { name: 'Editar' }));
        await screen.findByText('Editar despesa');

        expect(categoryField()).toHaveTextContent('Sem sugestão');
        await user.click(screen.getByRole('button', { name: 'Salvar' }));
        expect((await savedPayload()).suggested_category).toBeNull();
        unmount();
      }
    });

    it('shows the server refusal (closed competence) and keeps editing', async () => {
      const user = await openEditing({ ...expenseDetail, suggested_category: 'housing' });
      vi.mocked(axios.put).mockRejectedValue({
        response: { data: { error: 'Não é possível alterar dados de uma competência já fechada.' } },
      });

      await user.click(categoryField());
      await user.click(await screen.findByRole('option', { name: 'Lazer' }));
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await screen.findByText('Não é possível alterar dados de uma competência já fechada.')).toBeInTheDocument();
      expect(screen.getByText('Editar despesa')).toBeInTheDocument();
    });
  });

  it('enters edit mode with the current values pre-filled and saves via PUT', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue({ data: {} });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    await user.click(screen.getByRole('button', { name: 'Editar' }));

    expect(await screen.findByText('Editar despesa')).toBeInTheDocument();
    expect(screen.getByDisplayValue('Aluguel')).toBeInTheDocument();

    await user.clear(screen.getByLabelText('Descrição'));
    await user.type(screen.getByLabelText('Descrição'), 'Aluguel reajustado');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalled());
    const [url, payload] = vi.mocked(axios.put).mock.calls[0];
    expect(url).toContain('/api/expenses/9');
    expect(payload).toMatchObject({
      description: 'Aluguel reajustado',
      user_payer_id: 500,
      payers: [500, 501],
      // Regressão: total_value vem da API como "1200.00" (formato de
      // máquina). Sem reformatar pro padrão pt-BR que o parser de Valor
      // espera, salvar sem tocar no campo mandava 120000 (multiplicado por
      // ~100) em vez de 1200.
      total_value: 1200,
    });
    // Fixa não troca de tipo nem tem cronograma: nenhum campo de tipo vai no PUT.
    expect(payload).not.toHaveProperty('expense_type');
    expect(payload).not.toHaveProperty('installments');
    expect(payload).not.toHaveProperty('quotas');
  });

  it('does not corrupt total_value when saving without touching the Valor field', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue({ data: {} });

    mockGetResponses({ expense: { ...expenseDetail, total_value: '1234.56' } });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    await user.click(screen.getByRole('button', { name: 'Editar' }));
    await screen.findByText('Editar despesa');

    // O campo já vem pré-preenchido no formato pt-BR (não o formato cru da API).
    expect(screen.getByDisplayValue('1.234,56')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalled());
    const [, payload] = vi.mocked(axios.put).mock.calls[0];
    expect(payload).toMatchObject({ total_value: 1234.56 });
  });

  // docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §5 (specify §2.2, backlog 197): a tela
  // preenche o campo com `formatMoneyInput` (ponto de milhar) e o salvar lê de volta com `parseMoney`. A conta
  // antiga tirava só o primeiro ponto: uma despesa de R$ 1.000.000,00 aberta só para trocar a descrição
  // era regravada como 1000, porque todo salvamento reenvia `total_value`.
  describe('valor da edição: o que a tela preenche é lido de volta igual', () => {
    async function openEdit(totalValue = '1200.00') {
      const user = userEvent.setup();
      vi.mocked(axios.put).mockResolvedValue({ data: {} });
      mockGetResponses({ expense: { ...expenseDetail, total_value: totalValue } });

      render(
        <MemoryRouter>
          <ExpenseView />
        </MemoryRouter>
      );

      await screen.findByText('Aluguel');
      await user.click(screen.getByRole('button', { name: 'Editar' }));
      await screen.findByText('Editar despesa');
      return user;
    }

    async function savedPayload() {
      await waitFor(() => expect(axios.put).toHaveBeenCalled());
      return vi.mocked(axios.put).mock.calls[0][1] as Record<string, unknown>;
    }

    it.each([
      ['999999.99', '999.999,99', 999999.99],
      ['1000000.00', '1.000.000,00', 1000000],
      ['1234567.89', '1.234.567,89', 1234567.89],
      ['12345678.90', '12.345.678,90', 12345678.9],
    ])('opens %s as %s and, saved only with another description, resends %d', async (total, shown, expected) => {
      const user = await openEdit(total);

      expect(screen.getByLabelText('Valor')).toHaveValue(shown);

      await user.clear(screen.getByLabelText('Descrição'));
      await user.type(screen.getByLabelText('Descrição'), 'Aluguel do mês');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await savedPayload()).toMatchObject({ description: 'Aluguel do mês', total_value: expected });
    });

    it.each([
      ['100.50', 100.5],
      ['1.200,00', 1200],
    ])('reads the typed value %j as %d', async (typed, expected) => {
      const user = await openEdit();

      await user.clear(screen.getByLabelText('Valor'));
      await user.type(screen.getByLabelText('Valor'), typed);
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await savedPayload()).toMatchObject({ total_value: expected });
    });

    it.each(['1.234', '0', 'abc'])('does not send the value %j and says how to write it', async typed => {
      const user = await openEdit();

      await user.clear(screen.getByLabelText('Valor'));
      await user.type(screen.getByLabelText('Valor'), typed);
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await screen.findByRole('alert')).toHaveTextContent(INVALID_MONEY_MESSAGE);
      expect(axios.put).not.toHaveBeenCalled();
    });

    it('keeps the generic message when the value field is empty', async () => {
      const user = await openEdit();

      await user.clear(screen.getByLabelText('Valor'));
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await screen.findByRole('alert')).toHaveTextContent('Preencha descrição, valor, credor e ao menos um pagador.');
      expect(axios.put).not.toHaveBeenCalled();
    });

    it('keeps the generic message when the description is empty, even if the value is not read', async () => {
      const user = await openEdit();

      await user.clear(screen.getByLabelText('Descrição'));
      await user.clear(screen.getByLabelText('Valor'));
      await user.type(screen.getByLabelText('Valor'), '1.234');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      const alert = await screen.findByRole('alert');
      expect(alert).toHaveTextContent('Preencha descrição, valor, credor e ao menos um pagador.');
      expect(alert).not.toHaveTextContent(INVALID_MONEY_MESSAGE);
      expect(axios.put).not.toHaveBeenCalled();
    });
  });

  // Regressão do item de backlog 040: date_payment vem da API em ISO-8601 com
  // hora e Z; um <input type="date"> só aceita YYYY-MM-DD e descarta qualquer
  // outro formato, renderizando o campo vazio (a fixture padrão desta suíte
  // usa o formato curto, que mascara o bug — por isso o override aqui).
  it('pre-fills the Data field when the API sends date_payment in ISO-8601', async () => {
    const user = userEvent.setup();
    mockGetResponses({ expense: { ...expenseDetail, date_payment: '2026-08-01T00:00:00.000000Z' } });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    await user.click(screen.getByRole('button', { name: 'Editar' }));
    await screen.findByText('Editar despesa');

    expect(screen.getByLabelText('Data')).toHaveValue('2026-08-01');
  });

  it('shows the error message returned by the API when saving fails', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockRejectedValue({
      response: { data: { error: 'Não é possível alterar o valor de uma despesa já paga.' } },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    await user.click(screen.getByRole('button', { name: 'Editar' }));
    await screen.findByText('Editar despesa');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByText('Não é possível alterar o valor de uma despesa já paga.')).toBeInTheDocument();
  });

  it('cancels edit mode without saving', async () => {
    const user = userEvent.setup();

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    await user.click(screen.getByRole('button', { name: 'Editar' }));
    await screen.findByText('Editar despesa');
    await user.click(screen.getByRole('button', { name: 'Cancelar' }));

    expect(await screen.findByText('R$ 1.200,00')).toBeInTheDocument();
    expect(axios.put).not.toHaveBeenCalled();
  });

  it('shows a "Ver comprovante" link when the latest paid quota has a proof', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        quotas: [
          { date_expected: '2026-07-01', paid: true, payment_proof_url: '/api/groups/1/proofs/quota/7?signature=stub' },
          { date_expected: '2026-08-01', paid: true, payment_proof_url: '/api/groups/1/proofs/quota/8?signature=stub' },
        ],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    const link = await screen.findByRole('link', { name: 'Ver comprovante' });
    expect(link).toHaveAttribute('href', '/api/groups/1/proofs/quota/8?signature=stub');
  });

  it('opens the latest proof in a viewer dialog on click (not on ctrl+click), with no new tab (TASK-659)', async () => {
    const user = userEvent.setup();
    mockGetResponses({
      expense: {
        ...expenseDetail,
        quotas: [{ date_expected: '2026-08-01', paid: true, payment_proof_url: '/api/groups/1/proofs/quota/8?signature=stub' }],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    const link = await screen.findByRole('link', { name: 'Ver comprovante' });
    expect(link).not.toHaveAttribute('target');

    await user.keyboard('{Control>}');
    await user.click(link);
    await user.keyboard('{/Control}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

    await user.click(link);
    expect(screen.getByRole('img', { name: 'Comprovante de pagamento' })).toHaveAttribute(
      'src',
      '/api/groups/1/proofs/quota/8?signature=stub'
    );

    await user.click(screen.getByRole('button', { name: 'Fechar' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(link).toHaveFocus();
  });

  it('does not show "Ver comprovante" when no quota is paid with a proof', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        quotas: [{ date_expected: '2026-08-01', paid: false, payment_proof_url: null }],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    expect(screen.queryByRole('link', { name: 'Ver comprovante' })).not.toBeInTheDocument();
  });

  describe('descrição do pagamento', () => {
    const renderView = () =>
      render(
        <MemoryRouter>
          <ExpenseView />
        </MemoryRouter>
      );

    it('shows the note of the latest paid quota that has one, next to the proof link', async () => {
      mockGetResponses({
        expense: {
          ...expenseDetail,
          quotas: [
            { date_expected: '2026-07-01', paid: true, payment_proof_url: null, payment_note: 'Julho em dinheiro' },
            {
              date_expected: '2026-08-01',
              paid: true,
              payment_proof_url: '/api/groups/1/proofs/quota/8?signature=stub',
              payment_note: 'Agosto via Pix',
            },
          ],
        },
      });

      renderView();

      expect(await screen.findByText('Descrição do pagamento: Agosto via Pix')).toBeInTheDocument();
      expect(screen.queryByText(/Julho em dinheiro/)).not.toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'Ver comprovante' })).toBeInTheDocument();
    });

    it('shows the note even when there is no photo, and then shows no proof link', async () => {
      mockGetResponses({
        expense: {
          ...expenseDetail,
          quotas: [{ date_expected: '2026-08-01', paid: true, payment_proof_url: null, payment_note: 'Pago em dinheiro' }],
        },
      });

      renderView();

      expect(await screen.findByText('Descrição do pagamento: Pago em dinheiro')).toBeInTheDocument();
      expect(screen.queryByRole('link', { name: 'Ver comprovante' })).not.toBeInTheDocument();
    });

    it('shows nothing extra when no paid quota has a note', async () => {
      mockGetResponses({
        expense: {
          ...expenseDetail,
          quotas: [{ date_expected: '2026-08-01', paid: true, payment_proof_url: null, payment_note: null }],
        },
      });

      renderView();

      await screen.findByText('Aluguel');
      expect(screen.queryByText(/Descrição do pagamento:/)).not.toBeInTheDocument();
    });

    it('ignores the note of a quota that is not paid', async () => {
      mockGetResponses({
        expense: {
          ...expenseDetail,
          quotas: [{ date_expected: '2026-08-01', paid: false, payment_proof_url: null, payment_note: 'sobra' }],
        },
      });

      renderView();

      await screen.findByText('Aluguel');
      expect(screen.queryByText(/Descrição do pagamento:/)).not.toBeInTheDocument();
    });

    it('renders markup in the note as plain text', async () => {
      mockGetResponses({
        expense: {
          ...expenseDetail,
          quotas: [{ date_expected: '2026-08-01', paid: true, payment_proof_url: null, payment_note: '<b>negrito</b>' }],
        },
      });

      renderView();

      expect(await screen.findByText('Descrição do pagamento: <b>negrito</b>')).toBeInTheDocument();
      expect(document.querySelector('b')).toBeNull();
    });
  });

  it('does not show a type selector for a FIXED expense (default fixture)', async () => {
    const user = userEvent.setup();

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    await user.click(screen.getByRole('button', { name: 'Editar' }));

    await screen.findByText('Editar despesa');
    expect(screen.queryByLabelText('Tipo de despesa')).not.toBeInTheDocument();
  });

  it('shows a type selector and lets an IN_CASH expense switch to installments, sending only expense_type and installments (the server builds the quotas)', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.put).mockResolvedValue({ data: {} });

    mockGetResponses({
      expense: {
        ...expenseDetail,
        expense_type: 'IN_CASH',
        installments: 1,
        total_value: '100.00',
        quotas: [{ number: 1, date_expected: '2026-08-01', paid: false, payment_proof_url: null }],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    await user.click(screen.getByRole('button', { name: 'Editar' }));
    await screen.findByText('Editar despesa');

    // Retypa o Valor no formato pt-BR que o parser espera — o pré-preenchimento
    // vem cru da API ("100.00") e só é reformatado por
    // docs/feature/concluidas/202608/20260826-fix-edicao-despesa-valor-corrompido/ (branch
    // separada, ainda não integrada aqui); o teste não deve depender de qual
    // das duas branches mergeia primeiro.
    await user.clear(screen.getByLabelText('Valor'));
    await user.type(screen.getByLabelText('Valor'), '100,00');

    const typeField = screen.getByLabelText('Tipo de despesa');
    await user.click(typeField);
    await user.click(await screen.findByRole('option', { name: 'Parcelada' }));

    const installmentsField = await screen.findByLabelText('Quantidade de parcelas');
    await user.type(installmentsField, '2');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.put).toHaveBeenCalled());
    const [, payload] = vi.mocked(axios.put).mock.calls[0];
    expect(payload).toMatchObject({
      expense_type: 'IN_INSTALLMENTS',
      installments: 2,
      total_value: 100,
      date_payment: '2026-08-01',
    });
    expect(payload).not.toHaveProperty('quotas');
  });

  // O servidor monta o rateio (backlog 071): o PUT leva campo de tipo só quando
  // o usuário mudou o tipo ou a quantidade de parcelas, e nunca leva `quotas`.
  // Reenviar o tipo igual ao gravado fazia o servidor recriar as quotas (trocava
  // os IDs) e, na À Vista, o `installments: 1` antigo era recusado (min:2).
  describe('edição de despesa não-fixa envia só o que mudou, sem quotas (feature 20261215-web-usa-rateio-do-backend)', () => {
    const cashExpense = {
      ...expenseDetail,
      expense_type: 'IN_CASH' as const,
      installments: 1,
      total_value: '100.00',
      quotas: [{ number: 1, date_expected: '2026-08-01', paid: false, payment_proof_url: null, value_quota: '100.00' }],
    };

    const threeInstallmentsExpense = {
      ...expenseDetail,
      expense_type: 'IN_INSTALLMENTS' as const,
      installments: 3,
      total_value: '300.00',
      quotas: [
        { number: 1, date_expected: '2026-08-01', paid: false, payment_proof_url: null, value_quota: '100.00' },
        { number: 2, date_expected: '2026-09-01', paid: false, payment_proof_url: null, value_quota: '100.00' },
        { number: 3, date_expected: '2026-10-01', paid: false, payment_proof_url: null, value_quota: '100.00' },
      ],
    };

    async function openEditing(expense: unknown) {
      const user = userEvent.setup();
      vi.mocked(axios.put).mockResolvedValue({ data: {} });
      mockGetResponses({ expense });
      render(
        <MemoryRouter>
          <ExpenseView />
        </MemoryRouter>
      );
      await screen.findByText('Aluguel');
      await user.click(screen.getByRole('button', { name: 'Editar' }));
      await screen.findByText('Editar despesa');
      return user;
    }

    const sentPayload = async () => {
      await waitFor(() => expect(axios.put).toHaveBeenCalled());
      return vi.mocked(axios.put).mock.calls[0][1] as Record<string, unknown>;
    };

    // Quais dos três campos de tipo foram no PUT.
    const typeFieldsOf = (payload: Record<string, unknown>) =>
      ['expense_type', 'installments', 'quotas'].filter(name => name in payload);

    const changeTypeTo = async (user: ReturnType<typeof userEvent.setup>, option: 'À Vista' | 'Parcelada') => {
      await user.click(screen.getByLabelText('Tipo de despesa'));
      await user.click(await screen.findByRole('option', { name: option }));
    };

    it('(a) keeps an IN_CASH expense as it is: editing only the description sends no type field', async () => {
      const user = await openEditing(cashExpense);

      await user.clear(screen.getByLabelText('Descrição'));
      await user.type(screen.getByLabelText('Descrição'), 'Aluguel ajustado');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      const payload = await sentPayload();
      expect(payload).toMatchObject({ description: 'Aluguel ajustado', total_value: 100, date_payment: '2026-08-01' });
      expect(typeFieldsOf(payload)).toEqual([]);
    });

    it('(c) switching an installments expense to IN_CASH sends only expense_type', async () => {
      const user = await openEditing(threeInstallmentsExpense);

      await changeTypeTo(user, 'À Vista');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      const payload = await sentPayload();
      expect(payload).toMatchObject({ expense_type: 'IN_CASH', total_value: 300, date_payment: '2026-08-01' });
      expect(typeFieldsOf(payload)).toEqual(['expense_type']);
    });

    it('(d) changing only the number of installments sends only installments', async () => {
      const user = await openEditing(threeInstallmentsExpense);

      await user.clear(screen.getByLabelText('Quantidade de parcelas'));
      await user.type(screen.getByLabelText('Quantidade de parcelas'), '4');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      const payload = await sentPayload();
      expect(payload).toMatchObject({ installments: 4, total_value: 300 });
      expect(typeFieldsOf(payload)).toEqual(['installments']);
    });

    it('(e) keeps an installments expense as it is: editing only the description sends no type field', async () => {
      const user = await openEditing(threeInstallmentsExpense);

      await user.clear(screen.getByLabelText('Descrição'));
      await user.type(screen.getByLabelText('Descrição'), 'Aluguel parcelado');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      const payload = await sentPayload();
      expect(payload).toMatchObject({ description: 'Aluguel parcelado', total_value: 300, date_payment: '2026-08-01' });
      expect(typeFieldsOf(payload)).toEqual([]);
    });

    it('still refuses fewer than 2 installments, with the same message, and does not send', async () => {
      const user = await openEditing(cashExpense);

      await changeTypeTo(user, 'Parcelada');
      await user.type(await screen.findByLabelText('Quantidade de parcelas'), '1');
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(
        await screen.findByText('Informe uma quantidade de parcelas válida (mínimo 2 — para 1 parcela use À Vista).')
      ).toBeInTheDocument();
      expect(axios.put).not.toHaveBeenCalled();
    });

    it('still refuses an installments expense left without a number of installments', async () => {
      const user = await openEditing(threeInstallmentsExpense);

      await user.clear(screen.getByLabelText('Quantidade de parcelas'));
      await user.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(
        await screen.findByText('Informe uma quantidade de parcelas válida (mínimo 2 — para 1 parcela use À Vista).')
      ).toBeInTheDocument();
      expect(axios.put).not.toHaveBeenCalled();
    });
  });

  it('disables "Editar" for an installments expense once any quota is paid', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        expense_type: 'IN_INSTALLMENTS',
        installments: 2,
        quotas: [
          { number: 1, date_expected: '2026-08-01', paid: true, payment_proof_url: null },
          { number: 2, date_expected: '2026-09-01', paid: false, payment_proof_url: null },
        ],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    expect(screen.getByRole('button', { name: 'Editar' })).toBeDisabled();
  });

  it('keeps "Editar" enabled for an installments expense when no quota is paid yet', async () => {
    mockGetResponses({
      expense: {
        ...expenseDetail,
        expense_type: 'IN_INSTALLMENTS',
        installments: 2,
        quotas: [
          { number: 1, date_expected: '2026-08-01', paid: false, payment_proof_url: null },
          { number: 2, date_expected: '2026-09-01', paid: false, payment_proof_url: null },
        ],
      },
    });

    render(
      <MemoryRouter>
        <ExpenseView />
      </MemoryRouter>
    );

    await screen.findByText('Aluguel');
    expect(screen.getByRole('button', { name: 'Editar' })).toBeEnabled();
  });
});
