import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { ExpensePrepayment } from '../types/prepayment';
import Payments from './Payments';

/**
 * Feature 20261129-adiantamento-de-parcela (TASK-704, plan §7): o credor aceita ou recusa (com motivo
 * opcional) o adiantamento **pendente**; quem enviou e o devedor o retiram quando pendente ou recusado; o
 * aceito não oferece retirada. Depois de cada ação a tela avisa e recarrega o ciclo. Arquivo próprio.
 */

vi.mock('axios');

// O padrão da tela é a Minha visão (feature 20261222-visao-pagamentos-personalizada); estes testes
// tratam de todos os acertos do grupo, então partem da Visão do grupo.
beforeEach(() => {
  localStorage.setItem('expense.summaryView.1', 'group');
});

const navigateMock = vi.fn();

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return { ...actual, useNavigate: () => navigateMock, useParams: () => ({ id: '1' }) };
});

const ME = 700;
const JOAO = 501;
const MARIA = 999;

const MEMBERS = [ME, JOAO, MARIA].map(id => ({
  id,
  name: id === ME ? 'Isac' : id === JOAO ? 'João' : 'Maria',
  email: `u${id}@example.com`,
  pix: null,
  avatar_url: null,
  responsibles: []
}));

const BALANCES = MEMBERS.map(m => ({ user_id: m.id, name: m.name, balance: 0 }));

const expenseOf = (creditorId: number, prepayments: ExpensePrepayment[]) => ({
  id: 9,
  description: 'Aluguel',
  date: '2026-08-05',
  value: 150,
  valuePerPerson: 50,
  paid: true,
  paymentProofUrl: null,
  payerName: creditorId === ME ? 'Isac' : 'Maria',
  participants: ['Isac', 'João', 'Maria'],
  participantDetails: MEMBERS.map(m => ({ id: m.id, name: m.name, avatarUrl: null })),
  isFixed: false,
  userPayerId: creditorId,
  userCreatorId: creditorId,
  prepayments
});

const row = (userId: number, status: ExpensePrepayment['status'], extra: Partial<ExpensePrepayment> = {}): ExpensePrepayment => ({
  userId,
  userName: userId === ME ? 'Isac' : 'João',
  amount: 50,
  status,
  sentBy: { id: userId, name: userId === ME ? 'Isac' : 'João' },
  proofUrl: 'http://api/proofs/prepayment/1',
  note: null,
  refusalReason: null,
  ...extra
});

function mockApi(expense: ReturnType<typeof expenseOf>) {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.includes('/expenses/summary')) {
      return Promise.resolve({
        data: {
          cycle: { start: '2026-08-01', end: '2026-08-31', closes_at: '2026-09-05', status: 'open', settled: false },
          totals: { total: 150, paid: 150, pending: 0 },
          expenses: [expense],
          balances: BALANCES,
          settlements: []
        }
      });
    }
    if (url.includes('/api/me')) return Promise.resolve({ data: { id: ME } });
    if (url.includes('/members')) return Promise.resolve({ data: MEMBERS });
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
}

function renderPayments() {
  render(
    <MemoryRouter>
      <Payments />
    </MemoryRouter>
  );
}

const ACCEPT = { name: 'Aceitar adiantamento' };
const REFUSE = { name: 'Recusar adiantamento' };
const WITHDRAW = { name: 'Retirar adiantamento' };
const summaryCalls = () => vi.mocked(axios.get).mock.calls.filter(([url]) => String(url).includes('/expenses/summary')).length;

describe('Payments: o credor decide o adiantamento', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: {} });
    vi.mocked(axios.delete).mockResolvedValue({ data: {} });
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    localStorage.setItem('accessToken', 'tok');
  });

  it('shows Aceitar, Recusar and the proof link to the creditor on a pending one, and no Retirar', async () => {
    mockApi(expenseOf(ME, [row(JOAO, 'pending', { sentBy: { id: JOAO, name: 'João' } })]));
    renderPayments();

    expect(await screen.findByRole('button', ACCEPT)).toBeInTheDocument();
    expect(screen.getByRole('button', REFUSE)).toBeInTheDocument();
    expect(screen.queryByRole('button', WITHDRAW)).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Ver comprovante do adiantamento' })).toHaveAttribute('href', 'http://api/proofs/prepayment/1');
  });

  it('accepts: posts the debtor and cycles_ago, warns and reloads the cycle', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();
    await screen.findByRole('button', ACCEPT);
    const before = summaryCalls();

    await user.click(screen.getByRole('button', ACCEPT));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment\/accept$/);
    expect(body).toEqual({ user_id: JOAO, cycles_ago: 0 });
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' } });
    expect(await screen.findByText('Adiantamento aceito.')).toBeInTheDocument();
    await waitFor(() => expect(summaryCalls()).toBeGreaterThan(before));
  });

  it('sends a negative cycles_ago when accepting or refusing from a future cycle', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await screen.findByRole('button', ACCEPT);
    await user.click(screen.getByRole('button', { name: 'Próximo ciclo' }));
    await user.click(await screen.findByRole('button', ACCEPT));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.post).mock.calls[0][1]).toEqual({ user_id: JOAO, cycles_ago: -1 });

    await user.click(await screen.findByRole('button', REFUSE));
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Recusar' }));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(2));
    expect(vi.mocked(axios.post).mock.calls[1][1]).toEqual({ user_id: JOAO, cycles_ago: -1 });
  });

  it('closes the reason dialog after the refusal is confirmed', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', REFUSE));
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Recusar' }));

    await waitFor(() => expect(screen.queryByText('Recusar adiantamento?')).not.toBeInTheDocument());
  });

  it('shows the note and who sent it when the sender is not the debtor', async () => {
    mockApi(expenseOf(ME, [row(JOAO, 'pending', { note: 'Pix do almoço', sentBy: { id: 800, name: 'Ana' } })]));
    renderPayments();

    expect(await screen.findByText('Descrição: Pix do almoço')).toBeInTheDocument();
    expect(screen.getByText('Enviado por Ana')).toBeInTheDocument();
  });

  it('does not say "Enviado por" when the debtor sent it himself', async () => {
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await screen.findByTestId('prepayment-badge');
    expect(screen.queryByText(/Enviado por/)).not.toBeInTheDocument();
  });

  it('disables the other decision buttons while one is in flight', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockReturnValue(new Promise(() => undefined));
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', ACCEPT));

    await waitFor(() => expect(screen.getByRole('button', REFUSE)).toBeDisabled());
    expect(screen.getByRole('button', ACCEPT)).toBeDisabled();
  });

  it('shows a failed decision once, in the snackbar, not repeated', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockRejectedValue({ response: { status: 422, data: { error: 'Este adiantamento já foi decidido.' } } });
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', ACCEPT));

    await screen.findByText('Este adiantamento já foi decidido.');
    expect(screen.getAllByText('Este adiantamento já foi decidido.')).toHaveLength(1);
  });

  it('refuse only opens the reason dialog: nothing is sent until it is confirmed', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', REFUSE));

    expect(await screen.findByText('Recusar adiantamento?')).toBeInTheDocument();
    expect(axios.post).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', { name: 'Cancelar' }));
    await waitFor(() => expect(screen.queryByText('Recusar adiantamento?')).not.toBeInTheDocument());
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('refuses with the typed reason, warns and reloads', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();
    await screen.findByRole('button', REFUSE);
    const before = summaryCalls();

    await user.click(screen.getByRole('button', REFUSE));
    await user.type(await screen.findByLabelText('Motivo (opcional)'), '  Foto cortada  ');
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Recusar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    const [url, body] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment\/refuse$/);
    expect(body).toEqual({ user_id: JOAO, cycles_ago: 0, reason: 'Foto cortada' });
    expect(await screen.findByText('Adiantamento recusado.')).toBeInTheDocument();
    await waitFor(() => expect(summaryCalls()).toBeGreaterThan(before));
  });

  it('refuses without a reason when none is typed', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', REFUSE));
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Recusar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.post).mock.calls[0][1]).toEqual({ user_id: JOAO, cycles_ago: 0 });
  });

  it('shows the server message when the decision fails', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockRejectedValue({ response: { status: 422, data: { error: 'Este adiantamento já foi decidido.' } } });
    mockApi(expenseOf(ME, [row(JOAO, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', ACCEPT));

    expect(await screen.findByText('Este adiantamento já foi decidido.')).toBeInTheDocument();
    expect(screen.queryByText('Adiantamento aceito.')).not.toBeInTheDocument();
  });

  it.each(['accepted', 'refused', 'withdrawn', 'expired'] as const)('offers the creditor no decision on a %s one', async status => {
    mockApi(expenseOf(ME, [row(JOAO, status)]));
    renderPayments();

    await screen.findByTestId('prepayment-badge');
    expect(screen.queryByRole('button', ACCEPT)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', REFUSE)).not.toBeInTheDocument();
  });

  it('offers nobody but the creditor the decision', async () => {
    mockApi(expenseOf(MARIA, [row(JOAO, 'pending')]));
    renderPayments();

    await screen.findByTestId('prepayment-badge');
    expect(screen.queryByRole('button', ACCEPT)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', REFUSE)).not.toBeInTheDocument();
  });
});

describe('Payments: retirar o adiantamento', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.delete).mockResolvedValue({ data: {} });
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    localStorage.setItem('accessToken', 'tok');
  });

  it.each(['pending', 'refused'] as const)('offers Retirar to who sent a %s one', async status => {
    mockApi(expenseOf(MARIA, [row(JOAO, status, { sentBy: { id: ME, name: 'Isac' } })]));
    renderPayments();

    expect(await screen.findByRole('button', WITHDRAW)).toBeInTheDocument();
    expect(screen.getByText('Enviado por Isac')).toBeInTheDocument();
  });

  it('offers Retirar to the debtor too, even when someone else sent it', async () => {
    mockApi(expenseOf(MARIA, [row(ME, 'pending', { sentBy: { id: JOAO, name: 'João' } })]));
    renderPayments();

    expect(await screen.findByRole('button', WITHDRAW)).toBeInTheDocument();
  });

  it.each(['accepted', 'withdrawn', 'expired'] as const)('does not offer Retirar on a %s one', async status => {
    mockApi(expenseOf(MARIA, [row(ME, status)]));
    renderPayments();

    await screen.findByTestId('prepayment-badge');
    expect(screen.queryByRole('button', WITHDRAW)).not.toBeInTheDocument();
  });

  it('does not offer Retirar to someone who is neither the sender nor the debtor', async () => {
    mockApi(expenseOf(MARIA, [row(JOAO, 'pending', { sentBy: { id: JOAO, name: 'João' } })]));
    renderPayments();

    await screen.findByTestId('prepayment-badge');
    expect(screen.queryByRole('button', WITHDRAW)).not.toBeInTheDocument();
  });

  it('asks for confirmation, then sends a DELETE with the debtor and cycles_ago, warns and reloads', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(MARIA, [row(ME, 'pending')]));
    renderPayments();
    await screen.findByRole('button', WITHDRAW);
    const before = summaryCalls();

    await user.click(screen.getByRole('button', WITHDRAW));
    expect(await screen.findByText('Retirar adiantamento?')).toBeInTheDocument();
    expect(axios.delete).not.toHaveBeenCalled();
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Retirar' }));

    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    const [url, config] = vi.mocked(axios.delete).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment$/);
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' }, params: { user_id: ME, cycles_ago: 0 } });
    expect(await screen.findByText('Adiantamento retirado.')).toBeInTheDocument();
    await waitFor(() => expect(summaryCalls()).toBeGreaterThan(before));
  });

  it('withdraws the prepayment of the dependent, not of the user, and closes the confirmation', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(MARIA, [row(JOAO, 'pending', { sentBy: { id: ME, name: 'Isac' } })]));
    renderPayments();

    await user.click(await screen.findByRole('button', WITHDRAW));
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Retirar' }));

    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.delete).mock.calls[0][1]).toMatchObject({ params: { user_id: JOAO, cycles_ago: 0 } });
    await waitFor(() => expect(screen.queryByText('Retirar adiantamento?')).not.toBeInTheDocument());
  });

  it('sends nothing when the confirmation is cancelled', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(MARIA, [row(ME, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', WITHDRAW));
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Cancelar' }));

    await waitFor(() => expect(screen.queryByText('Retirar adiantamento?')).not.toBeInTheDocument());
    expect(axios.delete).not.toHaveBeenCalled();
  });

  it('shows the Portuguese text for a 404 on the withdrawal', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.delete).mockRejectedValue({ response: { status: 404, data: {} } });
    mockApi(expenseOf(MARIA, [row(ME, 'pending')]));
    renderPayments();

    await user.click(await screen.findByRole('button', WITHDRAW));
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Retirar' }));

    expect(await screen.findByText('Este adiantamento não está mais disponível. Atualize a tela.')).toBeInTheDocument();
  });

  it('sends a negative cycles_ago from a future cycle', async () => {
    const user = userEvent.setup();
    mockApi(expenseOf(MARIA, [row(ME, 'pending')]));
    renderPayments();

    await screen.findByRole('button', WITHDRAW);
    await user.click(screen.getByRole('button', { name: 'Próximo ciclo' }));
    await user.click(await screen.findByRole('button', WITHDRAW));
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Retirar' }));

    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.delete).mock.calls[0][1]).toMatchObject({ params: { cycles_ago: -1 } });
  });
});
