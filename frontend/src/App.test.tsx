import { render, screen } from '@testing-library/react';
import axios from 'axios';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, useLocation, useNavigate } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import App from './App';

vi.mock('axios');

/** Mostra o caminho em que o roteador parou (para afirmar para onde um redirecionamento levou) e deixa voltar no histórico. */
const LocationProbe = () => {
  const navigate = useNavigate();
  return (
    <>
      <div data-testid="pathname">{useLocation().pathname}</div>
      <button type="button" onClick={() => navigate(-1)}>
        voltar-no-historico
      </button>
    </>
  );
};

describe('App routing', () => {
  beforeEach(() => {
    localStorage.setItem('accessToken', 'a-token');
    vi.mocked(axios.get).mockImplementation((url: string) => {
      // Antes de `/api/me`, que também casa com `/api/me/overview`.
      if (url.includes('/api/me/overview')) {
        return Promise.resolve({ data: { user: { id: 1, name: 'QA' }, groups: [], truncated: false } });
      }
      if (url.includes('/api/me/spending')) return Promise.reject(new Error('sem rede no teste'));
      if (url.includes('/api/me')) return Promise.resolve({ data: { id: 1, name: 'QA', email: 'qa@example.com' } });
      if (url.includes('/api/groups')) return Promise.resolve({ data: [] });
      return Promise.reject(new Error(`unexpected GET ${url}`));
    });
  });

  // `/meus-grupos` e `/dashboard` já foram páginas próprias; hoje só sobrevivem como redirecionamento
  // para o Painel, porque ainda há link salvo, e-mail e favorito apontando para elas (feature
  // 20261214-painel-unificado-meus-grupos, TASK-830).
  it.each(['/meus-grupos', '/dashboard'])('redirects the old %s route to /painel, rendering the Painel', async oldPath => {
    render(
      <MemoryRouter initialEntries={[oldPath]}>
        <App />
        <LocationProbe />
      </MemoryRouter>
    );

    expect(await screen.findByText('Você ainda não participa de nenhum grupo.')).toBeInTheDocument();
    expect(screen.getByTestId('pathname')).toHaveTextContent(/^\/painel$/);
    expect(screen.getByRole('heading', { name: 'Painel' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 2, name: 'Meus grupos' })).toBeInTheDocument();
  });

  it.each(['/meus-grupos', '/dashboard'])('keeps %s private: without a token it goes to the login page, not to the Painel', async oldPath => {
    localStorage.removeItem('accessToken');

    render(
      <MemoryRouter initialEntries={[oldPath]}>
        <App />
        <LocationProbe />
      </MemoryRouter>
    );

    expect(await screen.findByLabelText(/E-mail/i)).toBeInTheDocument();
    expect(screen.getByTestId('pathname')).toHaveTextContent(/^\/$/);
    expect(screen.queryByText('Você ainda não participa de nenhum grupo.')).not.toBeInTheDocument();
  });

  it.each(['/meus-grupos', '/dashboard'])(
    'replaces %s in the history, so "back" returns to the page before and does not bounce into the redirect',
    async oldPath => {
      const user = userEvent.setup();
      render(
        <MemoryRouter initialEntries={['/origem', oldPath]} initialIndex={1}>
          <App />
          <LocationProbe />
        </MemoryRouter>
      );
      await screen.findByText('Você ainda não participa de nenhum grupo.');
      expect(screen.getByTestId('pathname')).toHaveTextContent(/^\/painel$/);

      // Com `replace` o histórico fica ['/origem', '/painel'] e voltar chega em '/origem'. Se empilhasse,
      // voltar cairia de novo na rota antiga, que redireciona outra vez para '/painel': o usuário ficaria preso.
      await user.click(screen.getByRole('button', { name: 'voltar-no-historico' }));

      expect(await screen.findByText('404: Página não encontrada')).toBeInTheDocument();
      expect(screen.getByTestId('pathname')).toHaveTextContent(/^\/origem$/);
    }
  );

  it('serves the Painel at /painel, inside the simple shell with its title (TASK-422)', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <App />
      </MemoryRouter>
    );

    expect(await screen.findByText('Você ainda não participa de nenhum grupo.')).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Painel' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Painel/ })).toHaveAttribute('href', '/painel');
  });

  it('serves Meus gastos at /meus-gastos, inside the simple shell with its title (TASK-721)', async () => {
    render(
      <MemoryRouter initialEntries={['/meus-gastos']}>
        <App />
      </MemoryRouter>
    );

    expect(await screen.findByRole('button', { name: 'Mês anterior' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Meus gastos' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Meus gastos/ })).toHaveAttribute('href', '/meus-gastos');
  });

  it('requires login for /meus-gastos: without a token it goes back to the login page (TASK-721)', async () => {
    localStorage.removeItem('accessToken');

    render(
      <MemoryRouter initialEntries={['/meus-gastos']}>
        <App />
      </MemoryRouter>
    );

    expect(await screen.findByLabelText(/E-mail/i)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Mês anterior' })).not.toBeInTheDocument();
  });
});
