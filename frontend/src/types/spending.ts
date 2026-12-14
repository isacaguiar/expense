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

/** Tipo da despesa, os mesmos valores do grupo: À Vista, Parcelada, Fixa. */
export type SpendingExpenseType = 'IN_CASH' | 'IN_INSTALLMENTS' | 'FIXED';

/**
 * Só no lançamento privado (feature 20261213-meus-gastos-tipo-de-despesa, plan §3): o que o diálogo precisa
 * para editar (a data e o valor **gravados**, não os da ocorrência do mês) e as travas, calculadas no servidor.
 * `total_amount` é o total na Parcelada e o valor mensal na Fixa.
 */
export type SpendingPersonalInfo = {
  /** `AAAA-MM-DD`: a 1ª ocorrência. */
  start_date: string;
  total_amount: number;
  installments: number;
  /** `AAAA-MM-DD`, dia 1º do mês em que a Fixa deixou de valer; `null` enquanto ativa. */
  recurrence_ends_at: string | null;
  /** Falso na Parcelada já iniciada: não se exclui. */
  can_delete: boolean;
  /** Verdadeiro na Parcelada já iniciada: só descrição e categoria mudam. */
  edit_locked: boolean;
};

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
  /**
   * Categoria sugerida pelo criador da despesa (feature 20261211-categoria-sugerida-da-despesa), mesmo quando
   * a pessoa escolheu outra ou deixou em branco; `null` sem sugerida e no lançamento privado. A tela só a
   * usa para oferecer "Voltar à sugerida".
   */
  suggested_category: SpendingCategoryKey | null;
  suggested_category_label: string | null;
  origin: SpendingOrigin;
  installment: SpendingInstallment | null;
  /** `null` só quando o servidor não reconhece o tipo (linha antiga de histórico selado). */
  expense_type: SpendingExpenseType | null;
  /** "À Vista", "Parcelada" ou "Fixa", já pronto; `null` com `expense_type` nulo. */
  expense_type_label: string | null;
  /** Só em `personal`; `null` na cota de grupo. */
  personal: SpendingPersonalInfo | null;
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
  /** Na Parcelada é o **total**; na Fixa, o valor mensal. */
  amount: number;
  category: SpendingCategoryKey | null;
  /** Ausente vale À Vista (o servidor também assume). */
  expense_type?: SpendingExpenseType;
  /** Só na Parcelada: 2 a 120. */
  installments?: number;
};

/**
 * O que a pessoa manda ao classificar uma despesa do grupo: uma categoria; `'none'` para deixar em branco de
 * propósito (vence a sugerida); `null` para voltar à sugerida (apaga a escolha). Plan §4 e §6 da feature
 * 20261211-categoria-sugerida-da-despesa.
 */
export type ClassificationChoice = SpendingCategoryKey | 'none' | null;

/** Resposta de `PUT /api/me/spending/classifications/{expenseId}`: a categoria efetiva depois da troca. */
export type ClassificationResult = {
  expense_id: number;
  category: SpendingCategoryKey | null;
  category_label: string;
};
