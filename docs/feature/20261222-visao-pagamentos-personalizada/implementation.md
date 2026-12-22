# Implementation — Visão personalizada na tela de Pagamentos

> Como as tasks de `tasks.md` viram código. O fluxo é o de `docs/sdd/04-implementation.md`.

Versão: 1.0 · Criado em: 20261222

---

## 2. Log de implementação

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-996 | Concluída | 2026-12-22 | Claude | `npx vitest run src/components/PaymentSettlementsPanel` → 5 arquivos, 40 testes passando (4 novos em `PaymentSettlementsPanel.personalView.test.tsx`; os 36 anteriores sem edição); `npx tsc --noEmit` sem erros | `PaymentSettlementsPanel` ganha `scope` e `view`; o recorte vem antes de `splitSettlementsByConfirmation`. `PayableSettlementList` não foi tocado. Sem `scope` ou na Visão do grupo o painel é o de antes. |
| TASK-997 | Concluída | 2026-12-22 | Claude | `npx vitest run src/pages/Payments` → 9 arquivos, 168 testes passando (4 novos em `Payments.personalView.test.tsx`); `npx tsc --noEmit` sem erros | `Payments.tsx` monta o `scope` com o `members` que já lê, usa `usePersonalView` e mostra o `PersonalViewToggle` acima do painel. **Desvio do critério "testes atuais passam sem edição":** o padrão passou a ser a Minha visão, então os 7 arquivos `Payments.*.test.tsx` ganharam um `beforeEach` que grava `expense.summaryView.1 = 'group'` (nenhuma asserção mudou). Antes da correção, 11 testes falhavam por esse motivo. Não conferido: CA-7 (375 px), fica para a validação local. |
