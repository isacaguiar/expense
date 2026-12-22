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
