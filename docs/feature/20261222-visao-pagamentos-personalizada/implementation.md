# Implementation — Visão personalizada na tela de Pagamentos

> Como as tasks de `tasks.md` viram código. O fluxo é o de `docs/sdd/04-implementation.md`.

Versão: 1.0 · Criado em: 20261222

---

## 2. Log de implementação

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-996 | Concluída | 2026-12-22 | Claude | `npx vitest run src/components/PaymentSettlementsPanel` → 5 arquivos, 40 testes passando (4 novos em `PaymentSettlementsPanel.personalView.test.tsx`; os 36 anteriores sem edição); `npx tsc --noEmit` sem erros | `PaymentSettlementsPanel` ganha `scope` e `view`; o recorte vem antes de `splitSettlementsByConfirmation`. `PayableSettlementList` não foi tocado. Sem `scope` ou na Visão do grupo o painel é o de antes. |
| TASK-997 | Concluída | 2026-12-22 | Claude | `npx vitest run src/pages/Payments` → 9 arquivos, 168 testes passando (4 novos em `Payments.personalView.test.tsx`); `npx tsc --noEmit` sem erros | `Payments.tsx` monta o `scope` com o `members` que já lê, usa `usePersonalView` e mostra o `PersonalViewToggle` acima do painel. **Desvio do critério "testes atuais passam sem edição":** o padrão passou a ser a Minha visão, então os 7 arquivos `Payments.*.test.tsx` ganharam um `beforeEach` que grava `expense.summaryView.1 = 'group'` (nenhuma asserção mudou). Antes da correção, 11 testes falhavam por esse motivo. Não conferido: CA-7 (375 px), fica para a validação local. |
| TASK-998 | Concluída | 2026-12-22 | Claude | `npx vitest run --maxWorkers=2` (suíte cheia do front, sem outra sessão rodando vitest) → 148 arquivos, 2124 testes passando; `npx tsc --noEmit` sem erros; `pr-readiness-checker` sem pendência (31 arquivos, só `frontend/src` e docs das tasks, nada em backend/API/cálculo; commits com ID da task e `Co-Authored-By`; sem credencial real no diff). Validação local em stack isolada (MySQL 3307, backend 8001, Vite 3001, grupo semeado com Ana que paga por Bruno): Pagamentos: Minha visão = 4 acertos (o entre terceiros, R$ 225,00, fica de fora), Visão do grupo = 5; a escolha feita em Despesas vale em Pagamentos e o inverso (mesma chave por grupo); em 375 px sem rolagem horizontal | Mesmo ambiente e mesmo PR da feature da Despesas, por dependerem do mesmo hook e seletor. Arquivamento (ADR-009) só depois do merge. |
