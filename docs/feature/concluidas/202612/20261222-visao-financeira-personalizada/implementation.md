# Implementation — Visão financeira personalizada

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261222

---

## 1. Desvios do fluxo padrão (se houver)

<Deixe vazio/apague esta seção se a feature segue `04-implementation.md` sem exceção.>

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-990 | Concluída | 2026-12-22 | Claude | `npx vitest run src/utils/personalScope.test.ts` → 1 arquivo, 16 testes passando; `npx tsc --noEmit` sem erros | `utils/personalScope.ts` novo, sem tela alterada. `isSettlementPending` trata `awaiting_acceptance` como pendente, mesmo com `confirmedAt` preenchido. |
| TASK-991 | Concluída | 2026-12-22 | Claude | `npx vitest run src/components/SummarySidePanel src/hooks/useGroupMembers` → 3 arquivos, 25 testes; `src/pages/ExpenseManager` + `ClosingReportPanel` → 2 arquivos, 169 testes; `src/pages/Payments.test.tsx` → 82 testes (sem edição); `npx tsc --noEmit` sem erros | Novos: `hooks/useGroupMembers.ts`, `hooks/usePersonalView.ts`, `components/PersonalViewToggle.tsx`. `SummarySidePanel` ganha `scope` e `groupId`; sem `scope` (Relatório de Fechamento) nada muda. Payments não foi refeita sobre o hook de membros (plan §1: opcional). Nos testes do ExpenseManager o `GET /members` não é mockado e cai na Visão do grupo, que é o comportamento de antes. |
| TASK-992 | Concluída | 2026-12-22 | Claude | `npx vitest run src/components/MyPayableCard src/components/SummarySidePanel` → 3 arquivos, 28 testes; `src/pages/ExpenseManager` + `ClosingReportPanel` → 2 arquivos, 169 testes (a 1ª execução foi cortada pelo limite de 118 s, a 2ª, sem limite, passou); `npx tsc --noEmit` sem erros | `components/MyPayableCard.tsx` novo, montado em `SummarySidePanel` só na Minha visão. Valor e linhas saem de `pendingByPerson`. Não conferido ainda: CA-13 (375 px), fica para a validação local. |
| TASK-993 | Concluída | 2026-12-22 | Claude | `npx vitest run src/components/CycleTotalsCards src/components/ClosingReportPanel src/pages/ExpenseManager` → 3 arquivos, 179 testes passando; `npx tsc --noEmit` sem erros | Só o rótulo mudou, em `CycleTotalsCards.tsx` (vale também no Relatório de Fechamento); os valores dos três cartões não mudam. Textos atualizados em `CycleTotalsCards.test`, `ClosingReportPanel.test` e `ExpenseManager.test`. |
| TASK-994 | Concluída | 2026-12-22 | Claude | `npx vitest run src/pages/ExpenseManager src/components/MyPayableCard src/components/SummarySidePanel src/components/ClosingReportPanel` → 6 arquivos, 199 testes passando (inclui `ExpenseManager.personalView.test.tsx`, 2 novos); `npx tsc --noEmit` sem erros | Botão "Ver na lista" no `MyPayableCard` (desvio do plan §5: botão próprio, e não o valor clicável, por acessibilidade) aplica `setDebtorKeys` e `setStatusFilter('pending')`; chip "Filtro do meu total a pagar · Desfazer" em `ExpenseManager`, que some se os filtros forem mexidos. Totais e painel não reagem (CA-6). |
| TASK-995 | Concluída | 2026-12-22 | Claude | `npx vitest run --maxWorkers=2` (suíte cheia do front, sem outra sessão rodando vitest) → 148 arquivos, 2124 testes passando; `npx tsc --noEmit` sem erros; `pr-readiness-checker` sem pendência (31 arquivos, só `frontend/src` e docs das tasks, nada em backend/API/cálculo; commits com ID da task e `Co-Authored-By`; sem credencial real no diff). Validação local em stack isolada (MySQL 3307, backend 8001, Vite 3001, grupo semeado com Ana que paga por Bruno): Despesas: "Meu total a pagar" R$ 410,00 (35 + 375, as linhas do detalhe somam o total); "Ver na lista" tirou da lista a despesa só de terceiros e o chip desfez; os três cartões e o "Meu total" não mudaram com o filtro (R$ 1.400,00 / 0,00 / 1.400,00); Visão do grupo esconde o "Meu total"; em 375 px, com o detalhe expandido, sem rolagem horizontal (medido em iframe de 375 px) | Validação feita por mim a pedido dele, no Chrome dele; gate humano restante: merge em `dev`. Stack desmontada (contêiner, `.env.testing`, cópia do `vendor` e junção do `node_modules` removidos). Arquivamento (ADR-009) só depois do merge. |
