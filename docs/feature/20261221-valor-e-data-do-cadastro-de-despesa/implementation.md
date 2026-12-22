# Implementation — Valor e data do cadastro de despesa

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261221

---

## 1. Desvios do fluxo padrão (se houver)

- **Worktree própria.** A feature roda em `.claude/worktrees/valor-e-data-cadastro`, na branch `feature/20261221-valor-e-data-do-cadastro-de-despesa` (criada com `git worktree add --no-track -b … origin/dev`, base `fb45d63ab2`), porque o checkout principal tem uma pasta não rastreada de outra sessão (`docs/feature/20261218-evolucao-landing-page/`). A branch não tem upstream de propósito: push só com refspec explícito.
- **Aprovações humanas (gate de cada etapa):** a promoção dos itens 197 e 198 juntos, o slug e a worktree foram aprovados por ele em 2026-12-21 ("197 + 198 juntos" e "sim, pode criar a feature com a worktree"). O specify v1.1 (com D1 a D4 nas recomendações), o plan v1.0 e as tasks 932 a 940 foram aprovados por ele em 2026-12-21, um por vez; o aval do Plan veio em "aprovado, siga com as tasks" e o das Tasks em "aprovado, siga com a TASK-932".
- **Ambiente de teste.** O worktree não tem `frontend/node_modules`: criada uma junção (`New-Item -ItemType Junction`) para o `node_modules` do checkout principal, git-ignorada, a ser removida no fim com `[System.IO.Directory]::Delete`. O vitest só sobe o worker sem outra suíte pesada rodando junto (ver a observação da TASK-932).

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-932 | Concluída | 2026-12-21 | Claude | RED: `npx vitest run --maxWorkers=1 src/utils/dates.test.ts` com os 4 testes novos de `today` e sem `today` em `dates.ts`: 4 falhas (`today is not a function`) e 4 passando (os de `formatShortDate` e `formatDayMonth`). Implementação: `today()` em `frontend/src/utils/dates.ts`; cópia apagada de `SpendingExpenseDialog.tsx`, que importa de `../utils/dates` (3 arquivos, +52 −8). GREEN: `npx vitest run --maxWorkers=1 src/utils/dates.test.ts src/components/SpendingExpenseDialog`: 3 arquivos, 22 testes passando. Controle negativo: corpo trocado por `new Date().toISOString().slice(0, 10)`: 2 falhas (22h00 de 17/12: esperado `2026-12-17`, veio `2026-12-18`; 22h30 de 31/12: esperado `2026-12-31`, veio `2027-01-01`) e 6 passando (20h59 e o zero à esquerda inclusos); corpo restaurado (`cmp` idêntico ao backup) e `dates.test.ts` de novo com 8 testes passando. `npx tsc --noEmit`: exit 0. `git grep -nE "const today = \(\): string" -- frontend/src`: só `frontend/src/utils/dates.ts:33`. | Acrescentei um quarto teste (zero à esquerda em mês e dia de um dígito) além dos três do critério, porque a função movida não tinha teste direto. As 3 primeiras execuções do vitest falharam com `Timeout waiting for worker to respond` (60 s), também no checkout principal, então não era a junção: havia um `php artisan test` de outra sessão rodando e a máquina estava com cerca de 1 GB livre; passou depois que ele terminou. |
