# Implementation — Meus gastos: extrato por dia e visão por categoria

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261211

---

## 1. Desvios do fluxo padrão (se houver)

Nenhum até aqui. Execução uma task por vez, com parada depois de cada uma, no modo nativo, na branch `feature/20261211-meus-gastos-extrato-e-por-categoria`; um PR único contra `dev` no fim.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-728 | Concluída | 2026-12-11 | Claude | `APP_DEBUG=true php artisan test --filter 'Spending|Classification|PersonalExpense'` → `114 passed (738 assertions)`; os 6 arquivos diretos (`SpendingCategoryTest`, `SpendingControllerTest`, `ExpenseClassificationControllerTest`, `PersonalExpenseControllerTest`, `PersonalSpendingServiceViewTest`, `MySpendingJourneyTest`) → `59 passed (563 assertions)`. `./vendor/bin/pint --test` → PASS 322 arquivos. `grep -rn "Sem categoria" backend/app backend/tests` → 0 ocorrências. Mutante (voltar `label()` ao texto antigo) → `4 failed, 41 passed` nos 4 arquivos que afirmam o texto; restaurado. | `SpendingCategory::label()` (`SpendingCategory.php:69`) passa a devolver "Categoria não informada" para `null` e chave desconhecida; muda `category_label` e o `label` de `none` em `by_category`, sem tocar em chave, campo ou formato. Comentários de `SpendingCategory.php` e `PersonalSpendingService.php` e 6 arquivos de teste acompanham (15 linhas). O frontend ainda mostra o texto antigo até a TASK-729: só na branch, o PR é único. Ambiente: o contêiner `mysql-expense-test` (3307) foi recriado e o `backend/.env.testing` regerado (ignorado pelo git), porque a stack anterior tinha sido desmontada; limpar no fim. |
| TASK-729 | Concluída | 2026-12-11 | Claude | `npx tsc --noEmit` → exit 0; `npx vitest run src/pages/MySpending src/components/SpendingExpenseDialog src/hooks/useSpendingActions src/hooks/useMySpending src/types --maxWorkers=2` → `5 files, 53 passed`; depois do teste novo, `src/pages/MySpending.test.tsx` → `32 passed`. `grep -rn "Sem categoria" frontend/src` → 0 ocorrências. Mutantes: voltar o texto do filtro (`value="none"`) → falha 1 teste (`filters by category, including…`); voltar o texto do diálogo → **sobreviveu** (34 passed), então escrevi o teste `offers "Categoria não informada" in the dialog and sends category null…` e o mutante passou a falhar 1 teste; ambos restaurados. | Textos fixos de `MySpending.tsx` (opção da linha e do filtro) e `SpendingExpenseDialog.tsx`, comentário de `types/spending.ts`, fixtures e testes (19 ocorrências em 7 arquivos) trocados. `value=""` da linha e do diálogo segue mandando `category: null` e `value="none"` do filtro segue gravando `categoria=none`. O campo fechado do diálogo continua em branco quando não há categoria (sem `displayEmpty`, como na feature 170): só a opção da lista mostra o texto novo; não mudei isso. Nenhuma API muda. |
| TASK-730 | Concluída | 2026-12-11 | Claude | `npx tsc --noEmit` → exit 0; `npx vitest run src/utils/spendingMonth.test.ts --maxWorkers=2` → `7 passed`. 2 mutantes: aceitar `'dia'` como `'categoria'` → falha 1 teste; aceitar qualquer valor que comece com `categ` → **sobreviveu** na primeira versão do teste, então acrescentei `'categoria '`, `'categorias'` e `'categ'` aos valores inválidos e ele passou a falhar 1 teste; ambos restaurados. | `viewOrDefault(value)` e o tipo `SpendingView` (`'dia' \| 'categoria'`) em `frontend/src/utils/spendingMonth.ts`, ao lado de `monthOrCurrent` e `categoryOrUndefined`, no mesmo padrão: só `'categoria'` exato vale `'categoria'`; `null`, vazio, `'dia'`, outra caixa, espaço ou qualquer outro texto valem `'dia'`. Ainda não é lido por nenhuma tela (TASK-740). |
