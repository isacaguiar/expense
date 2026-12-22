# Plan — Visão personalizada na tela de Pagamentos

> Traduz `specify.md` em decisão técnica. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261222

**Resumo.** Só frontend, sem rota, campo, migration nem cálculo novo (Constitution §4.1 não é tocada). Reaproveita da feature-mãe (`20261222-visao-financeira-personalizada`) `buildPersonalScope` e `filterSettlementsToScope` (TASK-990) e `usePersonalView` e `PersonalViewToggle` (TASK-991).

## 1. Recorte do painel (R1, R3, R4, R5)

- `PaymentSettlementsPanel` recebe `scope` opcional e `view` por prop. Com `scope` e `view = 'personal'`, aplica `filterSettlementsToScope` **antes** de `splitSettlementsByConfirmation`, para as contagens e a repartição saírem do mesmo conjunto. Sem `scope` (ou Visão do grupo) o comportamento é o de hoje, o que mantém os testes atuais (`.test`, `.responsible`, `.decision`, `.rowLayout`) sem edição.
- Não tocar: `PayableSettlementList`, `ExpenseFilterBar`, a lista de despesas.
- `payForUserIds` (já calculado em `Payments.tsx`, `:116-123`) continua alimentando a ordem e os botões.

## 2. Seletor e vínculo (R6, R7)

- `Payments.tsx` monta `scope = buildPersonalScope(members, currentUserId)` com o `/members` que já lê (`:100-123`), chama `usePersonalView(groupId, scope)` e mostra o `PersonalViewToggle` acima das abas. Mesma chave `localStorage` `expense.summaryView.<groupId>` da Despesas, o que dá R6 sem código extra.
- Sem `scope` (vínculo não carregou): Visão do grupo e seletor desabilitado.

## 3. Estado vazio (R8)

Texto novo "Nenhum acerto seu neste ciclo." só quando a Minha visão zera um ciclo que tinha acertos.

## 4. Testes

`PaymentSettlementsPanel.personalView.test.tsx` novo, por CA-1 a CA-4; `Payments.personalView.test.tsx` para CA-5 (preferência compartilhada, com `localStorage`) e CA-6; regressão: os testes existentes passam sem edição. Verificação: `npx tsc --noEmit` e `vitest` das pastas tocadas.

## 5. Riscos

Ver specify §5. Sem dependência de backend, nem de migration.

## 6. Ordem

`TASK-996` (recorte do painel) → `TASK-997` (seletor e vínculo na tela) → `TASK-998` (fechamento).
