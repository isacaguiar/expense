import type { LoginResponse } from '../types/auth';

/**
 * Grava a sessão autenticada no `localStorage`, no mesmo formato que o
 * `RequireAuth` e os hooks de dados já esperam (`accessToken`).
 *
 * Existe para que o login por e-mail e senha, o login pelo Google e o cadastro
 * (que loga direto ao confirmar o código) gravem a sessão do mesmo jeito. O
 * backend não devolve `refresh_token`: não há o que gravar além do `accessToken`.
 */
export function setSession(data: LoginResponse): void {
  localStorage.setItem('accessToken', data.access_token);
}
