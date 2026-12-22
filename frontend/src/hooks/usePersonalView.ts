import { useCallback, useState } from 'react';
import type { PersonalScope } from '../utils/personalScope';

export type PersonalView = 'mine' | 'group';

export const personalViewStorageKey = (groupId: string | undefined): string => `expense.summaryView.${groupId ?? ''}`;

function readStored(key: string): PersonalView | null {
  try {
    const stored = localStorage.getItem(key);
    if (stored === 'mine' || stored === 'group') return stored;
  } catch {
    // Armazenamento bloqueado: vale o padrão.
  }
  return null;
}

/**
 * Visão escolhida (Minha visão ou Visão do grupo), uma por grupo e lembrada em `localStorage`. Sem
 * `scope` (vínculo ainda não carregou, ou sem usuário) a visão efetiva é sempre `'group'` e
 * `isAvailable` é falso, sem apagar a preferência salva. O padrão, havendo `scope`, é `'mine'` (D4).
 * Valor inválido ou armazenamento bloqueado cai no padrão, sem erro. Compartilhado entre Despesas e
 * Pagamentos (docs/feature/concluidas/202612/20261222-visao-financeira-personalizada/plan.md §3).
 */
export function usePersonalView(
  groupId: string | undefined,
  scope: PersonalScope | null
): { view: PersonalView; setView: (view: PersonalView) => void; isAvailable: boolean } {
  const key = personalViewStorageKey(groupId);
  const [stored, setStored] = useState<{ key: string; value: PersonalView | null }>(() => ({
    key,
    value: readStored(key),
  }));

  // Trocou de grupo: relê a preferência daquele grupo.
  const current = stored.key === key ? stored.value : readStored(key);

  const setView = useCallback(
    (next: PersonalView) => {
      setStored({ key, value: next });
      try {
        localStorage.setItem(key, next);
      } catch {
        // Não conseguiu gravar: a escolha vale só até recarregar.
      }
    },
    [key]
  );

  const isAvailable = scope !== null;
  return { view: isAvailable ? (current ?? 'mine') : 'group', setView, isAvailable };
}
