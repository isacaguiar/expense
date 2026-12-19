import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { usePersistedFlag } from './usePersistedFlag';

const KEY = 'expense.teste.flag';

describe('usePersistedFlag', () => {
  afterEach(() => {
    localStorage.removeItem(KEY);
    vi.restoreAllMocks();
  });

  it('devolve o valor inicial quando a chave não existe', () => {
    expect(renderHook(() => usePersistedFlag(KEY, false)).result.current[0]).toBe(false);
    expect(renderHook(() => usePersistedFlag(KEY, true)).result.current[0]).toBe(true);
  });

  it("lê '1' do localStorage já na primeira renderização", () => {
    localStorage.setItem(KEY, '1');
    const { result } = renderHook(() => usePersistedFlag(KEY, false));
    expect(result.current[0]).toBe(true);
  });

  it("lê '0' como falso, mesmo com o valor inicial verdadeiro", () => {
    localStorage.setItem(KEY, '0');
    const { result } = renderHook(() => usePersistedFlag(KEY, true));
    expect(result.current[0]).toBe(false);
  });

  it('grava ao alternar e a montagem seguinte devolve o gravado', () => {
    const first = renderHook(() => usePersistedFlag(KEY, false));
    act(() => first.result.current[1]());
    expect(first.result.current[0]).toBe(true);
    expect(localStorage.getItem(KEY)).toBe('1');

    const second = renderHook(() => usePersistedFlag(KEY, false));
    expect(second.result.current[0]).toBe(true);

    act(() => second.result.current[1]());
    expect(second.result.current[0]).toBe(false);
    expect(localStorage.getItem(KEY)).toBe('0');
  });

  it('não lança quando getItem lança: cai no valor inicial', () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('bloqueado');
    });
    const { result } = renderHook(() => usePersistedFlag(KEY, false));
    expect(result.current[0]).toBe(false);
  });

  it('não lança quando setItem lança: alterna só em memória', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('cheio');
    });
    const { result } = renderHook(() => usePersistedFlag(KEY, false));
    act(() => result.current[1]());
    expect(result.current[0]).toBe(true);
  });
});
