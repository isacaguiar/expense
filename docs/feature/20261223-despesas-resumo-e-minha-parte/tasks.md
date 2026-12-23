# Tasks — Resumo financeiro unificado e "Minha parte" na tela de Despesas

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md`.

Versão: 1.0 · Criado em: 20261223

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-1018 | Criar as funções de "minha parte", pago do conjunto e filtro de responsabilidade | frontend | plan.md §1 | nenhum | Concluída |
| TASK-1019 | Trocar os botões de Tipo e Status por listas suspensas em grade, em Despesas e Pagamentos | frontend | plan.md §2 | nenhum | Concluída |
| TASK-1020 | Criar a composição do "a pagar" com barra e texto corrigido | frontend | plan.md §3 | nenhum | Concluída |
| TASK-1021 | Criar o card "Resumo financeiro" compacto e recolhível | frontend | plan.md §4 | nenhum | Concluída |
| TASK-1022 | Colocar o card na Despesas no lugar dos cartões e do painel lateral | frontend | plan.md §5 | nenhum | Concluída |
| TASK-1023 | Acrescentar a coluna "Minha parte" e o filtro "Responsabilidade" | frontend | plan.md §6 | nenhum | Concluída |
| TASK-1024 | Conferir no navegador e registrar a convenção em `05-context-frontend.md` | doc | plan.md §0 | antes do merge | Concluída |

Todo "verde" abaixo significa `npx vitest run` nos arquivos citados e `npx tsc --noEmit` sem erro. Cada task termina num commit.

## Critérios de aceite

- **TASK-1018**: `myShare.test.ts` verde com os casos do plan §1; vistos falhar antes da implementação.
- **TASK-1019**: `ExpenseManager.test.tsx` e `Payments.test.tsx` verdes com `choose(...)`, sem mudar asserção sobre a lista filtrada; nenhuma ocorrência de `ToggleButton` em `ExpenseFilterBar.tsx`.
- **TASK-1020**: `PayableBreakdown.test.tsx` verde; `rg "Paga por você|paga por você" frontend/src/components/PayableBreakdown.tsx` sem resultado.
- **TASK-1021**: `FinancialSummaryCard.test.tsx` verde; `Payments.personalView.test.tsx` segue verde (o seletor não muda lá).
- **TASK-1022**: `ExpenseManager*.test.tsx` e `ClosingReportPanel.test.tsx` verdes; item 2 do "Foco de revisão" coberto; `rg "SummarySidePanel|MyPayableCard" frontend/src` sem resultado.
- **TASK-1023**: CA-4 e CA-5 do specify cobertos por teste; itens 1 e 3 do "Foco de revisão" (plan) cobertos por teste.
- **TASK-1024**: `npm test` e `npm run build` verdes; conferido no navegador, com dados locais, em 1280 px e 375 px (sem rolagem horizontal, painéis por teclado), contra a `maquete.html`; bullet novo em `05-context-frontend.md` sobre o card e o recorte; log no `implementation.md` com comando e resultado.
