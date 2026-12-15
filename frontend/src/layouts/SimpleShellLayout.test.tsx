import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SimpleShellLayout from './SimpleShellLayout';
import Profile from '../pages/Profile';

vi.mock('axios');

const currentUser = { name: 'QA Simple Usuario', email: 'qa-simple@example.com' };

describe('SimpleShellLayout', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.get).mockImplementation((url: string) => {
      if (url.includes('/api/me')) {
        return Promise.resolve({ data: currentUser });
      }
      return Promise.reject(new Error(`unexpected GET ${url}`));
    });
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.post).mockResolvedValue({ data: { message: 'ok' } });
    localStorage.setItem('accessToken', 'a-token');
  });

  it('renders the wordmark, the outlet content and the logged-in user name/initials', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    expect(screen.getByText('Shared')).toBeInTheDocument();
    expect(screen.getByText('Expense')).toBeInTheDocument();
    expect(screen.getByText('Conteúdo Painel')).toBeInTheDocument();
    expect(await screen.findByText('QA Simple Usuario')).toBeInTheDocument();
    expect(screen.getByText('QS')).toBeInTheDocument();
  });

  it('shows a generic menu (same visual pattern as the group shell), but no group selector', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Painel');

    expect(screen.getByRole('navigation')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Home/ })).toHaveAttribute('href', '/summary');
    expect(screen.getByRole('link', { name: /Despesas/ })).toHaveAttribute('href', '/expenses');
    expect(screen.getByRole('link', { name: /Pagamentos/ })).toHaveAttribute('href', '/payments');
    expect(screen.getByRole('link', { name: /Participantes/ })).toHaveAttribute('href', '/members');
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  });

  it('shows "Painel" as the first item, linking to /painel (TASK-422)', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Painel');

    const links = within(screen.getByRole('navigation')).getAllByRole('link');
    expect(links[0]).toHaveTextContent('Painel');
    expect(links[0]).toHaveAttribute('href', '/painel');
  });

  it('shows "Painel" in the header title when the route is /painel', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    expect(await screen.findByRole('heading', { name: 'Painel' })).toBeInTheDocument();
  });

  it('puts "Meus gastos" right after "Painel", linking to /meus-gastos (TASK-721)', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Painel');

    const links = within(screen.getByRole('navigation')).getAllByRole('link');
    expect(links[0]).toHaveTextContent('Painel');
    expect(links[1]).toHaveTextContent('Meus gastos');
    expect(links[1]).toHaveAttribute('href', '/meus-gastos');
  });

  it('shows "Meus gastos" in the header title when the route is /meus-gastos (TASK-721)', async () => {
    render(
      <MemoryRouter initialEntries={['/meus-gastos']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/meus-gastos" element={<div>Conteúdo Gastos</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    expect(await screen.findByRole('heading', { name: 'Meus gastos' })).toBeInTheDocument();
  });

  it('offers "Painel" in the mobile nav drawer too', async () => {
    const user = userEvent.setup();

    render(
      <MemoryRouter initialEntries={['/summary']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/summary" element={<div>Conteúdo Resumo</div>} />
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Resumo');
    await user.click(screen.getByRole('button', { name: 'Abrir menu de navegação' }));

    const drawerPaper = await waitFor(() => {
      const paper = document.querySelector('.MuiDrawer-paper');
      expect(paper).not.toBeNull();
      return paper as HTMLElement;
    });
    const drawerLink = within(drawerPaper).getByRole('link', { name: /Painel/ });
    expect(drawerLink).toHaveAttribute('href', '/painel');

    await user.click(drawerLink);

    await screen.findByText('Conteúdo Painel');
  });

  it('shows "Relatórios" as a top-level item linking to /reports', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Painel');

    expect(screen.getByRole('link', { name: /Relatórios/ })).toHaveAttribute('href', '/reports');
  });

  it('nests "Minha Conta" and "Alterar Senha" under "Configurações", not as top-level items, and no longer offers "Meus Grupos"', async () => {
    render(
      <MemoryRouter initialEntries={['/summary']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/summary" element={<div>Conteúdo Resumo</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Resumo');

    expect(screen.queryByRole('link', { name: /Meus Grupos/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /Minha Conta/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /Alterar Senha/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /Configurações/ })).not.toBeInTheDocument();

    await screen.findByText('Configurações');
    const user = userEvent.setup();
    await user.click(screen.getByText('Configurações'));

    expect(screen.getByRole('link', { name: 'Minha Conta' })).toHaveAttribute('href', '/profile');
    expect(screen.getByRole('link', { name: 'Alterar Senha' })).toHaveAttribute('href', '/change-password');
    // A lista de grupos é o Painel, que já é o 1º item do menu: não há mais "Meus Grupos" em lugar nenhum.
    expect(screen.queryByRole('link', { name: 'Meus Grupos' })).not.toBeInTheDocument();
    expect(
      within(screen.getByRole('navigation'))
        .getAllByRole('link')
        .map(link => link.getAttribute('href'))
    ).not.toContain('/meus-grupos');
  });

  it('keeps "Configurações" closed on /painel, and opens it by itself where one of its pages is the active one', async () => {
    const painel = render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Painel');
    expect(screen.queryByRole('link', { name: 'Minha Conta' })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Alterar Senha' })).not.toBeInTheDocument();
    painel.unmount();

    render(
      <MemoryRouter initialEntries={['/profile']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/profile" element={<div>Conteúdo Perfil</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Perfil');
    expect(screen.getByRole('link', { name: 'Minha Conta' })).toHaveAttribute('href', '/profile');
    expect(screen.getByRole('link', { name: 'Alterar Senha' })).toHaveAttribute('href', '/change-password');
  });

  it.each([
    ['/profile', 'Minha Conta'],
    ['/change-password', 'Alterar Senha']
  ])('derives the header title from the active sidebar item, even when nested (%s)', async (path, title) => {
    render(
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path={path} element={<div>Conteúdo da página</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    expect(await screen.findByRole('heading', { name: title })).toBeInTheDocument();
  });

  it('opens the mobile nav drawer via the header menu button, and closes it after navigating', async () => {
    const user = userEvent.setup();

    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
            <Route path="/expenses" element={<div>Conteúdo Despesas</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Painel');

    expect(document.querySelector('.MuiDrawer-paper')).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Abrir menu de navegação' }));

    const drawerPaper = await waitFor(() => {
      const paper = document.querySelector('.MuiDrawer-paper');
      expect(paper).not.toBeNull();
      return paper as HTMLElement;
    });
    const drawerLink = within(drawerPaper).getByRole('link', { name: /Despesas/ });

    await user.click(drawerLink);

    await screen.findByText('Conteúdo Despesas');
    await waitFor(() => {
      expect(document.querySelector('.MuiDrawer-paper')).not.toBeInTheDocument();
    });
  });

  it('logs out when "Sair" is clicked, as a top-level item (not nested)', async () => {
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path="/painel" element={<div>Conteúdo Painel</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    await screen.findByText('Conteúdo Painel');

    expect(screen.queryByRole('link', { name: 'Sair' })).not.toBeInTheDocument();

    const user = userEvent.setup();
    await user.click(screen.getByText('Sair'));

    await waitFor(() => {
      expect(axios.post).toHaveBeenCalledWith(expect.stringContaining('/api/logout'), null, expect.anything());
      expect(localStorage.getItem('accessToken')).toBeNull();
    });
  });
});

// Aviso da chave Pix inválida no topo (feature 20261211-chave-pix-tipada-e-crc, TASK-760): o shell lê o `pix_status` da
// mesma chamada de `GET /api/me` que já faz e põe o PixKeyAlert entre o cabeçalho e a página.
describe('SimpleShellLayout: aviso da chave Pix', () => {
  const WARNING = 'Sua chave Pix precisa de revisão: do jeito que está, o pagamento por QR Code pode falhar.';

  const renderShell = (meData: Record<string, unknown>, path = '/painel') => {
    vi.mocked(axios.get).mockImplementation((url: string) =>
      url.includes('/api/me') ? Promise.resolve({ data: meData }) : Promise.reject(new Error(`unexpected GET ${url}`))
    );

    return render(
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path='/painel' element={<div>Conteúdo Painel</div>} />
            <Route path='/profile' element={<div>Conteúdo Perfil</div>} />
          </Route>
        </Routes>
      </MemoryRouter>
    );
  };

  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    localStorage.setItem('accessToken', 'a-token');
    sessionStorage.clear();
  });

  it('shows the alert between the header and the page content when the key is invalid, without a second /api/me call', async () => {
    renderShell({ ...currentUser, pix_status: 'invalid' });

    const alert = await screen.findByText(WARNING);
    const header = screen.getByRole('heading', { name: 'Painel' });
    const content = screen.getByText('Conteúdo Painel');

    expect(header.compareDocumentPosition(alert) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(alert.compareDocumentPosition(content) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(vi.mocked(axios.get).mock.calls.filter(([url]) => String(url).includes('/api/me'))).toHaveLength(1);
  });

  it.each([['ok'], ['none'], [undefined]])('does not show the alert when pix_status is %s', async status => {
    renderShell(status === undefined ? currentUser : { ...currentUser, pix_status: status });

    await screen.findByText('QA Simple Usuario');

    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
  });

  it('does not show the alert on the profile page, where the field warns already', async () => {
    renderShell({ ...currentUser, pix_status: 'invalid' }, '/profile');

    await screen.findByText('QA Simple Usuario');

    expect(screen.getByText('Conteúdo Perfil')).toBeInTheDocument();
    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
  });
});

// O perfil mora dentro do shell simples e avisa dele depois de salvar (TASK-761): como o aviso do topo fica escondido em
// /profile, o que importa é que ele não volte nas outras páginas com a chave já corrigida, sem o shell reler `/api/me`.
describe('SimpleShellLayout: o aviso da chave some depois de salvar o perfil', () => {
  const WARNING = 'Sua chave Pix precisa de revisão: do jeito que está, o pagamento por QR Code pode falhar.';
  const meWithOldKey = {
    ...currentUser,
    pix: '71999999999',
    pix_status: 'invalid',
    whatsapp: null,
    notify_whatsapp: false,
    avatar_url: null,
  };

  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.get).mockImplementation((url: string) =>
      url.includes('/api/me') ? Promise.resolve({ data: meWithOldKey }) : Promise.reject(new Error(`unexpected GET ${url}`))
    );
    vi.mocked(axios.put).mockReset();
    vi.mocked(axios.put).mockResolvedValue({ data: { message: 'ok', pix_status: 'ok' } });
    localStorage.setItem('accessToken', 'a-token');
    sessionStorage.clear();
  });

  it('does not warn on the other pages after the key is fixed in the profile, and does not ask /api/me again', async () => {
    const user = userEvent.setup();
    render(
      <MemoryRouter initialEntries={['/painel']}>
        <Routes>
          <Route element={<SimpleShellLayout />}>
            <Route path='/painel' element={<div>Conteúdo Painel</div>} />
            <Route path='/profile' element={<Profile />} />
          </Route>
        </Routes>
      </MemoryRouter>
    );

    // a chave antiga é inválida: o aviso aparece fora do perfil
    expect(await screen.findByText(WARNING)).toBeInTheDocument();

    // no perfil o aviso do topo some (o campo avisa); escolhe o tipo e salva (em /painel "Configurações" começa fechado)
    await user.click(screen.getByText('Configurações'));
    await user.click(screen.getByRole('link', { name: 'Minha Conta' }));
    await screen.findByText('Chave atual: 71999999999');
    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();
    await user.click(screen.getByRole('combobox', { name: /^Tipo da chave/ }));
    await user.click(await screen.findByRole('option', { name: 'Celular' }));
    await user.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(await screen.findByText('Perfil atualizado com sucesso.')).toBeInTheDocument();
    expect(axios.put).toHaveBeenCalledWith(
      expect.stringContaining('/api/user/profile'),
      expect.objectContaining({ pix: '+5571999999999' }),
      expect.anything()
    );

    // de volta a outra página, o aviso não reaparece
    await user.click(screen.getByRole('link', { name: 'Painel' }));
    expect(await screen.findByText('Conteúdo Painel')).toBeInTheDocument();
    expect(screen.queryByText(WARNING)).not.toBeInTheDocument();

    // só as duas leituras de /api/me que já havia: a do shell e a do próprio perfil
    expect(vi.mocked(axios.get).mock.calls.filter(([url]) => String(url).includes('/api/me'))).toHaveLength(2);
  });
});
