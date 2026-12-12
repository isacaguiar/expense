/**
 * Tipos de "Meus gastos": `GET /api/me/spending` (`SpendingController` → `PersonalSpendingService`), os
 * lançamentos privados (`POST/PUT/DELETE /api/me/personal-expenses`, `PersonalExpenseController`) e a
 * classificação (`PUT /api/me/spending/classifications/{expenseId}`, `ExpenseClassificationController`).
 * Contrato em snake_case, igual para o web e o app Flutter. Valores em reais, já calculados no servidor:
 * o cliente só exibe e manda de volta o que recebeu.
 *
 * docs/feature/20261206-controle-de-gastos-pessoais/plan.md §1.1 e §3.2
 */

/** Chave de uma categoria da lista fixa do servidor. */
export type SpendingCategoryKey = 'food' | 'housing' | 'transport' | 'health' | 'leisure' | 'other';

/** Subtotal sem categoria: só aparece em `by_category`, nunca é escolha do usuário. */
export type SpendingCategoryFilter = SpendingCategoryKey | 'none';

export type SpendingCategoryOption = { key: SpendingCategoryKey; label: string };

/** De onde vem o item: um grupo (cota do usuário) ou o lançamento privado dele. */
export type SpendingOrigin =
  | { type: 'personal'; group_id: null; name: string }
  | { type: 'group'; group_id: number; name: string };

export type SpendingInstallment = { number: number; total: number };

export type SpendingItem = {
  /** `s:{despesa}:{data}` para cota de grupo, `p:{id}` para lançamento privado. Único na lista. */
  key: string;
  kind: 'shared' | 'personal';
  /** Só em `shared`: o id da despesa do grupo, usado na classificação. */
  expense_id: number | null;
  /** Só em `personal`: o id do lançamento, usado em editar e excluir. */
  personal_id: number | null;
  description: string;
  /** `AAAA-MM-DD`. */
  date: string;
  amount: number;
  category: SpendingCategoryKey | null;
  /** Rótulo pronto: "Categoria não informada" quando `category` é nula. */
  category_label: string;
  origin: SpendingOrigin;
  installment: SpendingInstallment | null;
};

export type SpendingCategoryTotal = {
  category: SpendingCategoryFilter;
  label: string;
  total: number;
};

/** Uma página da resposta de `GET /api/me/spending`. Total e subtotais cobrem todas as páginas. */
export type MySpending = {
  /** `AAAA-MM`. */
  month: string;
  categories: SpendingCategoryOption[];
  total: number;
  by_category: SpendingCategoryTotal[];
  items: SpendingItem[];
  page: number;
  per_page: number;
  total_items: number;
  /** Origens do mês, para o seletor: não encolhem quando se filtra. */
  origins: SpendingOrigin[];
};

/** O que a tela filtra. `origin`: `personal` ou `group:{id}`; ausente = todas. */
export type SpendingQuery = {
  month: string;
  origin?: string;
  category?: SpendingCategoryFilter;
};

/** Corpo de criar e editar um lançamento privado. */
export type PersonalExpenseInput = {
  description: string;
  /** `AAAA-MM-DD`. */
  date: string;
  amount: number;
  category: SpendingCategoryKey | null;
};

/** Resposta de `PUT /api/me/spending/classifications/{expenseId}`. */
export type ClassificationResult = {
  expense_id: number;
  category: SpendingCategoryKey | null;
  category_label: string;
};
