import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import GroupCard from './GroupCard';
import { groupListItemFixture } from '../types/group.fixtures';
import { overviewGroupFixture } from '../types/overview.fixtures';
import type { GroupListItem } from '../types/group';
import type { OverviewCycle, OverviewGroup } from '../types/overview';
import type { PainelGroup } from '../utils/painelGroups';

/**
 * TASK-825 (feature 20261214-painel-unificado-meus-grupos, plan §2): o cartão leve do grupo no Painel.
 * Números, não ações de pagamento: o que o usuário precisa para escolher o grupo e abrir as despesas.
 */
const GROUP_ID = 3;

const groupItem = (overrides: Partial<GroupListItem> = {}): GroupListItem =>
  groupListItemFixture({ id: GROUP_ID, name: 'Residencial', ...overrides });

const overviewOf = (overrides: Partial<OverviewGroup> = {}): OverviewGroup =>
  overviewGroupFixture({ group: { id: GROUP_ID, name: 'Residencial' }, ...overrides });

const cycleOf = (overrides: Partial<OverviewCycle> = {}): OverviewCycle => ({
  ...overviewOf().cycle,
  ...overrides
});

const painelGroup = (
  overview: OverviewGroup | null = overviewOf(),
  group: GroupListItem = groupItem()
): PainelGroup => ({ group, overview });

function renderCard(item: PainelGroup = painelGroup()) {
  const onDelete = vi.fn();
  render(
    <MemoryRouter>
      <GroupCard item={item} onDelete={onDelete} />
    </MemoryRouter>
  );
  return { onDelete, user: userEvent.setup() };
}

const menuButton = () => screen.getByRole('button', { name: 'Ações do grupo Residencial' });
const total = (testId: 'total-owe' | 'total-receive') => screen.getByTestId(testId);

describe('GroupCard', () => {
  describe('cabeçalho e ciclo', () => {
    it('shows the group name as a heading and the cycle interval as dd/mm – dd/mm', () => {
      renderCard();

      expect(screen.getByRole('heading', { level: 3, name: 'Residencial' })).toBeInTheDocument();
      expect(screen.getByText('01/09 – 30/09')).toBeInTheDocument();
    });

    it.each([
      ['closed', 'Ciclo fechado'],
      ['open', 'Ciclo em andamento'],
      ['future', 'Ciclo futuro'],
      ['closed_manually', 'Fechado (revisável)']
    ] as const)('shows the "%s" cycle as the chip "%s"', (status, label) => {
      renderCard(painelGroup(overviewOf({ cycle: cycleOf({ status, in_grace: false }) })));

      expect(screen.getByText(label)).toBeInTheDocument();
    });

    it('shows "Fecha em dd/mm" instead of the status when the cycle is open and in grace', () => {
      renderCard(painelGroup(overviewOf({ cycle: cycleOf({ status: 'open', in_grace: true, closes_at: '2026-10-05' }) })));

      expect(screen.getByText('Fecha em 05/10')).toBeInTheDocument();
      expect(screen.queryByText('Ciclo em andamento')).not.toBeInTheDocument();
    });

    it('does not read in_grace on a cycle that is not open', () => {
      renderCard(painelGroup(overviewOf({ cycle: cycleOf({ status: 'closed', in_grace: true }) })));

      expect(screen.getByText('Ciclo fechado')).toBeInTheDocument();
      expect(screen.queryByText(/Fecha em/)).not.toBeInTheDocument();
    });
  });

  describe('selo "Em dia"', () => {
    it('shows it when the server says nothing is open', () => {
      renderCard(painelGroup(overviewOf({ has_open: false })));

      expect(screen.getByText('Em dia')).toBeInTheDocument();
    });

    it('does not show it while something is open', () => {
      renderCard(painelGroup(overviewOf({ has_open: true })));

      expect(screen.queryByText('Em dia')).not.toBeInTheDocument();
    });
  });

  describe('integrantes', () => {
    const members = (count: number) =>
      Array.from({ length: count }, (_, index) => {
        const letter = String.fromCharCode(97 + index); // a, b, c...
        return { id: 100 + index, name: `Pessoa ${letter}`, email: `${letter}@example.test` };
      });

    it('shows each member as initials, with the name as a tooltip title', () => {
      renderCard(painelGroup(overviewOf(), groupItem({ members: members(3) })));

      for (const [initial, name] of [['A', 'Pessoa a'], ['B', 'Pessoa b'], ['C', 'Pessoa c']]) {
        expect(screen.getByText(initial)).toBeInTheDocument();
        expect(screen.getByTitle(name)).toBeInTheDocument();
      }
      expect(screen.queryByText(/^\+\d+$/)).not.toBeInTheDocument();
    });

    it('shows all five when there are exactly five', () => {
      renderCard(painelGroup(overviewOf(), groupItem({ members: members(5) })));

      expect(screen.getAllByTitle(/^Pessoa /)).toHaveLength(5);
      expect(screen.queryByText(/^\+\d+$/)).not.toBeInTheDocument();
    });

    it('shows at most five avatars and groups the rest in a "+N"', () => {
      renderCard(painelGroup(overviewOf(), groupItem({ members: members(8) })));

      // O `max` do AvatarGroup conta o próprio "+N": com 8 integrantes aparecem 4 e o resto vira "+4".
      expect(screen.getAllByTitle(/^Pessoa /)).toHaveLength(4);
      expect(screen.getByText('+4')).toBeInTheDocument();
    });
  });

  describe('A pagar e A receber', () => {
    it('shows owe.open and receive.open, in reais, under the test ids of the old card', () => {
      renderCard(
        painelGroup(
          overviewOf({
            owe: { total: 500, confirmed: 60.77, open: 439.23 },
            receive: { total: 120, confirmed: 60, open: 60 }
          })
        )
      );

      expect(within(total('total-owe')).getByText('A pagar')).toBeInTheDocument();
      expect(within(total('total-owe')).getByText('R$ 439,23')).toBeInTheDocument();
      expect(within(total('total-receive')).getByText('A receber')).toBeInTheDocument();
      expect(within(total('total-receive')).getByText('R$ 60,00')).toBeInTheDocument();
    });

    it('shows R$ 0,00 when there is nothing open, and leaves out the confirmed totals', () => {
      renderCard(
        painelGroup(
          overviewOf({
            owe: { total: 80, confirmed: 80, open: 0 },
            receive: { total: 40, confirmed: 40, open: 0 },
            has_open: false
          })
        )
      );

      expect(within(total('total-owe')).getByText('R$ 0,00')).toBeInTheDocument();
      expect(within(total('total-receive')).getByText('R$ 0,00')).toBeInTheDocument();
      expect(screen.queryByText(/Já confirmado|Já recebido/)).not.toBeInTheDocument();
    });

    it('colors an amount only when it is greater than zero: red to pay, green to receive', () => {
      renderCard(
        painelGroup(
          overviewOf({
            owe: { total: 100, confirmed: 0, open: 100 },
            receive: { total: 0, confirmed: 0, open: 0 }
          })
        )
      );

      // Cores padrão do tema do MUI (o teste não monta o tema do app): error.main e success.main.
      expect(within(total('total-owe')).getByText('R$ 100,00')).toHaveStyle({ color: 'rgb(211, 47, 47)' });
      expect(within(total('total-receive')).getByText('R$ 0,00')).not.toHaveStyle({ color: 'rgb(46, 125, 50)' });
    });

    it('colors the amount to receive in green when there is something to receive', () => {
      renderCard(
        painelGroup(
          overviewOf({
            owe: { total: 0, confirmed: 0, open: 0 },
            receive: { total: 70, confirmed: 0, open: 70 }
          })
        )
      );

      expect(within(total('total-receive')).getByText('R$ 70,00')).toHaveStyle({ color: 'rgb(46, 125, 50)' });
      expect(within(total('total-owe')).getByText('R$ 0,00')).not.toHaveStyle({ color: 'rgb(211, 47, 47)' });
    });
  });

  describe('sem overview (grupo acima dos 50 ou overview que falhou)', () => {
    it('shows "—" for both amounts, with no chip, no interval, no "Em dia" and no "Pagar"', () => {
      renderCard(painelGroup(null));

      expect(within(total('total-owe')).getByText('—')).toBeInTheDocument();
      expect(within(total('total-receive')).getByText('—')).toBeInTheDocument();
      expect(screen.queryByText(/Ciclo|Fecha em|Fechado/)).not.toBeInTheDocument();
      expect(screen.queryByText(/\d{2}\/\d{2} – \d{2}\/\d{2}/)).not.toBeInTheDocument();
      expect(screen.queryByText('Em dia')).not.toBeInTheDocument();
      expect(screen.queryByRole('link', { name: 'Pagar' })).not.toBeInTheDocument();
    });

    it('still shows the name, the members, "Abrir despesas" and the menu', () => {
      renderCard(painelGroup(null));

      expect(screen.getByRole('heading', { level: 3, name: 'Residencial' })).toBeInTheDocument();
      expect(screen.getAllByTitle(/./).length).toBeGreaterThan(0);
      expect(screen.getByRole('link', { name: 'Abrir despesas' })).toHaveAttribute('href', `/groups/${GROUP_ID}/expenses`);
      expect(menuButton()).toBeInTheDocument();
    });
  });

  describe('ações', () => {
    it('"Abrir despesas" goes to the expenses of the group', () => {
      renderCard();

      expect(screen.getByRole('link', { name: 'Abrir despesas' })).toHaveAttribute('href', `/groups/${GROUP_ID}/expenses`);
    });

    it('"Pagar" goes to the payments of the group and shows only when there is something to pay', () => {
      renderCard(painelGroup(overviewOf({ owe: { total: 100, confirmed: 0, open: 100 } })));

      expect(screen.getByRole('link', { name: 'Pagar' })).toHaveAttribute('href', `/groups/${GROUP_ID}/payments`);
    });

    it('does not show "Pagar" when owe.open is zero, even with something to receive', () => {
      renderCard(
        painelGroup(
          overviewOf({
            owe: { total: 100, confirmed: 100, open: 0 },
            receive: { total: 50, confirmed: 0, open: 50 },
            has_open: true
          })
        )
      );

      expect(screen.queryByRole('link', { name: 'Pagar' })).not.toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'Abrir despesas' })).toBeInTheDocument();
    });

    it('describes both links by the group name, so a list of cards is not a list of identical links', () => {
      renderCard(painelGroup(overviewOf({ owe: { total: 100, confirmed: 0, open: 100 } })));

      expect(screen.getByRole('link', { name: 'Abrir despesas' })).toHaveAccessibleDescription('Residencial');
      expect(screen.getByRole('link', { name: 'Pagar' })).toHaveAccessibleDescription('Residencial');
    });

    it('has no details, Pix, proof or debt tree (R9)', () => {
      renderCard();

      expect(screen.queryByText(/Ver detalhes|Ocultar detalhes|Pix|comprovante|Informar pagamento/i)).not.toBeInTheDocument();
    });
  });

  describe('menu ⋮', () => {
    it('is a labeled button that announces a menu and its state', async () => {
      const { user } = renderCard();
      // Guarda o botão antes de abrir: com o menu aberto o MUI esconde o resto da página (`aria-hidden`)
      // e a busca por papel deixa de achá-lo.
      const button = menuButton();

      expect(button).toHaveAttribute('aria-haspopup', 'menu');
      expect(button).toHaveAttribute('aria-expanded', 'false');

      await user.click(button);

      expect(button).toHaveAttribute('aria-expanded', 'true');
      expect(button).toHaveAttribute('aria-controls', screen.getByRole('menu').id);
    });

    it('has Editar and Participantes as links, and Excluir', async () => {
      const { user } = renderCard();

      await user.click(menuButton());

      expect(screen.getByRole('menuitem', { name: 'Editar' })).toHaveAttribute('href', `/groups/${GROUP_ID}/edit`);
      expect(screen.getByRole('menuitem', { name: 'Participantes' })).toHaveAttribute('href', `/groups/${GROUP_ID}/members`);
      expect(screen.getByRole('menuitem', { name: 'Excluir' })).toBeInTheDocument();
    });

    it('Excluir calls onDelete with the group of the card and closes the menu', async () => {
      const group = groupItem({ cycle_snapshots_exists: true });
      const { user, onDelete } = renderCard(painelGroup(overviewOf(), group));

      await user.click(menuButton());
      await user.click(screen.getByRole('menuitem', { name: 'Excluir' }));

      expect(onDelete).toHaveBeenCalledTimes(1);
      expect(onDelete).toHaveBeenCalledWith(group);
      await vi.waitFor(() => expect(screen.queryByRole('menu')).not.toBeInTheDocument());
    });

    it('does not call onDelete just by opening the menu or by choosing Editar', async () => {
      const { user, onDelete } = renderCard();

      await user.click(menuButton());
      await user.click(screen.getByRole('menuitem', { name: 'Editar' }));

      expect(onDelete).not.toHaveBeenCalled();
    });

    it('works by keyboard: Enter opens it, the arrows move, Enter on Excluir deletes', async () => {
      const { user, onDelete } = renderCard();

      menuButton().focus();
      await user.keyboard('{Enter}');
      expect(screen.getByRole('menuitem', { name: 'Editar' })).toHaveFocus();

      await user.keyboard('{ArrowDown}');
      expect(screen.getByRole('menuitem', { name: 'Participantes' })).toHaveFocus();

      await user.keyboard('{ArrowDown}');
      expect(screen.getByRole('menuitem', { name: 'Excluir' })).toHaveFocus();

      await user.keyboard('{Enter}');
      expect(onDelete).toHaveBeenCalledTimes(1);
    });

    it('Esc closes it and gives the focus back to the button', async () => {
      const { user, onDelete } = renderCard();

      await user.click(menuButton());
      await user.keyboard('{Escape}');

      await vi.waitFor(() => expect(screen.queryByRole('menu')).not.toBeInTheDocument());
      expect(menuButton()).toHaveFocus();
      expect(onDelete).not.toHaveBeenCalled();
    });

    it('names the button after the group it belongs to', () => {
      renderCard(painelGroup(overviewOf({ group: { id: 9, name: 'Viagem SP' } }), groupItem({ id: 9, name: 'Viagem SP' })));

      expect(screen.getByRole('button', { name: 'Ações do grupo Viagem SP' })).toBeInTheDocument();
    });
  });
});
