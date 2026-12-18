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
