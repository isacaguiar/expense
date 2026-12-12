import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, useLocation } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import PixKeyAlert from './PixKeyAlert';
import type { PixStatus } from '../utils/pixKey';

// Aviso do topo das telas para quem tem chave Pix inválida (feature 20261211-chave-pix-tipada-e-crc, TASK-759):
// só com `status` `invalid`, nunca no perfil (lá vale o aviso do campo) e dispensável por sessão do navegador.

const WARNING = 'Sua chave Pix precisa de revisão: do jeito que está, o pagamento por QR Code pode falhar.';
const DISMISSED_KEY = 'pixKeyAlertDismissed';

function CurrentPath() {
  return <span data-testid="path">{useLocation().pathname}</span>;
}

const renderAlert = (status: PixStatus | null | undefined, path = '/') =>
  render(
    <MemoryRouter initialEntries={[path]}>
      <PixKeyAlert status={status} />
      <CurrentPath />
    </MemoryRouter>
  );

describe('PixKeyAlert', () => {
  beforeEach(() => {
    sessionStorage.clear();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('warns when the key status is invalid, with the button to update it', () => {
    renderAlert('invalid');

    expect(screen.getByText(WARNING)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Atualizar chave' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Fechar' })).toBeInTheDocument();
  });

  it.each([['ok'], ['none'], [null], [undefined]] as [PixStatus | null | undefined][])(
    'shows nothing when the status is %s',
    status => {
      renderAlert(status);

      expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Atualizar chave' })).not.toBeInTheDocument();
    }
  );

  it.each([['/profile'], ['/profile/']])('stays hidden on the profile page (%s), where the field warns already', path => {
    renderAlert('invalid', path);

    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
  });

  it('shows on any other page, such as a group page', () => {
    renderAlert('invalid', '/groups/7/expenses');

    expect(screen.getByText(WARNING)).toBeInTheDocument();
  });

  it('takes the user to /profile with the "Atualizar chave" button', async () => {
    const user = userEvent.setup();
    renderAlert('invalid', '/groups/7/expenses');

    await user.click(screen.getByRole('button', { name: 'Atualizar chave' }));

    expect(screen.getByTestId('path')).toHaveTextContent('/profile');
    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
  });

  it('closes, remembers it in sessionStorage and does not come back in the same session', async () => {
    const user = userEvent.setup();
    const { unmount } = renderAlert('invalid');

    await user.click(screen.getByRole('button', { name: 'Fechar' }));

    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
    expect(sessionStorage.getItem(DISMISSED_KEY)).toBe('1');

    unmount();
    renderAlert('invalid');

    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
  });

  it('comes back in a new session (empty sessionStorage) while the key is still invalid', () => {
    sessionStorage.setItem(DISMISSED_KEY, '1');
    sessionStorage.clear();

    renderAlert('invalid');

    expect(screen.getByText(WARNING)).toBeInTheDocument();
  });

  it('still closes when the browser does not let it write to sessionStorage', async () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('storage blocked');
    });
    const user = userEvent.setup();
    renderAlert('invalid');

    await user.click(screen.getByRole('button', { name: 'Fechar' }));

    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
  });

  it('still shows when the browser does not let it read sessionStorage', () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('storage blocked');
    });

    renderAlert('invalid');

    expect(screen.getByText(WARNING)).toBeInTheDocument();
  });
});
