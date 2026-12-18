import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter, Outlet, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import Profile from './Profile';
import type { PixStatus } from '../utils/pixKey';

const navigateMock = vi.fn();

vi.mock('axios');

vi.mock('react-router-dom', async importOriginal => {
  const actual = await importOriginal<typeof import('react-router-dom')>();
  return {
    ...actual,
    useNavigate: () => navigateMock,
  };
});

const me = {
  name: 'Ana Silva',
  email: 'ana@example.com',
  pix: 'ana@pix.com',
  whatsapp: '(71) 99999-9999',
  notify_whatsapp: true,
  avatar_url: null as string | null,
};

describe('Profile', () => {
  beforeEach(() => {
    navigateMock.mockClear();
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.put).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.get).mockResolvedValue({ data: me });
  });

  it('pre-fills the form with data from GET /api/me', async () => {
    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    expect(await screen.findByDisplayValue('Ana Silva')).toBeInTheDocument();
    expect(screen.getByDisplayValue('ana@example.com')).toBeInTheDocument();
    expect(screen.getByDisplayValue('ana@pix.com')).toBeInTheDocument();
    expect(screen.getByDisplayValue('(71) 99999-9999')).toBeInTheDocument();
    expect(screen.getByRole('checkbox', { name: 'Receber notificações pelo WhatsApp' })).toBeChecked();
  });

  it('submits the updated fields to PUT /api/user/profile and shows a success message', async () => {
    vi.mocked(axios.put).mockResolvedValue({ data: { message: 'ok' } });
    const user = userEvent.setup();

    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');

    await user.clear(screen.getByLabelText(/^Nome/));
    await user.type(screen.getByLabelText(/^Nome/), 'Ana Souza');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.put).toHaveBeenCalledWith(
      expect.stringContaining('/api/user/profile'),
      {
        name: 'Ana Souza',
        email: 'ana@example.com',
        pix: 'ana@pix.com',
        whatsapp: '(71) 99999-9999',
        notify_whatsapp: true,
        share_contact: true,
      },
      expect.anything()
    );
    expect(await screen.findByText('Perfil atualizado com sucesso.')).toBeInTheDocument();
  });

  it('masks the WhatsApp field progressively as the user types digits', async () => {
    const user = userEvent.setup();

    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');

    const whatsappField = screen.getByLabelText(/^WhatsApp/);
    await user.clear(whatsappField);
    await user.type(whatsappField, '71999998888');

    expect(whatsappField).toHaveValue('(71) 99999-8888');
  });

  it('toggles the WhatsApp notification checkbox', async () => {
    const user = userEvent.setup();

    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');

    const checkbox = screen.getByRole('checkbox', { name: 'Receber notificações pelo WhatsApp' });
    expect(checkbox).toBeChecked();

    await user.click(checkbox);

    expect(checkbox).not.toBeChecked();
  });

  it('navigates to the Google consent URL when clicking "Vincular conta Google"', async () => {
    const assignSpy = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign: assignSpy, set href(value: string) {
      assignSpy(value);
    } });

    const user = userEvent.setup();

    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');

    vi.mocked(axios.get).mockResolvedValueOnce({ data: { url: 'https://accounts.google.com/o/oauth2/auth?state=xyz' } });
    await user.click(screen.getByRole('button', { name: 'Vincular conta Google' }));

    await waitFor(() => {
      expect(assignSpy).toHaveBeenCalledWith('https://accounts.google.com/o/oauth2/auth?state=xyz');
    });
    expect(axios.get).toHaveBeenLastCalledWith(expect.stringContaining('/api/user/google/redirect-url'), expect.anything());

    vi.unstubAllGlobals();
  });

  it('shows a success snackbar when returning from Google with ?linked=success', async () => {
    render(
      <MemoryRouter initialEntries={['/profile?linked=success']}>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');
    expect(await screen.findByText('Conta Google vinculada com sucesso.')).toBeInTheDocument();
  });

  it('shows an error snackbar when returning from Google with ?linked=error', async () => {
    render(
      <MemoryRouter initialEntries={['/profile?linked=error']}>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');
    expect(await screen.findByText('Não foi possível vincular sua conta Google.')).toBeInTheDocument();
  });

  it('shows the initials avatar when there is no avatar_url', async () => {
    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');
    expect(screen.getByText('AS')).toBeInTheDocument();
  });

  it('shows the Google photo as avatar when avatar_url is present', async () => {
    vi.mocked(axios.get).mockResolvedValueOnce({
      data: { ...me, avatar_url: 'https://google.example/pic.jpg' },
    });

    const { container } = render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');
    const avatarImg = container.querySelector('img');
    expect(avatarImg).toHaveAttribute('src', 'https://google.example/pic.jpg');
  });

  it('uploads a selected photo to POST /api/user/photo and shows it as the avatar', async () => {
    vi.mocked(axios.post).mockResolvedValue({ data: { avatar_url: 'https://signed.example/photo?sig=1' } });
    const user = userEvent.setup();

    const { container } = render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');

    const input = container.querySelector('input[type="file"]') as HTMLInputElement;
    await user.upload(input, new File(['x'], 'foto.png', { type: 'image/png' }));

    await waitFor(() =>
      expect(axios.post).toHaveBeenCalledWith(
        expect.stringContaining('/api/user/photo'),
        expect.any(FormData),
        expect.anything()
      )
    );
    expect(container.querySelector('img')).toHaveAttribute('src', 'https://signed.example/photo?sig=1');
    expect(await screen.findByText('Foto atualizada com sucesso.')).toBeInTheDocument();
  });

  it('removes the photo via DELETE /api/user/photo and falls back to initials', async () => {
    vi.mocked(axios.get).mockResolvedValueOnce({ data: { ...me, avatar_url: 'https://google.example/pic.jpg' } });
    vi.mocked(axios.delete).mockResolvedValue({ data: { avatar_url: null } });
    const user = userEvent.setup();

    const { container } = render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');
    expect(container.querySelector('img')).toHaveAttribute('src', 'https://google.example/pic.jpg');

    await user.click(screen.getByRole('button', { name: 'Remover foto' }));

    await waitFor(() =>
      expect(axios.delete).toHaveBeenCalledWith(expect.stringContaining('/api/user/photo'), expect.anything())
    );
    expect(container.querySelector('img')).not.toBeInTheDocument();
    expect(screen.getByText('AS')).toBeInTheDocument();
    expect(await screen.findByText('Foto removida.')).toBeInTheDocument();
  });

  it('shows an error message when the photo upload fails', async () => {
    vi.mocked(axios.post).mockRejectedValue(new Error('boom'));
    const user = userEvent.setup();

    const { container } = render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');

    const input = container.querySelector('input[type="file"]') as HTMLInputElement;
    await user.upload(input, new File(['x'], 'foto.png', { type: 'image/png' }));

    expect(await screen.findByText('Não foi possível enviar a foto. Tente novamente.')).toBeInTheDocument();
  });

  it('shows the reason the server gave when it refuses the photo format, which comes in errors.foto (TASK-650)', async () => {
    vi.mocked(axios.post).mockRejectedValue({
      response: {
        status: 422,
        data: { errors: { foto: ['A foto deve ser uma imagem JPG, PNG, GIF ou WEBP.'] } }
      }
    });
    const user = userEvent.setup();

    const { container } = render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');

    const input = container.querySelector('input[type="file"]') as HTMLInputElement;
    await user.upload(input, new File(['x'], 'foto.svg', { type: 'image/svg+xml' }));

    expect(await screen.findByText('A foto deve ser uma imagem JPG, PNG, GIF ou WEBP.')).toBeInTheDocument();
    expect(screen.queryByText('Não foi possível enviar a foto. Tente novamente.')).not.toBeInTheDocument();
  });

  it('does not offer "Remover foto" when there is no avatar', async () => {
    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');
    expect(screen.queryByRole('button', { name: 'Remover foto' })).not.toBeInTheDocument();
  });

  it('shows the backend validation error on failure', async () => {
    vi.mocked(axios.put).mockRejectedValue({
      response: { data: { errors: { email: ['O e-mail já está em uso.'] } } },
    });
    const user = userEvent.setup();

    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await screen.findByDisplayValue('Ana Silva');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByText('O e-mail já está em uso.')).toBeInTheDocument();
  });

  it('redirects to login on 401 while loading the profile', async () => {
    vi.mocked(axios.get).mockRejectedValueOnce({ response: { status: 401 } });

    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

    await waitFor(() => {
      expect(navigateMock).toHaveBeenCalledWith('/', { replace: true });
    });
  });
});

// Chave Pix com tipo e máscara (feature 20261211-chave-pix-tipada-e-crc, TASK-757): o campo vira seletor "Tipo da chave" +
// campo com máscara; a API recebe só a forma limpa. Quem diz se a chave gravada é válida é o `pix_status` de GET /api/me.
describe('Profile: chave Pix com tipo e máscara', () => {
  const TYPE_SELECTOR = /^Tipo da chave/;
  const UUID = '123e4567-e89b-42d3-a456-426614174000';

  const pixField = () => screen.getByLabelText(/^Chave Pix/);
  const typeSelector = () => screen.getByRole('combobox', { name: TYPE_SELECTOR });

  const renderWith = async (overrides: Record<string, unknown> = {}) => {
    vi.mocked(axios.get).mockResolvedValue({ data: { ...me, ...overrides } });
    const user = userEvent.setup();
    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );
    await screen.findByDisplayValue('Ana Silva');
    return user;
  };

  const chooseType = async (user: ReturnType<typeof userEvent.setup>, label: string) => {
    await user.click(typeSelector());
    await user.click(await screen.findByRole('option', { name: label }));
  };

  const putBody = () => vi.mocked(axios.put).mock.calls[0][1] as { pix: string | null };

  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.put).mockReset();
    vi.mocked(axios.put).mockResolvedValue({ data: { message: 'ok' } });
  });

  it('offers the five key types in the "Tipo da chave" selector', async () => {
    const user = await renderWith({ pix: null, pix_status: 'none' });

    await user.click(typeSelector());

    const options = (await screen.findAllByRole('option')).map(option => option.textContent);
    expect(options).toEqual(['CPF', 'CNPJ', 'Celular', 'E-mail', 'Chave aleatória']);
  });

  it.each([
    ['CPF', '52998224725', '529.982.247-25'],
    ['CNPJ', '11222333000181', '11.222.333/0001-81'],
    ['Celular', '+5571999999999', '(71) 99999-9999'],
    ['E-mail', 'ana@pix.com', 'ana@pix.com'],
    ['Chave aleatória', UUID, UUID],
  ])('opens with the %s type and its mask when the stored key is valid', async (label, stored, shown) => {
    await renderWith({ pix: stored, pix_status: 'ok' });

    expect(typeSelector()).toHaveTextContent(label);
    expect(pixField()).toHaveValue(shown);
    expect(pixField()).toBeEnabled();
  });

  it('decides the type by the shape of the key when the API does not send pix_status', async () => {
    await renderWith({ pix: '52998224725' });

    expect(typeSelector()).toHaveTextContent('CPF');
    expect(pixField()).toHaveValue('529.982.247-25');
  });

  it('opens with no type and a disabled, empty field when there is no key, and enables it after choosing a type', async () => {
    const user = await renderWith({ pix: null, pix_status: 'none' });

    expect(typeSelector()).not.toHaveTextContent(/CPF|CNPJ|Celular|E-mail|aleatória/);
    expect(pixField()).toHaveValue('');
    expect(pixField()).toBeDisabled();
    expect(screen.getByText('Escolha o tipo da chave para preencher.')).toBeInTheDocument();

    await chooseType(user, 'CPF');

    expect(pixField()).toBeEnabled();
    expect(screen.queryByText('Escolha o tipo da chave para preencher.')).not.toBeInTheDocument();
  });

  it('masks the CPF while typing and sends only the digits', async () => {
    const user = await renderWith({ pix: null, pix_status: 'none' });

    await chooseType(user, 'CPF');
    await user.type(pixField(), '52998224725');

    expect(pixField()).toHaveValue('529.982.247-25');
    expect(pixField()).toHaveAttribute('inputmode', 'numeric');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.put).toHaveBeenCalledTimes(1);
    expect(putBody().pix).toBe('52998224725');
  });

  it('masks the phone while typing and sends it as +55 plus DDD and number', async () => {
    const user = await renderWith({ pix: null, pix_status: 'none' });

    await chooseType(user, 'Celular');
    await user.type(pixField(), '71999998888');

    expect(pixField()).toHaveValue('(71) 99999-8888');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(putBody().pix).toBe('+5571999998888');
  });

  it('sends the e-mail key trimmed and in lowercase', async () => {
    const user = await renderWith({ pix: null, pix_status: 'none' });

    await chooseType(user, 'E-mail');
    await user.type(pixField(), 'Ana@Pix.com');

    expect(pixField()).toHaveValue('Ana@Pix.com');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(putBody().pix).toBe('ana@pix.com');
  });

  it('blocks the submit of an incomplete key without calling the API and clears the hint when typing again', async () => {
    const user = await renderWith({ pix: null, pix_status: 'none' });

    await chooseType(user, 'CPF');
    await user.type(pixField(), '5299822');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.put).not.toHaveBeenCalled();
    expect(await screen.findByText('O CPF precisa ter 11 dígitos.')).toBeInTheDocument();

    await user.type(pixField(), '4');

    expect(screen.queryByText('O CPF precisa ter 11 dígitos.')).not.toBeInTheDocument();
  });

  it('sends null when the key field is emptied', async () => {
    const user = await renderWith({ pix: 'ana@pix.com', pix_status: 'ok' });

    await user.clear(pixField());
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.put).toHaveBeenCalledTimes(1);
    expect(putBody().pix).toBeNull();
  });

  it('shows the message the server gives when it refuses the key (422 in errors.pix)', async () => {
    vi.mocked(axios.put).mockRejectedValue({
      response: { status: 422, data: { errors: { pix: ['A chave Pix não é válida. Informe um CPF.'] } } },
    });
    const user = await renderWith({ pix: '52998224725', pix_status: 'ok' });

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByText('A chave Pix não é válida. Informe um CPF.')).toBeInTheDocument();
  });

  it('keeps an old invalid key untouched: the field stays disabled with no type and a name-only save sends the old value', async () => {
    const user = await renderWith({ pix: '71999999999', pix_status: 'invalid' });

    expect(typeSelector()).not.toHaveTextContent(/CPF|CNPJ|Celular|E-mail|aleatória/);
    expect(pixField()).toBeDisabled();

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(putBody().pix).toBe('71999999999');
  });

  const LEGACY_WARNING = 'Sua chave Pix não está em um formato válido. Escolha o tipo e digite de novo.';

  it('warns about an old invalid key and shows it, with no type chosen and the field disabled', async () => {
    await renderWith({ pix: '71999999999', pix_status: 'invalid' });

    expect(screen.getByText(LEGACY_WARNING)).toBeInTheDocument();
    expect(screen.getByText('Chave atual: 71999999999')).toBeInTheDocument();
    expect(typeSelector()).not.toHaveTextContent(/CPF|CNPJ|Celular|E-mail|aleatória/);
    expect(pixField()).toBeDisabled();
    expect(pixField()).toHaveValue('');
  });

  it.each([
    ['valid', { pix: 'ana@pix.com', pix_status: 'ok' }],
    ['empty', { pix: null, pix_status: 'none' }],
  ])('does not warn when the key is %s', async (_label, overrides) => {
    await renderWith(overrides);

    expect(screen.queryByText(LEGACY_WARNING)).not.toBeInTheDocument();
    expect(screen.queryByText(/^Chave atual:/)).not.toBeInTheDocument();
  });

  it.each([
    ['Celular', '(71) 99999-9999'],
    ['CPF', '719.999.999-99'],
  ])('reuses the old key with the mask of the type chosen (%s)', async (label, masked) => {
    const user = await renderWith({ pix: '71999999999', pix_status: 'invalid' });

    await chooseType(user, label);

    expect(pixField()).toHaveValue(masked);
    expect(pixField()).toBeEnabled();
  });

  it('keeps the warning and the old key on screen after the type is chosen, until the key is saved', async () => {
    const user = await renderWith({ pix: '71999999999', pix_status: 'invalid' });

    await chooseType(user, 'Celular');

    expect(screen.getByText(LEGACY_WARNING)).toBeInTheDocument();
    expect(screen.getByText('Chave atual: 71999999999')).toBeInTheDocument();
  });

  it('sends the reused old key in its clean form and drops the warning after saving', async () => {
    const user = await renderWith({ pix: '71999999999', pix_status: 'invalid' });

    await chooseType(user, 'Celular');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.put).toHaveBeenCalledTimes(1);
    expect(putBody().pix).toBe('+5571999999999');
    expect(await screen.findByText('Perfil atualizado com sucesso.')).toBeInTheDocument();
    expect(screen.queryByText(LEGACY_WARNING)).not.toBeInTheDocument();
    expect(screen.queryByText(/^Chave atual:/)).not.toBeInTheDocument();
  });

  it('keeps the digits when the type is switched among CPF, CNPJ and Celular', async () => {
    const user = await renderWith({ pix: null, pix_status: 'none' });

    await chooseType(user, 'CPF');
    await user.type(pixField(), '52998224725');
    expect(pixField()).toHaveValue('529.982.247-25');

    await chooseType(user, 'CNPJ');
    expect(pixField()).toHaveValue('52.998.224/725');

    await chooseType(user, 'Celular');
    expect(pixField()).toHaveValue('(52) 99822-4725');
  });

  it.each([
    ['CPF', '52998224725', 'E-mail'],
    ['E-mail', 'ana@pix.com', 'Chave aleatória'],
    ['Chave aleatória', UUID, 'CPF'],
  ])('clears the field when the type is switched from %s to %s', async (_from, stored, to) => {
    const user = await renderWith({ pix: stored, pix_status: 'ok' });
    expect(pixField()).not.toHaveValue('');

    await chooseType(user, to);

    expect(typeSelector()).toHaveTextContent(to);
    expect(pixField()).toHaveValue('');
  });
});

// Depois de salvar, o perfil avisa o shell da situação da chave (feature 20261211-chave-pix-tipada-e-crc, TASK-761), para
// o aviso do topo sumir sem recarregar `/api/me`. O shell oferece o aviso pelo `context` do <Outlet>; fora dele (nestes
// testes, sem Outlet) o perfil salva do mesmo jeito, sem avisar ninguém.
describe('Profile: avisa o shell da situação da chave depois de salvar', () => {
  const renderInShell = (onPixStatusChange: (status: PixStatus) => void) => {
    vi.mocked(axios.get).mockResolvedValue({ data: me });
    return render(
      <MemoryRouter>
        <Routes>
          <Route element={<Outlet context={{ onPixStatusChange }} />}>
            <Route index element={<Profile />} />
          </Route>
        </Routes>
      </MemoryRouter>
    );
  };

  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.put).mockReset();
  });

  it.each([['ok'], ['none'], ['invalid']] as [PixStatus][])('hands the shell the pix_status %s of the PUT response', async status => {
    vi.mocked(axios.put).mockResolvedValue({ data: { message: 'ok', pix_status: status } });
    const onPixStatusChange = vi.fn();
    const user = userEvent.setup();
    renderInShell(onPixStatusChange);
    await screen.findByDisplayValue('Ana Silva');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    await waitFor(() => expect(onPixStatusChange).toHaveBeenCalledWith(status));
    expect(onPixStatusChange).toHaveBeenCalledTimes(1);
  });

  it('does not call the shell when the PUT response has no pix_status', async () => {
    vi.mocked(axios.put).mockResolvedValue({ data: { message: 'ok' } });
    const onPixStatusChange = vi.fn();
    const user = userEvent.setup();
    renderInShell(onPixStatusChange);
    await screen.findByDisplayValue('Ana Silva');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByText('Perfil atualizado com sucesso.')).toBeInTheDocument();
    expect(onPixStatusChange).not.toHaveBeenCalled();
  });

  it('does not call the shell when the server refuses the save', async () => {
    vi.mocked(axios.put).mockRejectedValue({
      response: { status: 422, data: { errors: { pix: ['A chave Pix não é válida. Informe um CPF.'] } } },
    });
    const onPixStatusChange = vi.fn();
    const user = userEvent.setup();
    renderInShell(onPixStatusChange);
    await screen.findByDisplayValue('Ana Silva');

    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByText('A chave Pix não é válida. Informe um CPF.')).toBeInTheDocument();
    expect(onPixStatusChange).not.toHaveBeenCalled();
  });

  it('does not call the shell when an incomplete key blocks the submit', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: { ...me, pix: '52998224725', pix_status: 'ok' } });
    const onPixStatusChange = vi.fn();
    const user = userEvent.setup();
    render(
      <MemoryRouter>
        <Routes>
          <Route element={<Outlet context={{ onPixStatusChange }} />}>
            <Route index element={<Profile />} />
          </Route>
        </Routes>
      </MemoryRouter>
    );
    await screen.findByDisplayValue('Ana Silva');

    await user.type(screen.getByLabelText(/^Chave Pix/), '{Backspace}');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(await screen.findByText('O CPF precisa ter 11 dígitos.')).toBeInTheDocument();
    expect(axios.put).not.toHaveBeenCalled();
    expect(onPixStatusChange).not.toHaveBeenCalled();
  });
});

// Opção "Mostrar meu Pix e WhatsApp aos membros dos meus grupos" (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros,
// TASK-805): lida de GET /api/me e enviada no mesmo PUT do "Salvar". Sem o campo (API antiga) a escolha é Sim.
describe('Profile: contato nos grupos', () => {
  const SHARE_LABEL = 'Mostrar meu Pix e WhatsApp aos membros dos meus grupos';

  beforeEach(() => {
    navigateMock.mockClear();
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.put).mockReset();
    vi.mocked(axios.put).mockResolvedValue({ data: { message: 'ok' } });
  });

  const renderProfile = () =>
    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );

  const withMe = (extra: Record<string, unknown>) => vi.mocked(axios.get).mockResolvedValue({ data: { ...me, ...extra } });
  const shareBox = () => screen.getByRole('checkbox', { name: SHARE_LABEL });
  const sentBody = () => vi.mocked(axios.put).mock.calls[0][1] as Record<string, unknown>;

  it('opens unchecked when GET /api/me says the person chose not to share', async () => {
    withMe({ share_contact: false });
    renderProfile();

    await screen.findByDisplayValue('Ana Silva');

    expect(shareBox()).not.toBeChecked();
  });

  it.each([
    ['says yes', { share_contact: true }],
    ['does not send the field (older API)', {}],
  ] as [string, Record<string, unknown>][])('opens checked when GET /api/me %s', async (_label, extra) => {
    withMe(extra);
    renderProfile();

    await screen.findByDisplayValue('Ana Silva');

    expect(shareBox()).toBeChecked();
  });

  it('sends share_contact false, in the same PUT as the rest, after unticking and saving', async () => {
    withMe({ share_contact: true });
    const user = userEvent.setup();
    renderProfile();

    await screen.findByDisplayValue('Ana Silva');
    await user.click(shareBox());
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.put).toHaveBeenCalledTimes(1);
    expect(axios.put).toHaveBeenCalledWith(
      expect.stringContaining('/api/user/profile'),
      {
        name: 'Ana Silva',
        email: 'ana@example.com',
        pix: 'ana@pix.com',
        whatsapp: '(71) 99999-9999',
        notify_whatsapp: true,
        share_contact: false,
      },
      expect.anything()
    );
  });

  it('keeps the saved choice when the person saves without touching the box', async () => {
    withMe({ share_contact: false });
    const user = userEvent.setup();
    renderProfile();

    await screen.findByDisplayValue('Ana Silva');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(sentBody().share_contact).toBe(false);
  });

  it('sends share_contact true after ticking the box again', async () => {
    withMe({ share_contact: false });
    const user = userEvent.setup();
    renderProfile();

    await screen.findByDisplayValue('Ana Silva');
    await user.click(shareBox());
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(sentBody().share_contact).toBe(true);
  });

  it('does not send the choice when the profile could not be loaded, so the server keeps what it has', async () => {
    vi.mocked(axios.get).mockRejectedValue({ response: { status: 500 } });
    const user = userEvent.setup();
    renderProfile();

    expect(await screen.findByText('Falha ao carregar seus dados.')).toBeInTheDocument();
    await user.type(screen.getByLabelText(/^Nome/), 'Ana Silva');
    await user.type(screen.getByLabelText(/^E-mail/), 'ana@example.com');
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(axios.put).toHaveBeenCalledTimes(1);
    expect(sentBody()).not.toHaveProperty('share_contact');
  });

  it('sends the choice after a failed load once the person decides it', async () => {
    vi.mocked(axios.get).mockRejectedValue({ response: { status: 500 } });
    const user = userEvent.setup();
    renderProfile();

    await screen.findByText('Falha ao carregar seus dados.');
    await user.type(screen.getByLabelText(/^Nome/), 'Ana Silva');
    await user.type(screen.getByLabelText(/^E-mail/), 'ana@example.com');
    await user.click(shareBox());
    await user.click(screen.getByRole('button', { name: 'Salvar' }));

    expect(sentBody().share_contact).toBe(false);
  });

  it('says what stays visible and that anyone in the groups can still generate a payment code with the key', async () => {
    withMe({ share_contact: true });
    renderProfile();

    await screen.findByDisplayValue('Ana Silva');

    const help = screen.getByText(/Seu e-mail e sua foto continuam visíveis/);
    expect(help).toHaveTextContent(/o app deixa de mostrar o seu Pix e o seu WhatsApp aos membros dos seus grupos/);
    expect(help).toHaveTextContent(/Qualquer pessoa dos seus grupos ainda consegue gerar um código de pagamento Pix para você, e esse código contém a sua chave/);
    expect(help).not.toHaveTextContent(/quem for te pagar/i);
    expect(shareBox()).toHaveAccessibleDescription(help.textContent ?? '');
  });

  it('sits inside the form under its own heading and leaves the "Privacidade" section of the cookies alone', async () => {
    withMe({ share_contact: true });
    renderProfile();

    await screen.findByDisplayValue('Ana Silva');

    expect(screen.getByText('Contato nos grupos').closest('form')).not.toBeNull();
    expect(shareBox().closest('form')).not.toBeNull();
    expect(screen.getByText('Privacidade').closest('form')).toBeNull();
    expect(screen.getByRole('button', { name: 'Preferências de cookies' })).toBeInTheDocument();
    // O rótulo não usa a palavra "privacidade", para não se confundir com a seção dos cookies.
    expect(screen.queryByRole('checkbox', { name: /privacidade/i })).not.toBeInTheDocument();
  });
});

/**
 * TASK-900 (feature 20261116-exclusao-de-conta, plan §8): os blocos "Desativar conta" e "Excluir conta
 * definitivamente" depois de "Privacidade". Em sucesso a sessão é limpa e a pessoa chega ao login com a mensagem.
 */
describe('Profile: desativar e excluir a conta', () => {
  beforeEach(() => {
    navigateMock.mockClear();
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.post).mockReset();
    vi.mocked(axios.delete).mockReset();
    vi.mocked(axios.get).mockImplementation(async (url: string) =>
      url.includes('/api/user/account-impact')
        ? { data: { groups_count: 0, blocking: [] } }
        : { data: { ...me, has_password: true } }
    );
    localStorage.setItem('accessToken', 'tok');
    localStorage.setItem('userName', 'Ana Silva');
  });

  const open = async (button: string) => {
    const user = userEvent.setup();
    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );
    await screen.findByDisplayValue('Ana Silva');
    await user.click(screen.getByRole('button', { name: button }));
    return user;
  };

  it('shows the two blocks after Privacidade, with the warnings of the specify', async () => {
    render(
      <MemoryRouter>
        <Profile />
      </MemoryRouter>
    );
    await screen.findByDisplayValue('Ana Silva');

    const headings = screen.getAllByText(/^(Privacidade|Desativar conta|Excluir conta definitivamente)$/);
    expect(headings.map((h) => h.textContent)).toEqual(['Privacidade', 'Desativar conta', 'Excluir conta definitivamente']);
    expect(screen.getByText(/Pausa a sua conta/)).toBeInTheDocument();
    expect(screen.getByText(/Esta ação é imediata e não pode ser desfeita/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Desativar minha conta' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Excluir minha conta' })).toBeInTheDocument();
  });

  it('deactivates with the password, clears the session and goes to the login with the message', async () => {
    vi.mocked(axios.post).mockResolvedValue({ data: { message: 'ok' } });
    const user = await open('Desativar minha conta');

    await user.type(await screen.findByLabelText('Senha'), 'segredo123');
    await user.click(screen.getByRole('button', { name: 'Desativar' }));

    await waitFor(() => expect(navigateMock).toHaveBeenCalledWith('/', expect.objectContaining({ replace: true })));
    expect(axios.post).toHaveBeenCalledWith(
      expect.stringContaining('/api/user/deactivate'),
      { password: 'segredo123' },
      expect.anything()
    );
    expect(localStorage.getItem('accessToken')).toBeNull();
    expect(localStorage.getItem('userName')).toBeNull();
    expect(navigateMock.mock.calls[0][1].state.notice).toMatch(/desativada/i);
  });

  it('deletes with the password, clears the session and goes to the login with the message', async () => {
    vi.mocked(axios.delete).mockResolvedValue({ data: { message: 'Conta excluída.' } });
    const user = await open('Excluir minha conta');

    await user.type(await screen.findByLabelText('Senha'), 'segredo123');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    await waitFor(() => expect(navigateMock).toHaveBeenCalledWith('/', expect.objectContaining({ replace: true })));
    expect(axios.delete).toHaveBeenCalledWith(
      expect.stringContaining('/api/user'),
      expect.objectContaining({ data: { password: 'segredo123' } })
    );
    expect(localStorage.getItem('accessToken')).toBeNull();
    expect(navigateMock.mock.calls[0][1].state.notice).toMatch(/exclu/i);
  });

  it('asks for the e-mail when /api/me says the account has no password', async () => {
    vi.mocked(axios.get).mockImplementation(async (url: string) =>
      url.includes('/api/user/account-impact')
        ? { data: { groups_count: 0, blocking: [] } }
        : { data: { ...me, has_password: false } }
    );
    await open('Excluir minha conta');

    expect(await screen.findByLabelText('E-mail da conta')).toBeInTheDocument();
    expect(screen.queryByLabelText('Senha')).not.toBeInTheDocument();
  });

  it('keeps the session when the confirmation fails', async () => {
    vi.mocked(axios.delete).mockRejectedValue({ response: { status: 422, data: { errors: { password: ['Senha incorreta.'] } } } });
    const user = await open('Excluir minha conta');

    await user.type(await screen.findByLabelText('Senha'), 'errada');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    expect(await screen.findByText('Senha incorreta.')).toBeInTheDocument();
    expect(localStorage.getItem('accessToken')).toBe('tok');
    expect(navigateMock).not.toHaveBeenCalled();
  });
});
