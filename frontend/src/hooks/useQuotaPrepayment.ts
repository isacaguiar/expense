import { useCallback, useRef, useState } from 'react';
import axios from 'axios';
import { API_BASE_URL } from '../config';
import { apiErrorMessage } from '../utils/expenseRequest';
import type { PrepaymentAction } from '../types/prepayment';

type SendInput = {
  /** O devedor de quem é a parte; quem chama pode ser ele ou quem paga por ele. */
  debtorId: number;
  /** Competência da parcela, como em `pay`/`unpay`; negativo é ciclo futuro. */
  cyclesAgo: number;
  proof: File;
  note?: string;
};

type UseQuotaPrepaymentResult = {
  busy: boolean;
  error: string | null;
  clearError: () => void;
  send: (expenseId: number, input: SendInput) => void;
  accept: (expenseId: number, debtorId: number, cyclesAgo: number) => void;
  refuse: (expenseId: number, debtorId: number, cyclesAgo: number, reason?: string) => void;
  withdraw: (expenseId: number, debtorId: number, cyclesAgo: number) => void;
};

const GENERIC_ERROR = 'Não foi possível concluir a ação. Tente novamente.';
const NOT_FOUND = 'Este adiantamento não está mais disponível. Atualize a tela.';
const FORBIDDEN = 'Você não pode fazer isso neste adiantamento.';

/**
 * A mensagem do servidor vem em `error` (422 das regras: ciclo encerrado, parcela não paga, já decidido) ou nos
 * erros de validação (comprovante ausente ou de formato inválido). O 404 e o 403 do backend não trazem texto
 * útil (`abort` sem mensagem, ou a do framework em inglês), então ganham um texto por status; qualquer outra
 * falha, o genérico.
 */
function errorMessage(err: unknown): string {
  const status = (err as { response?: { status?: number } } | null)?.response?.status;
  const fallback = status === 404 ? NOT_FOUND : status === 403 ? FORBIDDEN : GENERIC_ERROR;

  return apiErrorMessage(err, fallback);
}

/**
 * O adiantamento de parcela (feature 20261129-adiantamento-de-parcela, plan §5 e §7): quem paga a parte de um
 * devedor o envia (`POST /expenses/{id}/prepayment`, multipart com `comprovante` obrigatório, `descricao`,
 * `cycles_ago` e `user_id`), o credor o aceita ou recusa (`.../accept` e `.../refuse`, com `reason` opcional) e
 * quem enviou, ou o devedor, o retira (`DELETE` com `user_id` e `cycles_ago` na query). A parcela é a do ciclo
 * `cycles_ago` da tela, o mesmo de `pay`/`unpay`. Uma ação por vez (`busy`); `onSuccess` recebe qual foi, para a
 * tela avisar e recarregar o ciclo. A decisão do que cada pessoa pode fazer é do servidor (`canPrepay` e o
 * estado em `prepayments`): este hook só chama.
 */
export function useQuotaPrepayment(onSuccess: (action: PrepaymentAction) => void): UseQuotaPrepaymentResult {
  const [busy, setBusy] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);
  // O estado só vale no próximo render; a trava precisa valer já, para dois cliques no mesmo instante.
  const inFlight = useRef<boolean>(false);

  const run = useCallback(
    (action: PrepaymentAction, send: (headers: { Authorization: string }) => Promise<unknown>) => {
      if (inFlight.current) return;

      inFlight.current = true;
      setBusy(true);
      setError(null);

      const token = localStorage.getItem('accessToken');

      send({ Authorization: token ? `Bearer ${token}` : '' })
        .then(() => onSuccess(action))
        .catch(err => {
          console.error(`Erro no adiantamento de parcela (${action}):`, err);
          setError(errorMessage(err));
        })
        .finally(() => {
          inFlight.current = false;
          setBusy(false);
        });
    },
    [onSuccess]
  );

  const url = (expenseId: number, suffix = '') => `${API_BASE_URL}/api/expenses/${expenseId}/prepayment${suffix}`;

  const send = useCallback(
    (expenseId: number, { debtorId, cyclesAgo, proof, note }: SendInput) =>
      run('send', headers => {
        const form = new FormData();
        form.append('comprovante', proof);
        form.append('user_id', String(debtorId));
        form.append('cycles_ago', String(cyclesAgo));
        // A nota só vai quando há texto (o servidor trata a ausente como "sem descrição").
        if (note && note.trim() !== '') form.append('descricao', note.trim());

        return axios.post(url(expenseId), form, { headers });
      }),
    [run]
  );

  const accept = useCallback(
    (expenseId: number, debtorId: number, cyclesAgo: number) =>
      run('accept', headers => axios.post(url(expenseId, '/accept'), { user_id: debtorId, cycles_ago: cyclesAgo }, { headers })),
    [run]
  );

  // O motivo é opcional: só vai no corpo quando há texto.
  const refuse = useCallback(
    (expenseId: number, debtorId: number, cyclesAgo: number, reason?: string) =>
      run('refuse', headers =>
        axios.post(
          url(expenseId, '/refuse'),
          { user_id: debtorId, cycles_ago: cyclesAgo, ...(reason && reason.trim() !== '' ? { reason: reason.trim() } : {}) },
          { headers }
        )
      ),
    [run]
  );

  const withdraw = useCallback(
    (expenseId: number, debtorId: number, cyclesAgo: number) =>
      run('withdraw', headers => axios.delete(url(expenseId), { headers, params: { user_id: debtorId, cycles_ago: cyclesAgo } })),
    [run]
  );

  return { busy, error, clearError: () => setError(null), send, accept, refuse, withdraw };
}
