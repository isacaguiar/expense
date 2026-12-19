# Implementation — Home e Despesas numa página só

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261218

---

## 1. Desvios do fluxo padrão (se houver)

<Deixe vazio/apague esta seção se a feature segue `04-implementation.md` sem exceção.>

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-907 | Concluída | 20261218 | Claude | `npx vitest run src/hooks/usePersistedFlag.test.tsx`: RED executado (`Failed to resolve import "./usePersistedFlag"`, módulo inexistente); depois 6 passed. `npx tsc --noEmit`: limpo. Mutação (3): não gravar no `setItem` → 1 falha; ler sem `try/catch` → 1 falha; não ler na montagem → 3 falhas; restaurado → 6 passed. | Hook em `frontend/src/hooks/usePersistedFlag.ts`; grava `'1'`/`'0'` (o plan dizia só `'1'`): `'0'` permite o valor inicial verdadeiro ser desligado e lembrado. Ainda sem uso na tela (entra na TASK-911). |
| TASK-908 | Concluída | 20261218 | Claude | `npx vitest run src/components/CycleTotalsCards.test.tsx`: RED executado (1 falhou, o período aparecia com `showCycleRange={false}`); depois 9 passed. `ClosingReportPanel.test.tsx` junto: 42 passed (2 arquivos), sem mudança nele. `npx tsc --noEmit`: limpo. Mutação: ignorar a prop (`{true && ...}`) → 1 falha; restaurado → 9 passed. | Prop opcional `showCycleRange` (padrão `true`) em `CycleTotalsCards.tsx`; quem não a passa (Relatório de Fechamento) não muda. |
| TASK-909 | Concluída | 20261218 | Claude | `npx vitest run src/pages/ExpenseManager.test.tsx -t "selo de status"`: RED executado (5 falhas: o selo não existia; os 2 casos de "não aparece" passavam por vacuidade e ganharam um 3º caso com resumo antigo em memória). Depois 121 passed no arquivo todo. `npx tsc --noEmit`: limpo. Mutação (3): selo com status fixo → 3 falhas; sem a guarda de carregando/erro → 1 falha; selo nunca renderizado → 6 falhas; restaurado → 121 passed. | Selo (`cycleStatusChip`, centralizado) entre o aviso de ciclo e o bloco de listagem, só com `!loading && !error && summary`; ordem no DOM conferida (depois do seletor, antes da busca). Sem extrair componente compartilhado (plan §1). |
| TASK-910 | Concluída | 20261218 | Claude | `npx vitest run src/pages/ExpenseManager.test.tsx -t "cartões de totais"`: RED executado (5 falhas: cartões inexistentes). Depois 128 passed no arquivo. `npx tsc --noEmit`: limpo. Mutação (3): totais calculados sobre `filters.filteredExpenses` → 2 falhas (R2 e valores); `showCycleRange` ligado → 1 falha; sem a guarda `!loading && !error` → passava, então acrescentei o caso do ciclo vizinho carregando e passou a dar 1 falha; restaurado → 128 passed. | `CycleTotalsCards totals={summary.totals} showCycleRange={false}` entre o selo e o bloco de listagem. R2 testado com busca e com cada filtro (Fixas, Pendentes, Pagas); credor/devedores não testados à parte: usam o mesmo `filteredExpenses`, que não entra no cálculo. A cópia de trabalho é CRLF (autocrlf) e o blob LF; scripts de edição normalizam. |
| TASK-911 | Concluída | 20261218 | Claude | `npx vitest run src/pages/ExpenseManager.test.tsx -t "ocultar e mostrar"`: RED executado (5 falhas: botão inexistente). Depois 134 passed no arquivo. `npx tsc --noEmit`: limpo. Mutação (4): hook trocado por `useState` (não lê nem grava) → 3 falhas; `aria-expanded` fixo → 1; cartões sempre visíveis → 4; `aria-controls` errado → 1; restaurado → 134 passed. | Botão ao lado do selo (`Ocultar totais`/`Mostrar totais`, `aria-expanded`, `aria-controls` do bloco); o bloco (`useId`) fica sempre no DOM e só os cartões saem, então o `aria-controls` nunca aponta para o vazio. Chave `expense.despesas.totalsHidden`. Teste do armazenamento bloqueado lança só para essa chave, para não derrubar a leitura do token. |
