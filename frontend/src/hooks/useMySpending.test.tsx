import { renderHook, act, waitFor } from '@testing-library/react';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useMySpending } from './useMySpending';
import { mySpendingFixture, personalItemFixture, sharedItemFixture } from '../types/spending.fixtures';
import type { SpendingQuery } from '../types/spending';

vi.mock('axios');

const navigateMock = vi.fn();

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return { ...actual, useNavigate: () => navigateMock };
});

describe('useMySpending', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    navigateMock.mockReset();
    vi.spyOn(console, 'error').mockImplementation(() => {});
    localStorage.setItem('accessToken', 'token-de-teste');
  });

  afterEach(() => {
    localStorage.removeItem('accessToken');
    vi.restoreAllMocks();
  });

  it('loads GET /api/me/spending for the month with the bearer token and exposes the data', async () => {
    const spending = mySpendingFixture();
    vi.mocked(axios.get).mockResolvedValue({ data: spending });

    const { result } = renderHook(() => useMySpending({ month: '2026-12' }));

    expect(result.current.loading).toBe(true);
    await waitFor(() => expect(result.current.loading).toBe(false));

    const [url, config] = vi.mocked(axios.get).mock.calls[0];
    expect(url).toMatch(/\/api\/me\/spending$/);
    expect(config).toEqual({
      headers: { Authorization: 'Bearer token-de-teste' },
      params: { month: '2026-12', page: 1 }
    });
    expect(result.current.data).toEqual(spending);
    expect(result.current.error).toBeNull();
    expect(result.current.hasMore).toBe(false);
  });

  it('sends the origin and the category filters only when they are set', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: mySpendingFixture() });

    renderHook(() => useMySpending({ month: '2026-11', origin: 'group:3', category: 'none' }));

    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(1));
    expect(vi.mocked(axios.get).mock.calls[0][1]).toEqual({
      headers: { Authorization: 'Bearer token-de-teste' },
      params: { month: '2026-11', page: 1, origin: 'group:3', category: 'none' }
    });
  });

  it('sends the user back to the login on 401', async () => {
    vi.mocked(axios.get).mockRejectedValue({ response: { status: 401 } });

    const { result } = renderHook(() => useMySpending({ month: '2026-12' }));

    await waitFor(() => expect(navigateMock).toHaveBeenCalledWith('/', { replace: true }));
    expect(result.current.error).toBeNull();
  });

  it('shows a message on a network error and fetches again on reload (retry)', async () => {
    vi.mocked(axios.get).mockRejectedValueOnce(new Error('Network Error'));
    const { result } = renderHook(() => useMySpending({ month: '2026-12' }));

    await waitFor(() => expect(result.current.error).toBe('Falha ao carregar seus gastos.'));
    expect(result.current.loading).toBe(false);
    expect(result.current.data).toBeNull();
    expect(navigateMock).not.toHaveBeenCalled();

    vi.mocked(axios.get).mockResolvedValueOnce({ data: mySpendingFixture() });
    act(() => result.current.reload());

    await waitFor(() => expect(result.current.data).not.toBeNull());
    expect(result.current.error).toBeNull();
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('keeps the screen on reload and clears it when the month changes', async () => {
    vi.mocked(axios.get).mockResolvedValueOnce({ data: mySpendingFixture() });
    const { result, rerender } = renderHook(({ query }: { query: SpendingQuery }) => useMySpending(query), {
      initialProps: { query: { month: '2026-12' } as SpendingQuery }
    });
    await waitFor(() => expect(result.current.data).not.toBeNull());

    let resolveGet: (value: unknown) => void = () => {};
    vi.mocked(axios.get).mockReturnValueOnce(new Promise(resolve => (resolveGet = resolve)));
    act(() => result.current.reload());
    expect(result.current.loading).toBe(false);
    expect(result.current.data).not.toBeNull();
    await act(async () => resolveGet({ data: mySpendingFixture({ total: 160 }) }));
    await waitFor(() => expect(result.current.data?.total).toBe(160));

    vi.mocked(axios.get).mockReturnValueOnce(new Promise(() => {}));
    rerender({ query: { month: '2026-11' } });
    await waitFor(() => expect(result.current.data).toBeNull());
    expect(result.current.loading).toBe(true);
  });

  it('discards an older response that arrives after a newer query', async () => {
    let resolveOld: (value: unknown) => void = () => {};
    vi.mocked(axios.get).mockReturnValueOnce(new Promise(resolve => (resolveOld = resolve)));
    const { result, rerender } = renderHook(({ query }: { query: SpendingQuery }) => useMySpending(query), {
      initialProps: { query: { month: '2026-12' } as SpendingQuery }
    });

    vi.mocked(axios.get).mockResolvedValueOnce({ data: mySpendingFixture({ month: '2026-11', total: 11 }) });
    rerender({ query: { month: '2026-11' } });
    await waitFor(() => expect(result.current.data?.month).toBe('2026-11'));

    await act(async () => resolveOld({ data: mySpendingFixture({ month: '2026-12', total: 12 }) }));
    expect(result.current.data?.month).toBe('2026-11');
  });

  it('refetches the first page without clearing the screen when the reload signal changes', async () => {
    vi.mocked(axios.get).mockResolvedValueOnce({ data: mySpendingFixture() });
    const { result, rerender } = renderHook(
      ({ signal }: { signal: number }) => useMySpending({ month: '2026-12', category: 'food' }, signal),
      { initialProps: { signal: 0 } }
    );
    await waitFor(() => expect(result.current.data).not.toBeNull());
    expect(axios.get).toHaveBeenCalledTimes(1);

    let resolveGet: (value: unknown) => void = () => {};
    vi.mocked(axios.get).mockReturnValueOnce(new Promise(resolve => (resolveGet = resolve)));
    rerender({ signal: 1 });

    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(2));
    expect(result.current.loading).toBe(false);
    expect(result.current.data).not.toBeNull();
    expect(vi.mocked(axios.get).mock.calls[1][1]).toEqual({
      headers: { Authorization: 'Bearer token-de-teste' },
      params: { month: '2026-12', page: 1, category: 'food' }
    });
    await act(async () => resolveGet({ data: mySpendingFixture({ total: 160 }) }));
    await waitFor(() => expect(result.current.data?.total).toBe(160));

    // O mesmo valor de novo não busca nada.
    rerender({ signal: 1 });
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('behaves as before when no signal is given: a rerender does not refetch', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: mySpendingFixture() });
    const { result, rerender } = renderHook(() => useMySpending({ month: '2026-12' }));
    await waitFor(() => expect(result.current.data).not.toBeNull());

    rerender();
    rerender();

    expect(axios.get).toHaveBeenCalledTimes(1);
  });

  it('still loads more pages after a reload signal refetched the first one', async () => {
    const first = mySpendingFixture({ items: [personalItemFixture(), sharedItemFixture()], total_items: 3, per_page: 2 });
    const extra = personalItemFixture({ key: 'p:8', personal_id: 8, description: 'Café' });
    vi.mocked(axios.get)
      .mockResolvedValueOnce({ data: first })
      .mockResolvedValueOnce({ data: first })
      .mockResolvedValueOnce({ data: mySpendingFixture({ items: [extra], total_items: 3, per_page: 2, page: 2 }) });
    const { result, rerender } = renderHook(
      ({ signal }: { signal: number }) => useMySpending({ month: '2026-12' }, signal),
      { initialProps: { signal: 0 } }
    );
    await waitFor(() => expect(result.current.hasMore).toBe(true));

    rerender({ signal: 1 });
    await waitFor(() => expect(axios.get).toHaveBeenCalledTimes(2));
    await waitFor(() => expect(result.current.loadingMore).toBe(false));

    act(() => result.current.loadMore());
    await waitFor(() => expect(result.current.data?.items).toHaveLength(3));
    expect(vi.mocked(axios.get).mock.calls[2][1]).toMatchObject({ params: { month: '2026-12', page: 2 } });
  });

  it('loads the next page and appends it without duplicating an item', async () => {
    const first = mySpendingFixture({
      items: [personalItemFixture(), sharedItemFixture()],
      total_items: 3,
      per_page: 2
    });
    const extra = personalItemFixture({ key: 'p:8', personal_id: 8, description: 'Café' });
    const second = mySpendingFixture({
      items: [sharedItemFixture(), extra],
      total_items: 3,
      per_page: 2,
      page: 2
    });
    vi.mocked(axios.get).mockResolvedValueOnce({ data: first });
    const { result } = renderHook(() => useMySpending({ month: '2026-12' }));
    await waitFor(() => expect(result.current.hasMore).toBe(true));

    vi.mocked(axios.get).mockResolvedValueOnce({ data: second });
    act(() => result.current.loadMore());
    await waitFor(() => expect(result.current.data?.items).toHaveLength(3));

    expect(vi.mocked(axios.get).mock.calls[1][1]).toEqual({
      headers: { Authorization: 'Bearer token-de-teste' },
      params: { month: '2026-12', page: 2 }
    });
    expect(result.current.data?.items.map(item => item.key)).toEqual(['p:7', 's:10:2026-12-03', 'p:8']);
    expect(result.current.hasMore).toBe(false);
    expect(result.current.loadingMore).toBe(false);
  });

  it('keeps the loaded list and shows a message when loading more fails, then retries', async () => {
    vi.mocked(axios.get).mockResolvedValueOnce({
      data: mySpendingFixture({ total_items: 3, per_page: 2 })
    });
    const { result } = renderHook(() => useMySpending({ month: '2026-12' }));
    await waitFor(() => expect(result.current.hasMore).toBe(true));

    vi.mocked(axios.get).mockRejectedValueOnce(new Error('Network Error'));
    act(() => result.current.loadMore());
    await waitFor(() => expect(result.current.loadMoreError).toBe('Falha ao carregar mais gastos.'));
    expect(result.current.data?.items).toHaveLength(2);
    expect(result.current.error).toBeNull();

    vi.mocked(axios.get).mockResolvedValueOnce({
      data: mySpendingFixture({
        items: [personalItemFixture({ key: 'p:9', personal_id: 9 })],
        total_items: 3,
        page: 2
      })
    });
    act(() => result.current.loadMore());
    await waitFor(() => expect(result.current.data?.items).toHaveLength(3));
    expect(result.current.loadMoreError).toBeNull();
  });

  it('does not fetch another page when everything is already loaded', async () => {
    vi.mocked(axios.get).mockResolvedValueOnce({ data: mySpendingFixture() });
    const { result } = renderHook(() => useMySpending({ month: '2026-12' }));
    await waitFor(() => expect(result.current.data).not.toBeNull());

    act(() => result.current.loadMore());

    expect(axios.get).toHaveBeenCalledTimes(1);
  });
});
