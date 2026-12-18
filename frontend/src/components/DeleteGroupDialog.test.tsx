import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import DeleteGroupDialog from './DeleteGroupDialog';
import { groupListItemFixture } from '../types/group.fixtures';

/**
 * TASK-824 (feature 20261214-painel-unificado-meus-grupos, plan §2): o diálogo de excluir grupo sai do
 * antigo `Dashboard` (removido) sem mudar o texto. O `DELETE` e a mensagem de sucesso ficam na página.
 */
const IRREVERSIBLE =
  'Esta ação é irreversível: o grupo e todas as despesas, participações e fechamentos associados serão apagados permanentemente.';
const PRESERVED =
  'O histórico deste grupo (despesas, participantes e fechamentos) será preservado. Ele deixa de aparecer em "Meus Grupos" e não aceita mais novas despesas, participantes ou fechamentos.';

const viagem = groupListItemFixture({ id: 1, name: 'Viagem SP', cycle_snapshots_exists: false });

const setup = (props: Partial<React.ComponentProps<typeof DeleteGroupDialog>> = {}) => {
  const onConfirm = vi.fn();
  const onCancel = vi.fn();
  const view = render(<DeleteGroupDialog group={viagem} onConfirm={onConfirm} onCancel={onCancel} {...props} />);
  return { onConfirm, onCancel, view, user: userEvent.setup() };
};

describe('DeleteGroupDialog', () => {
  it('asks to confirm by the group name and warns the deletion is irreversible when there is no closed cycle', () => {
    setup();

    expect(screen.getByRole('dialog', { name: 'Excluir grupo' })).toBeInTheDocument();
    expect(screen.getByText('Tem certeza que deseja excluir o grupo "Viagem SP"?')).toBeInTheDocument();
    expect(screen.getByText(IRREVERSIBLE)).toBeInTheDocument();
    expect(screen.queryByText(PRESERVED)).not.toBeInTheDocument();
  });

  it('warns that the history is preserved when the group has a closed cycle', () => {
    setup({ group: { ...viagem, cycle_snapshots_exists: true } });

    expect(screen.getByText(PRESERVED)).toBeInTheDocument();
    expect(screen.queryByText(IRREVERSIBLE)).not.toBeInTheDocument();
  });

  it('uses the info alert for the preserved history and the warning alert for the irreversible deletion', () => {
    const { view } = setup({ group: { ...viagem, cycle_snapshots_exists: true } });
    expect(screen.getByRole('alert')).toHaveClass('MuiAlert-standardInfo');

    view.rerender(<DeleteGroupDialog group={viagem} onConfirm={vi.fn()} onCancel={vi.fn()} />);
    expect(screen.getByRole('alert')).toHaveClass('MuiAlert-standardWarning');
  });

  it('Cancelar calls onCancel and not onConfirm', async () => {
    const { user, onConfirm, onCancel } = setup();

    await user.click(screen.getByRole('button', { name: 'Cancelar' }));

    expect(onCancel).toHaveBeenCalledTimes(1);
    expect(onConfirm).not.toHaveBeenCalled();
  });

  it('Excluir calls onConfirm and not onCancel', async () => {
    const { user, onConfirm, onCancel } = setup();

    await user.click(screen.getByRole('button', { name: 'Excluir' }));

    expect(onConfirm).toHaveBeenCalledTimes(1);
    expect(onCancel).not.toHaveBeenCalled();
  });

  it('Esc closes it through onCancel', async () => {
    const { user, onConfirm, onCancel } = setup();

    await user.keyboard('{Escape}');

    expect(onCancel).toHaveBeenCalledTimes(1);
    expect(onConfirm).not.toHaveBeenCalled();
  });

  it('renders nothing when there is no group', () => {
    setup({ group: null });

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.queryByText('Excluir grupo')).not.toBeInTheDocument();
  });

  it('keeps the last group on screen while it fades out, then removes it', async () => {
    const { view } = setup();
    expect(screen.getByText('Tem certeza que deseja excluir o grupo "Viagem SP"?')).toBeInTheDocument();

    view.rerender(<DeleteGroupDialog group={null} onConfirm={vi.fn()} onCancel={vi.fn()} />);

    // Na saída o diálogo não troca para um texto genérico nem perde o aviso: segue igual até sumir.
    expect(screen.getByText('Tem certeza que deseja excluir o grupo "Viagem SP"?')).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });
});
