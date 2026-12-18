# Specify — Web usa o rateio do backend

> Feature: o web (`frontend/`) deixa de montar e enviar `quotas` ao criar e editar despesa, e passa a exibir o valor por pessoa que a API devolve, removendo o rateio de parcelas do cliente. Promovida do item 071 do backlog (`docs/backlog/concluidos/web-usar-rateio-do-backend.md`, issue [#402](https://github.com/isacaguiar/expense/issues/402)); é a segunda etapa da trilha 070 → 071 → 074 do app na Google Play (`docs/sdd/decisions/ADR-010-app-movel-em-flutter.md`).

Versão: 1.2 · Criado em: 20261215 (v1.1: D4-B e D5-A aprovadas, R4 e R8 ajustados; v1.2: D6 a D9 aprovadas na revisão do Plan, R2, R4, R6 e R7 ajustados — tudo em 2026-12-15)

---

## 1. Problema

A Constitution §1 item 1 diz que nenhuma lógica de negócio deve viver no frontend além de validação de UX. O rateio de parcelas é regra de dinheiro e, até o item 070, vivia só no cliente. O 070 moveu a regra para o backend (`App\Support\InstallmentSchedule`, `quotas` opcional, `value_per_person` no `show()`), mas o web **ainda não usa o contrato novo**: continua montando as quotas com `frontend/src/utils/installments.ts` e calculando o valor por pessoa com `perPersonValue()`. Resultado:

- **A regra existe em dois lugares.** O comentário de `InstallmentSchedule.php` diz que o resultado "precisa ser idêntico enquanto os dois existirem" (`backend/app/Support/InstallmentSchedule.php:9-15`). Qualquer ajuste futuro tem que ser feito duas vezes.
- **O contrato novo nunca foi provado por um cliente real.** O app Flutter (item 074) vai depender dele. Se algo diverge, o web é o lugar certo para descobrir (corrige-se com um deploy), e não uma versão do app já distribuída pela loja.
- **O web e o resumo do ciclo divergem em centavos.** O `perPersonValue()` arredonda sobre ponto flutuante e o `round()` do PHP trata o meio centavo como o decimal exige: em 11.687 de 1.600.008 combinações (0,73%) de valor de R$ 0,00 a R$ 2.000,00 com 1 a 8 pagadores, o PHP dá 1 centavo a mais (ex.: R$ 0,29 ÷ 2 → web 0,14, PHP 0,15). Detalhe em `docs/feature/concluidas/202610/20261008-rateio-parcelas-no-backend/plan.md` §5.

## 2. Achados confirmados e requisitos

### 2.1 Como está hoje (verificado no código em 2026-12-15)

**Backend (contrato novo, do item 070):** o merge do 070 (PR #213) está contido nas tags desde a `v1.0.0`.
- `store()`: `quotas` é `sometimes|array|min:1` (`ExpenseController.php:584`); sem `quotas`, o servidor gera com `generateQuotas()` (`:622-628`), com teto de 120 parcelas (`:567-578`).
- `update()`: troca para parcelada sem `quotas` gera no servidor (`:324-331`); troca para À Vista **ignora** as `quotas` do cliente e grava uma só, com `paid` falso (`:332-339`); sem troca de tipo, regenera se valor, data ou nº de parcelas mudaram.
- `show()`: devolve `value_per_person` **por quota** = `round(value_quota / max(pagadores, 1), 2)` (`:134`, `:160-171`). Não devolve valor por pessoa do **total** da despesa.
- O `paid` enviado dentro das `quotas` é ignorado: a despesa nasce pendente (`:755-756`, `:786`).

**Web (o que muda):**

| Arquivo | Uso hoje |
|---|---|
| `frontend/src/pages/ExpenseForm.tsx:151-188` | Monta `quotas` para os três tipos: Parcelada via `buildInstallmentQuotas`, Fixa e À Vista com uma quota (`:161-165`; a de À Vista com `paid: true`, dado morto) e as envia no payload (`:184`). |
| `frontend/src/utils/expenseRequest.ts:124`, `:156-162` | `ExpensePayload.quotas` é obrigatório e, com foto, vira `quotas[i][campo]` no multipart. Importa o tipo `InstallmentQuota` de `installments.ts`. |
| `frontend/src/pages/ExpenseView.tsx:268-285` | Na edição de despesa não-Fixa, monta `typeFields` com `expense_type`, `installments` e `quotas`: Parcelada via `buildInstallmentQuotas`, À Vista com uma quota (dado morto, o servidor a ignora) e `installments: 1`. |
| `frontend/src/pages/ExpenseView.tsx:138`, `:528`, `:567` | `perPersonValue()`: `:528` é o valor **por parcela** de cada pessoa (lista de parcelas); `:567` é a cota de cada pagador **no total** da despesa (lista de pagadores, todos os tipos). |
| `frontend/src/components/SpendingExpenseDialog.tsx:169-178` | **Não está no item.** Meus gastos usa `buildInstallmentQuotas` só para a dica "N parcelas de R$ X (a última, R$ Y)"; ao salvar manda só `installments` (`:189`), o servidor já divide. |
| `frontend/src/utils/installments.ts` | Define `addMonthsClamped`, `buildInstallmentQuotas` e o tipo `InstallmentQuota`; seu comentário (`:1-4`) ainda diz "quem monta as quotas é sempre o client". |

**Testes que cobrem o rateio no cliente** (o plan enumera o restante rodando a suíte):
- `ExpenseForm.test.tsx`: `:97-98` (À Vista envia `quotas`), `:148-166` (Parcelada com resto na última parcela), `:183-184` (Fixa), `:345-357` (lista exata de chaves do JSON, inclui `quotas`) e `:375-392` (multipart com `quotas[0][...]`).
- `expenseRequest.test.ts`: fixture `payload()` e as asserções do multipart.
- `ExpenseView.test.tsx`: `:198` (`R$ 146,20 por pessoa`, 6 parcelas) e `:727-778` (À Vista → Parcelada, espera `quotas` no PUT).

**Achado fora do item: editar uma À Vista pela web provavelmente já falha com 422.** O `PUT` valida `installments` com `min:2` (`ExpenseController.php:250`) e o `ExpenseView` manda `installments: 1` quando a despesa é À Vista e continua À Vista (`ExpenseView.tsx:279-283`). A validação isolada da regra com `installments: 1` falha ("must be at least 2"). A regra `min:2` é anterior ao 070 (o commit do 070 só acrescentou o teto), e o `installments: 1` do web vem da feature de editar tipo (`828f64234e`). **Não reproduzido ponta a ponta** (exige o banco de teste): nenhum teste do front edita À Vista mantendo À Vista, e nenhum `PUT` de teste do backend manda `installments: 1`. Ver D5.

### 2.2 Requisitos

**R1 — Criação sem `quotas`.** `ExpenseForm` envia `expense_type`, `installments` (1 para À Vista e Fixa; N para Parcelada), `total_value` e `date_payment`, **sem `quotas`**, nos dois formatos (JSON e multipart com foto). `ExpensePayload.quotas` e a serialização `quotas[i][...]` saem de `expenseRequest.ts`. O servidor gera as parcelas e a despesa continua nascendo pendente.

**R2 — Edição sem `quotas` e só com o que mudou no tipo (D5-A, D8).** `ExpenseView` nunca mais envia `quotas`, e os campos de tipo vão **só quando mudaram**:
- tipo mudou para Parcelada: `expense_type: 'IN_INSTALLMENTS'` e `installments`;
- tipo mudou para À Vista: só `expense_type: 'IN_CASH'` (o servidor grava `installments` 1, `:333`, e recusa o 1 enviado, `min:2`);
- Parcelada que continua Parcelada: `installments` só se a quantidade mudou;
- À Vista que continua À Vista: nenhum campo de tipo.

`total_value` e `date_payment` continuam indo em todo salvamento: o servidor compara com o gravado e só refaz as quotas se algo mudou (`regeneratedQuotas()`, `:451-483`, feature 070 R3). Resultado: uma edição sem mudança de valor, data, quantidade ou tipo **deixa as quotas intactas** (mesmos IDs), em vez de apagá-las e recriá-las a cada salvamento. Despesa Fixa continua sem campos de tipo.

**R3 — Valor por parcela por pessoa vem da API.** A lista de parcelas (`:528`) exibe o `value_per_person` de cada quota devolvido pelo `show()`; o tipo `Quota` do `ExpenseView` ganha `value_per_person`. Efeito visível esperado, já anunciado no backlog: em 0,73% das combinações o valor por pessoa muda 1 centavo e passa a bater com o `valuePerPerson` do resumo. É a correção esperada.

**R4 — Valor por pessoa do total (`:567`), D4-B.** A cota de cada pagador no total da despesa não tem equivalente por quota na API (a Fixa tem `quotas[]` esparso; a Parcelada tem N quotas, e a soma de valores arredondados por parcela não é o arredondamento do total). `GET /api/expenses/{id}` passa a devolver `value_per_person` **também no nível da despesa** = `round(total_value / max(pagadores, 1), 2)`, a mesma fórmula do R4 do 070, sem consulta extra e sem alterar nenhum campo existente (aditivo, Constitution §4.1). O web exibe esse campo em `:567` e `perPersonValue()` deixa de existir. Como backend e web são implantados em sequência na promoção, o web precisa tolerar o campo ausente: nesse caso usa um **cálculo local de fallback** (D6), feito em centavos inteiros (meio centavo para cima, sem ponto flutuante) para dar o mesmo resultado do PHP, e nunca mostra `NaN`. Com o campo presente, o valor da API sempre vence.

**R5 — Dica de parcelas em Meus gastos (D3, aprovada).** O `SpendingExpenseDialog` mantém a dica, com um helper mínimo **só de centavos** (sem datas), que replica a regra de divisão (resto na última parcela) apenas como conferência visual de quem digita. O servidor continua sendo quem divide.

**R6 — Remoção do rateio do cliente.** Sai `frontend/src/utils/installments.ts` (`addMonthsClamped`, `buildInstallmentQuotas`, `InstallmentQuota`). O `perPersonValue()` de `ExpenseView.tsx` **não some**: é reescrito como fallback transitório em centavos exatos (D6), usado só quando a API não manda `value_per_person`. Os comentários do backend que citam `installments.ts` (`InstallmentSchedule.php:9-15` e três testes) são atualizados (só comentário, sem mudança de comportamento). O ADR-010 e os documentos concluídos que descrevem o rateio no cliente recebem uma nota datada, sem reescrever o texto original (D9).

**R7 — Testes (D7).** `ExpenseForm.test.tsx`, `expenseRequest.test.ts` e `ExpenseView.test.tsx` passam a afirmar que o payload **não** leva `quotas`, que a edição manda só os campos de tipo que mudaram (R2) e que a tela exibe o `value_per_person` da API (e o fallback quando ele falta). A regra do resto na última parcela continua com teste **também no front**, no único lugar onde o cliente ainda a calcula para exibição: `installmentPreview.test.ts`, que herda o vetor do teste removido do `ExpenseForm` (R$ 100,00 em 3x: 33,33, 33,33 e 33,34) e acrescenta os de resto e de uma parcela. O `ExpenseForm.test.tsx` mantém o caso "parcelada" (agora afirma `installments` e a ausência de `quotas`); ele não pode afirmar o resto, porque o formulário deixou de calcular. A cobertura completa da regra de rateio segue sendo a do PHPUnit do 070 (`InstallmentScheduleTest` e os testes de `store()`/`update()`/`show()`). Os testes de `ExpenseView` que fixam valores de meio centavo são ajustados.

**R8 — Compatibilidade e implantação.** O backend do 070 já aceita o payload novo; a única mudança de backend é o campo aditivo do R4 (sem migration, sem rota nova). Abas antigas do navegador, com o bundle anterior em cache, continuam mandando `quotas` e seguem funcionando, porque o backend preserva o comportamento atual quando elas vêm. Sem migration e sem mudança de contrato (Constitution §4).

### 2.3 Decisões já tomadas (2026-12-15)

- **D1 — Slug e pasta:** `web-usa-rateio-do-backend`; pasta `docs/feature/20261215-web-usa-rateio-do-backend/`; branch `feature/20261215-web-usa-rateio-do-backend`, criada a partir de `origin/dev`.
- **D2 — Escopo:** só o item 071. Os outros itens abertos que tocam parcelas (077, 078, 079 e 184) são de backend.
- **D3 — Dica de Meus gastos:** manter, com helper mínimo só de centavos (R5). Descartadas: tirar a dica (perde UX feita de propósito na feature 20261213) e endpoint de prévia (API nova fora do escopo).

- **D4 — Valor por pessoa do total da despesa: opção B (aprovada em 2026-12-15).** O `show()` devolve `value_per_person` também no nível da despesa; o web o usa e remove `perPersonValue()` por inteiro (R4). A feature deixa de ser só de frontend e ganha uma task de backend pequena e aditiva, com revisão do `security-reviewer`.
- **D5 — O 422 de editar À Vista: opção A (aprovada em 2026-12-15).** Resolvido nesta feature pelo R2 (o web para de mandar `installments` para À Vista), com reprodução do 422 primeiro e teste de regressão. Se a reprodução não confirmar o 422, o achado cai e o R2 vira só limpeza de payload.

- **D6 — Fallback no cliente: incluído (aprovada na revisão do Plan).** Quando a API não manda `value_per_person`, o web calcula localmente, em centavos exatos (R4). Custo assumido: o cliente mantém, só para exibição e só nessa janela, uma cópia da conta de dividir por pagador; ela fica documentada como transitória e removível quando o campo for garantido em toda resposta.
- **D7 — Teste do resto na última parcela no front: mantido onde a regra ainda existe (R7).** O `ExpenseForm` deixa de calcular parcelas, então um teste do resto não cabe nele; o vetor migra para `installmentPreview.test.ts`. Se o objetivo era o formulário **exibir** a divisão antes de salvar (como o Meus gastos), isso seria uma melhoria de UI nova, fora do escopo desta feature.
- **D8 — Parar de recriar quotas a cada salvamento: incluído (R2).** O web manda `expense_type` e `installments` só quando mudaram. Mudança de comportamento observável: editar só a descrição de uma despesa não-Fixa e sem parcela paga deixa de trocar os IDs das quotas. O `PUT` continua levando `total_value` e `date_payment`, então as recusas por despesa já paga (`:296-298`) seguem como hoje.
- **D9 — Documentos (R6): ADR-010 e concluídos com nota datada, sem reescrever o histórico.** Os 21 arquivos que citam o rateio do cliente são snapshots (ADR-009) e descrevem o estado da época; reescrevê-los falsearia o registro. Cada um recebe uma nota de uma linha, datada (a data é 2026-12-17: o usuário a trocou de 2026-12-15 na revisão da TASK-866), logo abaixo do título: "Atualização 2026-12-17: o rateio no cliente (`installments.ts`, `perPersonValue()`) foi removido pela feature `20261215-web-usa-rateio-do-backend`; a regra vive em `InstallmentSchedule`". Ficam de fora os dois que citam `utils/installments.ts` só como exemplo de nome de pasta (`20261010-filtros-credor-devedores-status-despesas`, plan e specify). Feita em task própria, só de docs, para poder ser descartada sem tocar no código.

### 2.4 Alternativas consideradas (D4 e D5)

**D4 — De onde vem o valor por pessoa do total da despesa (`ExpenseView.tsx:567`, R4).** O item só previu o valor por parcela; este uso ficou sem fonte. **Decisão: B.**

| Opção | O que muda | Prós | Contras |
|---|---|---|---|
| **A.** Manter um helper de 2 linhas no cliente só para este uso | Só frontend; `perPersonValue` encolhe e fica restrito ao total | Sem backend; sem acoplamento de deploy | A regra continua duplicada neste ponto, e a À Vista (o caso mais comum, que só mostra este valor) mantém a divergência de 1 centavo com o resumo; o item 071 não cumpre seu objetivo para ela |
| **B.** `show()` passa a devolver `value_per_person` também no nível da despesa | +1 atributo aditivo no backend (`appendValuePerPerson`), +testes PHPUnit, `security-reviewer` (toca `ExpenseController`); o web usa esse campo e `perPersonValue` some por inteiro | Uma regra só, no servidor, para todos os tipos; o app Flutter já nasce com o campo | Escopo deixa de ser só frontend; web novo depende do campo novo (promoção `dev`→`main` faz os deploys em sequência: o web precisa tolerar o campo ausente por alguns minutos) |
| **C.** Somar o `value_per_person` das quotas | Só frontend | Nenhuma | Resultado errado: soma de parcelas arredondadas ≠ total arredondado, e a Fixa não tem as quotas. Descartada |

**Por que B:** é o único caminho que tira a regra do cliente de verdade e faz o item cumprir o que promete (valores batendo com o resumo para todos os tipos). O custo é uma task de backend pequena e aditiva, com o mesmo molde do R4 do 070.

**D5 — O 422 de editar À Vista (achado em §2.1).** **Decisão: A.**

| Opção | O que muda | Prós | Contras |
|---|---|---|---|
| **A.** Resolver aqui | O R2 já faz o web parar de mandar `installments` para À Vista; a feature ganha a reprodução do 422 num teste vermelho primeiro e um teste de regressão | Mesmo trecho que será reescrito de qualquer jeito; sai na próxima promoção | Se for mesmo um defeito vivo em produção, só corrige quando a feature for promovida |
| **B.** Defeito à parte (BFF) antes | `/novo-bug` + Triagem; correção mínima e promoção própria; esta feature depois herda o resultado | Corrige já, se for urgente | Mexe duas vezes na mesma linha e abre um segundo PR/promoção |
| **C.** Corrigir no backend (`min:1` quando `expense_type` for `IN_CASH`) | Muda regra de validação de API | Cobre também clientes antigos em cache | Altera contrato de validação; web antigo continuaria mandando um campo inútil |

**Por que A**, condicionada à reprodução: a primeira task escreve o teste que prova o 422 (se não reproduzir, o achado cai e o R2 vira só limpeza de payload). A B (bugfix à parte antes) ficou como alternativa caso o defeito fosse julgado urgente; não foi.

## 3. Fora de escopo desta feature

- **App Flutter, exclusão de conta e versão mínima da API:** itens 074, 072 e 073 do backlog.
- **Mudar a regra de arredondamento, de resto ou de clamp:** a regra do servidor é a vigente; esta feature só tira a cópia do cliente.
- **Itens de backlog 077, 078, 079 e 184:** são de backend e seguem abertos (D2).
- **Conferência de soma de À Vista e Fixa quando o cliente envia `quotas` (D3 do 070):** com o web parando de enviá-las, o risco cai; continua candidata a backlog.
- **Rateio não-igualitário entre pagadores:** não existe no modelo.
- **Despesa Fixa:** recorrência e materialização mensal não mudam.
- **Telas do app móvel:** nenhuma tela de `app/` é tocada.
