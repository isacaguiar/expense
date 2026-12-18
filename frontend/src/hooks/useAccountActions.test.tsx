import { renderHook } from '@testing-library/react';
import axios from 'axios';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useAccountActions } from './useAccountActions';

vi.mock('axios');

const blocking = [
  { group_id: 7, group_name: 'Casa', expense_id: 31, description: 'Aluguel', reason: 'creditor_open_quotas' },
];

function http422(data: unknown) {
  return { isAxiosError: true, response: { status: 422, data } };
}

describe('useAccountActions', () => {
  beforeEach(() => {
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.get).mockReset();
    localStorage.setItem('accessToken', 'tok-123');
  });

  it('deactivates with the password and the bearer token', async () => {
    vi.mocked(axios.post).mockResolvedValue({ data: { message: 'Conta desativada.' } });
    const { result } = renderHook(() => useAccountActions());

    const outcome = await result.current.deactivate({ password: 'senha' });

    expect(outcome).toEqual({ ok: true });
    const [url, body, config] = vi.mocked(axios.post).mock.calls[0];
    expect(String(url)).toMatch(/\/api\/user\/deactivate$/);
    expect(body).toEqual({ password: 'senha' });
    expect((config as { headers: { Authorization: string } }).headers.Authorization).toBe('Bearer tok-123');
  });

  it('deletes with the e-mail, sending the confirmation as the body of the DELETE', async () => {
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'Conta excluída.' } });
    const { result } = renderHook(() => useAccountActions());

    const outcome = await result.current.deleteAccount({ email: 'ana@example.com' });

    expect(outcome).toEqual({ ok: true });
    const [url, config] = vi.mocked(axios.delete).mock.calls[0];
    expect(String(url)).toMatch(/\/api\/user$/);
    expect((config as { data: unknown }).data).toEqual({ email: 'ana@example.com' });
    expect((config as { headers: { Authorization: string } }).headers.Authorization).toBe('Bearer tok-123');
  });

  it('maps a 422 on the password to a field error', async () => {
    vi.mocked(axios.delete).mockRejectedValue(http422({ message: 'x', errors: { password: ['Senha incorreta.'] } }));
    const { result } = renderHook(() => useAccountActions());

    const outcome = await result.current.deleteAccount({ password: 'errada' });

    expect(outcome).toEqual({ ok: false, errors: { password: 'Senha incorreta.' }, message: 'Senha incorreta.' });
  });

  it('maps a 422 on the e-mail to a field error', async () => {
    vi.mocked(axios.post).mockRejectedValue(http422({ errors: { email: ['O e-mail não confere com o da conta.'] } }));
    const { result } = renderHook(() => useAccountActions());

    const outcome = await result.current.deactivate({ email: 'outro@example.com' });

    expect(outcome).toEqual({
      ok: false,
      errors: { email: 'O e-mail não confere com o da conta.' },
      message: 'O e-mail não confere com o da conta.',
    });
  });

  it('returns the blocking list of a 422 from the deletion', async () => {
    vi.mocked(axios.delete).mockRejectedValue(http422({ message: 'Resolva as pendências.', blocking }));
    const { result } = renderHook(() => useAccountActions());

    const outcome = await result.current.deleteAccount({ password: 'senha' });

    expect(outcome).toEqual({ ok: false, blocking, message: 'Resolva as pendências.' });
  });

  it('loads the impact', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: { groups_count: 2, blocking } });
    const { result } = renderHook(() => useAccountActions());

    const outcome = await result.current.loadImpact();

    expect(outcome).toEqual({ ok: true, groupsCount: 2, blocking });
    expect(String(vi.mocked(axios.get).mock.calls[0][0])).toMatch(/\/api\/user\/account-impact$/);
  });

  it('turns a network failure into a generic message, without throwing', async () => {
    vi.mocked(axios.post).mockRejectedValue(new Error('Network Error'));
    vi.mocked(axios.get).mockRejectedValue(new Error('Network Error'));
    const { result } = renderHook(() => useAccountActions());

    const act = await result.current.deactivate({ password: 'senha' });
    const impact = await result.current.loadImpact();

    expect(act.ok).toBe(false);
    expect((act as { message: string }).message).toBe('Não foi possível concluir. Tente novamente.');
    expect(impact.ok).toBe(false);
  });

  it('treats a 429 as a wait message', async () => {
    vi.mocked(axios.post).mockRejectedValue({ isAxiosError: true, response: { status: 429, data: { message: 'Too Many Attempts.' } } });
    const { result } = renderHook(() => useAccountActions());

    const outcome = await result.current.deactivate({ password: 'senha' });

    expect(outcome).toEqual({ ok: false, message: 'Muitas tentativas. Aguarde um minuto e tente de novo.' });
  });
});
