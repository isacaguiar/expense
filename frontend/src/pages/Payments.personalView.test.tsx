import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import Payments from './Payments';

/**
 * Feature 20261222-visao-pagamentos-personalizada (TASK-997, CA-1 a CA-7): o painel de acertos abre na
 * Minha visão, o seletor troca para a Visão do grupo e a escolha é a mesma da tela de Despesas.
 */

vi.mock('axios');

const navigateMock = vi.fn();
vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return { ...actual, useNavigate: () => navigateMock, useParams: () => ({ id: '1' }) };
});

const ME = 700;
const JOAO = 501; // o usuário paga por ele
const PEDRO = 502; // terceiro
const MARIA = 999; // credora
const ANA = 600; // outra credora, terceira

const member = (id: number, name: string, responsibles: { id: number; name: string }[] = []) => ({
  id,
  name,
  email: `${name.toLowerCase()}@example.com`,
  pix: null,
  avatar_url: null,
  responsibles
});

const MEMBERS = [
  member(ME, 'Isac'),
  member(JOAO, 'João', [{ id: ME, name: 'Isac' }]),
  member(PEDRO, 'Pedro'),
  member(MARIA, 'Maria'),
  member(ANA, 'Ana')
];

const BALANCES = MEMBERS.map(m => ({ user_id: m.id, name: m.name, balance: 0 }));

const settle = (from: number, to: number, amount: number) => ({
  from_user_id: from,
  to_user_id: to,
  amount,
  confirmedProofUrl: null,
  confirmedAt: null
});

const SETTLEMENTS = [
  settle(JOAO, MARIA, 50), // quem eu pago deve à Maria
  settle(PEDRO, MARIA, 40), // terceiros
  settle(PEDRO, ANA, 30), // terceiros
  settle(MARIA, ME, 20) // a Maria me deve
];

function mockApi(members = MEMBERS) {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.includes('/expenses/summary')) {
      return Promise.resolve({
        data: {
          cycle: { start: '2026-08-01', end: '2026-08-31', closes_at: '2026-09-05', status: 'closed', settled: false },
          totals: { total: 0, paid: 0, pending: 0 },
          expenses: [],
          balances: BALANCES,
          settlements: SETTLEMENTS
        }
      });
    }
    if (url.includes('/api/me')) return Promise.resolve({ data: { id: ME } });
    if (url.includes('/members')) return Promise.resolve({ data: members });
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
}

const renderPayments = () =>
  render(
    <MemoryRouter>
      <Payments />
    </MemoryRouter>
  );

describe('Payments: Minha visão do painel de acertos', () => {
  beforeEach(() => {
    localStorage.clear();
    vi.mocked(axios.get).mockReset();
    mockApi();
  });

  it('abre na Minha visão: só o que devo, o que quem pago deve e o que me devem (CA-1 a CA-4)', async () => {
    renderPayments();

    expect(await screen.findByRole('tab', { name: 'Valores a pagar (2)' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Minha visão' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByText(/50,00/)).toBeInTheDocument();
    expect(screen.getByText(/20,00/)).toBeInTheDocument();
    expect(screen.queryByText(/40,00/)).not.toBeInTheDocument();
    expect(screen.queryByText(/30,00/)).not.toBeInTheDocument();
  });

  it('a Visão do grupo mostra tudo e a escolha fica na mesma chave da tela de Despesas (CA-5)', async () => {
    const user = userEvent.setup();
    renderPayments();

    await user.click(await screen.findByRole('button', { name: 'Visão do grupo' }));

    expect(await screen.findByRole('tab', { name: 'Valores a pagar (4)' })).toBeInTheDocument();
    expect(localStorage.getItem('expense.summaryView.1')).toBe('group');
  });

  it('a preferência feita na Despesas vale aqui (CA-5)', async () => {
    localStorage.setItem('expense.summaryView.1', 'group');
    renderPayments();

    expect(await screen.findByRole('tab', { name: 'Valores a pagar (4)' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Visão do grupo' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('sem os membros carregados fica na Visão do grupo, com o seletor desabilitado (CA-6)', async () => {
    mockApi([]);
    renderPayments();

    expect(await screen.findByRole('tab', { name: 'Valores a pagar (4)' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Minha visão' })).toBeDisabled();
  });
});
