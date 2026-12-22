import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { MemberResponsible } from '../types/group';
import type { ExpensePrepayment } from '../types/prepayment';
import Payments from './Payments';

/**
 * Feature 20261129-adiantamento-de-parcela (TASK-703, plan §7): a linha de Pagamentos mostra o selo do estado
 * do adiantamento (à parte do "Paga" do credor) e oferece "Adiantar minha parte" só com `canPrepay`: primeiro o
 * Pix do credor com o valor da parte, depois o comprovante obrigatório. Arquivo próprio: `Payments.test.tsx`
 * não é editado.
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
const MARIA = 999; // credora

const ISAC: MemberResponsible = { id: ME, name: 'Isac' };

type MemberFixture = {
  id: number;
  name: string;
  email: string;
  pix?: string | null;
  has_pix?: boolean;
  avatar_url: null;
  responsibles?: MemberResponsible[];
};

const member = (id: number, name: string, pix: string | null, responsibles: MemberResponsible[] = []): MemberFixture => ({
  id,
  name,
  email: `${name.toLowerCase()}@example.com`,
  pix,
  avatar_url: null,
  responsibles
});

const MEMBERS = [member(ME, 'Isac', null), member(JOAO, 'João', null, [ISAC]), member(MARIA, 'Maria', 'maria@example.com')];

const BALANCES = [
  { user_id: ME, name: 'Isac', balance: 0 },
  { user_id: JOAO, name: 'João', balance: 0 },
  { user_id: MARIA, name: 'Maria', balance: 0 }
];

const baseExpense = {
  id: 9,
  description: 'Aluguel',
  date: '2026-08-05',
  value: 150,
  valuePerPerson: 50,
  paid: true,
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

const prepayment = (userId: number, userName: string, status: ExpensePrepayment['status'], extra: Partial<ExpensePrepayment> = {}): ExpensePrepayment => ({
  userId,
  userName,
  amount: 50,
  status,
  sentBy: null,
  proofUrl: null,
  note: null,
  refusalReason: null,
  ...extra
});

type ExpenseFixture = typeof baseExpense & { canPrepay?: boolean; prepayments?: ExpensePrepayment[] };

function mockApi(expenses: ExpenseFixture[], members: MemberFixture[] = MEMBERS) {
  vi.mocked(axios.get).mockImplementation((url: string, config?: { params?: { cycles_ago?: number } }) => {
    if (url.includes('/expenses/summary')) {
      return Promise.resolve({
        data: {
          cycle: { start: '2026-08-01', end: '2026-08-31', closes_at: '2026-09-05', status: 'open', settled: false },
          totals: { total: 150, paid: 150, pending: 0 },
          expenses,
          balances: BALANCES,
          settlements: []
        }
      });
    }
    if (url.includes('/api/me')) return Promise.resolve({ data: { id: ME } });
    if (url.includes('/members')) return Promise.resolve({ data: members });
    if (url.includes('/pix/generate')) return Promise.resolve({ data: { qrcode: 'data:image/png;base64,AAAA', copiacola: '000201pix' } });
    return Promise.reject(new Error(`unexpected GET ${url} ${JSON.stringify(config?.params ?? {})}`));
  });
}

function renderPayments() {
  render(
    <MemoryRouter>
      <Payments />
    </MemoryRouter>
  );
}

const ADVANCE_MINE = { name: 'Adiantar minha parte' };
const CONTINUE = { name: 'Já paguei, enviar comprovante' };
const proofFile = () => new File(['foto'], 'pix.png', { type: 'image/png' });

const summaryCalls = () => vi.mocked(axios.get).mock.calls.filter(([url]) => String(url).includes('/expenses/summary')).length;

/** Do botão da linha ao "Confirmar" do diálogo do comprovante, anexando o arquivo. */
async function advanceUntilProof(user: ReturnType<typeof userEvent.setup>, buttonName: string | RegExp = 'Adiantar minha parte') {
  await user.click(await screen.findByRole('button', { name: buttonName }));
  await user.click(await screen.findByRole('button', CONTINUE));
}

async function attachAndConfirm(user: ReturnType<typeof userEvent.setup>, file: File = proofFile()) {
  await user.upload(document.querySelector('input[type="file"]') as HTMLInputElement, file);
  await user.click(screen.getByRole('button', { name: 'Confirmar' }));
  return file;
}

describe('Payments: adiantar minha parte', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: {} });
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    localStorage.setItem('accessToken', 'tok');
  });

  it('offers "Adiantar minha parte" only when the server says canPrepay, and keeps the creditor "Paga" chip', async () => {
    mockApi([{ ...baseExpense, canPrepay: true }, { ...baseExpense, id: 10, description: 'Luz' }]);
    renderPayments();

    expect(await screen.findAllByRole('button', ADVANCE_MINE)).toHaveLength(1);
    expect(screen.getAllByText('Paga')).toHaveLength(2);
  });

  it('opens the Pix of the creditor with the share of the debtor, then asks for the proof', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await user.click(await screen.findByRole('button', ADVANCE_MINE));

    expect(await screen.findByText('Pagar Maria')).toBeInTheDocument();
    expect(screen.getByText('R$ 50,00 via Pix')).toBeInTheDocument();
    const pixCall = vi.mocked(axios.get).mock.calls.find(([url]) => String(url).includes('/pix/generate'));
    expect(pixCall?.[1]).toMatchObject({ params: { email: 'maria@example.com', valor: '50.00' } });

    await user.click(screen.getByRole('button', CONTINUE));

    expect(await screen.findByText('Enviar comprovante do adiantamento')).toBeInTheDocument();
    expect(screen.queryByText('Pagar Maria')).not.toBeInTheDocument();
  });

  it('keeps Confirmar disabled until the proof is attached (the proof is mandatory)', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await advanceUntilProof(user);
    await user.type(await screen.findByLabelText(/Descrição/), 'Pix do almoço');

    expect(screen.getByRole('button', { name: 'Confirmar' })).toBeDisabled();
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('sends the proof with the debtor and cycles_ago, then warns and reloads the cycle', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();
    await screen.findByRole('button', ADVANCE_MINE);
    const before = summaryCalls();

    await advanceUntilProof(user);
    const file = await attachAndConfirm(user);

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment$/);
    const form = body as FormData;
    expect(form.get('comprovante')).toBe(file);
    expect(form.get('user_id')).toBe(String(ME));
    expect(form.get('cycles_ago')).toBe('0');
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' } });
    expect(await screen.findByText('Adiantamento enviado. Falta o credor aceitar.')).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByText('Enviar comprovante do adiantamento')).not.toBeInTheDocument());
    await waitFor(() => expect(summaryCalls()).toBeGreaterThan(before));
  });

  it('sends the optional description along with the proof', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await advanceUntilProof(user);
    await user.type(await screen.findByLabelText(/Descrição/), 'Pix do almoço');
    await attachAndConfirm(user);

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect((vi.mocked(axios.post).mock.calls[0][1] as FormData).get('descricao')).toBe('Pix do almoço');
  });

  it('offers the dependent share by name and sends the dependent id as the debtor', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await screen.findByRole('button', ADVANCE_MINE);
    await user.click(await screen.findByRole('button', { name: 'Adiantar a parte de João' }));
    await user.click(await screen.findByRole('button', CONTINUE));
    await attachAndConfirm(user);

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect((vi.mocked(axios.post).mock.calls[0][1] as FormData).get('user_id')).toBe(String(JOAO));
  });

  it('sends a negative cycles_ago when the screen is on a future cycle', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await screen.findByRole('button', ADVANCE_MINE);
    await user.click(screen.getByRole('button', { name: 'Próximo ciclo' }));
    await advanceUntilProof(user);
    await attachAndConfirm(user);

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect((vi.mocked(axios.post).mock.calls[0][1] as FormData).get('cycles_ago')).toBe('-1');
  });

  it('shows the server message inside the dialog and keeps it open when the send fails', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockRejectedValue({ response: { status: 422, data: { error: 'A competência desta parcela já foi fechada.' } } });
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await advanceUntilProof(user);
    await attachAndConfirm(user);

    const dialog = within(await screen.findByRole('dialog'));
    expect(await dialog.findByText('A competência desta parcela já foi fechada.')).toBeInTheDocument();
    expect(dialog.getByText('Enviar comprovante do adiantamento')).toBeInTheDocument();
    // Só dentro do diálogo: o aviso global não repete a mesma mensagem.
    expect(screen.getAllByText('A competência desta parcela já foi fechada.')).toHaveLength(1);
    expect(screen.queryByText('Adiantamento enviado. Falta o credor aceitar.')).not.toBeInTheDocument();
  });

  it('does not carry the previous error into the next attempt', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockRejectedValue({ response: { status: 422, data: { error: 'A competência desta parcela já foi fechada.' } } });
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await advanceUntilProof(user);
    await attachAndConfirm(user);
    await screen.findByText('A competência desta parcela já foi fechada.');
    await user.click(screen.getByRole('button', { name: 'Cancelar' }));
    await waitFor(() => expect(screen.queryByText('Enviar comprovante do adiantamento')).not.toBeInTheDocument());

    await advanceUntilProof(user);

    expect(await screen.findByText('Enviar comprovante do adiantamento')).toBeInTheDocument();
    expect(screen.queryByText('A competência desta parcela já foi fechada.')).not.toBeInTheDocument();
  });

  it('disables the advance buttons while a send is in flight', async () => {
    const user = userEvent.setup();
    vi.mocked(axios.post).mockReturnValue(new Promise(() => undefined));
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await advanceUntilProof(user);
    await attachAndConfirm(user);

    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));
    expect(screen.getByRole('button', { ...ADVANCE_MINE, hidden: true })).toBeDisabled();
  });

  it('goes straight to the proof, with a warning, when the creditor has no Pix key', async () => {
    const user = userEvent.setup();
    mockApi(
      [{ ...baseExpense, canPrepay: true }],
      MEMBERS.map(m => (m.id === MARIA ? { ...m, pix: null } : m))
    );
    renderPayments();

    await user.click(await screen.findByRole('button', ADVANCE_MINE));

    expect(await screen.findByText('Maria ainda não cadastrou uma chave Pix.')).toBeInTheDocument();
    expect(await screen.findByText('Enviar comprovante do adiantamento')).toBeInTheDocument();
    expect(vi.mocked(axios.get).mock.calls.some(([url]) => String(url).includes('/pix/generate'))).toBe(false);
  });

  // A lista de membros omite a chave de quem escolheu esconder o contato e manda `has_pix` (item 175).
  const membersWithMariaKey = (key: { pix?: string | null; has_pix?: boolean }): MemberFixture[] =>
    MEMBERS.map(m =>
      m.id === MARIA ? { id: m.id, name: m.name, email: m.email, avatar_url: m.avatar_url, responsibles: m.responsibles, ...key } : m
    );

  it('opens the Pix of a creditor whose key the API hides (has_pix true, no pix), then asks for the proof', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }], membersWithMariaKey({ has_pix: true }));
    renderPayments();

    await user.click(await screen.findByRole('button', ADVANCE_MINE));

    expect(await screen.findByText('Pagar Maria')).toBeInTheDocument();
    expect(screen.queryByText('Maria ainda não cadastrou uma chave Pix.')).not.toBeInTheDocument();
    // O código sai pelo e-mail do credor: a tela nunca precisou da chave para pagar.
    const pixCall = vi.mocked(axios.get).mock.calls.find(([url]) => String(url).includes('/pix/generate'));
    expect(pixCall?.[1]).toMatchObject({ params: { email: 'maria@example.com', valor: '50.00' } });

    await user.click(screen.getByRole('button', CONTINUE));

    expect(await screen.findByText('Enviar comprovante do adiantamento')).toBeInTheDocument();
  });

  it.each([
    ['the API says there is no key', { has_pix: false }],
    ['the flag says no even with a key in the payload', { pix: 'maria@example.com', has_pix: false }],
  ] as [string, { pix?: string | null; has_pix?: boolean }][])('goes straight to the proof, with a warning, when %s', async (_label, key) => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }], membersWithMariaKey(key));
    renderPayments();

    await user.click(await screen.findByRole('button', ADVANCE_MINE));

    expect(await screen.findByText('Maria ainda não cadastrou uma chave Pix.')).toBeInTheDocument();
    expect(await screen.findByText('Enviar comprovante do adiantamento')).toBeInTheDocument();
    expect(vi.mocked(axios.get).mock.calls.some(([url]) => String(url).includes('/pix/generate'))).toBe(false);
  });

  it('closes the Pix without sending anything when the user gives up', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    renderPayments();

    await user.click(await screen.findByRole('button', ADVANCE_MINE));
    await screen.findByText('Pagar Maria');
    await user.click(screen.getByRole('button', { name: 'Fechar' }));

    await waitFor(() => expect(screen.queryByText('Pagar Maria')).not.toBeInTheDocument());
    expect(screen.queryByText('Enviar comprovante do adiantamento')).not.toBeInTheDocument();
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('offers the continue button even when the Pix could not be generated', async () => {
    const user = userEvent.setup();
    mockApi([{ ...baseExpense, canPrepay: true }]);
    const original = vi.mocked(axios.get).getMockImplementation();
    vi.mocked(axios.get).mockImplementation((url: string, config?: unknown) =>
      String(url).includes('/pix/generate')
        ? Promise.reject({ response: { data: { message: 'Pix fora do ar.' } } })
        : (original as (u: string, c?: unknown) => Promise<unknown>)(url, config)
    );
    renderPayments();

    await user.click(await screen.findByRole('button', ADVANCE_MINE));

    expect(await screen.findByText('Pix fora do ar.')).toBeInTheDocument();
    await user.click(screen.getByRole('button', CONTINUE));
    expect(await screen.findByText('Enviar comprovante do adiantamento')).toBeInTheDocument();
  });
});

describe('Payments: selo do adiantamento', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
  });

  it('shows the state next to the creditor "Paga" chip, which does not change', async () => {
    mockApi([{ ...baseExpense, prepayments: [prepayment(JOAO, 'João', 'pending')] }]);
    renderPayments();

    expect(await screen.findByText('Aguardando aceite')).toBeInTheDocument();
    expect(screen.getByText('Adiantamento · Parte de João: R$ 50,00')).toBeInTheDocument();
    expect(screen.getByText('Paga')).toBeInTheDocument();
  });

  it('shows "Sua parte" for the own prepayment and hides the action while it is pending or accepted', async () => {
    mockApi([{ ...baseExpense, canPrepay: true, prepayments: [prepayment(ME, 'Isac', 'accepted'), prepayment(JOAO, 'João', 'pending')] }]);
    renderPayments();

    expect(await screen.findByText('Adiantamento · Sua parte: R$ 50,00')).toBeInTheDocument();
    expect(screen.queryByRole('button', ADVANCE_MINE)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Adiantar a parte de/ })).not.toBeInTheDocument();
  });

  it('offers the action again after a refusal and shows the reason', async () => {
    mockApi([{ ...baseExpense, canPrepay: true, prepayments: [prepayment(ME, 'Isac', 'refused', { refusalReason: 'Foto cortada' })] }]);
    renderPayments();

    expect(await screen.findByText('Recusado')).toBeInTheDocument();
    expect(screen.getByText('Motivo: Foto cortada')).toBeInTheDocument();
    expect(screen.getByRole('button', ADVANCE_MINE)).toBeInTheDocument();
  });

  it.each([
    ['accepted', 'Aceito'],
    ['withdrawn', 'Retirado'],
    ['expired', 'Expirou']
  ] as const)('shows the %s state', async (status, label) => {
    mockApi([{ ...baseExpense, prepayments: [prepayment(JOAO, 'João', status)] }]);
    renderPayments();

    expect(await screen.findByText(label)).toBeInTheDocument();
  });

  it('shows no prepayment line on an expense without prepayments (old response)', async () => {
    mockApi([baseExpense]);
    renderPayments();

    await screen.findByText('Aluguel');
    expect(screen.queryByTestId('prepayment-badge')).not.toBeInTheDocument();
  });
});
