import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AccountActionDialog from './AccountActionDialog';
import type { AccountActionResult, AccountBlockingItem, AccountImpactResult } from '../hooks/useAccountActions';

/**
 * TASK-899 (feature 20261116-exclusao-de-conta, plan §8): o diálogo serve a "Desativar conta" e a "Excluir conta
 * definitivamente". Pede a senha (ou o e-mail da conta sem senha), consulta o impacto ao abrir e mostra o aviso
 * (desativar) ou o bloqueio (excluir). Sessão e navegação ficam com a página (`onDone`).
 */
const hook = vi.hoisted(() => ({ deactivate: vi.fn(), deleteAccount: vi.fn(), loadImpact: vi.fn() }));
vi.mock('../hooks/useAccountActions', async (orig) => ({
  ...(await orig<typeof import('../hooks/useAccountActions')>()),
  useAccountActions: () => hook,
}));

const item = (over: Partial<AccountBlockingItem> = {}): AccountBlockingItem => ({
  group_id: 7,
  group_name: 'Viagem SP',
  expense_id: 31,
  description: 'Aluguel',
  reason: 'active_fixed',
  ...over,
});
const impact = (blocking: AccountBlockingItem[] = []): AccountImpactResult => ({ ok: true, groupsCount: 2, blocking });
const failure = (over: Partial<Extract<AccountActionResult, { ok: false }>> = {}): AccountActionResult => ({
  ok: false,
  message: 'Não foi possível concluir. Tente novamente.',
  ...over,
});

const setup = (props: Partial<React.ComponentProps<typeof AccountActionDialog>> = {}) => {
  const onClose = vi.fn();
  const onDone = vi.fn();
  render(
    <MemoryRouter>
      <AccountActionDialog open mode="delete" hasPassword onClose={onClose} onDone={onDone} {...props} />
    </MemoryRouter>
  );
  return { onClose, onDone, user: userEvent.setup() };
};

beforeEach(() => {
  vi.clearAllMocks();
  hook.loadImpact.mockResolvedValue(impact());
  hook.deactivate.mockResolvedValue({ ok: true });
  hook.deleteAccount.mockResolvedValue({ ok: true });
});

describe('AccountActionDialog', () => {
  it('asks for the password when the account has one and checks the impact when it opens', async () => {
    setup({ mode: 'delete' });

    expect(screen.getByRole('dialog', { name: 'Excluir conta definitivamente' })).toBeInTheDocument();
    expect(screen.getByLabelText('Senha')).toHaveAttribute('type', 'password');
    expect(screen.queryByLabelText('E-mail da conta')).not.toBeInTheDocument();
    await waitFor(() => expect(hook.loadImpact).toHaveBeenCalledTimes(1));
  });

  it('asks for the account e-mail when the account has no password', () => {
    setup({ hasPassword: false });

    expect(screen.getByLabelText('E-mail da conta')).toBeInTheDocument();
    expect(screen.queryByLabelText('Senha')).not.toBeInTheDocument();
  });

  it('does not check the impact while closed', () => {
    render(
      <MemoryRouter>
        <AccountActionDialog open={false} mode="delete" hasPassword onClose={vi.fn()} onDone={vi.fn()} />
      </MemoryRouter>
    );
    expect(hook.loadImpact).not.toHaveBeenCalled();
  });

  it('delete: says "Meus gastos" is erased for good and the sent prepayment stays with the others', () => {
    setup({ mode: 'delete' });

    expect(screen.getByText(/"Meus gastos".*apagad/)).toBeInTheDocument();
    expect(screen.getByText(/adiantamento de parcela/)).toBeInTheDocument();
  });

  it('delete: sends the password, then calls onDone with the mode', async () => {
    const { user, onDone } = setup({ mode: 'delete' });

    await user.type(screen.getByLabelText('Senha'), 'segredo123');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    await waitFor(() => expect(onDone).toHaveBeenCalledWith('delete'));
    expect(hook.deleteAccount).toHaveBeenCalledWith({ password: 'segredo123' });
    expect(hook.deactivate).not.toHaveBeenCalled();
  });

  it('delete: sends the e-mail for an account without password', async () => {
    const { user } = setup({ mode: 'delete', hasPassword: false });

    await user.type(screen.getByLabelText('E-mail da conta'), 'ana@x.com');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    await waitFor(() => expect(hook.deleteAccount).toHaveBeenCalledWith({ email: 'ana@x.com' }));
  });

  it('delete: lists what would block and disables the destructive button', async () => {
    hook.loadImpact.mockResolvedValue(
      impact([item(), item({ group_id: 8, group_name: 'Casa', expense_id: 40, description: 'Luz', reason: 'creditor_open_quotas' })])
    );
    const { user } = setup({ mode: 'delete' });

    expect(await screen.findByText(/Viagem SP/)).toBeInTheDocument();
    expect(screen.getByText(/Casa/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Aluguel/ })).toHaveAttribute('href', '/groups/7/expenses/31');
    expect(screen.getByRole('link', { name: /Luz/ })).toHaveAttribute('href', '/groups/8/expenses/40');
    expect(screen.getByText(/despesa fixa ativa/i)).toBeInTheDocument();
    expect(screen.getByText(/parcelas a receber/i)).toBeInTheDocument();

    await user.type(screen.getByLabelText('Senha'), 'segredo123');
    expect(screen.getByRole('button', { name: 'Excluir definitivamente' })).toBeDisabled();
  });

  it('deactivate: shows the pendings only as a warning and still lets the person deactivate', async () => {
    hook.loadImpact.mockResolvedValue(impact([item()]));
    const { user, onDone } = setup({ mode: 'deactivate' });

    expect(screen.getByRole('dialog', { name: 'Desativar conta' })).toBeInTheDocument();
    expect(await screen.findByText(/Viagem SP/)).toBeInTheDocument();
    expect(screen.queryByText(/apagad/)).not.toBeInTheDocument();

    await user.type(screen.getByLabelText('Senha'), 'segredo123');
    const button = screen.getByRole('button', { name: 'Desativar' });
    expect(button).toBeEnabled();
    await user.click(button);

    await waitFor(() => expect(onDone).toHaveBeenCalledWith('deactivate'));
    expect(hook.deactivate).toHaveBeenCalledWith({ password: 'segredo123' });
    expect(hook.deleteAccount).not.toHaveBeenCalled();
  });

  it('deactivate: shows no warning when nothing is pending', async () => {
    setup({ mode: 'deactivate' });
    await waitFor(() => expect(hook.loadImpact).toHaveBeenCalled());
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
  });

  it('keeps the button disabled while the field is empty', () => {
    setup({ mode: 'deactivate' });
    expect(screen.getByRole('button', { name: 'Desativar' })).toBeDisabled();
  });

  it('shows a wrong password on the field and keeps the dialog open', async () => {
    hook.deleteAccount.mockResolvedValue(failure({ errors: { password: 'Senha incorreta.' }, message: 'Senha incorreta.' }));
    const { user, onDone } = setup({ mode: 'delete' });

    await user.type(screen.getByLabelText('Senha'), 'errada');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    expect(await screen.findByText('Senha incorreta.')).toBeInTheDocument();
    expect(screen.getByLabelText('Senha')).toBeInvalid();
    expect(onDone).not.toHaveBeenCalled();
  });

  it('shows a wrong e-mail on the field', async () => {
    hook.deleteAccount.mockResolvedValue(failure({ errors: { email: 'O e-mail não confere.' }, message: 'O e-mail não confere.' }));
    const { user } = setup({ mode: 'delete', hasPassword: false });

    await user.type(screen.getByLabelText('E-mail da conta'), 'outro@x.com');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    expect(await screen.findByText('O e-mail não confere.')).toBeInTheDocument();
    expect(screen.getByLabelText('E-mail da conta')).toBeInvalid();
  });

  it('lists the blocking items of a 422 that came after the impact check', async () => {
    hook.deleteAccount.mockResolvedValue(
      failure({ blocking: [item({ group_name: 'Corrida', expense_id: 99, description: 'Nova' })], message: 'Resolva as pendências dos seus grupos antes de excluir a conta.' })
    );
    const { user } = setup({ mode: 'delete' });

    await user.type(screen.getByLabelText('Senha'), 'segredo123');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    expect(await screen.findByText(/Corrida/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Nova/ })).toHaveAttribute('href', '/groups/7/expenses/99');
  });

  it('shows the generic failure as an alert (network, 429)', async () => {
    hook.deleteAccount.mockResolvedValue(failure({ message: 'Muitas tentativas. Aguarde um minuto e tente de novo.' }));
    const { user } = setup({ mode: 'delete' });

    await user.type(screen.getByLabelText('Senha'), 'x');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Muitas tentativas');
  });

  it('disables the buttons while it sends', async () => {
    let resolve: (r: AccountActionResult) => void = () => {};
    hook.deleteAccount.mockReturnValue(new Promise<AccountActionResult>((r) => (resolve = r)));
    const { user } = setup({ mode: 'delete' });

    await user.type(screen.getByLabelText('Senha'), 'x');
    await user.click(screen.getByRole('button', { name: 'Excluir definitivamente' }));

    expect(screen.getByRole('button', { name: /Excluir definitivamente|Excluindo/ })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Cancelar' })).toBeDisabled();
    resolve({ ok: true });
    await waitFor(() => expect(hook.deleteAccount).toHaveBeenCalledTimes(1));
  });

  it('Cancelar calls onClose without sending', async () => {
    const { user, onClose } = setup();
    await user.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(onClose).toHaveBeenCalledTimes(1);
    expect(hook.deleteAccount).not.toHaveBeenCalled();
  });

  it('still lets a person try when the impact check itself failed', async () => {
    hook.loadImpact.mockResolvedValue({ ok: false, message: 'Não foi possível concluir. Tente novamente.' });
    const { user } = setup({ mode: 'delete' });

    await user.type(screen.getByLabelText('Senha'), 'x');
    expect(screen.getByRole('button', { name: 'Excluir definitivamente' })).toBeEnabled();
  });
});
