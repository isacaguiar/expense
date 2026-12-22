# Valor digitado: o formulário do grupo lê `100.50` como R$ 10.050,00 e o diálogo de Meus gastos recusa `1.200,00`

ID: 197
Origem: feature 20261215-web-usa-rateio-do-backend (TASK-869, validação local de 2026-12-17; leitura do código depois dela): `frontend/src/pages/ExpenseForm.tsx:136`, `frontend/src/components/SpendingExpenseDialog.tsx:57-62`
Criado em: 2026-12-18
Prioridade: MEDIA
Status: Concluído

## Descrição
Os dois formulários que recebem um valor em reais leem o texto digitado de formas diferentes, e nenhum aceita todos os formatos que uma pessoa digita.

**1. Cadastro de despesa do grupo (`ExpenseForm.tsx:136`)** converte com `parseFloat(value.replace('.', '').replace(',', '.'))`. O `replace('.', '')` tira só o **primeiro** ponto. Rodando a expressão no Node: `1200,00` dá 1200 e `100,50` dá 100,5 (certos), mas `100.50` dá **10050**, `12.5` dá **125** e `1.234.567,89` dá 1234,567. O campo é um `TextField` de texto livre (placeholder "Ex: 150,00"), sem máscara nem confirmação do valor, e o backend só exige `required|numeric|min:0` (`ExpenseController.php:582`, sem teto), então o valor errado é gravado. Só reproduzi a expressão no Node; não digitei esses valores na tela.

**2. Diálogo de Meus gastos (`SpendingExpenseDialog.tsx:57-62`, `parseAmount`)** aceita só `^\d+([.,]\d{1,2})?$`. `1200`, `1200,00` e `100.50` dão o valor certo, mas `1.200,00`, `1.200` e `1.234.567,89` devolvem `null`. Na validação local, ao digitar `1.200,00` a dica "12 parcelas de R$ …" simplesmente não apareceu; o aviso "Informe um valor maior que zero, com até 2 casas decimais." só é mostrado depois de clicar em Salvar (`shown = submitted ? errors : {}`, `:161`) e não diz que o ponto de milhar é o problema.

Nenhum teste cobre esses formatos: `ExpenseForm.test.tsx` e os testes do diálogo não têm `1.200`, `100.50` nem `1.234`. A função do diálogo é idêntica à da base anterior à feature 20261215; nada disso é regressão dela.

Correção provável: um único `parseMoney` em `frontend/src/utils/money.ts` (hoje só tem `formatMoney`), usado pelos dois formulários, com testes de vetores. Ele decide o que é decimal e o que é milhar (por exemplo: o último `,` ou `.` seguido de 1 ou 2 dígitos é o decimal; os demais pontos são milhar) e recusa, em vez de adivinhar, o que for ambíguo, como `1.234` (mil duzentos e trinta e quatro ou 1,234?). A decidir no specify: o que fazer com a ambiguidade `1.234`; e se vale um teto de valor no backend (hoje não há; o diálogo de Meus gastos tem `AMOUNT_MAX = 99999999.99`).

## Por que importa
O erro do formulário do grupo é silencioso e de 10 a 100 vezes: quem digita `100.50`, com ponto como separador decimal, cadastra R$ 10.050,00 e essa dívida é dividida entre os pagadores; só a tela seguinte mostra o número. O de Meus gastos é só incômodo: a pessoa vê o aviso ao salvar e corrige, mas sem saber o porquê.

Tipo sugerido: frontend

## Resolução

Concluído em: 2026-12-21
Feature: docs/feature/concluidas/202612/20261221-valor-e-data-do-cadastro-de-despesa/
Tasks: TASK-932 a TASK-940 (as correções dos itens 197 e 198 saíram da mesma feature; a Nota diz quais tasks foram deste item)
PRs: a preencher na abertura do PR da feature (TASK-940)

Nota: `parseMoney` e `formatMoneyInput` em `frontend/src/utils/money.ts` (TASK-933 e TASK-934); o diálogo de Meus gastos (TASK-935), o cadastro do grupo (TASK-936) e a edição do grupo (TASK-938) passaram a ler o valor do mesmo jeito. `100.50` envia 100,5, `1.200,00` vale 1200 e `1.234`, `12,345` e zero são recusados com `INVALID_MONEY_MESSAGE`. Achado novo do specify §2.2, que este item não listava: a edição regravava uma despesa de R$ 1.000.000,00 como 1000 ao salvar só a descrição; corrigido na TASK-938 e provado pela tela. Fica sem teto de valor no servidor (decisão D3-A do specify); o item 199 segue aberto.
