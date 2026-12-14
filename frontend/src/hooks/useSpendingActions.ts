import { useCallback, useState } from 'react';
import axios from 'axios';
import { useNavigate } from 'react-router-dom';
import { API_BASE_URL } from '../config';
import type {
  ClassificationChoice,
  ClassificationResult,
  PersonalExpenseInput,
  SpendingCategoryKey,
  SpendingItem
} from '../types/spending';

/** Mensagem de erro do servidor (422 traz a primeira de `errors`), ou a genérica da ação. */
function messageOf(err: unknown, fallback: string): string {
  const data = (err as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } })
    ?.response?.data;
  const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
  return first ?? data?.message ?? fallback;
}

type UseSpendingActionsResult = {
  submitting: boolean;
  /** Cada ação devolve o resultado, ou `null`/`false` em falha, com a mensagem em `error`. */
  createPersonal: (input: PersonalExpenseInput) => Promise<SpendingItem | null>;
  updatePersonal: (id: number, input: PersonalExpenseInput) => Promise<SpendingItem | null>;
  /** `month` (`AAAA-MM`) é o mês da tela: a Fixa é encerrada a partir dele; nos outros tipos o servidor o ignora. */
  deletePersonal: (id: number, month: string) => Promise<boolean>;
  classify: (
    expenseId: number,
    category: ClassificationChoice
  ) => Promise<ClassificationResult | null>;
  error: string | null;
  clearError: () => void;
};

/**
 * As escritas de "Meus gastos": criar, editar e excluir um lançamento privado
 * (`/api/me/personal-expenses`) e classificar uma despesa de grupo
 * (`PUT /api/me/spending/classifications/{expenseId}`). Nenhuma outra rota. Cada ação devolve o resultado
 * (ou `null`/`false` em falha, com a mensagem em `error`), e quem chama decide o que recarregar: a tela
 * não perde o que o usuário digitou. Sessão expirada (401) volta para o login.
 *
 * docs/feature/20261206-controle-de-gastos-pessoais/plan.md §3.2 e §3.3
 */
export function useSpendingActions(): UseSpendingActionsResult {
  const navigate = useNavigate();
  const [submitting, setSubmitting] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);

  const run = useCallback(
    async <T,>(request: () => Promise<T>, fallback: string): Promise<T | null> => {
      setSubmitting(true);
      setError(null);
      try {
        return await request();
      } catch (err) {
        console.error(fallback, err);
        if ((err as { response?: { status?: number } })?.response?.status === 401) {
          navigate('/', { replace: true });
          return null;
        }
        setError(messageOf(err, fallback));
        return null;
      } finally {
        setSubmitting(false);
      }
    },
    [navigate]
  );

  const headers = () => {
    const token = localStorage.getItem('accessToken');
    return { Authorization: token ? `Bearer ${token}` : '' };
  };

  const createPersonal = useCallback(
    (input: PersonalExpenseInput) =>
      run(
        async () =>
          (
            await axios.post<SpendingItem>(`${API_BASE_URL}/api/me/personal-expenses`, input, {
              headers: headers()
            })
          ).data,
        'Não foi possível salvar o lançamento.'
      ),
    [run]
  );

  const updatePersonal = useCallback(
    (id: number, input: PersonalExpenseInput) =>
      run(
        async () =>
          (
            await axios.put<SpendingItem>(`${API_BASE_URL}/api/me/personal-expenses/${id}`, input, {
              headers: headers()
            })
          ).data,
        'Não foi possível salvar o lançamento.'
      ),
    [run]
  );

  const deletePersonal = useCallback(
    async (id: number, month: string) => {
      const done = await run(async () => {
        await axios.delete(`${API_BASE_URL}/api/me/personal-expenses/${id}`, {
          headers: headers(),
          params: { month }
        });
        return true;
      }, 'Não foi possível excluir o lançamento.');
      return done === true;
    },
    [run]
  );

  const classify = useCallback(
    (expenseId: number, category: ClassificationChoice) =>
      run(
        async () =>
          (
            await axios.put<ClassificationResult>(
              `${API_BASE_URL}/api/me/spending/classifications/${expenseId}`,
              { category },
              { headers: headers() }
            )
          ).data,
        'Não foi possível trocar a categoria.'
      ),
    [run]
  );

  const clearError = useCallback(() => setError(null), []);

  return { submitting, createPersonal, updatePersonal, deletePersonal, classify, error, clearError };
}
