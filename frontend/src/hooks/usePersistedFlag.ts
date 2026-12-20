import { useCallback, useState } from 'react';

function readFlag(key: string, initial: boolean): boolean {
  try {
    const stored = localStorage.getItem(key);
    if (stored === '1') return true;
    if (stored === '0') return false;
  } catch {
    // Armazenamento bloqueado (modo privado, política do navegador): usa o valor inicial.
  }
  return initial;
}

/**
 * Um liga/desliga que o navegador lembra entre visitas (`localStorage`, `'1'` = ligado).
 * Lê de forma síncrona na montagem, para a tela já abrir no estado escolhido, sem piscar.
 * Se o armazenamento estiver bloqueado, funciona só em memória, sem lançar.
 */
export function usePersistedFlag(key: string, initial: boolean): [boolean, () => void] {
  const [value, setValue] = useState<boolean>(() => readFlag(key, initial));

  const toggle = useCallback(() => {
    const next = !value;
    setValue(next);
    try {
      localStorage.setItem(key, next ? '1' : '0');
    } catch {
      // Não conseguiu gravar: a escolha vale só até recarregar.
    }
  }, [key, value]);

  return [value, toggle];
}
