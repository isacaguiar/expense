import { act, renderHook, waitFor } from '@testing-library/react';
import axios from 'axios';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useQuotaPayoff } from './useQuotaPayoff';
import type { PayoffQuote } from '../types/prepayment';

/**
 * Feature 20261222-quitacao-antecipada-despesa-parcelada (TASK-977, plan §4 e §6): cotar, enviar, aceitar,
 * recusar e retirar a quitação de uma despesa parcelada. O lote se identifica por despesa + devedor (sem
 * `cycles_ago`). O envio é multipart; aceitar e recusar são JSON; cotar e retirar levam `user_id` na query.
 */

vi.mock('axios');

const GENERIC = 'Não foi possível concluir a ação. Tente novamente.';
const NOT_FOUND = 'Esta quitação não está mais disponível. Atualize a tela.';
const FORBIDDEN = 'Você não pode fazer isso nesta quitação.';

const failure = (status: number, data: unknown = {}) => ({ response: { status, data } });
const proof = () => new File(['x'], 'comprovante.png', { type: 'image/png' });

const QUOTE: PayoffQuote = {
  total: 60,
  count: 2,
  quotas: [
    { number: 2, dateExpected: '2026-09-10', cycleStart: '2026-09-01', amount: 30, paid: false },
    { number: 3, dateExpected: '2026-10-10', cycleStart: '2026-10-01', amount: 30, paid: false },
  ],
  excluded: [{ number: 1, reason: 'already_prepaid' }],
};

describe('useQuotaPayoff', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.get).mockResolvedValue({ data: QUOTE });
    vi.mocked(axios.post).mockResolvedValue({ data: {} });
    vi.mocked(axios.delete).mockResolvedValue({ data: {} });
    localStorage.setItem('accessToken', 'tok');
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
  });

  it('quote reads the payoff with the debtor in the query and returns the quote', async () => {
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    let quote: PayoffQuote | null = null;
    await act(async () => {
      quote = await result.current.quote(9, 3);
    });

    expect(quote).toEqual(QUOTE);
    const [url, config] = vi.mocked(axios.get).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/payoff$/);
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' }, params: { user_id: 3 } });
    expect(result.current.error).toBeNull();
    expect(result.current.busy).toBe(false);
  });

  it('quote returns null and shows the server message on 422', async () => {
    vi.mocked(axios.get).mockRejectedValue(failure(422, { error: 'Não há parcela em aberto para quitar.' }));
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    let quote: PayoffQuote | null = QUOTE;
    await act(async () => {
      quote = await result.current.quote(9, 3);
    });

    expect(quote).toBeNull();
    expect(result.current.error).toBe('Não há parcela em aberto para quitar.');
  });

  it('send posts a multipart form with the proof, the debtor and the note (no cycles_ago), then reports it', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPayoff(onSuccess));
    const file = proof();

    act(() => result.current.send(9, { debtorId: 3, proof: file, note: '  Pix da quitação  ' }));

    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('send'));
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/payoff$/);
    const form = body as FormData;
    expect(form.get('comprovante')).toBe(file);
    expect(form.get('user_id')).toBe('3');
    expect(form.get('descricao')).toBe('Pix da quitação');
    expect(form.has('cycles_ago')).toBe(false);
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' } });
  });

  it('send leaves the note out when it is empty or only spaces', async () => {
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    act(() => result.current.send(9, { debtorId: 3, proof: proof(), note: '   ' }));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));

    expect((vi.mocked(axios.post).mock.calls[0][1] as FormData).has('descricao')).toBe(false);
  });

  it('accept posts only the debtor as JSON with the bearer token', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPayoff(onSuccess));

    act(() => result.current.accept(9, 3));

    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('accept'));
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/payoff\/accept$/);
    expect(body).toEqual({ user_id: 3 });
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' } });
  });

  it('refuse sends the trimmed reason only when there is one', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPayoff(onSuccess));

    act(() => result.current.refuse(9, 3, '  Foto cortada  '));
    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('refuse'));
    act(() => result.current.refuse(9, 3, '   '));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(2));

    const [url, withReason] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/payoff\/refuse$/);
    expect(withReason).toEqual({ user_id: 3, reason: 'Foto cortada' });
    expect(vi.mocked(axios.post).mock.calls[1][1]).toEqual({ user_id: 3 });
  });

  it('withdraw sends a DELETE with the debtor in the query and the bearer token', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPayoff(onSuccess));

    act(() => result.current.withdraw(9, 3));

    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('withdraw'));
    const [url, config] = vi.mocked(axios.delete).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/payoff$/);
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' }, params: { user_id: 3 } });
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('shows the first validation message when the proof is refused by the format rule', async () => {
    vi.mocked(axios.post).mockRejectedValue(
      failure(422, { message: 'The given data was invalid.', errors: { comprovante: ['O comprovante deve ser uma imagem JPG, PNG, GIF ou WEBP.'] } })
    );
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    act(() => result.current.send(9, { debtorId: 3, proof: proof() }));

    await waitFor(() => expect(result.current.error).toBe('O comprovante deve ser uma imagem JPG, PNG, GIF ou WEBP.'));
  });

  it('explains a 404 and a 403 in Portuguese, ignoring any message of the framework', async () => {
    vi.mocked(axios.post).mockRejectedValueOnce(failure(404, { message: 'Not Found' }));
    vi.mocked(axios.delete).mockRejectedValueOnce(failure(403, { message: 'This action is unauthorized.' }));
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    act(() => result.current.accept(9, 3));
    await waitFor(() => expect(result.current.error).toBe(NOT_FOUND));

    act(() => result.current.withdraw(9, 3));
    await waitFor(() => expect(result.current.error).toBe(FORBIDDEN));
  });

  it('falls back to a generic message when there is no response (network failure)', async () => {
    vi.mocked(axios.post).mockRejectedValue(new Error('Network Error'));
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    act(() => result.current.accept(9, 3));

    await waitFor(() => expect(result.current.error).toBe(GENERIC));
  });

  it('clears the previous error on the next attempt and with clearError', async () => {
    vi.mocked(axios.post).mockRejectedValueOnce(failure(422, { error: 'Algo deu errado.' }));
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    act(() => result.current.accept(9, 3));
    await waitFor(() => expect(result.current.error).toBe('Algo deu errado.'));

    act(() => result.current.refuse(9, 3));
    await waitFor(() => expect(result.current.busy).toBe(false));
    expect(result.current.error).toBeNull();

    vi.mocked(axios.post).mockRejectedValueOnce(failure(422, { error: 'De novo.' }));
    act(() => result.current.accept(9, 3));
    await waitFor(() => expect(result.current.error).toBe('De novo.'));
    act(() => result.current.clearError());
    expect(result.current.error).toBeNull();
  });

  it('is busy while a request is in flight and ignores a second action until it ends', async () => {
    let finish: (value: unknown) => void = () => undefined;
    vi.mocked(axios.post).mockReturnValue(new Promise(resolve => (finish = resolve)));
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPayoff(onSuccess));

    act(() => result.current.accept(9, 3));
    await waitFor(() => expect(result.current.busy).toBe(true));
    act(() => result.current.refuse(9, 3));
    act(() => result.current.send(9, { debtorId: 3, proof: proof() }));
    act(() => result.current.withdraw(9, 3));

    expect(axios.post).toHaveBeenCalledTimes(1);
    expect(axios.delete).not.toHaveBeenCalled();

    await act(async () => finish({ data: {} }));
    await waitFor(() => expect(result.current.busy).toBe(false));
    expect(onSuccess).toHaveBeenCalledTimes(1);
  });

  it('takes two clicks in the same instant as one request', async () => {
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    act(() => {
      result.current.accept(9, 3);
      result.current.accept(9, 3);
    });

    await waitFor(() => expect(result.current.busy).toBe(false));
    expect(axios.post).toHaveBeenCalledTimes(1);
  });

  it('sends the token as an empty header when there is none stored', async () => {
    localStorage.removeItem('accessToken');
    const { result } = renderHook(() => useQuotaPayoff(vi.fn()));

    act(() => result.current.accept(9, 3));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));

    expect(vi.mocked(axios.post).mock.calls[0][2]).toEqual({ headers: { Authorization: '' } });
  });
});
