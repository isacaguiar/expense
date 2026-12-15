import { useCallback, useEffect, useState } from 'react';
import axios from 'axios';
import { useNavigate } from 'react-router-dom';
import { API_BASE_URL } from '../config';
import type { GroupListItem } from '../types/group';

type UseMyGroupsResult = {
  /** A lista completa do usuário (`GET /api/groups`), sem o corte de 50 do overview. */
  groups: GroupListItem[];
  /** `null` até o `GET /api/me` responder, ou para sempre se ele falhar. */
  currentUserId: number | null;
  /** `null` até o `GET /api/me` responder, ou para sempre se ele falhar: nesse caso o limite não bloqueia. */
  maxGroupsPerUser: number | null;
  /** Só espera a lista de grupos: o `/api/me` é complemento e não segura a tela. */
  loading: boolean;
  error: string | null;
  /** Tira o grupo da lista local. Não chama o servidor: a página faz o `DELETE` e chama isto quando ele dá certo. */
  removeGroup: (groupId: number) => void;
};

/**
 * Carrega o que a lista de grupos do Painel precisa: os grupos (`GET /api/groups`) e o usuário
 * autenticado (`GET /api/me`, só `id` e `max_groups_per_user`, usados no limite do "Novo grupo").
 *
 * A lista é obrigatória: sessão expirada (401) volta para o login, como nos demais hooks de tela, e
 * outro erro vira mensagem. O `/api/me` é "best effort": se falhar, só se registra no console e o
 * limite deixa de bloquear a criação (o servidor continua valendo o limite de qualquer jeito).
 *
 * docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/plan.md §1
 */
export function useMyGroups(): UseMyGroupsResult {
  const navigate = useNavigate();

  const [groups, setGroups] = useState<GroupListItem[]>([]);
  const [currentUserId, setCurrentUserId] = useState<number | null>(null);
  const [maxGroupsPerUser, setMaxGroupsPerUser] = useState<number | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    // Uma resposta que chega depois de a tela sair não mexe mais no estado.
    let current = true;

    const token = localStorage.getItem('accessToken');
    const headers = { Authorization: token ? `Bearer ${token}` : '' };

    axios
      .get<{ id: number; max_groups_per_user: number }>(`${API_BASE_URL}/api/me`, { headers })
      .then(res => {
        if (!current) return;
        setCurrentUserId(res.data.id);
        setMaxGroupsPerUser(res.data.max_groups_per_user);
      })
      .catch(err => console.error('Erro ao carregar usuário autenticado:', err));

    axios
      .get<GroupListItem[]>(`${API_BASE_URL}/api/groups`, { headers })
      .then(res => {
        if (current) setGroups(res.data);
      })
      .catch(err => {
        if (!current) return;
        console.error('Erro ao carregar grupos:', err);
        if (err.response?.status === 401) {
          navigate('/', { replace: true });
          return;
        }
        setError('Falha ao carregar grupos.');
      })
      .finally(() => {
        if (current) setLoading(false);
      });

    return () => {
      current = false;
    };
  }, [navigate]);

  const removeGroup = useCallback((groupId: number) => {
    setGroups(previous => previous.filter(group => group.id !== groupId));
  }, []);

  return { groups, currentUserId, maxGroupsPerUser, loading, error, removeGroup };
}
