import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import GroupShellLayout from './GroupShellLayout';

vi.mock('axios');

const navigateMock = vi.fn();

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return {
    ...actual,
    useNavigate: () => navigateMock,
  };
});

const groups = [
  { id: 1, name: 'Grupo A' },
  { id: 2, name: 'Grupo B' },
];

const currentUser = { name: 'QA Shell Usuario', email: 'qa-shell@example.com', avatar_url: null as string | null };

function mockGetResponses() {
  vi.mocked(axios.get).mockImplementation((url: string) => {
    if (url.includes('/api/groups')) {
      return Promise.resolve({ data: groups });
    }
    if (url.includes('/api/me')) {
      return Promise.resolve({ data: currentUser });
    }
    if (url.includes('/api/notifications/unread-count')) {
      return Promise.resolve({ data: { count: 0 } });
    }
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
}

function renderShell(initialPath: string) {
  return render(
    <MemoryRouter initialEntries={[initialPath]}>
      <Routes>
        <Route element={<GroupShellLayout />}>
          <Route path="/groups/:id/summary" element={<div>Conteúdo Resumo</div>} />
          <Route path="/groups/:id/expenses" element={<div>Conteúdo Despesas</div>} />
        </Route>
      </Routes>
    </MemoryRouter>
  );
}

describe('GroupShellLayout', () => {
  beforeEach(() => {
    navigateMock.mockClear();
    vi.mocked(axios.get).mockReset();
    mockGetResponses();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: { message: 'ok' } });
    localStorage.setItem('accessToken', 'a-token');
  });

  it('renders the sidebar with real links for Despesas/Pagamentos/Participantes/Relatórios, without a Home item', async () => {
    renderShell('/groups/1/summary');

    await screen.findByText('Conteúdo Resumo');

    expect(screen.queryByRole('link', { name: /Home/ })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Despesas/ })).toHaveAttribute('href', '/groups/1/expenses');
    expect(screen.getByRole('link', { name: /Participantes/ })).toHaveAttribute('href', '/groups/1/members');
    expect(screen.getByRole('link', { name: /Pagamentos/ })).toHaveAttribute('href', '/groups/1/payments');
    expect(screen.getByRole('link', { name: /Relatórios/ })).toHaveAttribute('href', '/groups/1/reports');
  });

  it('puts "Painel" first in the group sidebar, linking to /painel (TASK-422)', async () => {
    renderShell('/groups/1/summary');

    await screen.findByText('Conteúdo Resumo');

    const links = within(screen.getByRole('navigation')).getAllByRole('link');
    expect(links[0]).toHaveTextContent('Painel');
    expect(links[0]).toHaveAttribute('href', '/painel');
  });

  it('offers "Meus gastos" right after "Painel" in the group sidebar, linking to /meus-gastos (TASK-721)', async () => {
    renderShell('/groups/1/summary');

    await screen.findByText('Conteúdo Resumo');

    const links = within(screen.getByRole('navigation')).getAllByRole('link');
    expect(links[0]).toHaveTextContent('Painel');
    expect(links[1]).toHaveTextContent('Meus gastos');
    expect(links[1]).toHaveAttribute('href', '/meus-gastos');
  });

  it('nests "Minha Conta" and "Alterar Senha" under "Configurações" instead of linking straight to the group edit page, and no longer offers "Meus Grupos"', async () => {
    const user = userEvent.setup();
    renderShell('/groups/1/summary');

    await screen.findByText('Conteúdo Resumo');

    expect(screen.queryByRole('link', { name: /Configurações/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /groups\/1\/edit/ })).not.toBeInTheDocument();

    await user.click(screen.getByText('Configurações'));

    expect(screen.getByRole('link', { name: 'Minha Conta' })).toHaveAttribute('href', '/profile');
    expect(screen.getByRole('link', { name: 'Alterar Senha' })).toHaveAttribute('href', '/change-password');
    // A lista de grupos é o Painel, o 1º item do menu (feature 20261214-painel-unificado-meus-grupos, TASK-832).
    expect(screen.queryByRole('link', { name: 'Meus Grupos' })).not.toBeInTheDocument();
    expect(
      within(screen.getByRole('navigation'))
        .getAllByRole('link')
        .map(link => link.getAttribute('href'))
    ).not.toContain('/meus-grupos');
  });

  it('shows the logged-in user name and initials from GET /api/me', async () => {
    renderShell('/groups/1/summary');

    expect(await screen.findByText('QA Shell Usuario')).toBeInTheDocument();
    expect(screen.getByText('QS')).toBeInTheDocument();
  });

  it('shows the profile photo in the header when GET /api/me returns an avatar_url', async () => {
    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/api/groups')) {
        return Promise.resolve({ data: groups });
      }
      if (url.includes('/api/me')) {
        return Promise.resolve({ data: { ...currentUser, avatar_url: 'https://signed.example/me.jpg' } });
      }
      if (url.includes('/api/notifications/unread-count')) {
        return Promise.resolve({ data: { count: 0 } });
      }
      return Promise.reject(new Error(`unexpected GET ${url}`));
    });

    const { container } = renderShell('/groups/1/summary');

    await screen.findByText('Conteúdo Resumo');
    await waitFor(() => {
      expect(container.querySelector('header img')).toHaveAttribute('src', 'https://signed.example/me.jpg');
    });
  });

  it('derives the header title from the active sidebar item', async () => {
    renderShell('/groups/1/expenses');

    await screen.findByText('Conteúdo Despesas');

    expect(screen.getByRole('heading', { name: 'Despesas' })).toBeInTheDocument();
  });

  it('navigates to the same page for the newly selected group when the group dropdown changes', async () => {
    const user = userEvent.setup();

    renderShell('/groups/1/expenses');

    await screen.findByText('Conteúdo Despesas');

    await user.click(await screen.findByRole('combobox'));
    await user.click(await screen.findByRole('option', { name: 'Grupo B' }));

    expect(navigateMock).toHaveBeenCalledWith('/groups/2/expenses');
  });

  it('opens the mobile nav drawer via the header menu button, and closes it after navigating', async () => {
    const user = userEvent.setup();
    renderShell('/groups/1/summary');

    await screen.findByText('Conteúdo Resumo');

    expect(document.querySelector('.MuiDrawer-paper')).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Abrir menu de navegação' }));

    const drawerPaper = await waitFor(() => {
      const paper = document.querySelector('.MuiDrawer-paper');
      expect(paper).not.toBeNull();
      return paper as HTMLElement;
    });
    expect(within(drawerPaper).queryByRole('link', { name: /Home/ })).not.toBeInTheDocument();
    const drawerLink = within(drawerPaper).getByRole('link', { name: /Despesas/ });

    await user.click(drawerLink);

    await screen.findByText('Conteúdo Despesas');
    await waitFor(() => {
      expect(document.querySelector('.MuiDrawer-paper')).not.toBeInTheDocument();
    });
  });

  it('logs out when "Sair" is clicked, as a top-level item (not nested)', async () => {
    renderShell('/groups/1/summary');

    await screen.findByText('Conteúdo Resumo');

    expect(screen.queryByRole('link', { name: 'Sair' })).not.toBeInTheDocument();

    const user = userEvent.setup();
    await user.click(screen.getByText('Sair'));

    await waitFor(() => {
      expect(axios.post).toHaveBeenCalledWith(expect.stringContaining('/api/logout'), null, expect.anything());
      expect(localStorage.getItem('accessToken')).toBeNull();
      expect(navigateMock).toHaveBeenCalledWith('/');
    });
  });
});

// Aviso da chave Pix inválida no topo (feature 20261211-chave-pix-tipada-e-crc, TASK-760): o shell lê o `pix_status` da
// mesma chamada de `GET /api/me` que já faz e põe o PixKeyAlert entre o cabeçalho e a página.
describe('GroupShellLayout: aviso da chave Pix', () => {
  const WARNING = 'Sua chave Pix precisa de revisão: do jeito que está, o pagamento por QR Code pode falhar.';

  const mockMe = (meData: Record<string, unknown>) => {
    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/api/groups')) return Promise.resolve({ data: groups });
      if (url.includes('/api/me')) return Promise.resolve({ data: meData });
      if (url.includes('/api/notifications/unread-count')) return Promise.resolve({ data: { count: 0 } });
      return Promise.reject(new Error(`unexpected GET ${url}`));
    });
  };

  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    localStorage.setItem('accessToken', 'a-token');
    sessionStorage.clear();
  });

  it('shows the alert between the header and the page content when the key is invalid, without a second /api/me call', async () => {
    mockMe({ ...currentUser, pix_status: 'invalid' });
    renderShell('/groups/1/expenses');

    const alert = await screen.findByText(WARNING);
    const header = screen.getByRole('heading', { name: 'Despesas' });
    const content = screen.getByText('Conteúdo Despesas');

    expect(header.compareDocumentPosition(alert) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(alert.compareDocumentPosition(content) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(vi.mocked(axios.get).mock.calls.filter(([url]) => String(url).includes('/api/me'))).toHaveLength(1);
  });

  it.each([['ok'], ['none'], [undefined]])('does not show the alert when pix_status is %s', async status => {
    mockMe(status === undefined ? currentUser : { ...currentUser, pix_status: status });
    renderShell('/groups/1/summary');

    await screen.findByText('QA Shell Usuario');

    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
  });
});
