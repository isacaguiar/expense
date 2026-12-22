# Tasks — Valor e data do cadastro de despesa

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261221

**Status: aprovado por ele em 2026-12-21; TASK-932 a TASK-939 concluídas; a TASK-940 está em andamento (checagens e validação local feitas, falta push e PR).** Estas tasks assumem o `specify.md` v1.1 e o `plan.md` v1.0, ambos aprovados por ele em 2026-12-21 (D1 a D4 nas recomendações).

Escopo: só `frontend/` e a documentação do backlog. Nenhuma task toca `backend/`, migration, rota, contrato da API ou `00-constitution.md`.

**Numeração.** TASK-932 em diante. A maior já usada em `docs/` da `origin/dev` é a TASK-923, mas duas outras sessões já reservaram faixas que ainda não estão em `dev`: 924 a 927 (feature `20261218-evolucao-landing-page`, pasta ainda não versionada no checkout principal) e 928 a 931 (feature `20261221-remover-rota-api-dashboard`, worktree `expense-wt-api-dashboard`). Conferido em 2026-12-21 com `git grep` na `origin/dev`, nas duas pastas e com `git worktree list`; reconferir antes de commitar este arquivo.

**Regras de execução.**
- **Parar após cada task e perguntar ao usuário se segue** (último parágrafo da mensagem de fechamento da task).
- **Teste primeiro e controle negativo em cada task de código** (plan §8): escrever o teste, vê-lo falhar contra o comportamento antigo (restaurando a expressão antiga ou a mutação indicada no critério), só então implementar; o resultado real vai para `implementation.md`.
- Commits só na branch `feature/20261221-valor-e-data-do-cadastro-de-despesa`: a TASK-932 direto nela, as seguintes em sub-branch e voltando por `git merge --no-ff`. **Nada é empurrado e nenhum PR é aberto sem aprovação dele**; um PR único contra `dev` no fim, e o merge é dele.
- Ambiente: o worktree não tem `frontend/node_modules`; criar uma junção para o do checkout principal (git-ignorada) e removê-la com `[System.IO.Directory]::Delete` no fim, nunca `rm -rf`. Testes por arquivo durante as tasks; suíte cheia só na TASK-940, com `npx vitest run --maxWorkers=1` e sem outro vitest rodando.
- Arquivos `.ts` e `.tsx` em LF; docs em CRLF.
- Fora destas tasks, depois do merge em `dev`: arquivamento da pasta (ADR-009) e simulação do board (`node scripts/sync-backlog-board.mjs`); o `--apply` escreve em issue pública e só roda com a aprovação dele.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-932 | Mover `today()` de `SpendingExpenseDialog.tsx` para `utils/dates.ts` | frontend | plan.md §7 | nenhum | Concluída |
| TASK-933 | Criar `parseMoney` e `INVALID_MONEY_MESSAGE` em `utils/money.ts` | frontend | plan.md §1, §3 | nenhum | Concluída |
| TASK-934 | Criar `formatMoneyInput` em `utils/money.ts` e provar a ida e volta com `parseMoney` | frontend | plan.md §2 | nenhum | Concluída |
| TASK-935 | Meus gastos: `parseAmount` passa a ler o valor com `parseMoney` | frontend | plan.md §6 | nenhum | Concluída |
| TASK-936 | Cadastro do grupo: ler o valor digitado com `parseMoney` | frontend | plan.md §3, §4 | nenhum | Concluída |
| TASK-937 | Cadastro do grupo: abrir com a data local | frontend | plan.md §7 | nenhum | Concluída |
| TASK-938 | Edição do grupo: preencher com `formatMoneyInput` e ler com `parseMoney` | frontend | plan.md §3, §5 | nenhum | Concluída |
| TASK-939 | Fechar os itens 197 e 198 do backlog (Resolução, `concluidos/`, README) | doc | plan.md §9 | nenhum | Concluída (PR a preencher na TASK-940) |
| TASK-940 | Fechar a feature: suíte cheia, `tsc`, `pr-readiness-checker`, validação local dele e PR único | frontend | plan.md §9 | antes do merge (validação local dele; o merge é dele) | Em andamento |

## Critérios de aceite

- **TASK-932** (primeira task, direto na branch da feature):
  1. `frontend/src/utils/dates.ts` exporta `today(): string` no formato `AAAA-MM-DD`, montada com `getFullYear`, `getMonth` e `getDate` (data local). `SpendingExpenseDialog.tsx` importa de `../utils/dates` e não tem mais a cópia: `git grep -nE "const today = \(\): string" -- frontend/src` lista só `dates.ts`.
  2. `dates.test.ts` fixa o relógio (`vi.useFakeTimers({ toFake: ['Date'] })` e `vi.setSystemTime`, restaurado em `afterEach`) e prova: 17/12/2026 às 20h59 dá `2026-12-17`; 17/12/2026 às 22h00 dá `2026-12-17`; 31/12/2026 às 22h30 dá `2026-12-31`.
  3. Controle negativo: com o corpo trocado por `new Date().toISOString().slice(0, 10)`, os casos das 22h00 e das 22h30 **falham** e o das 20h59 passa; o resultado vai para `implementation.md` e o corpo é restaurado.
  4. Os testes de `dates` e de `SpendingExpenseDialog` passam, e `npx tsc --noEmit` sai sem erro.
- **TASK-933**:
  1. `money.ts` exporta `parseMoney(raw: string): number | null` e `INVALID_MONEY_MESSAGE` com o texto exato do plan §3 (`'Informe um valor maior que zero. Use vírgula para os centavos, como em 1.234,56.'`); `formatMoney` fica igual e `frontend/package.json` não muda (sem dependência nova).
  2. `money.test.ts` (arquivo novo) confere, um a um, os **19 aceitos**: `100,50` e `100.50` (100,5); `1200` e `1200,00` (1200); `1.200,00` (1200); `1,200.50` (1200,5); `1.234.567,89` (1234567,89); `1.234.567` (1234567); `12.5` e `12,5` (12,5); `,50`, `.50` e `0,50` (0,5); ` 100 ` (100); `0,01`; `99999999.99`; `1,234,567.89` (1234567,89); `1.234,56`; `150,00` (150); e os **27 recusados** (`null`): vazio, só espaço, `0`, `0,00`, `0.00`, `-5`, `abc`, `R$ 10`, `1 200`, `1.234`, `12,345`, `1,234`, `1.2345`, `1.234,567`, `1,234.567`, `12,`, `12.`, `,`, `.`, `1.23.4`, `1,2,3.4`, `1..2`, `12,3,4`, `1,234,567`, `.,50`, `1.,50`, `1.234,5.6`. Também confere `INVALID_MONEY_MESSAGE` exportada.
  3. Controle negativo, duas mutações: (a) com a parte decimal aceitando até 3 dígitos, os vetores `12,345`, `1.234`, `1.234,567`, `1,234` e `1,234.567` falham; (b) com a montagem do número errada (concatenando inteiro e decimal sem o ponto), os aceitos com centavos falham. Resultados em `implementation.md`; regra restaurada.
  4. `npx vitest run money` passa e `npx tsc --noEmit` sai sem erro.
- **TASK-934**:
  1. `money.ts` exporta `formatMoneyInput(value: number): string`, igual a `toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })`, sem `R$`; `formatMoney` fica igual.
  2. `money.test.ts` prova `formatMoneyInput(1234.56) === '1.234,56'` e `formatMoneyInput(1000000) === '1.000.000,00'`, e a ida e volta `parseMoney(formatMoneyInput(n)) === n` para 0,01, 0,1, 1, 12,5, 999,99, 1000, 99999,99, 999999,99, 1000000, 1234567,89, 12345678,9 e 99999999,99, mais uma varredura de 20.000 valores (`Number((i * 1234.57).toFixed(2))`, `i` de 1 até o teto de 99.999.999,99).
  3. Controle negativo: trocando `parseMoney` pela expressão antiga (`parseFloat(v.replace('.', '').replace(',', '.'))`) dentro do teste de ida e volta, as linhas de 1.000.000,00 (lê 1000), 1.234.567,89 e 12.345.678,90 **falham**; resultado em `implementation.md`; teste restaurado.
  4. `npx vitest run money` passa e `npx tsc --noEmit` sai sem erro.
- **TASK-935**:
  1. `parseAmount(raw)` em `SpendingExpenseDialog.tsx` chama `parseMoney(raw)` e devolve `null` também quando o valor passa de `AMOUNT_MAX` (99.999.999,99); nome e assinatura ficam, e o aviso (linha 90) usa `INVALID_MONEY_MESSAGE`. O aviso continua só depois de Salvar (`shown = submitted ? errors : {}`).
  2. `SpendingExpenseDialog.test.ts`: `'1.234,56'` sai da lista de recusados e entra como aceito (1234,56); entram `'1.200,00'` (1200) e `',50'` (0,5); `'1.234'` e `'12,345'` seguem `null`; `'100000000'` segue `null` (teto) e `'99999999,99'` é aceito.
  3. `SpendingExpenseDialog.types.test.tsx`: no tipo "parcelado", digitar `1.200,00` faz aparecer a dica de parcelas, e Salvar com `1.234` mostra `INVALID_MONEY_MESSAGE`.
  4. Controle negativo: com o `parseAmount` antigo (regex `^\d+([.,]\d{1,2})?$`) restaurado, os testes de `1.200,00` (parseAmount e dica) **falham**; resultado em `implementation.md`; código novo restaurado.
  5. Os testes de `SpendingExpenseDialog` passam e `npx tsc --noEmit` sai sem erro.
- **TASK-936**:
  1. Em `ExpenseForm.tsx`, `valueNumber` vem de `parseMoney(value)` (antes, linha 136). Descrição vazia, pagador vazio ou campo de valor vazio seguem com `'Preencha descrição, valor e pagador corretamente.'`; valor preenchido que o `parseMoney` não lê mostra `INVALID_MONEY_MESSAGE` (plan §3).
  2. `ExpenseForm.test.tsx`: digitar `100.50` envia `total_value: 100.5`; `1.200,00` envia `1200`; `1.234` e `0` **não** disparam o POST e mostram `INVALID_MONEY_MESSAGE`; com a descrição vazia e o valor `1.234`, aparece a mensagem genérica e não a do valor.
  3. Controle negativo: com a expressão antiga restaurada, o teste de `100.50` **falha** (envia 10050); resultado em `implementation.md`; código novo restaurado.
  4. Os testes de `ExpenseForm` passam (inclusive os que digitam `50,00`, `1200,00` e `1754,40`) e `npx tsc --noEmit` sai sem erro.
- **TASK-937**:
  1. `ExpenseForm.tsx` (linha 46) abre a data com `today()` de `utils/dates`, no lugar de `new Date().toISOString().slice(0, 10)`; `git grep -n "toISOString" -- frontend/src` lista só testes ou nada.
  2. `ExpenseForm.test.tsx` fixa o relógio em 17/12/2026 às 22h00 (só `Date`, como em TASK-932): o campo "Data" abre com `2026-12-17` e o POST leva `date_payment: '2026-12-17'`; um segundo caso às 22h30 de 31/12/2026 abre com `2026-12-31`.
  3. Controle negativo: com o `toISOString().slice(0, 10)` restaurado, os dois casos **falham** (`2026-12-18` e `2027-01-01`); resultado em `implementation.md`; código novo restaurado.
  4. Os testes de `ExpenseForm` passam e `npx tsc --noEmit` sai sem erro.
- **TASK-938**:
  1. Em `ExpenseView.tsx`, o preenchimento do valor (linha 233) usa `formatMoneyInput`; a conversão (linha 257), `parseMoney`; os avisos seguem a ordem do plan §3 (a genérica `'Preencha descrição, valor, credor e ao menos um pagador.'` para o que falta, `INVALID_MONEY_MESSAGE` para o valor que não é lido). O comentário das linhas 226-232 é reescrito para apontar para `parseMoney`, sem afirmar que o formato é "pt-BR com ponto de milhar".
  2. `ExpenseView.test.tsx`: uma despesa de `1000000.00` abre com `1.000.000,00` e, salva só com a descrição trocada, envia `total_value: 1000000`; o mesmo vale para `12345678.90` (envia 12345678,9); digitar `100.50` envia 100,5; um valor ilegível mostra `INVALID_MONEY_MESSAGE` e não envia. O teste existente de preenchimento `1.234,56` (linha 580) passa sem edição.
  3. Controle negativo: com a expressão antiga restaurada, o teste de `1000000.00` **falha** (envia 1000) e o de `100.50` **falha** (envia 10050); resultado em `implementation.md`; código novo restaurado.
  4. Os testes de `ExpenseView` passam e `npx tsc --noEmit` sai sem erro.
- **TASK-939**:
  1. Os itens 197 e 198 têm a seção "Resolução" (data, feature em `docs/feature/concluidas/202612/20261221-valor-e-data-do-cadastro-de-despesa/`, tasks TASK-932 a TASK-940, PRs com o número a preencher na abertura do PR) e estão em `docs/backlog/concluidos/`; não existem mais em `docs/backlog/`.
  2. No `docs/backlog/README.md`, as linhas 197 e 198 saem do "Índice" e entram em "Itens concluídos", apontando para `concluidos/`; o item 199 segue no Índice, sem alteração.
  3. Nenhum link relativo dos arquivos tocados quebra (conferir com `grep` os caminhos citados).
  4. `node scripts/sync-backlog-board.mjs` (simulação, só lê) roda sem erro e mostra o 197 e o 198 como "a fechar" e nenhuma outra mudança por causa desta feature.
- **TASK-940**:
  1. Suíte cheia do frontend (`npx vitest run --maxWorkers=1`, sem outro vitest rodando) passa; o novo total de arquivos e testes é registrado e a diferença para a última contagem conhecida (135 arquivos e 1933 testes, na feature anterior) se explica só pelos testes desta feature (1 arquivo novo, `money.test.ts`). `npx tsc --noEmit` e `npm run build` sem erro.
  2. `pr-readiness-checker` sem bloqueios sobre a branch completa; sem `security-reviewer`, porque não há mudança de backend, rota, auth nem dado sensível (plan §9).
  3. Varredura do diff por credenciais, sem achados (repositório público).
  4. `git grep -nE "parseFloat\(.*replace" -- frontend/src` não lista mais o cadastro nem a edição do grupo, e `git grep -n "toISOString" -- frontend/src` não lista código de produção.
  5. Ele valida localmente no Chrome (stack isolada): no cadastro, digita `100.50`, `1.200,00`, `1.234` (mensagem) e `0` (mensagem); abre a edição de uma despesa de R$ 1.000.000,00 e salva sem tocar no valor (continua R$ 1.000.000,00); em Meus gastos, digita `1.200,00` no tipo parcelado (a dica aparece); e, por volta das 21h às 23h59, o cadastro abre com a data de hoje. Um "siga" solto não conta como validação.
  6. Ambiente de teste desmontado (junção removida, portas livres, contêiner e `.env.testing` limpos se tiverem sido criados). PR único aberto contra `dev` **só depois da aprovação dele**, e o número do PR é preenchido na Resolução dos itens 197 e 198 em commit seguinte (também só empurrado com o OK dele); o merge é dele.
