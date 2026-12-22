import { useCallback, useRef, useState } from 'react';
import axios from 'axios';
import { API_BASE_URL } from '../config';
import { apiErrorMessage } from '../utils/expenseRequest';
import type { PayoffAction, PayoffQuote } from '../types/prepayment';

type SendInput = {
  /** O devedor de quem são as parcelas; quem chama pode ser ele ou quem paga por ele. */
  debtorId: number;
  proof: File;
  note?: string;
};

type UseQuotaPayoffResult = {
  busy: boolean;
  error: string | null;
  clearError: () => void;
  /** Cotação (leitura): devolve o que a quitação cobraria, ou `null` se falhar (o erro fica em `error`). */
  quote: (expenseId: number, debtorId: number) => Promise<PayoffQuote | null>;
  send: (expenseId: number, input: SendInput) => void;
  accept: (expenseId: number, debtorId: number) => void;
  refuse: (expenseId: number, debtorId: number, reason?: string) => void;
  withdraw: (expenseId: number, debtorId: number) => void;
};

const GENERIC_ERROR = 'Não foi possível concluir a ação. Tente novamente.';
const NOT_FOUND = 'Esta quitação não está mais disponível. Atualize a tela.';
const FORBIDDEN = 'Você não pode fazer isso nesta quitação.';

/**
 * A mensagem do servidor vem em `error` (422 das regras: nada a quitar, ciclo encerrado, já decidido) ou nos
 * erros de validação (comprovante ausente ou inválido). O 404 e o 403 não trazem texto útil, então ganham um
 * texto por status; qualquer outra falha, o genérico.
 */
function errorMessage(err: unknown): string {
  const status = (err as { response?: { status?: number } } | null)?.response?.status;
  const fallback = status === 404 ? NOT_FOUND : status === 403 ? FORBIDDEN : GENERIC_ERROR;

  return apiErrorMessage(err, fallback);
}

/**
 * A quitação antecipada de despesa parcelada (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §4 e
 * §6): `GET /expenses/{id}/payoff?user_id=` cota, `POST` envia (multipart, `comprovante` obrigatório), `.../accept`
 * e `.../refuse` (credor) decidem o lote inteiro e `DELETE` retira. O lote se identifica por despesa + devedor,
 * sem `cycles_ago`. Uma ação por vez (`busy`); `onSuccess` recebe qual foi. A decisão de quem pode o quê é do
 * servidor (`canPayoff` e o estado em `prepayments`): este hook só chama.
 */
export function useQuotaPayoff(onSuccess: (action: PayoffAction) => void): UseQuotaPayoffResult {
  const [busy, setBusy] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);
  // O estado só vale no próximo render; a trava precisa valer já, para dois cliques no mesmo instante.
  const inFlight = useRef<boolean>(false);

  const headersFor = () => {
    const token = localStorage.getItem('accessToken');

    return { Authorization: token ? `Bearer ${token}` : '' };
  };

  const run = useCallback(
    (action: PayoffAction, send: (headers: { Authorization: string }) => Promise<unknown>) => {
      if (inFlight.current) return;

      inFlight.current = true;
      setBusy(true);
      setError(null);

      send(headersFor())
        .then(() => onSuccess(action))
        .catch(err => {
          console.error(`Erro na quitação (${action}):`, err);
          setError(errorMessage(err));
        })
        .finally(() => {
          inFlight.current = false;
          setBusy(false);
        });
    },
    [onSuccess]
  );

  const url = (expenseId: number, suffix = '') => `${API_BASE_URL}/api/expenses/${expenseId}/payoff${suffix}`;

  const quote = useCallback(async (expenseId: number, debtorId: number): Promise<PayoffQuote | null> => {
    if (inFlight.current) return null;

    inFlight.current = true;
    setBusy(true);
    setError(null);

    try {
      const response = await axios.get<PayoffQuote>(url(expenseId), { headers: headersFor(), params: { user_id: debtorId } });

      return response.data;
    } catch (err) {
      console.error('Erro na cotação da quitação:', err);
      setError(errorMessage(err));

      return null;
    } finally {
      inFlight.current = false;
      setBusy(false);
    }
  }, []);

  const send = useCallback(
    (expenseId: number, { debtorId, proof, note }: SendInput) =>
      run('send', headers => {
        const form = new FormData();
        form.append('comprovante', proof);
        form.append('user_id', String(debtorId));
        // A nota só vai quando há texto (o servidor trata a ausente como "sem descrição").
        if (note && note.trim() !== '') form.append('descricao', note.trim());

        return axios.post(url(expenseId), form, { headers });
      }),
    [run]
  );

  const accept = useCallback(
    (expenseId: number, debtorId: number) => run('accept', headers => axios.post(url(expenseId, '/accept'), { user_id: debtorId }, { headers })),
    [run]
  );

  // O motivo é opcional: só vai no corpo quando há texto.
  const refuse = useCallback(
    (expenseId: number, debtorId: number, reason?: string) =>
      run('refuse', headers =>
        axios.post(url(expenseId, '/refuse'), { user_id: debtorId, ...(reason && reason.trim() !== '' ? { reason: reason.trim() } : {}) }, { headers })
      ),
    [run]
  );

  const withdraw = useCallback(
    (expenseId: number, debtorId: number) => run('withdraw', headers => axios.delete(url(expenseId), { headers, params: { user_id: debtorId } })),
    [run]
  );

  return { busy, error, clearError: () => setError(null), quote, send, accept, refuse, withdraw };
}
