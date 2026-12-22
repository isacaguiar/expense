import { useEffect, useState } from 'react';
import axios from 'axios';
import { API_BASE_URL } from '../config';
import type { GroupMember } from '../types/group';

/**
 * Membros do grupo como `GET /api/groups/{id}/members` devolve (com `responsibles`, o vínculo "quem
 * paga por quem"), ou `null` enquanto não chegam e se a chamada falha. O `null` é o sinal para a tela
 * ficar na Visão do grupo, e não numa Minha visão incompleta
 * (docs/feature/concluidas/202612/20261222-visao-financeira-personalizada/plan.md §3).
 */
export function useGroupMembers(groupId: string | undefined): GroupMember[] | null {
  const [members, setMembers] = useState<GroupMember[] | null>(null);

  useEffect(() => {
    setMembers(null);
    if (!groupId) return;

    let cancelled = false;
    const token = localStorage.getItem('accessToken');
    axios
      .get<GroupMember[]>(`${API_BASE_URL}/api/groups/${groupId}/members`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' },
      })
      .then(res => {
        if (!cancelled) setMembers(Array.isArray(res.data) ? res.data : null);
      })
      .catch(err => console.error('Erro ao carregar membros do grupo:', err));

    return () => {
      cancelled = true;
    };
  }, [groupId]);

  return members;
}
