import { describe, expect, it } from 'vitest';
import { accountSettingsNavItems } from './accountSettingsNavItems';

/**
 * Itens do submenu "Configurações", usados pelo menu dentro e fora de um grupo
 * (`GroupSidebar` e `simpleNavItems`). "Meus Grupos" saiu daqui: a lista de grupos é o
 * Painel, que já é o primeiro item do menu (feature 20261214-painel-unificado-meus-grupos, TASK-832).
 */
describe('accountSettingsNavItems', () => {
  it('offers only "Minha Conta" and "Alterar Senha", in this order, each with its page', () => {
    expect(accountSettingsNavItems().map(({ label, to }) => ({ label, to }))).toEqual([
      { label: 'Minha Conta', to: '/profile' },
      { label: 'Alterar Senha', to: '/change-password' }
    ]);
  });

  it('does not point to the old groups page, nor to a group-less duplicate of the Painel', () => {
    const destinations = accountSettingsNavItems().map(item => item.to);

    expect(destinations).not.toContain('/meus-grupos');
    expect(destinations).not.toContain('/painel');
  });

  it('gives every item an icon, so the menu row is never empty', () => {
    for (const item of accountSettingsNavItems()) {
      expect(item.icon).toBeTruthy();
    }
  });
});
