import { act, renderHook, waitFor } from '@testing-library/react';
import axios from 'axios';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useQuotaPrepayment } from './useQuotaPrepayment';

/**
 * Feature 20261129-adiantamento-de-parcela (TASK-702, plan §5 e §7): enviar, aceitar, recusar e retirar o
 * adiantamento de uma parcela. O envio é multipart; aceitar e recusar são JSON; retirar é um DELETE com o devedor
 * e o `cycles_ago` na query. Todos levam o token.
 */

vi.mock('axios');

const GENERIC = 'Não foi possível concluir a ação. Tente novamente.';
const NOT_FOUND = 'Este adiantamento não está mais disponível. Atualize a tela.';
const FORBIDDEN = 'Você não pode fazer isso neste adiantamento.';

const failure = (status: number, data: unknown = {}) => ({ response: { status, data } });
const proof = () => new File(['x'], 'comprovante.png', { type: 'image/png' });

describe('useQuotaPrepayment', () => {
  beforeEach(() => {
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: {} });
    vi.mocked(axios.delete).mockResolvedValue({ data: {} });
    localStorage.setItem('accessToken', 'tok');
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
  });

  it('send posts a multipart form with the proof, the debtor, cycles_ago and the note, then reports it', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPrepayment(onSuccess));
    const file = proof();

    act(() => result.current.send(9, { debtorId: 3, cyclesAgo: -1, proof: file, note: '  Pix do almoço  ' }));

    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('send'));
    expect(axios.post).toHaveBeenCalledTimes(1);
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment$/);
    expect(body).toBeInstanceOf(FormData);
    const form = body as FormData;
    expect(form.get('comprovante')).toBe(file);
    expect(form.get('user_id')).toBe('3');
    expect(form.get('cycles_ago')).toBe('-1');
    expect(form.get('descricao')).toBe('Pix do almoço');
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' } });
    expect(result.current.error).toBeNull();
  });

  it('send leaves the note out when it is empty or only spaces', async () => {
    const { result } = renderHook(() => useQuotaPrepayment(vi.fn()));

    act(() => result.current.send(9, { debtorId: 3, cyclesAgo: 0, proof: proof(), note: '   ' }));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));

    expect((vi.mocked(axios.post).mock.calls[0][1] as FormData).has('descricao')).toBe(false);
  });

  it('accept posts the debtor and cycles_ago as JSON with the bearer token', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPrepayment(onSuccess));

    act(() => result.current.accept(9, 3, 1));

    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('accept'));
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment\/accept$/);
    expect(body).toEqual({ user_id: 3, cycles_ago: 1 });
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' } });
  });

  it('refuse sends the trimmed reason only when there is one', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPrepayment(onSuccess));

    act(() => result.current.refuse(9, 3, 0, '  Foto cortada  '));
    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('refuse'));
    act(() => result.current.refuse(9, 3, 0, '   '));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(2));

    const [url, withReason] = vi.mocked(axios.post).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment\/refuse$/);
    expect(withReason).toEqual({ user_id: 3, cycles_ago: 0, reason: 'Foto cortada' });
    expect(vi.mocked(axios.post).mock.calls[1][1]).toEqual({ user_id: 3, cycles_ago: 0 });
  });

  it('withdraw sends a DELETE with the debtor and cycles_ago in the query and the bearer token', async () => {
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPrepayment(onSuccess));

    act(() => result.current.withdraw(9, 3, -1));

    await waitFor(() => expect(onSuccess).toHaveBeenCalledWith('withdraw'));
    expect(axios.delete).toHaveBeenCalledTimes(1);
    const [url, config] = vi.mocked(axios.delete).mock.calls[0];
    expect(url).toMatch(/\/api\/expenses\/9\/prepayment$/);
    expect(config).toEqual({ headers: { Authorization: 'Bearer tok' }, params: { user_id: 3, cycles_ago: -1 } });
    expect(axios.post).not.toHaveBeenCalled();
  });

  it('shows the server message on 422', async () => {
    vi.mocked(axios.post).mockRejectedValue(failure(422, { error: 'A competência desta parcela já foi fechada.' }));
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPrepayment(onSuccess));

    act(() => result.current.send(9, { debtorId: 3, cyclesAgo: 0, proof: proof() }));

    await waitFor(() => expect(result.current.error).toBe('A competência desta parcela já foi fechada.'));
    expect(onSuccess).not.toHaveBeenCalled();
    expect(result.current.busy).toBe(false);
  });

  it('shows the first validation message when the proof is refused by the format rule', async () => {
    vi.mocked(axios.post).mockRejectedValue(
      failure(422, { message: 'The given data was invalid.', errors: { comprovante: ['O comprovante deve ser uma imagem JPG, PNG, GIF ou WEBP.'] } })
    );
    const { result } = renderHook(() => useQuotaPrepayment(vi.fn()));

    act(() => result.current.send(9, { debtorId: 3, cyclesAgo: 0, proof: proof() }));

    await waitFor(() => expect(result.current.error).toBe('O comprovante deve ser uma imagem JPG, PNG, GIF ou WEBP.'));
  });

  it('explains a 404 and a 403 in Portuguese, ignoring any message of the framework', async () => {
    vi.mocked(axios.post).mockRejectedValueOnce(failure(404, { message: 'Not Found' }));
    vi.mocked(axios.delete).mockRejectedValueOnce(failure(403, { message: 'This action is unauthorized.' }));
    const { result } = renderHook(() => useQuotaPrepayment(vi.fn()));

    act(() => result.current.accept(9, 3, 0));
    await waitFor(() => expect(result.current.error).toBe(NOT_FOUND));

    act(() => result.current.withdraw(9, 3, 0));
    await waitFor(() => expect(result.current.error).toBe(FORBIDDEN));
  });

  it('falls back to a generic message when there is no response (network failure)', async () => {
    vi.mocked(axios.post).mockRejectedValue(new Error('Network Error'));
    const { result } = renderHook(() => useQuotaPrepayment(vi.fn()));

    act(() => result.current.accept(9, 3, 0));

    await waitFor(() => expect(result.current.error).toBe(GENERIC));
  });

  it('clears the previous error on the next attempt and with clearError', async () => {
    vi.mocked(axios.post).mockRejectedValueOnce(failure(422, { error: 'Algo deu errado.' }));
    const { result } = renderHook(() => useQuotaPrepayment(vi.fn()));

    act(() => result.current.accept(9, 3, 0));
    await waitFor(() => expect(result.current.error).toBe('Algo deu errado.'));

    act(() => result.current.refuse(9, 3, 0));
    await waitFor(() => expect(result.current.busy).toBe(false));
    expect(result.current.error).toBeNull();

    vi.mocked(axios.post).mockRejectedValueOnce(failure(422, { error: 'De novo.' }));
    act(() => result.current.accept(9, 3, 0));
    await waitFor(() => expect(result.current.error).toBe('De novo.'));
    act(() => result.current.clearError());
    expect(result.current.error).toBeNull();
  });

  it('is busy while a request is in flight and ignores a second action until it ends', async () => {
    let finish: (value: unknown) => void = () => undefined;
    vi.mocked(axios.post).mockReturnValue(new Promise(resolve => (finish = resolve)));
    const onSuccess = vi.fn();
    const { result } = renderHook(() => useQuotaPrepayment(onSuccess));

    act(() => result.current.accept(9, 3, 0));
    await waitFor(() => expect(result.current.busy).toBe(true));
    act(() => result.current.refuse(9, 3, 0));
    act(() => result.current.send(9, { debtorId: 3, cyclesAgo: 0, proof: proof() }));
    act(() => result.current.withdraw(9, 3, 0));

    expect(axios.post).toHaveBeenCalledTimes(1);
    expect(axios.delete).not.toHaveBeenCalled();

    await act(async () => finish({ data: {} }));
    await waitFor(() => expect(result.current.busy).toBe(false));
    expect(onSuccess).toHaveBeenCalledTimes(1);
  });

  it('takes two clicks in the same instant as one request', async () => {
    const { result } = renderHook(() => useQuotaPrepayment(vi.fn()));

    act(() => {
      result.current.accept(9, 3, 0);
      result.current.accept(9, 3, 0);
    });

    await waitFor(() => expect(result.current.busy).toBe(false));
    expect(axios.post).toHaveBeenCalledTimes(1);
  });

  it('sends the token as an empty header when there is none stored', async () => {
    localStorage.removeItem('accessToken');
    const { result } = renderHook(() => useQuotaPrepayment(vi.fn()));

    act(() => result.current.accept(9, 3, 0));
    await waitFor(() => expect(axios.post).toHaveBeenCalledTimes(1));

    expect(vi.mocked(axios.post).mock.calls[0][2]).toEqual({ headers: { Authorization: '' } });
  });
});
