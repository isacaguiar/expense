import { renderHook, act, waitFor } from '@testing-library/react';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useMyGroups } from './useMyGroups';
import { groupListItemFixture } from '../types/group.fixtures';

vi.mock('axios');

const navigateMock = vi.fn();

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return { ...actual, useNavigate: () => navigateMock };
});

const casa = groupListItemFixture({ id: 1, name: 'Casa' });
const viagem = groupListItemFixture({ id: 2, name: 'Viagem' });
const me = { id: 7, max_groups_per_user: 3 };

/** Responde cada endpoint por URL, para o teste não depender da ordem em que o hook dispara as duas chamadas. */
function mockApi(routes: { groups: () => Promise<unknown>; me: () => Promise<unknown> }) {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.endsWith('/api/groups')) return routes.groups() as Promise<never>;
    if (url.endsWith('/api/me')) return routes.me() as Promise<never>;
    return Promise.reject(new Error(`URL inesperada: ${url}`));
  });
}

describe('useMyGroups', () => {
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

  it('loads the groups and the authenticated user with the bearer token', async () => {
    mockApi({ groups: () => Promise.resolve({ data: [casa, viagem] }), me: () => Promise.resolve({ data: me }) });

    const { result } = renderHook(() => useMyGroups());

    expect(result.current.loading).toBe(true);
    await waitFor(() => expect(result.current.loading).toBe(false));
    await waitFor(() => expect(result.current.maxGroupsPerUser).toBe(3));

    expect(result.current.groups).toEqual([casa, viagem]);
    expect(result.current.currentUserId).toBe(7);
    expect(result.current.error).toBeNull();
    expect(axios.get).toHaveBeenCalledTimes(2);
    for (const [, config] of vi.mocked(axios.get).mock.calls) {
      expect(config).toEqual({ headers: { Authorization: 'Bearer token-de-teste' } });
    }
  });

  it('sends the user back to the login on 401 from /api/groups', async () => {
    mockApi({ groups: () => Promise.reject({ response: { status: 401 } }), me: () => Promise.resolve({ data: me }) });

    const { result } = renderHook(() => useMyGroups());

    await waitFor(() => expect(navigateMock).toHaveBeenCalledWith('/', { replace: true }));
    expect(result.current.error).toBeNull();
  });

  it('shows a message on any other error from /api/groups', async () => {
    mockApi({ groups: () => Promise.reject({ response: { status: 500 } }), me: () => Promise.resolve({ data: me }) });

    const { result } = renderHook(() => useMyGroups());

    await waitFor(() => expect(result.current.error).toBe('Falha ao carregar grupos.'));
    expect(result.current.loading).toBe(false);
    expect(result.current.groups).toEqual([]);
    expect(navigateMock).not.toHaveBeenCalled();
  });

  it('keeps going when /api/me fails: no error, and the creation limit stays unknown', async () => {
    mockApi({ groups: () => Promise.resolve({ data: [casa] }), me: () => Promise.reject({ response: { status: 500 } }) });

    const { result } = renderHook(() => useMyGroups());

    await waitFor(() => expect(result.current.loading).toBe(false));

    expect(result.current.groups).toEqual([casa]);
    expect(result.current.error).toBeNull();
    expect(result.current.currentUserId).toBeNull();
    expect(result.current.maxGroupsPerUser).toBeNull();
    expect(navigateMock).not.toHaveBeenCalled();
  });

  it('stays loading until the group list answers, even if /api/me answered first', async () => {
    let resolveGroups: (value: unknown) => void = () => {};
    mockApi({
      groups: () => new Promise(resolve => (resolveGroups = resolve)),
      me: () => Promise.resolve({ data: me })
    });

    const { result } = renderHook(() => useMyGroups());

    await waitFor(() => expect(result.current.maxGroupsPerUser).toBe(3));
    expect(result.current.loading).toBe(true);
    expect(result.current.groups).toEqual([]);

    await act(async () => resolveGroups({ data: [casa] }));

    expect(result.current.loading).toBe(false);
    expect(result.current.groups).toEqual([casa]);
  });

  it('does not wait for /api/me to leave the loading state', async () => {
    mockApi({ groups: () => Promise.resolve({ data: [casa] }), me: () => new Promise(() => {}) });

    const { result } = renderHook(() => useMyGroups());

    await waitFor(() => expect(result.current.loading).toBe(false));
    expect(result.current.groups).toEqual([casa]);
    expect(result.current.maxGroupsPerUser).toBeNull();
  });

  it('removeGroup takes only that group out of the local list', async () => {
    const aluguel = groupListItemFixture({ id: 3, name: 'Aluguel' });
    mockApi({
      groups: () => Promise.resolve({ data: [casa, viagem, aluguel] }),
      me: () => Promise.resolve({ data: me })
    });
    const { result } = renderHook(() => useMyGroups());
    await waitFor(() => expect(result.current.loading).toBe(false));

    act(() => result.current.removeGroup(2));

    expect(result.current.groups).toEqual([casa, aluguel]);
    // Só o estado local: a exclusão no servidor é da página, e o hook não busca nada de novo.
    expect(axios.get).toHaveBeenCalledTimes(2);
  });

  it('removeGroup with an id that is not in the list changes nothing', async () => {
    mockApi({ groups: () => Promise.resolve({ data: [casa] }), me: () => Promise.resolve({ data: me }) });
    const { result } = renderHook(() => useMyGroups());
    await waitFor(() => expect(result.current.loading).toBe(false));

    act(() => result.current.removeGroup(99));

    expect(result.current.groups).toEqual([casa]);
  });
});
