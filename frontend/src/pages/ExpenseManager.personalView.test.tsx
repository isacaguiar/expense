import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ExpenseManager from './ExpenseManager';

vi.mock('axios');
vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return { ...actual, useNavigate: () => vi.fn(), useParams: () => ({ id: '1' }) };
});

// Isac (500) é o logado e paga por Maria (503); João (501) e Ricardo (504) são de fora.
const isac = { id: 500, name: 'Isac', avatarUrl: null };
const joao = { id: 501, name: 'João', avatarUrl: null };
const maria = { id: 503, name: 'Maria', avatarUrl: null };
const ricardo = { id: 504, name: 'Ricardo', avatarUrl: null };

const expense = (id: number, description: string, paid: boolean, people: typeof isac[]) => ({
  id,
  description,
  date: '2026-08-05',
  value: 100,
  valuePerPerson: 50,
  paid,
  paymentProofUrl: null,
  payerName: 'João',
  userPayerId: 501,
  userCreatorId: 501,
  isFixed: false,
  expenseType: 'IN_CASH',
  participants: people.map(p => p.name),
  participantDetails: people
});

const summary = {
  cycle: { start: '2026-08-01', end: '2026-08-31', closes_at: '2026-09-05', status: 'open', settled: false },
  totals: { total: 400, paid: 100, pending: 300 },
  expenses: [
    expense(1, 'Aluguel', false, [isac, joao]),
    expense(2, 'Mercado', false, [joao, ricardo]),
    expense(3, 'Seguro', false, [maria, joao]),
    expense(4, 'Internet', true, [isac, joao])
  ],
  balances: [
    { user_id: 500, name: 'Isac', balance: -40 },
    { user_id: 501, name: 'João', balance: 90 },
    { user_id: 503, name: 'Maria', balance: -10 },
    { user_id: 504, name: 'Ricardo', balance: -40 }
  ],
  settlements: [
    { from_user_id: 500, to_user_id: 501, amount: 40, confirmedProofUrl: null, confirmedAt: null },
    { from_user_id: 503, to_user_id: 501, amount: 10, confirmedProofUrl: null, confirmedAt: null },
    { from_user_id: 504, to_user_id: 501, amount: 40, confirmedProofUrl: null, confirmedAt: null }
  ]
};

const members = [
  { id: 500, name: 'Isac', email: 'i@x', avatar_url: null, responsibles: [] },
  { id: 501, name: 'João', email: 'j@x', avatar_url: null, responsibles: [] },
  { id: 503, name: 'Maria', email: 'm@x', avatar_url: null, responsibles: [{ id: 500, name: 'Isac' }] },
  { id: 504, name: 'Ricardo', email: 'r@x', avatar_url: null, responsibles: [] }
];

const listed = (description: string) => screen.queryAllByText(description).length > 0;

const renderPage = () =>
  render(
    <MemoryRouter>
      <ExpenseManager />
    </MemoryRouter>
  );

const cell = (label: string) => screen.getByText(label).closest('[data-cell]') as HTMLElement;

describe('ExpenseManager - atalho do Meu a pagar', () => {
  beforeEach(() => {
    localStorage.clear();
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/expenses/summary')) return Promise.resolve({ data: summary });
      if (url.includes('/api/me')) return Promise.resolve({ data: { id: 500 } });
      if (url.includes('/members')) return Promise.resolve({ data: members });
      return Promise.reject(new Error(`unexpected GET ${url}`));
    });
  });

  it('filtra a lista pelo meu conjunto, sem mexer no Status, e o chip desfaz; os valores não mudam', async () => {
    const user = userEvent.setup();
    renderPage();

    await user.click(await screen.findByRole('button', { name: /Meu a pagar/ }));
    expect(cell('Meu a pagar')).toHaveTextContent('R$ 50,00'); // 40 + 10
    const totalBefore = cell('Total do grupo').textContent;

    ['Aluguel', 'Mercado', 'Seguro', 'Internet'].forEach(d => expect(listed(d)).toBe(true));

    await user.click(screen.getByRole('button', { name: 'Ver na lista' }));

    await waitFor(() => expect(listed('Mercado')).toBe(false));
    expect(listed('Aluguel')).toBe(true);
    expect(listed('Seguro')).toBe(true);
    expect(listed('Internet')).toBe(true); // paga pelo credor, mas o acerto segue no a pagar
    expect(screen.getByRole('combobox', { name: 'Status' })).toHaveTextContent('Todos');
    expect(cell('Meu a pagar')).toHaveTextContent('R$ 50,00');
    expect(cell('Total do grupo').textContent).toBe(totalBefore);

    await user.click(screen.getByText('Filtro do meu total a pagar · Desfazer'));

    await waitFor(() => expect(listed('Mercado')).toBe(true));
    expect(screen.queryByText('Filtro do meu total a pagar · Desfazer')).not.toBeInTheDocument();
  });

  it('na Visão do grupo o atalho não existe', async () => {
    localStorage.setItem('expense.summaryView.1', 'group');
    renderPage();

    await screen.findByText('Aluguel');
    expect(screen.queryByRole('button', { name: /pagar pelo grupo/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Ver na lista' })).not.toBeInTheDocument();
  });

  it('sem os membros, fica na Visão do grupo e com o seletor desabilitado', async () => {
    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/expenses/summary')) return Promise.resolve({ data: summary });
      if (url.includes('/api/me')) return Promise.resolve({ data: { id: 500 } });
      return Promise.reject(new Error('falhou'));
    });
    vi.spyOn(console, 'error').mockImplementation(() => {});
    renderPage();

    await screen.findByText('Aluguel');
    expect(screen.getByRole('button', { name: 'Minha visão' })).toBeDisabled();
    expect(cell('A pagar pelo grupo')).toHaveTextContent('R$ 300,00');
  });
});
