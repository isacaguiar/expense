/**
 * Fixtures de `GET /api/groups` para os testes do Painel. Tipadas com `GroupListItem` sem cast:
 * se o contrato mudar, o `tsc` acusa aqui antes de qualquer teste rodar.
 */
import type { GroupListItem } from './group';

/** Um grupo de dois integrantes criado pelo usuário 7, sem fechamentos. */
export function groupListItemFixture(overrides: Partial<GroupListItem> = {}): GroupListItem {
  return {
    id: 3,
    name: 'Residencial',
    description: null,
    create_date: '2026-01-10',
    created_by: 7,
    closing_day: null,
    deleted: false,
    creator: { id: 7, email: 'isac@example.test' },
    members: [
      { id: 7, name: 'Isac', email: 'isac@example.test' },
      { id: 9, name: 'Nádia', email: 'nadia@example.test' },
    ],
    expenses_max_date_payment: null,
    cycle_snapshots_exists: false,
    ...overrides,
  };
}
