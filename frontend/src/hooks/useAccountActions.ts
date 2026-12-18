import { useCallback } from 'react';
import axios from 'axios';
import { API_BASE_URL } from '../config';

/**
 * Desativar e excluir a própria conta (feature 20261116-exclusao-de-conta, plan §8). Cada ação confirma a pessoa
 * (D1-A): a **senha**, ou o **e-mail da conta** quando ela não tem senha (`has_password: false` em `GET /api/me`).
 * Nenhuma função lança: o resultado diz se deu certo e, se não, o que mostrar.
 */
export type AccountConfirmation = { password: string } | { email: string };

/** Um item da lista de pendências que impedem a exclusão (mesmo formato de `GET /user/account-impact` e do 422). */
export type AccountBlockingItem = {
  group_id: number;
  group_name: string;
  expense_id: number;
  description: string;
  reason: string;
};

/** Os campos de conta que `GET /api/me` devolve a mais (aditivos). */
export type MeAccountFields = {
  /** `false` para a conta criada pelo Google sem senha: a confirmação é pelo e-mail. */
  has_password?: boolean;
};

export type AccountActionResult =
  | { ok: true }
  | {
      ok: false;
      message: string;
      /** 422 de confirmação: a mensagem do campo `password` ou `email`. */
      errors?: { password?: string; email?: string };
      /** 422 da exclusão: as pendências nos grupos. */
      blocking?: AccountBlockingItem[];
    };

export type AccountImpactResult =
  | { ok: true; groupsCount: number; blocking: AccountBlockingItem[] }
  | { ok: false; message: string };

const GENERIC_ERROR = 'Não foi possível concluir. Tente novamente.';
const RATE_LIMIT_ERROR = 'Muitas tentativas. Aguarde um minuto e tente de novo.';

type ErrorLike = { response?: { status?: number; data?: unknown } };

function authHeaders() {
  const token = localStorage.getItem('accessToken');
  return { Authorization: token ? `Bearer ${token}` : '' };
}

function firstString(value: unknown): string | undefined {
  const first = Array.isArray(value) ? value[0] : value;
  return typeof first === 'string' && first !== '' ? first : undefined;
}

function toFailure(err: unknown): Extract<AccountActionResult, { ok: false }> {
  const { response } = (err ?? {}) as ErrorLike;
  const data = response?.data && typeof response.data === 'object' ? (response.data as Record<string, unknown>) : null;

  if (response?.status === 429) {
    return { ok: false, message: RATE_LIMIT_ERROR };
  }

  if (response?.status === 422 && data) {
    const message = typeof data.message === 'string' && data.message !== '' ? data.message : GENERIC_ERROR;

    if (Array.isArray(data.blocking)) {
      return { ok: false, blocking: data.blocking as AccountBlockingItem[], message };
    }

    const fields = (data.errors ?? {}) as Record<string, unknown>;
    const password = firstString(fields.password);
    const email = firstString(fields.email);
    if (password || email) {
      return {
        ok: false,
        errors: { ...(password ? { password } : {}), ...(email ? { email } : {}) },
        message: password ?? email ?? message,
      };
    }

    return { ok: false, message };
  }

  return { ok: false, message: GENERIC_ERROR };
}

export function useAccountActions() {
  const deactivate = useCallback(async (confirmation: AccountConfirmation): Promise<AccountActionResult> => {
    try {
      await axios.post(`${API_BASE_URL}/api/user/deactivate`, confirmation, { headers: authHeaders() });
      return { ok: true };
    } catch (err) {
      return toFailure(err);
    }
  }, []);

  const deleteAccount = useCallback(async (confirmation: AccountConfirmation): Promise<AccountActionResult> => {
    try {
      await axios.delete(`${API_BASE_URL}/api/user`, { headers: authHeaders(), data: confirmation });
      return { ok: true };
    } catch (err) {
      return toFailure(err);
    }
  }, []);

  const loadImpact = useCallback(async (): Promise<AccountImpactResult> => {
    try {
      const res = await axios.get<{ groups_count?: number; blocking?: AccountBlockingItem[] }>(
        `${API_BASE_URL}/api/user/account-impact`,
        { headers: authHeaders() }
      );
      return { ok: true, groupsCount: res.data.groups_count ?? 0, blocking: res.data.blocking ?? [] };
    } catch (err) {
      return { ok: false, message: toFailure(err).message };
    }
  }, []);

  return { deactivate, deleteAccount, loadImpact };
}
