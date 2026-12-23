# Plan — Resumo financeiro unificado e "Minha parte" na tela de Despesas

> Traduz [specify.md](specify.md) em decisão técnica. Referência visual aprovada: [maquete.html](maquete.html). Toda task em [tasks.md](tasks.md) aponta para uma seção daqui.
>
> **Para agentes:** usar superpowers:subagent-driven-development ou superpowers:executing-plans, task a task. Cada task começa pelo teste que falha.

Versão: 1.0 · Criado em: 20261223

**Objetivo:** card "Resumo financeiro" compacto e recolhível, composição do a pagar, filtro "Responsabilidade", coluna "Minha parte" e filtros em listas suspensas.

**Arquitetura:** só `frontend/`. Funções puras novas calculam o que é do usuário a partir do `summary`; um card novo substitui os três cartões de totais e o painel lateral; a visão (`usePersonalView`) passa a viver na página, porque card, filtro e tabela dependem dela.

**Stack:** React 18, TypeScript estrito, MUI 7, Vitest + Testing Library. Nenhuma dependência nova.

## 0. Restrições globais

- A API não muda. O cliente não divide `value`; usa `valuePerPerson`. Soma de dinheiro em centavos inteiros.
- Textos da interface: "Você paga por essa pessoa", "Quem você paga". Nunca "dependente".
- `CycleTotalsCards`, `SettlementList` e o Relatório de Fechamento ficam como estão.
- Sem `any`. Tema de Despesas (`DespesasThemeScope`).
- Branch `feature/20261223-despesas-resumo-e-minha-parte`, criada da `dev` **depois** de `feature/20261223-correcoes-auth-e-despesas` integrada (as duas tocam `ExpenseManager`). Um PR contra `dev`.
- Comandos, em `frontend/`: `npx vitest run <arquivo>` e `npx tsc --noEmit`. A suíte inteira só com nenhum outro vitest rodando na máquina (já causou timeouts).

## Foco de revisão

1. Ciclo selado antigo sem `participantDetails`: coluna mostra "—" e o filtro "Responsabilidade" não aparece (TASK-1023).
2. `GET /members` falha ou demora: Visão do grupo, sem "Minha parte", seletor desabilitado (TASK-1022).
3. Filtro "Quem você paga" ativo e troca para Visão do grupo: a lista volta inteira (TASK-1023).
4. R$ 100 entre 3, duas pessoas no recorte: R$ 66,66, sem resíduo de ponto flutuante (TASK-1018).
5. Usuário sem linha em `balances`: o saldo mostra só o título, sem quebrar (TASK-1021).

## 1. Cálculos de apresentação (specify R3, R11, R14, R16)

Criar `frontend/src/utils/myShare.ts` (teste `myShare.test.ts`). Fica fora de `expenseFilters.ts` porque só a Despesas usa.

```ts
export type ResponsibilityFilter = 'all' | 'mine' | 'others';

// Acertos não pendentes (`isSettlementPending`) cujo devedor está em `scope.ids`.
export function paidCentsInScope(settlements: readonly SummarySettlement[], scope: PersonalScope): number;

// 'all' = scope.ids; 'mine' = [viewerId]; 'others' = scope.payingForIds.
export function idsForResponsibility(scope: PersonalScope, viewerId: number, filter: ResponsibilityFilter): number[];

// valuePerPerson (em centavos) × pessoas de `ids` no rateio; null sem ninguém ou sem participantDetails.
export function shareCents(expense: SummaryExpense, ids: readonly number[]): number | null;

// 'all' devolve a lista igual; os outros mantêm quem tem shareCents !== null.
export function filterByResponsibility(
  expenses: SummaryExpense[], scope: PersonalScope, viewerId: number, filter: ResponsibilityFilter
): SummaryExpense[];
```

Testes:
- `soma só os acertos confirmados e aceitos do conjunto`: acertos de 500→501 R$ 40 (`confirmedAt`), 503→501 R$ 10 (`awaiting_acceptance`), 504→501 R$ 40 (confirmado, fora do conjunto), conjunto [500, 503] → `4000`.
- `R$ 600 entre 4`: `valuePerPerson: 150`; `[500]` → `15000`; `[500, 503]` com os dois no rateio → `30000`.
- `R$ 100 entre 3`: `valuePerPerson: 33.33`, duas pessoas → `6666`.
- `ninguém no rateio` → `null`; `sem participantDetails` → `null`.
- `filterByResponsibility`: `'mine'` e `'others'` devolvem só as despesas com essas pessoas; `'all'` devolve todas, inclusive as sem ninguém do conjunto.

## 2. Filtros em listas suspensas (specify R12, R12a)

Em `components/ExpenseFilterBar.tsx`:

```ts
type ExpenseFilterBarProps = {
  filters: ExpenseFilterControls;
  // Ausente = sem o campo "Responsabilidade" (Pagamentos, Visão do grupo).
  responsibility?: { value: ResponsibilityFilter; onChange: (value: ResponsibilityFilter) => void };
};
```

- Tipo, Status e Responsabilidade viram `TextField select size="small"` com `label`. Valores internos de Tipo e Status não mudam; o rótulo de `all` é "Todos". Responsabilidade: "Todas", "Minhas", "Quem você paga".
- Grade: `gridTemplateColumns: { xs: '1fr 1fr', sm: 'repeat(3, minmax(0, 1fr))' }`; a busca usa `gridColumn: { xs: '1 / -1', sm: 'auto' }`; os campos perdem a largura fixa.

Nos testes de `Payments` e `ExpenseManager`, o auxiliar `group(...)` dá lugar a:

```ts
const choose = async (user: UserEvent, field: 'Tipo' | 'Status', option: string) => {
  await user.click(screen.getByRole('combobox', { name: field }));
  await user.click(screen.getByRole('option', { name: option }));
};
```

As asserções sobre a lista filtrada não mudam (CA-8).

## 3. Composição do a pagar (specify R6, R7, R19)

Criar `components/PayableBreakdown.tsx`, que sucede o miolo de `MyPayableCard`:

```ts
type PayableBreakdownProps = {
  settlements: SummarySettlement[]; balances: SummaryBalance[];
  scope: PersonalScope; viewerId: number; onShowExpenses: () => void;
};
```

- Linhas e total saem de `pendingByPerson`. Barra com `aria-hidden`, um segmento por linha com `cents > 0`, `flexGrow` = centavos, cores do tema.
- Textos: "Acertos pendentes · inclui quem você paga" (sem o "inclui" quando `payingForIds` está vazio), `"Meu pago" soma os acertos já confirmados.`, "Você", "Você paga por essa pessoa", "Total", "Ver na lista".

Testes (partem dos de `MyPayableCard.test.tsx`): `210 + 90 + 50 = 350 e três linhas`; `acerto quitado sai do total`; `quem deve zero aparece com R$ 0,00 e sem segmento na barra`; `os textos dizem "Você paga por essa pessoa" e não "Paga por você"`; `"Ver na lista" chama onShowExpenses`.

## 4. Card "Resumo financeiro" (specify R1, R1a, R2, R4, R5, R7, R8)

Criar `components/FinancialSummaryCard.tsx`:

```ts
type FinancialSummaryCardProps = {
  totals: SummaryTotals; balances: SummaryBalance[]; settlements: SummarySettlement[];
  cycleStatus: CycleStatus; currentUserId: number | null; scope: PersonalScope | null;
  view: PersonalView; onViewChange: (view: PersonalView) => void; isViewAvailable: boolean;
  collapsed: boolean; onToggleCollapsed: () => void; onShowMyPayable: () => void;
};
```

- **Cabeçalho:** "Resumo financeiro", `PersonalViewToggle` com a prop nova `compact?: boolean` (sem `fullWidth` e sem a legenda; Pagamentos não muda), selo "Prévia" (`open`/`future`) ou "Definitivo", botão de seta com `aria-label` "Recolher resumo" / "Mostrar resumo" e `aria-expanded`.
- **Faixa** (`xs`: 2 colunas; `sm`+: 4): rótulos e valores abaixo. Valores sem quebra de linha.

| Célula | Minha visão | Visão do grupo |
|---|---|---|
| 1 | "Total do grupo" · `totals.total` | igual |
| 2 | "Meu pago" · `paidCentsInScope` | "Pago pelo grupo" · `totals.paid` |
| 3 (botão só na Minha visão com total > 0) | "Meu a pagar" · soma de `pendingByPerson` | "A pagar pelo grupo" · `totals.pending` |
| 4 (botão) | "Meu saldo · a receber" ou "· a pagar" | "Saldos · o seu, a receber" ou "· o seu, a pagar" |

- **Saldo:** é o `balances` do usuário: `+ R$ x` (verde), `− R$ x` (vermelho), `R$ 0,00` sem sufixo. Sem linha do usuário, só o título.
- **Total zero na Minha visão:** a célula 3 não é botão e mostra "Você não tem valores a pagar neste ciclo."
- **Painéis:** abaixo da faixa, fechados no início, independentes, com `aria-expanded`/`aria-controls`. Trocar de visão fecha a composição; recolher fecha os dois.
- **Painel do saldo:** o conteúdo de `SummarySidePanel` (abas "Saldo" e "À pagar", `sortBalancesForViewer`, recorte na Minha visão, as duas mensagens vazias atuais).
- **Recolhido:** "A pagar" (ou "A pagar pelo grupo") e "Saldo" numa linha, junto do seletor.

Testes (`FinancialSummaryCard.test.tsx`, herdando os de `SummarySidePanel*.test.tsx`): valores das quatro células nas duas visões; CA-2 (aceitar um acerto de R$ 90 tira do a pagar e soma no pago); `recolhido mostra só a pagar e saldo`; `composição e saldo abrem por teclado`; `usuário sem saldo mostra só o título`; recorte dos saldos e acertos na Minha visão; abas e mensagens vazias.

## 5. Ligação na página (specify R1, R1a, R6, R8, R9)

Em `pages/ExpenseManager.tsx`:

- `usePersonalView(groupId, personalScope)` passa a ser chamado aqui. `isMine = personalScope != null && currentUserId != null && view === 'mine'`.
- Sai `CycleTotalsCards`, `SummarySidePanel`, o botão "Ocultar totais" e o `Grid` de duas colunas; entra o card acima dos filtros. `collapsed` vem de `usePersistedFlag(TOTALS_HIDDEN_KEY, false)`.
- `showMyPayable` deixa de chamar `setStatusFilter`; `undoMyPayable` idem; `myPayableActive = myPayableShortcut && filters.selectedDebtors.length > 0`.
- Apagar `SummarySidePanel.tsx`, `MyPayableCard.tsx` e os três testes deles; ajustar o comentário de `ClosingReportPanel.tsx` que cita o painel.
- Teste novo: `sem os membros, fica na Visão do grupo, sem "Minha parte" e com o seletor desabilitado`.

Testes: os de totais em `ExpenseManager.test.tsx` (hoje por volta de "mostra Total, Pago e A pagar" e da chave `totalsHidden`) passam aos rótulos novos, sem "% do total" (specify C1) e com "Recolher resumo" no lugar de "Ocultar totais"; o de `ExpenseManager.personalView.test.tsx` passa a esperar `Internet` (quitada) **visível** depois de "Ver na lista" (CA-9); `filtrar não altera o card` (CA-6).

## 6. "Minha parte" e filtro na página (specify R10–R18)

Em `pages/ExpenseManager.tsx`:

- Estado `responsibility`. Disponível quando `isMine && payingForIds.length > 0 && expenses.every(e => e.participantDetails)`; fora disso o valor efetivo é `'all'` e a barra não recebe a prop.
- `visibleExpenses = filterByResponsibility(filters.filteredExpenses, …)`; é ela que alimenta tabela, cartões e a mensagem de filtro vazio.
- Na Minha visão, "Valor" vira "Valor total" e, ao lado, "Minha parte" (ou "Parte de quem você paga" com `'others'`), com `shareCents(exp, idsForResponsibility(…))` ou "—". Cartões (`compact`): as duas em linhas próprias.

Testes: CA-4 (R$ 300 em "Todas", R$ 150 em "Minhas"); CA-5; título da coluna com "Quem você paga"; Visão do grupo com só "Valor"; trocar de visão com filtro ativo devolve a lista inteira; snapshot sem `participantDetails` mostra "—" sem o filtro; cartões abaixo de `sm`.

## 7. Ordem de execução

1018 (funções) → 1019 (barra) → 1020 (composição) → 1021 (card) → 1022 (ligação) → 1023 (tabela e filtro) → 1024 (conferência e docs). A 1019 não depende da 1018 além do tipo `ResponsibilityFilter`.
