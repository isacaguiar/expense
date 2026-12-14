import type { MySpending, SpendingItem } from './spending';

/** Cota de grupo: R$ 100,00 da despesa "Mercado" do grupo Casa, sem categoria. */
export function sharedItemFixture(overrides: Partial<SpendingItem> = {}): SpendingItem {
  return {
    key: 's:10:2026-12-03',
    kind: 'shared',
    expense_id: 10,
    personal_id: null,
    description: 'Mercado',
    date: '2026-12-03',
    amount: 100,
    category: null,
    category_label: 'Categoria não informada',
    suggested_category: null,
    suggested_category_label: null,
    origin: { type: 'group', group_id: 1, name: 'Casa' },
    installment: null,
    expense_type: 'IN_CASH',
    expense_type_label: 'À Vista',
    personal: null,
    ...overrides
  };
}

/** Lançamento privado: R$ 50,00 de "Padaria", em Alimentação. */
export function personalItemFixture(overrides: Partial<SpendingItem> = {}): SpendingItem {
  return {
    key: 'p:7',
    kind: 'personal',
    expense_id: null,
    personal_id: 7,
    description: 'Padaria',
    date: '2026-12-05',
    amount: 50,
    category: 'food',
    category_label: 'Alimentação',
    suggested_category: null,
    suggested_category_label: null,
    origin: { type: 'personal', group_id: null, name: 'Pessoal' },
    installment: null,
    expense_type: 'IN_CASH',
    expense_type_label: 'À Vista',
    personal: {
      start_date: '2026-12-05',
      total_amount: 50,
      installments: 1,
      recurrence_ends_at: null,
      can_delete: true,
      edit_locked: false
    },
    ...overrides
  };
}

/** O mês do CA-01: R$ 100 + R$ 50 = R$ 150, com subtotais e origens coerentes com os itens. */
export function mySpendingFixture(overrides: Partial<MySpending> = {}): MySpending {
  return {
    month: '2026-12',
    categories: [
      { key: 'food', label: 'Alimentação' },
      { key: 'housing', label: 'Moradia' },
      { key: 'transport', label: 'Transporte' },
      { key: 'health', label: 'Saúde' },
      { key: 'leisure', label: 'Lazer' },
      { key: 'other', label: 'Outros' }
    ],
    total: 150,
    by_category: [
      { category: 'food', label: 'Alimentação', total: 50 },
      { category: 'none', label: 'Categoria não informada', total: 100 }
    ],
    items: [personalItemFixture(), sharedItemFixture()],
    page: 1,
    per_page: 50,
    total_items: 2,
    origins: [
      { type: 'personal', group_id: null, name: 'Pessoal' },
      { type: 'group', group_id: 1, name: 'Casa' }
    ],
    ...overrides
  };
}
