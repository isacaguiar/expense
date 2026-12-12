import { useCallback, useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { useNavigate } from 'react-router-dom';
import { API_BASE_URL } from '../config';
import type { MySpending, SpendingItem, SpendingQuery } from '../types/spending';

type UseMySpendingResult = {
  /** A primeira página (total, subtotais, origens); `items` já traz todas as páginas carregadas. */
  data: MySpending | null;
  /** Só a primeira carga de um mês ou filtro; `reload` e `loadMore` mantêm a tela. */
  loading: boolean;
  loadingMore: boolean;
  error: string | null;
  /** Falha de `loadMore`: a lista já carregada continua na tela. */
  loadMoreError: string | null;
  hasMore: boolean;
  reload: () => void;
  loadMore: () => void;
};

/**
 * Carrega "Meus gastos" do mês (`GET /api/me/spending`) com os filtros de origem e categoria. Trocar mês ou
 * filtro busca de novo desde a primeira página; `loadMore` acrescenta a próxima página sem duplicar item;
 * `reload` refaz a consulta depois de uma ação (lançamento salvo, categoria trocada) mantendo a tela. Sessão
 * expirada (401) volta para o login, como nos demais hooks de tela; outro erro vira mensagem.
 *
 * `reloadSignal` (opcional) é um contador do dono do hook: quando ele muda, a primeira página é buscada de novo
 * sem limpar a tela, como `reload`, mas disparado de fora. Serve às seções de "Por categoria", que precisam
 * refazer a consulta quando outra parte da tela classifica, salva ou exclui um gasto.
 *
 * docs/feature/20261206-controle-de-gastos-pessoais/plan.md §1.1 e §1.2
 */
export function useMySpending(query: SpendingQuery, reloadSignal = 0): UseMySpendingResult {
  const navigate = useNavigate();
  const { month, origin, category } = query;

  const [data, setData] = useState<MySpending | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [loadingMore, setLoadingMore] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);
  const [loadMoreError, setLoadMoreError] = useState<string | null>(null);
  const [version, setVersion] = useState<number>(0);

  // A consulta de que `data` veio: `reload` mantém a tela, trocar mês ou filtro a limpa.
  const loadedFor = useRef<string | null>(null);
  const queryKey = JSON.stringify([month, origin ?? null, category ?? null]);

  const fetchPage = useCallback(
    (page: number) => {
      const token = localStorage.getItem('accessToken');
      const params: Record<string, string | number> = { month, page };
      if (origin) params.origin = origin;
      if (category) params.category = category;

      return axios.get<MySpending>(`${API_BASE_URL}/api/me/spending`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' },
        params
      });
    },
    [month, origin, category]
  );

  useEffect(() => {
    // Uma resposta que chega depois de uma consulta mais nova é descartada.
    let current = true;

    setError(null);
    setLoadMoreError(null);
    if (loadedFor.current !== queryKey) {
      setData(null);
      setLoading(true);
    }

    fetchPage(1)
      .then(res => {
        if (!current) return;
        loadedFor.current = queryKey;
        setData(res.data);
      })
      .catch(err => {
        if (!current) return;
        console.error('Erro ao carregar Meus gastos:', err);
        if (err.response?.status === 401) {
          navigate('/', { replace: true });
          return;
        }
        setError('Falha ao carregar seus gastos.');
      })
      .finally(() => {
        if (current) setLoading(false);
      });

    return () => {
      current = false;
    };
  }, [queryKey, version, reloadSignal, fetchPage, navigate]);

  const reload = useCallback(() => setVersion(previous => previous + 1), []);

  const hasMore = data !== null && data.items.length < data.total_items;

  const loadMore = useCallback(() => {
    if (!data || loadingMore || data.items.length >= data.total_items) return;

    setLoadingMore(true);
    setLoadMoreError(null);

    fetchPage(data.page + 1)
      .then(res => {
        setData(previous => {
          if (!previous) return previous;
          const seen = new Set(previous.items.map(item => item.key));
          const added: SpendingItem[] = res.data.items.filter(item => !seen.has(item.key));
          return { ...res.data, items: [...previous.items, ...added] };
        });
      })
      .catch(err => {
        console.error('Erro ao carregar mais gastos:', err);
        if (err.response?.status === 401) {
          navigate('/', { replace: true });
          return;
        }
        setLoadMoreError('Falha ao carregar mais gastos.');
      })
      .finally(() => setLoadingMore(false));
  }, [data, loadingMore, fetchPage, navigate]);

  return { data, loading, loadingMore, error, loadMoreError, hasMore, reload, loadMore };
}
