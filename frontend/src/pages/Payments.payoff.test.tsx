import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { MemberResponsible } from '../types/group';
import type { ExpensePrepayment, PayoffQuote } from '../types/prepayment';
import Payments from './Payments';

/**
 * Feature 20261222-quitacao-antecipada-despesa-parcelada (TASK-978, plan §6): "Quitar despesa" só com
 * `canPayoff`; o diálogo mostra o total, as parcelas incluídas e as excluídas com o motivo; confirmar abre o Pix
 * com o total e o comprovante chama `POST /expenses/{id}/payoff`.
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
const ISAC: MemberResponsible = { id: ME, name: 'Isac' };

const member = (id: number, name: string, pix: string | null, responsibles: MemberResponsible[] = []) => ({
  id,
  name,
  email: `${name.toLowerCase()}@example.com`,
  pix,
  avatar_url: null,
  responsibles
});
const MEMBERS = [member(ME, 'Isac', null), member(JOAO, 'João', null, [ISAC]), member(MARIA, 'Maria', 'maria@example.com')];

const baseExpense = {
  id: 9,
  description: 'Notebook',
  date: '2026-08-05',
  value: 300,
  valuePerPerson: 100,
  paid: false,
  paymentProofUrl: null,
  payerName: 'Maria',
  participants: ['Isac', 'João', 'Maria'],
  participantDetails: [
    { id: ME, name: 'Isac', avatarUrl: null },
    { id: JOAO, name: 'João', avatarUrl: null },
    { id: MARIA, name: 'Maria', avatarUrl: null }
  ],
  isFixed: false,
  userPayerId: MARIA,
  userCreatorId: MARIA
};

type ExpenseFixture = typeof baseExpense & { canPayoff?: boolean; prepayments?: ExpensePrepayment[] };

const QUOTE: PayoffQuote = {
  total: 200,
  count: 2,
  quotas: [
    { number: 2, dateExpected: '2026-09-10', cycleStart: '2026-09-01', amount: 100, paid: false },
    { number: 3, dateExpected: '2026-10-10', cycleStart: '2026-10-01', amount: 100, paid: true }
  ],
  excluded: [
    { number: 1, reason: 'already_prepaid' },
    { number: 4, reason: 'closed' }
  ]
};

function mockApi(expenses: ExpenseFixture[], quote: PayoffQuote = QUOTE) {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.includes('/expenses/summary')) {
      return Promise.resolve({
        data: {
          cycle: { start: '2026-08-01', end: '2026-08-31', closes_at: '2026-09-05', status: 'open', settled: false },
          totals: { total: 300, paid: 0, pending: 300 },
          expenses,
          balances: [],
          settlements: []
        }
      });
    }
    if (url.includes('/api/me')) return Promise.resolve({ data: { id: ME } });
    if (url.includes('/members')) return Promise.resolve({ data: MEMBERS });
    if (url.includes('/payoff')) return Promise.resolve({ data: quote });
    if (url.includes('/pix/generate')) return Promise.resolve({ data: { qrcode: 'data:image/png;base64,AAAA', copiacola: '000201pix' } });
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
}

const renderPayments = () =>
  render(
    <MemoryRouter>
      <Payments />
    </MemoryRouter>
  );

const QUITAR = { name: 'Quitar despesa' };

describe('Payments: quitar despesa', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: {} });
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    localStorage.setItem('accessToken', 'tok');
  });

  it('offers "Quitar despesa" only when the server says canPayoff', async () => {
    mockApi([{ ...baseExpense, canPayoff: true }, { ...baseExpense, id: 10, description: 'Outra' }]);
    renderPayments();

    expect(await screen.findAllByRole('button', QUITAR)).toHaveLength(1);
    expect(screen.getByRole('button', { name: 'Quitar despesa de João' })).toBeInTheDocument();
  });

  it('hides the action while the debtor has a pending batch', async () => {
    const row: ExpensePrepayment = { userId: ME, userName: 'Isac', amount: 100, status: 'pending', sentBy: null, proofUrl: null, note: null, refusalReason: null, batchId: 'b1' };
    mockApi([{ ...baseExpense, canPayoff: true, prepayments: [row] }]);
    renderPayments();

    await screen.findByText('Notebook');
    expect(screen.queryByRole('button', QUITAR)).not.toBeInTheDocument();
  });

  it('shows the quote: total, included quotas and excluded ones with the reason', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPayoff: true }]);
    renderPayments();

    await user.click(await screen.findByRole('button', QUITAR));

    const dialog = within(await screen.findByRole('dialog'));
    expect(dialog.getByTestId('payoff-total')).toHaveTextContent('Total: R$ 200,00');
    expect(dialog.getByText('Parcela 2 · R$ 100,00')).toBeInTheDocument();
    expect(dialog.getByText(/já paga ao credor/)).toBeInTheDocument();
    expect(dialog.getByText('já adiantada (pendente ou aceita)')).toBeInTheDocument();
    expect(dialog.getByText('ciclo já fechado')).toBeInTheDocument();
    const call = vi.mocked(axios.get).mock.calls.find(([url]) => String(url).includes('/payoff'));
    expect(call?.[1]).toMatchObject({ params: { user_id: ME } });
  });

  it('confirming opens the Pix with the total, then the proof is sent to the payoff route', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPayoff: true }]);
    renderPayments();

    await user.click(await screen.findByRole('button', QUITAR));
    await user.click(await screen.findByRole('button', { name: 'Continuar para o Pix' }));

    expect(await screen.findByText('R$ 200,00 via Pix')).toBeInTheDocument();
    const pixCall = vi.mocked(axios.get).mock.calls.find(([url]) => String(url).includes('/pix/generate'));
    expect(pixCall?.[1]).toMatchObject({ params: { email: 'maria@example.com', valor: '200.00' } });

    await user.click(screen.getByRole('button', { name: 'Já paguei, enviar comprovante' }));
    expect(await screen.findByText('Enviar comprovante da quitação')).toBeInTheDocument();
    const file = new File(['foto'], 'pix.png', { type: 'image/png' });
    await user.upload(document.querySelector('input[type="file"]') as HTMLInputElement, file);
    await user.click(screen.getByRole('button', { name: 'Confirmar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    const [url, body] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/payoff$/);
    const form = body as FormData;
    expect(form.get('comprovante')).toBe(file);
    expect(form.get('user_id')).toBe(String(ME));
    expect(form.has('cycles_ago')).toBe(false);
    expect(await screen.findByText('Quitação enviada. Falta o credor aceitar.')).toBeInTheDocument();
  });

  it('sends the dependent as the debtor', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPayoff: true }]);
    renderPayments();

    await user.click(await screen.findByRole('button', { name: 'Quitar despesa de João' }));
    await user.click(await screen.findByRole('button', { name: 'Continuar para o Pix' }));
    await user.click(await screen.findByRole('button', { name: 'Já paguei, enviar comprovante' }));
    await user.upload(document.querySelector('input[type="file"]') as HTMLInputElement, new File(['f'], 'p.png', { type: 'image/png' }));
    await user.click(screen.getByRole('button', { name: 'Confirmar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect((vi.mocked(axios.post).mock.calls[0][1] as FormData).get('user_id')).toBe(String(JOAO));
  });

  it('shows the server message and no dialog when the quote fails', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPayoff: true }]);
    const original = vi.mocked(axios.get).getMockImplementation() as (u: string) => Promise<unknown>;
    vi.mocked(axios.get).mockImplementation((url: string) =>
      String(url).includes('/payoff')
        ? Promise.reject({ response: { status: 422, data: { error: 'Não há parcela em aberto para quitar.' } } })
        : original(url)
    );
    renderPayments();

    await user.click(await screen.findByRole('button', QUITAR));

    expect(await screen.findByText('Não há parcela em aberto para quitar.')).toBeInTheDocument();
    expect(screen.queryByText('Continuar para o Pix')).not.toBeInTheDocument();
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('cancel closes the quote without sending anything', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPayoff: true }]);
    renderPayments();

    await user.click(await screen.findByRole('button', QUITAR));
    await user.click(await screen.findByRole('button', { name: 'Cancelar' }));

    await waitFor(() => expect(screen.queryByText('Continuar para o Pix')).not.toBeInTheDocument());
    expect(axios.post).not.toHaveBeenCalled();
  });
});

describe('Payments: decidir a quitação em bloco (TASK-979)', () => {
  const batchRows = (status: ExpensePrepayment['status'], extra: Partial<ExpensePrepayment> = {}): ExpensePrepayment[] =>
    [1, 2].map(() => ({
      userId: JOAO,
      userName: 'João',
      amount: 100,
      status,
      sentBy: { id: ME, name: 'Isac' },
      proofUrl: null,
      note: null,
      refusalReason: null,
      batchId: 'b1',
      ...extra
    }));

  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: {} });
    vi.mocked(axios.delete).mockResolvedValue({ data: {} });
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    localStorage.setItem('accessToken', 'tok');
  });

  it('the sender withdraws the whole batch after confirming, with no cycles_ago', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, prepayments: batchRows('pending') }]);
    renderPayments();

    expect(await screen.findByText('Quitação de 2 parcelas · Parte de João: R$ 200,00')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Retirar quitação' }));
    expect(await screen.findByText('Retirar quitação?')).toBeInTheDocument();
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Retirar' }));

    await waitFor(() => expect(axios.delete).toHaveBeenCalledTimes(1));
    const [url, config] = vi.mocked(axios.delete).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/payoff$/);
    expect(config).toMatchObject({ params: { user_id: JOAO } });
    expect(await screen.findByText('Quitação retirada.')).toBeInTheDocument();
  });
  it('the creditor accepts the batch and refuses it with a reason, each in one call to the payoff routes', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, userPayerId: ME, payerName: 'Isac', prepayments: batchRows('pending', { sentBy: { id: JOAO, name: 'João' } }) }]);
    renderPayments();

    await user.click(await screen.findByRole('button', { name: 'Aceitar quitação' }));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.post).mock.calls[0][0]).toMatch(/\/api\/expenses\/9\/payoff\/accept$/);
    expect(vi.mocked(axios.post).mock.calls[0][1]).toEqual({ user_id: JOAO });
    await screen.findByText('Quitação aceita.');

    await user.click(await screen.findByRole('button', { name: 'Recusar quitação' }));
    await user.type(await screen.findByLabelText('Motivo (opcional)'), 'Foto cortada');
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Recusar' }));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(2));
    expect(vi.mocked(axios.post).mock.calls[1][0]).toMatch(/\/api\/expenses\/9\/payoff\/refuse$/);
    expect(vi.mocked(axios.post).mock.calls[1][1]).toEqual({ user_id: JOAO, reason: 'Foto cortada' });
  });
});
