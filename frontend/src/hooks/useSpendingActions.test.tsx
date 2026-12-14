import { renderHook, act } from '@testing-library/react';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useSpendingActions } from './useSpendingActions';
import { personalItemFixture } from '../types/spending.fixtures';
import type { PersonalExpenseInput } from '../types/spending';

vi.mock('axios');

const navigateMock = vi.fn();

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return { ...actual, useNavigate: () => navigateMock };
});

const input: PersonalExpenseInput = {
  description: 'Padaria',
  date: '2026-12-05',
  amount: 12.5,
  category: 'food'
};
const headers = { headers: { Authorization: 'Bearer token-de-teste' } };

describe('useSpendingActions', () => {
  beforeEach(() => {
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.put).mockReset();
    vi.mocked(axios.delete).mockReset();
    navigateMock.mockReset();
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    localStorage.removeItem('accessToken');
    vi.restoreAllMocks();
  });

  it('creates a personal expense with POST /api/me/personal-expenses and returns the item', async () => {
    const item = personalItemFixture();
    vi.mocked(axios.post).mockResolvedValue({ data: item });
    const { result } = renderHook(() => useSpendingActions());

    let created: unknown;
    await act(async () => {
      created = await result.current.createPersonal(input);
    });

    expect(created).toEqual(item);
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/personal-expenses$/);
    expect(body).toEqual(input);
    expect(config).toEqual(headers);
    expect(result.current.error).toBeNull();
    expect(result.current.submitting).toBe(false);
  });

  it('edits with PUT /api/me/personal-expenses/{id}', async () => {
    vi.mocked(axios.put).mockResolvedValue({ data: personalItemFixture({ amount: 20 }) });
    const { result } = renderHook(() => useSpendingActions());

    await act(async () => {
      await result.current.updatePersonal(7, { ...input, amount: 20 });
    });

    const [url, body, config] = vi.mocked(axios.put).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/personal-expenses\/7$/);
    expect(body).toEqual({ ...input, amount: 20 });
    expect(config).toEqual(headers);
  });

  it('deletes with DELETE /api/me/personal-expenses/{id}', async () => {
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'ok' } });
    const { result } = renderHook(() => useSpendingActions());

    let done = false;
    await act(async () => {
      done = await result.current.deletePersonal(7, '2026-12');
    });

    expect(done).toBe(true);
    const [url, config] = vi.mocked(axios.delete).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/personal-expenses\/7$/);
    // O mês da tela vai na query (`?month=2026-12`), não no corpo nem na URL montada à mão.
    expect(config).toEqual({ ...headers, params: { month: '2026-12' } });
  });

  it('sends the month of the screen to end a fixed expense from there', async () => {
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'ok' } });
    const { result } = renderHook(() => useSpendingActions());

    await act(async () => {
      await result.current.deletePersonal(9, '2026-10');
    });

    expect(vi.mocked(axios.delete).mock.calls[0][1]).toEqual({ ...headers, params: { month: '2026-10' } });
  });

  it('shows the server message when the delete is refused (422)', async () => {
    vi.mocked(axios.delete).mockRejectedValueOnce({
      response: { status: 422, data: { message: 'x', errors: { expense_type: ['Esta despesa parcelada já começou e não pode ser excluída.'] } } }
    });
    const { result } = renderHook(() => useSpendingActions());

    let done = true;
    await act(async () => {
      done = await result.current.deletePersonal(7, '2026-12');
    });

    expect(done).toBe(false);
    expect(result.current.error).toBe('Esta despesa parcelada já começou e não pode ser excluída.');
  });

  it('classifies with PUT /api/me/spending/classifications/{expenseId}, and null removes it', async () => {
    vi.mocked(axios.put)
      .mockResolvedValueOnce({ data: { expense_id: 10, category: 'housing', category_label: 'Moradia' } })
      .mockResolvedValueOnce({ data: { expense_id: 10, category: null, category_label: 'Categoria não informada' } });
    const { result } = renderHook(() => useSpendingActions());

    let first: unknown;
    let second: unknown;
    await act(async () => {
      first = await result.current.classify(10, 'housing');
      second = await result.current.classify(10, null);
    });

    expect(first).toEqual({ expense_id: 10, category: 'housing', category_label: 'Moradia' });
    expect(second).toEqual({ expense_id: 10, category: null, category_label: 'Categoria não informada' });
    const calls = vi.mocked(axios.put).mock.calls;
    expect(calls[0][0]).toMatch(/\/api\/me\/spending\/classifications\/10$/);
    expect(calls[0][1]).toEqual({ category: 'housing' });
    expect(calls[1][1]).toEqual({ category: null });
  });

  it('sends "none" as the string and null as null, so a blank choice and "back to the suggestion" never mix up', async () => {
    vi.mocked(axios.put)
      .mockResolvedValueOnce({ data: { expense_id: 10, category: null, category_label: 'Categoria não informada' } })
      .mockResolvedValueOnce({ data: { expense_id: 10, category: 'food', category_label: 'Alimentação' } });
    const { result } = renderHook(() => useSpendingActions());

    let back: unknown;
    await act(async () => {
      await result.current.classify(10, 'none');
      back = await result.current.classify(10, null);
    });

    const calls = vi.mocked(axios.put).mock.calls;
    expect(calls[0][1]).toEqual({ category: 'none' });
    expect(calls[1][1]).toEqual({ category: null });
    expect(back).toEqual({ expense_id: 10, category: 'food', category_label: 'Alimentação' });
  });

  it('shows the first validation message of the server and returns null, then repeats', async () => {
    vi.mocked(axios.post).mockRejectedValueOnce({
      response: { status: 422, data: { errors: { amount: ['O valor precisa ser maior que zero.'] } } }
    });
    const { result } = renderHook(() => useSpendingActions());

    let created: unknown = 'x';
    await act(async () => {
      created = await result.current.createPersonal({ ...input, amount: 0 });
    });
    expect(created).toBeNull();
    expect(result.current.error).toBe('O valor precisa ser maior que zero.');

    vi.mocked(axios.post).mockResolvedValueOnce({ data: personalItemFixture() });
    await act(async () => {
      created = await result.current.createPersonal(input);
    });
    expect(created).not.toBeNull();
    expect(result.current.error).toBeNull();
    expect(axios.post).toHaveBeenCalledTimes(2);
  });

  it('uses a generic message on a network error and on a delete failure', async () => {
    vi.mocked(axios.put).mockRejectedValueOnce(new Error('Network Error'));
    vi.mocked(axios.delete).mockRejectedValueOnce(new Error('Network Error'));
    const { result } = renderHook(() => useSpendingActions());

    await act(async () => {
      await result.current.classify(10, 'food');
    });
    expect(result.current.error).toBe('Não foi possível trocar a categoria.');

    let done = true;
    await act(async () => {
      done = await result.current.deletePersonal(7, '2026-12');
    });
    expect(done).toBe(false);
    expect(result.current.error).toBe('Não foi possível excluir o lançamento.');

    act(() => result.current.clearError());
    expect(result.current.error).toBeNull();
  });

  it('sends the user back to the login on 401 without showing an error', async () => {
    vi.mocked(axios.post).mockRejectedValueOnce({ response: { status: 401 } });
    const { result } = renderHook(() => useSpendingActions());

    await act(async () => {
      await result.current.createPersonal(input);
    });

    expect(navigateMock).toHaveBeenCalledWith('/', { replace: true });
    expect(result.current.error).toBeNull();
  });
});
