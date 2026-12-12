import { useOutletContext } from 'react-router-dom';
import type { PixStatus } from '../utils/pixKey';

/**
 * O que o `SimpleShellLayout` oferece às páginas que ele envolve, pelo `context` do `<Outlet>`. Hoje só o perfil usa:
 * depois de salvar, avisa a situação da chave Pix para o aviso do topo sumir sem recarregar `GET /api/me`.
 */
export type ShellOutletContext = {
  onPixStatusChange: (status: PixStatus) => void;
};

/**
 * O contexto do shell, ou `undefined` quando a página roda fora dele (nos testes, sem `<Outlet>`) ou o shell não o
 * oferece (`useOutletContext` devolve `null` sem `<Outlet>`).
 */
export function useShellOutletContext(): ShellOutletContext | undefined {
  return useOutletContext<ShellOutletContext | null | undefined>() ?? undefined;
}
