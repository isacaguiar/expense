import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ExpenseForm from './ExpenseForm';
import { trackEvent } from '../analytics/trackEvent';
import { EXPENSE_SAVE_TIMEOUT_MS } from '../utils/expenseRequest';
import { INVALID_MONEY_MESSAGE } from '../utils/money';

vi.mock('axios');

// O contrato da página com a camada de analytics é a chamada em si (o que o
// `trackEvent` envia ao GA já é coberto em `analytics/trackEvent.test.ts`).
vi.mock('../analytics/trackEvent', () => ({ trackEvent: vi.fn() }));

// O formulário não monta mais as parcelas: o corpo do cadastro não tem `quotas` e o servidor as gera
// (feature 20261215-web-usa-rateio-do-backend).
type ExpensePayload = {
  expense_type: string;
  installments: number;
  total_value: number;
  payers: number[];
};

function lastPostCall<T>(): [string, T] {
  const calls = vi.mocked(axios.post).mock.calls;
  return calls[calls.length - 1] as unknown as [string, T];
}

const navigateMock = vi.fn();

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return {
    ...actual,
    useNavigate: () => navigateMock,
    useParams: () => ({ id: '1' }),
  };
});

const members = [
  { id: 1, name: 'Isac' },
  { id: 2, name: 'João' },
];

function mockGetResponses() {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.includes('/members')) {
      return Promise.resolve({ data: members });
    }
    if (url.includes('/me')) {
      return Promise.resolve({ data: { id: 1 } });
    }
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
}

async function renderForm() {
  render(
    <MemoryRouter>
      <ExpenseForm />
    </MemoryRouter>
  );

  await screen.findByRole('checkbox', { name: 'João' });
}

async function selectExpenseType(label: string) {
  await userEvent.click(screen.getByLabelText('Tipo de despesa'));
  const listbox = await screen.findByRole('listbox');
  await userEvent.click(within(listbox).getByText(label));
}

describe('ExpenseForm', () => {
  beforeEach(() => {
    navigateMock.mockClear();
    vi.mocked(trackEvent).mockClear();
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: { expense_id: 1 } });
    mockGetResponses();
  });

  it('creates an "à vista" expense with installments 1 and no quotas (the server generates them) and returns to the listing', async () => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
    await userEvent.type(screen.getByLabelText('Valor'), '150,00');

    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    const [, payload] = lastPostCall<ExpensePayload>();
    expect(payload).toMatchObject({
      expense_type: 'IN_CASH',
      installments: 1,
      total_value: 150,
      payers: [1, 2],
    });
    expect(payload).not.toHaveProperty('quotas');
    expect(navigateMock).toHaveBeenCalledWith('/groups/1/expenses');
  });

  describe('categoria sugerida (feature 20261211-categoria-sugerida-da-despesa)', () => {
    async function choose(label: string) {
      await userEvent.click(screen.getByRole('combobox', { name: /categoria \(sugerida\)/i }));
      await userEvent.click(await screen.findByRole('option', { name: label }));
    }

    it('is optional: left on "Sem sugestão", the body has no suggested_category (CA-02)', async () => {
      await renderForm();
      await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
      await userEvent.type(screen.getByLabelText('Valor'), '150,00');

      expect(screen.getByRole('combobox', { name: /categoria \(sugerida\)/i })).toHaveTextContent('Sem sugestão');
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      await waitFor(() => expect(axios.post).toHaveBeenCalled());
      const [, payload] = lastPostCall<Record<string, unknown>>();
      expect('suggested_category' in payload).toBe(false);
    });

    it('sends the chosen category in the body (CA-01)', async () => {
      await renderForm();
      await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
      await userEvent.type(screen.getByLabelText('Valor'), '150,00');
      await choose('Alimentação');
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      await waitFor(() => expect(axios.post).toHaveBeenCalled());
      const [, payload] = lastPostCall<Record<string, unknown>>();
      expect(payload.suggested_category).toBe('food');
    });

    it('goes back to no suggestion when the user picks "Sem sugestão" again', async () => {
      await renderForm();
      await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
      await userEvent.type(screen.getByLabelText('Valor'), '150,00');
      await choose('Lazer');
      await choose('Sem sugestão');
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      await waitFor(() => expect(axios.post).toHaveBeenCalled());
      const [, payload] = lastPostCall<Record<string, unknown>>();
      expect('suggested_category' in payload).toBe(false);
    });
  });

  it('creates a "parcelada" expense sending only the number of installments, and the server splits it', async () => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Sofá');
    await userEvent.type(screen.getByLabelText('Valor'), '100,00');
    await selectExpenseType('Parcelada');

    const installmentsField = await screen.findByLabelText('Quantidade de parcelas');
    await userEvent.type(installmentsField, '3');

    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    const [, payload] = lastPostCall<ExpensePayload>();
    expect(payload.expense_type).toBe('IN_INSTALLMENTS');
    expect(payload.installments).toBe(3);
    expect(payload.total_value).toBe(100);
    expect(payload).not.toHaveProperty('quotas');
  });

  it('creates a "fixa" expense with installments 1 and no quotas', async () => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Aluguel');
    await userEvent.type(screen.getByLabelText('Valor'), '1200,00');
    await selectExpenseType('Fixa');

    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    const [, payload] = lastPostCall<ExpensePayload>();
    expect(payload.expense_type).toBe('FIXED');
    expect(payload.installments).toBe(1);
    expect(payload.total_value).toBe(1200);
    expect(payload).not.toHaveProperty('quotas');
  });

  // docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §4 (backlog 197): o valor digitado é lido
  // por `parseMoney`, a mesma leitura de Meus gastos. A conta antiga lia `100.50` como 10050.
  it.each([
    ['100.50', 100.5],
    ['1.200,00', 1200],
    ['1.234.567,89', 1234567.89],
    ['12.5', 12.5],
    ['1,200.50', 1200.5],
  ])('reads the typed value %j as %d', async (typed, expected) => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
    await userEvent.type(screen.getByLabelText('Valor'), typed);
    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    expect(lastPostCall<ExpensePayload>()[1].total_value).toBe(expected);
  });

  it.each(['1.234', '0', '0,00', 'abc'])('does not send the value %j and says how to write it', async typed => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
    await userEvent.type(screen.getByLabelText('Valor'), typed);
    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByRole('alert')).toHaveTextContent(INVALID_MONEY_MESSAGE);
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('keeps the generic message when the description is missing, even if the value is not read', async () => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Valor'), '1.234');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent('Preencha descrição, valor e pagador corretamente.');
    expect(alert).not.toHaveTextContent(INVALID_MONEY_MESSAGE);
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('keeps the generic message when the value field is empty', async () => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Preencha descrição, valor e pagador corretamente.');
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('lets the user uncheck a participant so payers[] excludes them', async () => {
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Cinema');
    await userEvent.type(screen.getByLabelText('Valor'), '50,00');

    await userEvent.click(screen.getByRole('checkbox', { name: 'João' }));

    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    const [, payload] = lastPostCall<ExpensePayload>();
    expect(payload.payers).toEqual([1]);
  });

  it('defaults all participants checked even when members resolve after mount (regression)', async () => {
    let resolveMembers: (value: { data: typeof members }) => void = () => {};
    const membersPromise = new Promise<{ data: typeof members }>(resolve => {
      resolveMembers = resolve;
    });

    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/members')) {
        return membersPromise;
      }
      if (url.includes('/me')) {
        return Promise.resolve({ data: { id: 1 } });
      }
      return Promise.reject(new Error(`unexpected GET ${url}`));
    });

    render(
      <MemoryRouter>
        <ExpenseForm />
      </MemoryRouter>
    );

    resolveMembers({ data: members });
    await screen.findByRole('checkbox', { name: 'João' });

    await userEvent.type(screen.getByLabelText('Descrição'), 'Cinema');
    await userEvent.type(screen.getByLabelText('Valor'), '50,00');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    const [, payload] = lastPostCall<ExpensePayload>();
    expect(payload.payers).toEqual([1, 2]);
  });

  it('blocks saving with an in-app alert (never window.alert) when no participant is selected', async () => {
    const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Cinema');
    await userEvent.type(screen.getByLabelText('Valor'), '50,00');

    await userEvent.click(screen.getByRole('checkbox', { name: 'Isac' }));
    await userEvent.click(screen.getByRole('checkbox', { name: 'João' }));

    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.post).not.toHaveBeenCalled();
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Selecione ao menos um participante da divisão.'
    );
    expect(alertSpy).not.toHaveBeenCalled();
    alertSpy.mockRestore();
  });

  it('surfaces the backend error message in an in-app alert (never window.alert) when the API rejects', async () => {
    const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
    vi.mocked(axios.post).mockRejectedValueOnce({
      response: { data: { error: 'Não é possível alterar dados de uma competência já fechada.' } },
    });
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Adestrador');
    await userEvent.type(screen.getByLabelText('Valor'), '1754,40');

    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Não é possível alterar dados de uma competência já fechada.'
    );
    expect(alertSpy).not.toHaveBeenCalled();
    expect(navigateMock).not.toHaveBeenCalled();
    alertSpy.mockRestore();
  });

  it('falls back to a generic in-app message when the API error has no body', async () => {
    const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
    vi.mocked(axios.post).mockRejectedValueOnce(new Error('Network Error'));
    await renderForm();

    await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
    await userEvent.type(screen.getByLabelText('Valor'), '80,00');

    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(axios.post).toHaveBeenCalled());
    expect(await screen.findByRole('alert')).toHaveTextContent('Falha ao salvar despesa.');
    expect(alertSpy).not.toHaveBeenCalled();
    alertSpy.mockRestore();
  });

  // docs/feature/20261221-valor-e-data-do-cadastro-de-despesa/plan.md §7 (backlog 198): a data inicial é a do
  // relógio local, não a de UTC. Em Brasília, entre 21h e 23h59, o UTC já é o dia seguinte. Só `Date` é
  // falsificado (os timers seguem reais para `findBy*`, `waitFor` e `userEvent`); o fuso da suíte já é
  // America/Sao_Paulo (vite.config.js, guarda em suiteTimezone.test.ts), e é ele que faz o UTC divergir.
  describe('data inicial do cadastro (backlog 198)', () => {
    afterEach(() => {
      vi.useRealTimers();
    });

    const clockAt = (year: number, monthIndex: number, day: number, hour: number, minute: number) => {
      vi.useFakeTimers({ toFake: ['Date'] });
      vi.setSystemTime(new Date(year, monthIndex, day, hour, minute));
    };

    it('opens on the local day at 22h, when UTC is already the next day, and sends that date', async () => {
      clockAt(2026, 11, 17, 22, 0);
      await renderForm();

      expect(screen.getByLabelText('Data')).toHaveValue('2026-12-17');

      await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
      await userEvent.type(screen.getByLabelText('Valor'), '150,00');
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      await waitFor(() => expect(axios.post).toHaveBeenCalled());
      expect(lastPostCall<Record<string, unknown>>()[1]).toMatchObject({ date_payment: '2026-12-17' });
    });

    it('stays on the last day of the month at 22h30, instead of falling in the next competence', async () => {
      clockAt(2026, 11, 31, 22, 30);
      await renderForm();

      expect(screen.getByLabelText('Data')).toHaveValue('2026-12-31');
    });

    it('is the same day before the window, at 20h59', async () => {
      clockAt(2026, 11, 17, 20, 59);
      await renderForm();

      expect(screen.getByLabelText('Data')).toHaveValue('2026-12-17');
    });
  });

  it('navigates back to the listing when Cancelar is clicked', async () => {
    await renderForm();

    await userEvent.click(screen.getByRole('button', { name: 'Cancelar' }));

    expect(navigateMock).toHaveBeenCalledWith('/groups/1/expenses');
  });

  // Pagamento registrado no cadastro (docs/feature/concluidas/202610/20261027-pagamento-no-cadastro-despesa,
  // plan §6): seção opcional com foto e descrição do pagamento. Sem preencher nada, o
  // cadastro é o de sempre (CA-F1) e os testes acima passam sem edição.
  describe('seção "Pagamento (opcional)"', () => {
    const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

    const fileInput = () => document.querySelector('input[type="file"]') as HTMLInputElement;
    const noteField = () => screen.getByLabelText('Descrição do pagamento (opcional)');
    const photo = (name = 'cartao.jpg') => new File(['conteudo'], name, { type: 'image/jpeg' });
    const pickFile = (file: File) => fireEvent.change(fileInput(), { target: { files: [file] } });
    const save = () => userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

    const oversizedPhoto = () => {
      const big = new File(['x'], 'grande.jpg', { type: 'image/jpeg' });
      Object.defineProperty(big, 'size', { value: 5 * 1024 * 1024 + 1 });
      return big;
    };

    async function fillBasics() {
      await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
      await userEvent.type(screen.getByLabelText('Valor'), '150,00');
    }

    async function savedRequest<T>() {
      await waitFor(() => expect(axios.post).toHaveBeenCalled());
      const calls = vi.mocked(axios.post).mock.calls;
      return calls[calls.length - 1] as unknown as [string, T, { headers: Record<string, string> }];
    }

    async function selectPayer(name: string) {
      await userEvent.click(screen.getByLabelText('Pagador'));
      const listbox = await screen.findByRole('listbox');
      await userEvent.click(within(listbox).getByText(name));
    }

    it('sends the same JSON as before when the section is empty, plus the request key (CA-F1)', async () => {
      await renderForm();
      await fillBasics();
      await save();

      const [, body] = await savedRequest<Record<string, unknown>>();

      expect(body).not.toBeInstanceOf(FormData);
      expect(Object.keys(body).sort()).toEqual([
        'client_request_id',
        'date_payment',
        'description',
        'expense_type',
        'group_id',
        'installments',
        'payers',
        'total_value',
        'user_creator_id',
        'user_payer_id',
      ]);
      expect(body.client_request_id).toMatch(UUID_V4);
      expect(body).toMatchObject({ description: 'Mercado', total_value: 150, group_id: 1, user_payer_id: 1, user_creator_id: 1 });
    });

    it('sends descricao_pagamento in JSON, trimmed, when only the note is filled (CA-F2)', async () => {
      await renderForm();
      await fillBasics();
      await userEvent.type(noteField(), '  Cartão da Ana  ');
      await save();

      const [, body] = await savedRequest<Record<string, unknown>>();

      expect(body).not.toBeInstanceOf(FormData);
      expect(body.descricao_pagamento).toBe('Cartão da Ana');
      expect(body.description).toBe('Mercado');
    });

    it('sends multipart with comprovante and payers[], and no quotas[i][...], when there is a photo (CA-F3)', async () => {
      await renderForm();
      await fillBasics();
      pickFile(photo());
      await save();

      const [url, body, config] = await savedRequest<FormData>();

      expect(url).toMatch(/\/api\/expenses$/);
      expect(body).toBeInstanceOf(FormData);
      expect((body.get('comprovante') as File).name).toBe('cartao.jpg');
      expect(body.getAll('payers[]')).toEqual(['1', '2']);
      expect(body.get('description')).toBe('Mercado');
      expect(body.get('total_value')).toBe('150');
      expect(body.get('user_payer_id')).toBe('1');
      expect(Array.from(body.keys()).filter(name => name.startsWith('quotas'))).toEqual([]);
      expect(body.get('client_request_id')).toMatch(UUID_V4);
      expect(body.has('descricao_pagamento')).toBe(false);
      // O navegador define o Content-Type com o boundary; fixá-lo quebraria o multipart.
      expect(Object.keys(config.headers).map(name => name.toLowerCase())).not.toContain('content-type');
    });

    it('does not send a whitespace-only note, with or without a photo (CA-F4)', async () => {
      await renderForm();
      await fillBasics();
      await userEvent.type(noteField(), '   ');
      await save();

      const [, json] = await savedRequest<Record<string, unknown>>();
      expect(json).not.toHaveProperty('descricao_pagamento');

      await waitFor(() => expect(screen.getByRole('button', { name: 'Salvar' })).toBeEnabled());
      vi.mocked(axios.post).mockClear();
      pickFile(photo());
      await save();

      const [, form] = await savedRequest<FormData>();
      expect(form).toBeInstanceOf(FormData);
      expect(form.has('descricao_pagamento')).toBe(false);
    });

    it('keeps the two descriptions apart by label and counts the payment note up to 500 (CA-F5)', async () => {
      await renderForm();

      // `getByLabelText` com texto exato: só o campo da despesa se chama "Descrição".
      expect(screen.getByLabelText('Descrição')).not.toBe(noteField());
      expect(screen.getByText('Pagamento (opcional)')).toBeInTheDocument();
      expect(screen.getByText('0/500')).toBeInTheDocument();
      expect(noteField()).toHaveAttribute('maxlength', '500');

      await userEvent.type(noteField(), 'Pix');

      expect(screen.getByText('3/500')).toBeInTheDocument();
    });

    it('says nothing is marked as paid while the section is empty', async () => {
      await renderForm();

      expect(screen.queryByText(/será marcada como paga/)).not.toBeInTheDocument();
      expect(screen.queryByText(/Serão marcadas como pagas/)).not.toBeInTheDocument();
      expect(screen.queryByText(/não poderá ser alterado/)).not.toBeInTheDocument();
      expect(screen.getByText(/Se esta despesa já foi paga/)).toBeInTheDocument();
    });

    it('shows the occurrence text per type and date and the fixed warning, with no confirmation step (CA-F6)', async () => {
      await renderForm();
      await userEvent.type(noteField(), 'Cartão');

      expect(screen.getByText(/Esta despesa será marcada como paga \(competência de /)).toBeInTheDocument();
      expect(
        screen.getByText('Depois do fechamento do ciclo, o pagamento desta compra não poderá ser alterado.')
      ).toBeInTheDocument();

      await selectExpenseType('Parcelada');
      await userEvent.type(await screen.findByLabelText('Quantidade de parcelas'), '3');

      expect(screen.getByText(/Serão marcadas como pagas as 3 parcelas/)).toBeInTheDocument();
      expect(screen.getByText(/O valor não poderá ser alterado depois\./)).toBeInTheDocument();

      await selectExpenseType('Fixa');
      fireEvent.change(screen.getByLabelText('Data de início'), { target: { value: '2026-09-05' } });

      expect(
        screen.getByText('Será marcada como paga apenas a ocorrência de setembro de 2026; as próximas continuam pendentes.')
      ).toBeInTheDocument();
      expect(
        screen.getByText('Depois do fechamento do ciclo, o pagamento desta compra não poderá ser alterado.')
      ).toBeInTheDocument();

      await userEvent.type(screen.getByLabelText('Descrição'), 'Aluguel');
      await userEvent.type(screen.getByLabelText('Valor'), '1200,00');
      await save();

      // Nenhuma tela entre o clique em Salvar e a requisição.
      await savedRequest<Record<string, unknown>>();
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('enables the section for another payer and says it is in their name (CA-F7)', async () => {
      await renderForm();
      await fillBasics();
      await selectPayer('João');
      await userEvent.type(noteField(), 'Cartão do João');

      expect(noteField()).toBeEnabled();
      expect(screen.getByText('O pagamento será registrado em nome de João, que será avisado.')).toBeInTheDocument();

      await save();

      const [, body] = await savedRequest<Record<string, unknown>>();
      expect(body).toMatchObject({ user_payer_id: 2, user_creator_id: 1, descricao_pagamento: 'Cartão do João' });
    });

    it('does not mention another payer when the payer is the user', async () => {
      await renderForm();
      await userEvent.type(noteField(), 'Cartão');

      expect(screen.queryByText(/registrado em nome de/)).not.toBeInTheDocument();
    });

    it('warns before sending about a photo over 5 MB or a file that is not an image, and does not keep it (CA-F10)', async () => {
      await renderForm();

      pickFile(oversizedPhoto());

      expect(await screen.findByText('A foto passa de 5 MB. Escolha uma menor ou reduza a qualidade.')).toBeInTheDocument();
      expect(screen.queryByText('grande.jpg')).not.toBeInTheDocument();

      pickFile(new File(['x'], 'boleto.pdf', { type: 'application/pdf' }));

      expect(await screen.findByText('Escolha uma imagem JPG, PNG, GIF ou WEBP como comprovante.')).toBeInTheDocument();
      expect(screen.queryByText('A foto passa de 5 MB. Escolha uma menor ou reduza a qualidade.')).not.toBeInTheDocument();

      pickFile(photo());

      await waitFor(() => expect(screen.queryByText(/Escolha uma imagem/)).not.toBeInTheDocument());
      expect(screen.getByRole('button', { name: /cartao\.jpg/ })).toBeInTheDocument();
    });

    it('sends no photo, and no payment, after an invalid file was refused (CA-F10)', async () => {
      await renderForm();
      await fillBasics();
      pickFile(oversizedPhoto());
      await screen.findByText(/A foto passa de 5 MB/);
      await save();

      const [, body] = await savedRequest<Record<string, unknown>>();

      expect(body).not.toBeInstanceOf(FormData);
      expect(body).not.toHaveProperty('descricao_pagamento');
    });

    it('has no capture attribute on the file input, so the library and files stay available on a phone (CA-F11)', async () => {
      await renderForm();

      expect(fileInput()).toHaveAttribute('accept', 'image/*');
      expect(fileInput()).not.toHaveAttribute('capture');
    });

    // --- Envio: chave estável, trava síncrona, timeout e mensagens de erro (R23, CA-F8, CA-F9, CA-F15 a CA-F17) ---

    it('sends the request with an explicit timeout (CA-F16)', async () => {
      await renderForm();
      await fillBasics();
      await save();

      const [, , config] = await savedRequest<Record<string, unknown>>();

      expect(config).toMatchObject({ timeout: EXPENSE_SAVE_TIMEOUT_MS });
    });

    it('sends one request on a double click, even before the saving state has rendered (CA-F9)', async () => {
      let finish: (value: { data: { expense_id: number } }) => void = () => {};
      vi.mocked(axios.post).mockReturnValue(new Promise(resolve => (finish = resolve)));
      await renderForm();
      await fillBasics();

      const button = screen.getByRole('button', { name: 'Salvar' });
      // Os dois cliques chegam antes de o React re-renderizar com `saving`: só a trava síncrona os separa.
      act(() => {
        button.click();
        button.click();
      });

      expect(axios.post).toHaveBeenCalledTimes(1);

      finish({ data: { expense_id: 1 } });

      await waitFor(() => expect(navigateMock).toHaveBeenCalledTimes(1));
      expect(trackEvent).toHaveBeenCalledTimes(1);
    });

    it.each([
      ['422', { response: { status: 422, data: { error: 'Não é possível registrar o pagamento de uma competência que ainda não começou.' } } }, 'ainda não começou'],
      ['413', { response: { status: 413, data: '<html>413</html>' } }, 'maior do que o servidor aceita'],
      ['409', { response: { status: 409, data: { error: 'Este cadastro já foi processado com outros dados.' } } }, 'outros dados'],
      ['500', { response: { status: 500, data: { error: 'Erro ao criar despesa' } } }, 'Erro ao criar despesa'],
      ['rede', new Error('Network Error'), 'Falha ao salvar despesa.'],
      ['timeout', { code: 'ECONNABORTED', message: 'timeout of 60000ms exceeded' }, 'sem risco de duplicar'],
    ])('keeps fields, photo and key after a %s failure and does not count the expense (CA-F8, CA-F15)', async (_name, rejection, text) => {
      const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
      vi.spyOn(console, 'error').mockImplementation(() => {});
      vi.mocked(axios.post).mockRejectedValueOnce(rejection);
      await renderForm();
      await fillBasics();
      await userEvent.type(noteField(), 'Cartão');
      pickFile(photo());
      await save();

      expect(await screen.findByRole('alert')).toHaveTextContent(text);
      expect(alertSpy).not.toHaveBeenCalled();
      expect(trackEvent).not.toHaveBeenCalled();
      expect(navigateMock).not.toHaveBeenCalled();

      // Nada se perdeu e o botão voltou.
      expect(screen.getByLabelText('Descrição')).toHaveValue('Mercado');
      expect(screen.getByLabelText('Valor')).toHaveValue('150,00');
      expect(noteField()).toHaveValue('Cartão');
      expect(screen.getByRole('button', { name: /cartao\.jpg/ })).toBeInTheDocument();
      expect(screen.getByRole('button', { name: 'Salvar' })).toBeEnabled();

      // Reenviar usa a mesma chave e a mesma foto.
      await save();
      await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(2));
      const [first, second] = vi.mocked(axios.post).mock.calls.map(call => call[1] as FormData);
      expect(second.get('client_request_id')).toBe(first.get('client_request_id'));
      expect((second.get('comprovante') as File).name).toBe('cartao.jpg');
      alertSpy.mockRestore();
    });

    it('keeps the same request key when the user edits fields and sends again (CA-F15)', async () => {
      vi.spyOn(console, 'error').mockImplementation(() => {});
      vi.mocked(axios.post).mockRejectedValueOnce(new Error('Network Error'));
      await renderForm();
      await fillBasics();
      await save();
      await screen.findByRole('alert');

      await userEvent.type(screen.getByLabelText('Descrição'), ' semanal');
      await userEvent.type(noteField(), 'Pix');
      await save();

      await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(2));
      const [first, second] = vi.mocked(axios.post).mock.calls.map(call => call[1] as Record<string, unknown>);

      expect(second.description).toBe('Mercado semanal');
      expect(second.client_request_id).toBe(first.client_request_id);
      expect(first.client_request_id).toMatch(UUID_V4);
    });

    it('uses a different request key in a form opened later', async () => {
      await renderForm();
      await fillBasics();
      await save();
      const [, first] = await savedRequest<Record<string, unknown>>();
      cleanup();

      vi.mocked(axios.post).mockClear();
      await renderForm();
      await fillBasics();
      await save();
      const [, second] = await savedRequest<Record<string, unknown>>();

      expect(second.client_request_id).not.toBe(first.client_request_id);
    });

    it('asks to check the list before trying again, and says resending does not duplicate, on a timeout (CA-F16)', async () => {
      vi.spyOn(console, 'error').mockImplementation(() => {});
      vi.mocked(axios.post).mockRejectedValueOnce({ code: 'ECONNABORTED', message: 'timeout of 60000ms exceeded' });
      await renderForm();
      await fillBasics();
      await save();

      const alert = await screen.findByRole('alert');

      expect(alert).toHaveTextContent('Confira a lista de despesas antes de tentar de novo');
      expect(alert).toHaveTextContent('sem risco de duplicar');
    });

    it('goes back to JSON, without comprovante, when the chosen photo is removed', async () => {
      await renderForm();
      await fillBasics();
      pickFile(photo());

      await userEvent.click(screen.getByRole('button', { name: 'Remover foto' }));

      expect(screen.queryByRole('button', { name: 'Remover foto' })).not.toBeInTheDocument();
      expect(screen.getByRole('button', { name: /Anexar foto do comprovante/ })).toBeInTheDocument();

      await save();

      const [, body] = await savedRequest<Record<string, unknown>>();
      expect(body).not.toBeInstanceOf(FormData);
    });
  });

  describe('medição da despesa registrada (expense_created)', () => {
    // Pega a medição que não existe, ou que dispara depois do navigate.
    it('mede expense_created, uma vez, antes de voltar para a listagem', async () => {
      await renderForm();

      await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
      await userEvent.type(screen.getByLabelText('Valor'), '150,00');
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      await waitFor(() => expect(navigateMock).toHaveBeenCalledWith('/groups/1/expenses'));
      expect(trackEvent).toHaveBeenCalledTimes(1);
      expect(trackEvent).toHaveBeenCalledWith('expense_created');
      expect(vi.mocked(trackEvent).mock.invocationCallOrder[0]).toBeLessThan(
        navigateMock.mock.invocationCallOrder[0]
      );
    });

    // Pega a medição disparada antes de saber se a API aceitou: a competência
    // fechada recusa a despesa e ela contaria como registrada.
    it('não mede quando a API recusa a despesa', async () => {
      vi.mocked(axios.post).mockRejectedValueOnce({
        response: { data: { error: 'Não é possível alterar dados de uma competência já fechada.' } },
      });
      await renderForm();

      await userEvent.type(screen.getByLabelText('Descrição'), 'Adestrador');
      await userEvent.type(screen.getByLabelText('Valor'), '1754,40');
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await screen.findByRole('alert')).toHaveTextContent(
        'Não é possível alterar dados de uma competência já fechada.'
      );
      expect(trackEvent).not.toHaveBeenCalled();
    });

    it('não mede quando o salvamento falha por erro de rede', async () => {
      vi.mocked(axios.post).mockRejectedValueOnce(new Error('Network Error'));
      vi.spyOn(console, 'error').mockImplementation(() => {});
      await renderForm();

      await userEvent.type(screen.getByLabelText('Descrição'), 'Mercado');
      await userEvent.type(screen.getByLabelText('Valor'), '80,00');
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await screen.findByRole('alert')).toHaveTextContent('Falha ao salvar despesa.');
      expect(trackEvent).not.toHaveBeenCalled();
    });

    // Pega a medição colocada antes da validação local: o clique em Salvar sem
    // participante nem chega à API.
    it('não mede quando o formulário é bloqueado pela validação local', async () => {
      await renderForm();

      await userEvent.type(screen.getByLabelText('Descrição'), 'Cinema');
      await userEvent.type(screen.getByLabelText('Valor'), '50,00');
      await userEvent.click(screen.getByRole('checkbox', { name: 'Isac' }));
      await userEvent.click(screen.getByRole('checkbox', { name: 'João' }));
      await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));

      expect(await screen.findByRole('alert')).toHaveTextContent(
        'Selecione ao menos um participante da divisão.'
      );
      expect(axios.post).not.toHaveBeenCalled();
      expect(trackEvent).not.toHaveBeenCalled();
    });

    it('não mede ao cancelar', async () => {
      await renderForm();

      await userEvent.click(screen.getByRole('button', { name: 'Cancelar' }));

      expect(trackEvent).not.toHaveBeenCalled();
    });
  });
});
