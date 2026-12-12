# Specify — Categoria sugerida da despesa

> Feature: acrescentar ao cadastro e à edição da despesa do grupo um campo opcional de **categoria sugerida**, que vira o ponto de partida da categoria de cada participante em "Meus gastos"; cada pessoa continua trocando só a sua. Origem: [backlog 171](../../../../backlog/concluidos/categoria-sugerida-da-despesa.md), nascido de uma conversa de 2026-12-11 depois da feature de "Meus gastos" (item 170) e feito depois do item 172, que refez a linha e o seletor de categoria da tela.

Versão: 1.0 · Criado em: 20261211 · Status: aprovado

---

## 1. Problema

A categoria de uma despesa de grupo é **privada e por pessoa** (`ex_expense_classifications`, uma linha por usuário e despesa, `backend/app/Models/ExpenseClassification.php`) e só se define depois, na tela "Meus gastos". O formulário de despesa do grupo (`frontend/src/pages/ExpenseForm.tsx`) não tem categoria, então quase ninguém classifica o que acabou de lançar. Resultado: o aviso "R$ X sem categoria" da visão "Por categoria" cresce sem parar, e o "Meus gastos" fica útil só para quem tem paciência de classificar item por item.

Quem lança a despesa é a pessoa que sabe o que comprou. Se ela puder dizer a categoria na hora, os outros participantes recebem a despesa já classificada e só mexem se discordarem.

## 2. Requisitos

### 2.1 Campo no cadastro e na edição

- O cadastro (`POST /api/expenses`, `ExpenseController::store`) e a edição (`PUT /api/expenses/{id}`, `ExpenseController::update`) aceitam `suggested_category`, **opcional**, com as mesmas 6 chaves fixas de `SpendingCategory::keys()` (`food`, `housing`, `transport`, `health`, `leisure`, `other`) e `null`. Valor fora da lista é 422, com a mensagem no estilo das demais ("Escolha uma categoria da lista.").
- Nova coluna `ex_expenses.suggested_category` (`string(20)`, **nula**), aditiva: as despesas antigas ficam sem sugerida (decisão D2). Entra em `Expense::$fillable`.
- No formulário (`ExpenseForm.tsx`) e na edição (`ExpenseView.tsx`) o campo é um seletor opcional "Categoria (sugerida)", com as 6 categorias e a opção vazia. Deixar em branco continua válido e não muda nada do que existe.
- **Quem pode mudar a sugerida** é quem já pode editar a despesa: o criador ou o pagador (`authorizeExpenseOwner`, `ExpenseController.php:2102`). Sem permissão nova.
- **Competência fechada:** `update()` já recusa **qualquer** edição de despesa cuja competência está fechada (`rejectIfCycleClosed`, `ExpenseController.php:498`, 422), exceto despesa fixa. A sugerida segue essa mesma regra, sem exceção (decisão D1, que **corrige** a recomendação do item de backlog: ele supunha que a edição valia em ciclo fechado, e hoje não vale).
- O cadastro com chave de idempotência (`client_request_id`) passa a considerar `suggested_category` na impressão digital: a mesma chave com outra categoria é o 409 de hoje (`ExpenseRequestFingerprint`), e o reenvio idêntico devolve a despesa existente.
- A sugerida é um dado **compartilhado da despesa**: quem já lê a despesa a vê na resposta da API. Não é segredo e não revela a classificação de ninguém.

### 2.2 Classificação em branco de propósito

- Hoje "sem classificação" é a **ausência** de linha em `ex_expense_classifications`; `PUT /api/me/spending/classifications/{expenseId}` com `category: null` apaga a linha (`ExpenseClassificationController.php:36`).
- Para a pessoa poder dizer "quero esta em branco, mesmo com sugerida", `ex_expense_classifications.category` passa a aceitar **vazio** (coluna nula): uma linha com vazio significa "deixei em branco de propósito" e **vence a sugerida**.
- Contrato do `PUT`, aditivo, sem quebrar quem existe: `category: "<chave>"` grava a categoria; **`category: "none"`** grava a linha em branco; **`category: null`** continua apagando a linha, e agora significa "voltar à sugerida" (sem sugerida, é o mesmo que estar sem categoria). A resposta devolve a categoria **efetiva** e o rótulo, como hoje (decisão D5).

### 2.3 Precedência em "Meus gastos"

Para cada pessoa e cada despesa de grupo, a categoria mostrada é, nesta ordem:

1. a escolha dela, se existe linha: a chave, ou vazio (então "Categoria não informada");
2. senão, a `suggested_category` da despesa, se existe e é válida;
3. senão, "Categoria não informada".

- A escolha de outra pessoa **nunca** aparece. Lançamento privado (`ex_personal_expenses`) não muda: já tem categoria própria.
- A mesma regra vale **na lista, no total por categoria (`by_category`) e no filtro `category`** (inclusive `none`), porque o servidor resolve a categoria uma vez por item e todo o resto parte dela (`PersonalSpendingService::items`, `:153-167`, e `matchesCategory`, `:274`). Os três nunca divergem.
- Vale também para itens de **ciclo selado** (lidos do snapshot): a categoria vem da despesa atual. Como a edição fica travada em competência fechada (2.1), a sugerida de uma despesa em ciclo selado não muda.
- Se a sugerida mudar depois (em despesa ainda editável), quem nunca escolheu passa a ver a nova; quem escolheu (inclusive em branco) não muda.
- **Sem consulta por despesa:** o número de consultas do mês continua fixo, não cresce com grupos nem ciclos selados (`PersonalSpendingQueryBudgetTest`). Se a regra exigir uma consulta a mais, o orçamento é atualizado de propósito, no mesmo teste, e continua constante.

### 2.4 Seletor de categoria na tela "Meus gastos"

A escolha de categoria da linha de cota de grupo (menu aberto pelo ícone, feito no item 172) passa a ter:

- as 6 categorias, que gravam a chave;
- **"Categoria não informada"**, que grava o vazio e vence a sugerida;
- **"Voltar à sugerida"**, **só quando a despesa tem sugerida**, que apaga a linha da pessoa.

O item da API passa a dizer se a despesa tem sugerida e qual é (para o menu saber se mostra "Voltar à sugerida" e qual categoria ela é). A linha compacta continua mostrando a categoria **efetiva**; não ganha selo novo (decisão D4).

### 2.5 O que não muda

- Quem classifica continua sendo o próprio usuário, só em despesa em que participa e em grupo em que é membro vivo (404 uniforme para o resto, como hoje).
- Nenhum log grava categoria, descrição ou id de despesa. Nenhum evento de analytics novo.
- O rótulo "Categoria não informada" e a chave `none` do filtro já vieram do item 172.

## 3. Critérios de aceite

| # | Dado | Então |
|---|---|---|
| CA-01 | Cadastrar despesa de grupo escolhendo "Alimentação" | A despesa grava `suggested_category = food`; a Ana e o Bruno, que nunca classificaram, veem o item em "Alimentação" em "Meus gastos". |
| CA-02 | Cadastrar sem escolher categoria | Funciona como hoje; a despesa fica sem sugerida e o item aparece em "Categoria não informada". |
| CA-03 | A Ana escolhe "Transporte" para a despesa que tem sugerida "Alimentação" | Só a Ana vê "Transporte"; o Bruno continua vendo "Alimentação". |
| CA-04 | A Ana escolhe "Categoria não informada" numa despesa com sugerida | Ela vê "Categoria não informada" e a escolha persiste; o Bruno continua vendo a sugerida. |
| CA-05 | A Ana usa "Voltar à sugerida" | A linha dela some e ela volta a ver a sugerida. A opção só existe quando a despesa tem sugerida. |
| CA-06 | O criador muda a sugerida de "Alimentação" para "Lazer" numa despesa editável | Quem nunca escolheu passa a ver "Lazer"; quem já escolheu (inclusive em branco) não muda. |
| CA-07 | Tentar mudar a sugerida de despesa em competência fechada | 422 com a mensagem de competência fechada, como qualquer outra edição; despesa fixa continua editável. |
| CA-08 | Quem não é criador nem pagador tenta mudar a sugerida | 403, como hoje. |
| CA-09 | `suggested_category` fora da lista no cadastro ou na edição | 422 "Escolha uma categoria da lista.". |
| CA-10 | Lista, `by_category` e filtro (`category=food`, `category=none`) de um mês com sugeridas, escolhas e brancos | Os três concordam item a item; a soma de `by_category` é o `total`. |
| CA-11 | Mês com 50 grupos e 12 ciclos selados | O número de consultas é o mesmo com 1 ou com 50 grupos (orçamento fixo). |
| CA-12 | Reenvio do cadastro com a mesma chave e a mesma categoria / com outra categoria | Devolve a despesa existente / 409. |
| CA-13 | `PUT .../classifications/{id}` com `"none"`, com uma chave e com `null` | Grava em branco / grava a chave / apaga a linha; resposta com a categoria efetiva e o rótulo. |
| CA-14 | Despesa antiga, anterior à feature | Sem sugerida; tudo se comporta como antes, e nenhuma classificação existente muda. |
| CA-15 | Leitor de tela no seletor do formulário e no menu de "Meus gastos" | Todas as opções têm nome acessível; "Voltar à sugerida" diz qual é a categoria; nenhuma informação depende só de cor. |

## 4. Decisões

Já adotadas (do item de backlog e da conversa de 2026-12-11): coluna `suggested_category` aditiva; seletor com as 6 categorias fixas; precedência escolha da pessoa → sugerida → não informada; "em branco de propósito" vence a sugerida; a escolha de outra pessoa nunca aparece; lançamento privado não muda; a ordem vem depois do item 172.

A fechar agora (as recomendações abaixo valem se você não disser o contrário):

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Mudar a sugerida em competência fechada | A) permitir só a sugerida, abrindo uma exceção no `rejectIfCompetenceClosed`<br>B) permitir mas o ciclo selado guardar a categoria do momento<br>C) seguir a regra atual: **bloqueado**, como qualquer edição da despesa | **C** | O item de backlog recomendava A por achar que a edição valia em ciclo fechado; **o código mostra o contrário** (422 em toda edição). A exceção mexeria no ponto único de checagem de competência por um dado de visão, e a pessoa ainda pode trocar a **sua** categoria em "Meus gastos" em qualquer mês. |
| D2 | Despesas que já existem | A) ficam sem sugerida<br>B) copiar a categoria do criador, se ele já classificou | **A** | B misturaria uma escolha privada com um dado compartilhado, sem o criador ter concordado. |
| D3 | Avisar os participantes quando a sugerida mudar | A) não avisar<br>B) notificação na plataforma | **A** | É só um padrão de visão; um aviso por mudança vira ruído. |
| D4 | Mostrar a sugerida na lista da despesa dentro do grupo (Despesas, Home, Pagamentos) | A) não, só em "Meus gastos"<br>B) selo discreto na linha | **A** | Mantém o escopo; o relatório por categoria dentro do grupo está fora deste item. |
| D5 | Como o `PUT` de classificação distingue "em branco" de "voltar à sugerida" | A) `"none"` = em branco, `null` = apagar a linha (aditivo)<br>B) `null` passa a significar em branco e um verbo novo apaga a linha | **A** | Mantém o `null` atual funcionando e os testes de hoje; o item 172 e o seletor usam o `null` para "Categoria não informada", e passam a usar `"none"` (que já é a chave do filtro). |
| D6 | Sem sugerida, "Categoria não informada" grava linha em branco | A) grava sempre a linha em branco<br>B) só grava se a despesa tem sugerida; senão apaga a linha | **A** | Uma regra só e sem ramificação; o resultado visível é o mesmo hoje, e vale se alguém sugerir depois ("deixei em branco de propósito"). |

## 5. Fora de escopo desta feature

- Categoria personalizada (lista editável): a lista segue fixa em código.
- Relatório ou filtro por categoria **dentro do grupo**, e selo da sugerida nas listas do grupo (D4).
- Qualquer mudança no lançamento privado.
- Copiar categorias já dadas para despesas antigas (D2) e notificar mudanças (D3).
- Exclusão de conta (item 072): `PersonalSpendingPurger` já apaga as classificações do titular; a sugerida é da despesa e não é dado pessoal do usuário.
- Promoção `dev` → `main` e tag: gate humano, à parte.
