# Plan — Web usa o rateio do backend

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.1 · Criado em: 20261215 (v1.1: ajustes D6 a D9 da revisão do Plan — fallback no cliente, teste do resto no front, edição só com o que mudou, notas nos documentos)

---

## 1. Reprodução do 422 e contrato do `PUT` (R2, D5-A, D8)

- **Onde:** `backend/tests/Feature/ExpenseControllerShowUpdateDestroyTest.php`, junto dos testes de troca de tipo (helpers `createExpense`, `tokenFor` e `quotaIds` do arquivo). Só teste; o controller não muda.
- **O que prova:** dois testes que tiram o achado do campo da suposição e fixam o contrato que o web novo usa.
  1. **O que o bundle antigo manda** (abas em cache incluídas). `PUT /api/expenses/{id}` numa À Vista com o corpo exato de `ExpenseView.tsx:292-304` + `typeFields` de `:279-283`: `description`, `date_payment`, `total_value`, `user_payer_id`, `payers`, `suggested_category` nulo, `expense_type: IN_CASH`, `installments: 1` e `quotas` com uma quota. Esperado hoje: **422 com erro de validação em `installments`** (`assertJsonValidationErrors(['installments'])`), despesa e quotas intactas.
  2. **O que o web novo manda** (D8). O mesmo corpo **sem** `expense_type`, `installments` e `quotas`, com os mesmos valores gravados de `total_value` e `date_payment` e só a `description` diferente: **200**, descrição atualizada e **os mesmos IDs de quota** (`quotaIds()` antes e depois), isto é, as quotas não são recriadas.
- **Por que no backend e não só no teste do front:** o teste de componente do `ExpenseView` mocka o `axios`, então jamais enxergaria um 422 nem a troca de IDs das quotas. O Feature test passa pelo controller e pelo validador reais. Como reproduzem o comportamento atual do servidor, os dois **nascem verdes**; o vermelho-primeiro desta frente é o teste do front (§4). Se o primeiro teste devolver 200, o achado da D5 cai: o R2 continua valendo (só o que mudou), mas deixa de ter o 422 como justificativa, e isso é registrado em `implementation.md`.
- **O que já está coberto e não se repete:** regeneração ao mudar valor, data ou nº de parcelas, e a não-regeneração com os mesmos valores, são testes do 070 (TASK-403); a troca de tipo com `expense_type` sozinho já existe (`:188`, `:236`).
- **Por que manter os dois depois:** viram a documentação executável do contrato do `PUT` (`installments` é só da Parcelada, `min:2`; À Vista o servidor grava 1; sem campo de tipo não há recriação), útil para o app Flutter.

## 2. Backend: `value_per_person` no nível da despesa (R4, D4-B)

- **Onde:** `ExpenseController::appendValuePerPerson()` (`backend/app/Http/Controllers/ExpenseController.php:160-171`), chamado só pelo `show()` (`:134`). Depois do laço das quotas, acrescenta `$expense->setAttribute('value_per_person', round((float) $expense->total_value / $divisor, 2))`, com o mesmo `$divisor = max($expense->payers->count(), 1)` já calculado. O docblock passa a dizer que o método cobre quota e despesa.
- **Por que atributo local do `show()`, e não acessor com `$appends` em `Expense`:** o mesmo argumento do plan do 070 §5. Um acessor apareceria em toda serialização de `Expense` (respostas de `store()` e `update()`, snapshots) e dependeria de `payers` carregado, forçando consulta extra ou valor nulo. O atributo local é aditivo e sem efeito colateral. `Expense::$hidden` só esconde `client_request_id` e `request_fingerprint`, então o atributo sai no JSON.
- **Por que `total_value` (e não a soma das quotas):** é o valor que `ExpenseView.tsx:567` usa hoje e a mesma conta do resumo para À Vista. Na Fixa é o valor-modelo da despesa, que é o que a tela mostra; as quotas dela são esparsas.
- **Efeito do `update()` não devolver o campo:** nenhum. Depois de salvar, o web recarrega por `GET` (`loadExpense()`, `ExpenseView.tsx:309`).
- **Contrato:** campo novo, aditivo e opcional; nenhum campo existente muda (Constitution §4.1). Só o `ExpenseView` consome `GET /api/expenses/{id}` no web (`:190`), e nenhum teste do backend compara o JSON do `show()` por inteiro.
- **Testes** (no mesmo arquivo, ao lado dos da TASK-402 do 070, reaproveitando `expenseWithPayers`):
  1. 2 pagadores e total 100 → 50; parcelada com quotas 33,33/33,33/33,34 e 3 pagadores → **33,33** (prova que é o total ÷ pagadores e não o valor de uma parcela);
  2. 1 pagador → o total inteiro; 0 pagadores → divisor 1;
  3. 0,29 ÷ 2 → **0,15**, igual ao `valuePerPerson` do resumo (o caso que o web arredondava para 0,14);
  4. despesa Fixa: o campo existe;
  5. os campos já existentes seguem iguais (`total_value` `'100.00'`, `payers`, `quotas`), e `quotas[].value_per_person` continua como antes;
  6. o teste existente de contagem de consultas (1 versus 10 quotas) segue passando: o atributo não faz consulta.
  - Verificação por mutação: trocar `round(…, 2)` por `floor`, o divisor por `count()` sem `max` e `total_value` por `value_quota` faz ao menos um teste falhar.
- **Revisão:** `security-reviewer` depois da mudança (toca o `ExpenseController`): o campo é derivado de dado que o membro já recebe, sem mudança de autorização.

## 3. `expenseRequest.ts` e `ExpenseForm.tsx` sem `quotas` (R1)

- **`frontend/src/utils/expenseRequest.ts`:** `ExpensePayload` perde `quotas` e o `import type { InstallmentQuota }` (`:3`, `:124`); `buildExpenseBody` perde o laço `quotas[i][...]` (`:156-162`). Sem foto o JSON é o próprio `payload`, e com foto o `FormData` não leva mais nenhuma chave `quotas`.
- **`frontend/src/pages/ExpenseForm.tsx`:** sai o import de `buildInstallmentQuotas`/`InstallmentQuota` (`:21`) e o alias `type Quota` (`:38`). Em `handleSave` (`:151-166`) desaparece `let quotas` e as três ramificações viram só o cálculo de `installments`: `count` para Parcelada (com a mesma validação `count >= 2` e a mesma mensagem), `1` para Fixa e À Vista. O objeto `payload` perde `quotas` (`:184`).
- **Por que `installments: 1` continua indo para À Vista e Fixa:** o `store()` exige `installments` (`required|integer|min:1`) e a Fixa exige exatamente 1 (`:658-660`). Sem `quotas`, o servidor gera `InstallmentSchedule::build(total, 1, data)`, uma quota só. (O `PUT` é outra regra: lá `installments` é `min:2`; ver §4.)
- **Por que `paid: true` da À Vista some sem perda:** o servidor ignora o `paid` das quotas e a despesa nasce pendente (`:755-756`); a quitação no ato é o fluxo de pagamento no cadastro (`descricao_pagamento`/`comprovante`), que não depende de `quotas`. Com pagamento pedido o servidor exige uma quota só na data informada (`:697-704`), e a quota gerada cumpre isso.
- **Testes (vermelho primeiro):**
  - `ExpenseForm.test.tsx`: o tipo local `ExpensePayload` perde `quotas`; `:97-98` passa a afirmar `installments: 1` e `quotas` ausente; `:148-168` (parcelada) **continua existindo** e passa a afirmar `installments: 3`, `total_value` 100 e `quotas` ausente (a soma ≈ 100 sai: o front não calcula mais as parcelas); `:183-184` (Fixa) idem com `installments: 1`; a lista exata de chaves (`:345-357`) perde `'quotas'`; no multipart (`:375-392`) afirma que nenhuma chave começa com `quotas`.
  - `expenseRequest.test.ts`: a fixture `payload()` perde `quotas`; as asserções do multipart afirmam a ausência de `quotas[...]`.

## 4. `ExpenseView.tsx`: edição só com o que mudou e valores por pessoa da API (R2, R3, R4, D6, D8)

- **Tipos:** `ExpenseQuota` e `ExpenseDetail` ganham `value_per_person?: number` (`:35-60`). Opcional de propósito: cobre a janela de deploy (web novo com backend ainda sem o campo da §2) e as fixtures antigas.
- **Edição (R2, D5-A, D8):** em `handleSave` (`:268-285`), `typeFields` deixa de ser montado com `quotas` e passa a conter **só o que mudou**, comparando com o `expense` carregado:
  ```ts
  const typeChanged = expenseType !== expense.expense_type;
  // Fixa: nada. Parcelada: validação de `count >= 2` como hoje.
  //  mudou p/ Parcelada            -> { expense_type: 'IN_INSTALLMENTS', installments: count }
  //  mudou p/ À Vista              -> { expense_type: 'IN_CASH' }
  //  Parcelada que segue Parcelada -> count !== expense.installments ? { installments: count } : {}
  //  À Vista que segue À Vista     -> {}
  ```
  Sai o import de `buildInstallmentQuotas` (`:26`); o tipo de `typeFields` deixa de depender dele.
  - **Por que À Vista sem `installments`:** o servidor grava 1 por conta própria (`ExpenseController.php:333`) e recusa `installments: 1` (`min:2`, `:250`).
  - **Por que `installments` só quando mudou:** com o campo presente, o servidor aplica `max:120` quando não há `quotas`; uma despesa legada com mais de 120 parcelas, que hoje passa porque o web manda `quotas`, tomaria 422 num ajuste de descrição. Mandar só quando mudou evita isso e a redundância.
  - **Por que `total_value` e `date_payment` continuam em todo salvamento:** o servidor compara com o gravado (`regeneratedQuotas()`, `:451-483`) e só refaz as quotas se algo mudou; as recusas por despesa já paga e por competência fechada seguem como hoje (`:296-298`, `rejectIfCycleClosed`). Mandá-los só quando mudaram seria outra decisão, fora do escopo.
  - **Efeito de D8, em uma frase:** editar só a descrição (ou o credor, os pagadores, a categoria) de uma despesa não-Fixa sem parcela paga **não troca mais os IDs das quotas**; só valor, data, quantidade ou tipo as refazem. Isso também estreita a corrida do item 078 (pagar durante a edição), que depende de recriar quotas.
- **Exibição (R3 e R4, D6):**
  - `:528` (valor por parcela por pessoa): `quota.value_per_person ?? valuePerPersonFallback(Number(quota.value_quota), expense.payers.length)`.
  - `:567` (cota de cada pagador no total): `expense.value_per_person ?? valuePerPersonFallback(Number(expense.total_value), expense.payers.length)`.
  - Com o campo presente, o valor da API **sempre** vence (inclusive `0`: o operador é `??`, não `||`).
- **O fallback (D6):** novo `frontend/src/utils/valuePerPerson.ts` com `valuePerPersonFallback(value, payersCount)`, em **centavos inteiros e meio centavo para cima**, sem ponto flutuante:
  ```ts
  const cents = Math.round(value * 100);
  const n = Math.max(payersCount, 1);
  return Math.floor((2 * cents + n) / (2 * n)) / 100;
  ```
  - **Por que isto e não o `perPersonValue()` de hoje:** o de hoje arredonda sobre ponto flutuante e diverge do PHP em 0,73% das combinações. Esta forma foi conferida contra o `round()` do PHP na varredura do 070 (R$ 0,00 a R$ 2.000,00, 1 a 8 pagadores): **0 divergências em 1.600.008 combinações** (rodada na revisão deste Plan; a task repete a conferência contra a função TypeScript real, como a TASK-398 do 070). Assim o fallback não reintroduz a divergência de 1 centavo.
  - **O que o fallback custa:** o cliente mantém, só para exibição, uma cópia da conta de dividir por pagador. Fica documentado no docblock como **transitório**, removível quando o campo for garantido em toda resposta (candidato a backlog depois da promoção, não é criado agora). O `perPersonValue()` antigo e o seu docblock (`:131-139`) são apagados e substituídos por ele.
  - **Por que num arquivo próprio:** é função pura, testável sem montar a tela, e deixa o `ExpenseView` sem regra de dinheiro inline. O `formatMoney` local (`:99`) fica.
- **Testes (vermelho primeiro):**
  - **D8 e D5:** (a) À Vista que segue À Vista, editando só a descrição → o `PUT` não leva `expense_type`, `installments` nem `quotas` (**falha hoje**: o web manda os três; é o vermelho que justifica o código); (b) À Vista → Parcelada 2x (`:727-778`, ajustado) → `{ expense_type: 'IN_INSTALLMENTS', installments: 2 }` e `quotas` ausente; (c) Parcelada → À Vista → só `expense_type: 'IN_CASH'`; (d) Parcelada mudando a quantidade → só `installments`; (e) Parcelada sem mudar nada de tipo → nenhum campo de tipo.
  - **Exibição:** `:198` e a fixture das 6 parcelas (`:157-163`) ganham `value_per_person: 146.2` por quota; o valor da API vence o cálculo local (API manda `0.20` para um caso em que o cálculo daria outro valor → a tela mostra o da API); o valor de cada pagador no total vem de `expense.value_per_person`; **sem** o campo, a tela usa o fallback (0,29 ÷ 2 → `0,15`) e nunca mostra `NaN`.
  - `valuePerPerson.test.ts`: vetores 0,29/2 → 0,15; 0,01/2 → 0,01; 1,00/8 → 0,13; 100/3 → 33,33; 0 pagadores → divisor 1; valor 0.
  - Os testes de `ExpenseView` que fixam valores de meio centavo são achados pela suíte do arquivo depois da mudança e ajustados um a um, com o motivo em `implementation.md`.

## 5. Dica de parcelas em Meus gastos e o teste do resto no front (R5, R7, D3, D7)

- **Onde:** novo `frontend/src/utils/installmentPreview.ts` com `installmentPreview(totalValue: number, count: number): { first: number; last: number }`. Divisão em **centavos inteiros**, resto na última parcela, sem datas: `base = floor(totalCents / count)`, `last = base + resto`, `first = count === 1 ? total : base`.
- **`SpendingExpenseDialog.tsx:169-178`:** troca `buildInstallmentQuotas(...)` + `quotas[0]`/`quotas[length - 1]` por `installmentPreview(...)`, mantendo o texto `N parcelas de R$ X (a última, R$ Y)` e a condição de exibição. Sai o import de `installments.ts` (`:14`).
- **Por que um arquivo próprio e não inline:** é função pura, testável sem montar o diálogo, e o nome deixa claro que é prévia. O docblock diz que o servidor é quem divide e que isto é só conferência de quem digita.
- **Por que não deixar `addMonthsClamped`:** a dica não usa datas.
- **Teste do resto no front (D7):** `installmentPreview.test.ts` é o lugar onde a regra "resto na última parcela" continua com teste no front, porque é o único ponto em que o cliente ainda a calcula. Vetores: R$ 100,00 em 3x (o do teste removido do `ExpenseForm`) → 33,33 e 33,34; 10/2 → 5 e 5; 0,10/3 → 0,03 e 0,04; 1/3 → 0,33 e 0,34; `count` 1 → o total nas duas pontas. O teste de componente existente (`SpendingExpenseDialog.types.test.tsx:93`, "3 parcelas de R$ 33,33 (a última, R$ 33,34)") segue passando sem alteração e prova que o texto não mudou.
- **Por que o `ExpenseForm.test.tsx` não pode ter esse teste:** o formulário deixa de calcular parcelas (§3), então não há resto a afirmar nele. Se a intenção for o formulário **mostrar** a divisão antes de salvar (como o Meus gastos), é uma melhoria de UI nova com `installmentPreview` reaproveitado, fora desta feature (ver D7 no Specify).

## 6. Remoção do rateio do cliente, comentários e documentos (R6, D9)

- **Remover** `frontend/src/utils/installments.ts` (`addMonthsClamped`, `buildInstallmentQuotas`, `InstallmentQuota`) **depois** de §3, §4 e §5: nesse ponto `grep` por `utils/installments`/`buildInstallmentQuotas`/`addMonthsClamped`/`InstallmentQuota` em `frontend/src` não pode achar nada, e `perPersonValue` também não (foi substituído pelo fallback da §4).
- **Comentários do backend** (só comentário, sem mudança de comportamento):
  - `InstallmentSchedule.php:9-15`: deixa de dizer que o web monta a mesma regra "enquanto os dois existirem"; passa a dizer que esta é a única implementação do rateio de parcelas e que o web mantém só duas contas de exibição (`installmentPreview.ts` e o fallback `valuePerPerson.ts`);
  - `InstallmentScheduleTest.php:11`, `ExpenseControllerStoreTest.php:718` e `ExpenseControllerShowUpdateDestroyTest.php:995`: os trechos que falam do que "o web monta hoje" e do `perPersonValue()` passam ao passado ("o web montava, até a feature `web-usa-rateio-do-backend`").
- **Documentos (D9), em task própria e só de docs** (separada para poder ser descartada sem tocar no código):
  - **`ADR-010`** (`docs/sdd/decisions/ADR-010-app-movel-em-flutter.md:20`): ganha uma nota datada ao final, "Atualizações", dizendo que o rateio de parcelas foi para o backend (itens 070 e 071) e que o web mantém só duas contas de exibição. O texto original da decisão **não** é alterado.
  - **19 documentos concluídos** (os 21 que citam o rateio do cliente, menos o plan e o specify de `20261010-filtros-credor-devedores-status-despesas`, que citam `utils/installments.ts` só como exemplo de nome de pasta): uma nota de uma linha, datada (a data é 2026-12-17: o usuário a trocou de 2026-12-15 na revisão da TASK-866), logo abaixo do título: "Atualização 2026-12-17: o rateio no cliente (`installments.ts`, `perPersonValue()`) foi removido pela feature `20261215-web-usa-rateio-do-backend`; a regra vive em `InstallmentSchedule`". Texto original intacto. Aplicada por script, e a conferência é `git diff --numstat` com **0 linhas removidas** em todos.
  - **Documentos vivos:** `docs/backlog/app-flutter-google-play.md:35` (item 074) cita o 071 como pré-requisito aberto ("o web ainda tem `installments.ts`"); é atualizado no fechamento.
  - Ficam intocadas as cópias em `.claude/worktrees/exclusao-de-conta/` (do 072 pausado).

## 7. Compatibilidade e implantação (R8)

- **Ordem de deploy:** o backend do 070 já está em produção e aceita o payload sem `quotas`. A §2 é aditiva. Na promoção `dev` → `main` os workflows `deploy-backend.yml` e `deploy-frontend.yml` são separados: durante a janela em que o web novo conversa com o backend ainda sem o campo da §2, a tela usa o fallback da §4 (resultado igual ao do PHP), sem erro. Sem migration, sem rota nova, sem mudança de middleware.
- **Abas antigas com bundle em cache:** continuam mandando `quotas` (e, na À Vista editada, `installments: 1`); o servidor segue tratando-as como hoje, então nada quebra além do que já quebrava (o 422 da D5, que só some com o bundle novo). É o que o teste 1 da §1 documenta.
- **App Flutter (item 074):** passa a ter o contrato novo provado por um cliente real em produção, que é o propósito da trilha 070 → 071 → 074.

## 8. Verificação

- **Backend:** PHPUnit por task com `--filter` e, no fim, a suíte completa, sempre contra MySQL descartável na 3307 (nunca a 3306); `.env.testing` **sem** `CACHE_DRIVER` e `MAIL_MAILER`; `pint --test` nos PHP tocados.
- **Frontend:** por task, `npx vitest related <arquivo> --run` e `npx tsc --noEmit`; no fim, a suíte completa com `--maxWorkers=1` e `vite build`.
- **Conferência do fallback:** a task do `valuePerPerson.ts` repete a varredura contra o PHP usando a função TypeScript real (o Node executa o `.ts` direto, como na TASK-398 do 070): 1.600.008 combinações, 0 divergências; script descartável, fora do repositório, resultado registrado em `implementation.md`.
- **Revisões:** `security-reviewer` após a §2 (rota `show()`); `pr-readiness-checker` antes do PR, com o checklist de `docs/sdd/04-implementation.md` §1.
- **Validação local pelo usuário, antes de push e PR** (a stack isolada: MySQL 3307, backend 8001, Vite 3001; 8002/3002 se outra sessão ocupar). Roteiro: criar À Vista, Fixa e Parcelada (com e sem foto) e conferir na aba de rede que o `POST` **não leva `quotas`**; editar só a descrição de uma À Vista e conferir que o `PUT` não leva `expense_type`/`installments`/`quotas` e que os IDs das quotas não mudaram no banco; trocar À Vista → Parcelada 3x; mudar a quantidade de uma Parcelada; conferir o detalhe de uma despesa de R$ 0,29 com 2 pagadores (`0,15`) e o valor de cada pagador; a dica de parcelas em Meus gastos. A aplicação fica aberta e logada no Chrome dele antes da limpeza; limpeza ao final (`.env.testing`, contêiner, PIDs das portas 3001/8001).
- **Fechamento do backlog:** ao abrir o PR único, o item 071 vai para `docs/backlog/concluidos/` com a seção "Resolução", o README do backlog é ajustado e, depois do merge em `dev`, a simulação do sync do board (`node scripts/sync-backlog-board.mjs`); o `--apply` só com a aprovação do usuário (ADR-012).

## 9. Ordem de execução

Dependências técnicas:

- **§1** vem primeiro: confirma ou derruba o achado da D5 e fixa o contrato do `PUT` antes de qualquer código do web.
- **§2** é independente do web, mas precede a validação local da §4 (o valor da API só aparece com o campo no backend).
- **§3**, **§4** e **§5** são independentes entre si (arquivos diferentes). Dentro da §4, o fallback (`valuePerPerson.ts`) vem antes da exibição que o usa.
- **§6**, parte de código e comentários, depende de §3, §4 e §5 (só se apaga `installments.ts` quando ninguém o importa).
- **§6**, parte de documentos (D9), é a última e é só de docs; não depende de nada além de a feature estar decidida, e pode ser descartada sem afetar o código.
- **§8** fecha a feature.

Ordem proposta, do que reduz risco ao que depende dos anteriores: §1 → §2 → §3 → §4 (edição, fallback, exibição) → §5 → §6 (código) → §6 (documentos) → §8. A §4 se divide em três tasks (edição só com o que mudou; fallback; exibição dos valores), porque tocam trechos distintos e têm testes distintos.
