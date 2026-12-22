# Specify — Valor e data do cadastro de despesa

> Feature: o cadastro e a edição de despesa do grupo passam a ler o valor digitado do mesmo jeito que o diálogo de Meus gastos (vírgula ou ponto como decimal, ponto de milhar), e o cadastro passa a abrir com a data local, não a UTC. Promovida dos itens 197 e 198 do backlog (issues [#493](https://github.com/isacaguiar/expense/issues/493) e [#494](https://github.com/isacaguiar/expense/issues/494)), achados da validação local da feature `20261215-web-usa-rateio-do-backend`; os dois foram agrupados por decisão do usuário em 2026-12-21.

Versão: 1.1 · Criado em: 20261221 (v1.1: D1 a D4 aprovadas nas recomendações em 2026-12-21; R2 e R3 ganham a leitura de `,50` e o zero no cadastro do grupo)

---

## 1. Problema

Duas telas de lançamento em reais leem o texto digitado de formas diferentes, e o cadastro do grupo erra em silêncio: quem digita `100.50` cadastra R$ 10.050,00, e essa dívida já é dividida entre os pagadores quando alguém vê o número. O diálogo de Meus gastos erra para o outro lado: recusa `1.200,00`, o formato que o próprio app mostra nos valores (`formatMoney`), sem dizer o porquê. A edição da despesa tem um defeito parecido que o item 197 não listava (§2.2).

A data inicial do cadastro vem do relógio em UTC. Em Brasília, entre 21h e 23h59, o formulário abre com a data de amanhã; na noite do último dia do mês a despesa muda de competência sem a pessoa perceber.

Nenhum dos dois é regressão da feature em que apareceram: foram vistos na validação local de 2026-12-17 e registrados no backlog (itens 197 e 198).

## 2. Achados confirmados (código lido em 2026-12-21, base `fb45d63ab2`)

### 2.1 Três lugares convertem texto em valor, com duas regras

| Onde | Regra | `100,50` | `100.50` | `12.5` | `1.200,00` | `1.234.567,89` |
|---|---|---|---|---|---|---|
| Cadastro do grupo, `ExpenseForm.tsx:136` | `parseFloat(value.replace('.', '').replace(',', '.'))` | 100,5 | **10050** | **125** | 1200 | 1234,567 |
| Edição do grupo, `ExpenseView.tsx:257` | a mesma expressão | 100,5 | **10050** | **125** | 1200 | 1234,567 |
| Meus gastos, `SpendingExpenseDialog.tsx:57-62` (`parseAmount`) | `^\d+([.,]\d{1,2})?$` | 100,5 | 100,5 | 12,5 | recusa (`null`) | recusa |

Os valores vêm de rodar as expressões no Node em 2026-12-21; não foram digitados na tela. O `replace('.', '')` tira só o **primeiro** ponto.

O campo do grupo é um `TextField` de texto livre, com placeholder "Ex: 150,00", sem máscara nem confirmação do valor (`ExpenseForm.tsx:248-252`, `ExpenseView.tsx:380-384`). O servidor só exige `required|numeric|min:0` (`ExpenseController.php:582`) e a coluna é `decimal(38,2)`: grava o que chegar, sem teto.

No diálogo de Meus gastos o aviso "Informe um valor maior que zero, com até 2 casas decimais." só aparece depois de Salvar (`shown = submitted ? errors : {}`, `:161`, mensagem em `:90`) e não diz que o ponto de milhar é o problema.

### 2.2 A edição corrompe o valor a partir de R$ 1.000.000,00 (achado novo; o item 197 não o lista)

`ExpenseView.tsx:233` **preenche** o campo com `toLocaleString('pt-BR')`, que põe ponto de milhar, e `:257` lê de volta com a conta de §2.1. O comentário em `:226-232` registra que a conta supõe esse formato. Com um ponto só, a ida e volta fecha; com dois, não. No Node:

| Valor gravado | O campo mostra | O salvar lê |
|---|---|---|
| 999.999,99 | `999.999,99` | 999999,99 |
| 1.000.000,00 | `1.000.000,00` | **1000** |
| 1.234.567,89 | `1.234.567,89` | **1234,567** |
| 12.345.678,90 | `12.345.678,90` | **12345,678** |

Todo salvamento da edição envia `total_value` (`ExpenseView.tsx:272`, `:304`), e o servidor refaz as parcelas quando o total muda. Então uma despesa de R$ 1.000.000,00 ou mais, aberta só para trocar a descrição, tem o valor regravado. Reproduzido só na expressão (Node), não na tela.

### 2.3 Os testes não protegem o formato nem a ida e volta, e um afirma o contrário

- `ExpenseForm.test.tsx` digita só valores com vírgula decimal e sem ponto de milhar (`50,00`, `80,00`, `100,00`, `150,00`, `1200,00`, `1754,40`); `ExpenseView.test.tsx` digita `100,00` (`:855`) e só confere o preenchimento `1.234,56` (`:580`, um ponto de milhar). Nenhum teste digita `100.50`, `1.200,00` ou um valor de sete dígitos.
- `SpendingExpenseDialog.test.ts:18` lista `'1.234,56'` e `'12,345'` entre os textos para os quais `parseAmount` devolve `null`. Esta feature muda o primeiro (passa a valer 1234,56) e mantém o segundo.

### 2.4 A data inicial do cadastro é UTC; a de Meus gastos é local

`ExpenseForm.tsx:46` usa `new Date().toISOString().slice(0, 10)`, a data em UTC. O diálogo de Meus gastos usa `today()` (`SpendingExpenseDialog.tsx:44-46`, com `getFullYear/getMonth/getDate`), que é privada do arquivo; `frontend/src/utils/dates.ts` exporta só `formatShortDate` e `formatDayMonth`. É o único `toISOString` fora de testes no `frontend/src` (busca de 2026-12-21). No Node com `TZ=America/Sao_Paulo`:

| Instante local | UTC (`ExpenseForm`) | Local (Meus gastos) |
|---|---|---|
| 17/12 às 20h59 | 2026-12-17 | 2026-12-17 |
| 17/12 às 22h00 | **2026-12-18** | 2026-12-17 |
| 31/12 às 22h30 | **2027-01-01** | 2026-12-31 |

A janela errada é de 21h a 23h59 (Brasília não tem horário de verão). Com `TZ=UTC`, como no runner do GitHub, as duas datas coincidem.

A pessoa vê o campo preenchido e pode corrigir, mas quem só confirma cadastra com a data de amanhã, e no último dia do mês cai na competência seguinte. Com comprovante no cadastro, uma data de competência que ainda não começou é recusada com 422 (`ExpenseController.php:713-718`, `isFuture`); isso é inferido da leitura do código, não reproduzido.

### 2.5 O fuso dos testes já está fixado

O item 198 dizia que o teste "precisa fixar o fuso"; isso já existe: `frontend/vite.config.js:46` tem `env: { TZ: 'America/Sao_Paulo' }` (TASK-277, 2026-09-12), com guarda em `frontend/src/suiteTimezone.test.ts`. Falta só fixar o relógio no teste, como o diálogo já faz (`vi.useFakeTimers({ toFake: ['Date'] })` e `vi.setSystemTime`, `SpendingExpenseDialog.test.ts:6-7`).

## 3. Requisitos (regras adotadas)

- **R1. Um só conversor.** `parseMoney(texto)` em `frontend/src/utils/money.ts` (hoje só tem `formatMoney`), usado no cadastro e na edição do grupo e no diálogo de Meus gastos. O `parseAmount` do diálogo passa a chamá-lo e mantém o que é dele: maior que zero e teto de 99.999.999,99.
- **R2. Vírgula ou ponto como decimal.** A vírgula segue sendo o formato mostrado (placeholder "Ex: 150,00", `formatMoney`); o ponto passa a ser aceito também. Regra: havendo `,` e `.` no texto, o último dos dois é o decimal e o outro é milhar; só vírgula, ela é o decimal; só ponto seguido de 1 ou 2 dígitos no fim, ele é o decimal; vários pontos, são milhar. Um separador no começo (`,50` ou `.50`) vale `0,50`, como o cadastro do grupo já lê `,50` hoje. Exemplos de aceite:

  | Digitado | Valor lido |
  |---|---|
  | `100,50` · `100.50` | 100,50 |
  | `1200` · `1200,00` · `1.200,00` | 1.200,00 |
  | `1,200.50` | 1.200,50 |
  | `1.234.567,89` | 1.234.567,89 |
  | `12.5` | 12,50 |
  | `1.234` (um ponto, 3 dígitos) | recusado (D1-B) |
  | `,50` · `.50` | 0,50 |
  | `12,345` · `0` · `-5` · `abc` · vazio | recusado |

- **R3. Recusar em vez de adivinhar.** O que não dá para ler com segurança é recusado, com mensagem que diz como digitar (D4). Vale para as três telas: mais de 2 casas depois da vírgula, zero, negativo e texto são recusados. No cadastro e na edição do grupo isso inclui o **zero**, que hoje passa no cliente e o servidor aceita (`min:0`).
- **R4. Ida e volta.** Para todo valor com até 2 casas, até 99.999.999,99, ler o texto que a tela preenche (`toLocaleString('pt-BR')`) devolve o mesmo valor. Em especial: abrir e salvar uma despesa na edição não muda o valor dela. O teste cobre 1.000.000,00 e 12.345.678,90.
- **R5. Data inicial local.** O cadastro abre com a data local do usuário (`AAAA-MM-DD`): um `today()` exportado de `frontend/src/utils/dates.ts`, usado pelo cadastro e por Meus gastos (o diálogo deixa de ter a sua cópia).
- **R6. Testes.** Vetores do `parseMoney` (a tabela de R2 e os recusados); ida e volta (R4); relógio fixo às 22h locais e às 22h30 de 31/12 mostrando que o cadastro abre com a data local; o teste do diálogo em `SpendingExpenseDialog.test.ts:18` é atualizado.
- **R7. Só frontend.** Nenhuma mudança de backend, de API ou de banco.

## 4. Decisões tomadas (2026-12-21: o usuário aprovou as recomendações)

| ID | Decisão | Opções | Escolhida | Por quê |
|---|---|---|---|---|
| D1 | `1.234`: um ponto e 3 dígitos, sem vírgula | **A)** ler como milhar, R$ 1.234,00. **B)** recusar e pedir a vírgula para os centavos | **B** | O erro de hoje é silencioso e de 10 a 100 vezes; recusar custa uma correção, adivinhar pode gravar o valor errado. A fica aberta se você preferir o jeito brasileiro de escrever |
| D2 | A tela de edição entra no escopo | **A)** sim: é a mesma conta e fecha o §2.2. **B)** só o cadastro | **A** | A edição lê com a conta do cadastro; de fora, a dívida de R$ 1.000.000,00 continuaria sendo regravada |
| D3 | Teto de valor no servidor (o item 197 pergunta) | **A)** nenhum agora. **B)** `max:99999999.99` em criar e editar | **A** | A coluna é `decimal(38,2)`, nada quebra no banco, e o erro de 100 vezes some com o parse. Um teto é outra frente (backend, testes de backend); vira item de backlog se você quiser |
| D4 | Mensagem quando o valor não é lido | **A)** mensagem própria, por exemplo "Valor inválido. Use vírgula para os centavos, como em 1.234,56.", no cadastro, na edição e em Meus gastos. **B)** manter as de hoje | **A** | Hoje o cadastro diz só "Preencha descrição, valor e pagador corretamente." (`ExpenseForm.tsx:139`) e o diálogo não cita o formato (`SpendingExpenseDialog.tsx:90`); sem dizer o formato, recusar o `1.234` deixa a pessoa sem saber o que mudar |

## 5. Fora de escopo desta feature

- **Item 199** (saldo do grupo e soma das linhas divergem R$ 0,01, backend, issue #495): segue no backlog.
- **Teto de valor no servidor** (D3-A): fica para um item próprio, se você quiser.
- **Máscara ou formatação enquanto a pessoa digita:** só a leitura do texto muda; a aparência dos campos, não.
- **Mostrar o erro do valor antes de clicar em Salvar** no diálogo de Meus gastos (`shown = submitted ? errors : {}`).
- **Item 109** (cópias de formatadores de data) e o 013 (concluído): aqui muda a data inicial, não a exibição.
- **Validar no cliente uma data futura** no cadastro do grupo: quem decide é o servidor.
