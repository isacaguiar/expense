import { renderHook, waitFor } from '@testing-library/react';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useGroupMembers } from './useGroupMembers';

vi.mock('axios');

describe('useGroupMembers', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    localStorage.removeItem('accessToken');
    vi.restoreAllMocks();
  });

  it('começa nulo e devolve os membros com o vínculo, com o token Bearer', async () => {
    const members = [{ id: 1, name: 'Ana', email: 'a@x', avatar_url: null, responsibles: [{ id: 2, name: 'Bruno' }] }];
    vi.mocked(axios.get).mockResolvedValue({ data: members });

    const { result } = renderHook(() => useGroupMembers('7'));

    expect(result.current).toBeNull();
    await waitFor(() => expect(result.current).toEqual(members));
    const [url, config] = vi.mocked(axios.get).mock.calls[0];
    expect(url).toMatch(/\/api\/groups\/7\/members$/);
    expect(config).toEqual({ headers: { Authorization: 'Bearer token-de-teste' } });
  });

  it('segue nulo se a chamada falha ou a resposta não é uma lista', async () => {
    vi.mocked(axios.get).mockRejectedValue(new Error('falhou'));
    const failed = renderHook(() => useGroupMembers('7'));
    await waitFor(() => expect(console.error).toHaveBeenCalled());
    expect(failed.result.current).toBeNull();

    vi.mocked(axios.get).mockResolvedValue({ data: { message: 'x' } });
    const odd = renderHook(() => useGroupMembers('8'));
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(2));
    expect(odd.result.current).toBeNull();
  });

  it('sem id de grupo não chama a API', () => {
    const { result } = renderHook(() => useGroupMembers(undefined));

    expect(result.current).toBeNull();
    expect(axios.get).not.toHaveBeenCalled();
  });
});
