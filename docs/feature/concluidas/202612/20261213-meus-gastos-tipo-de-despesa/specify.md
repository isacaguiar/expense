# Specify — Meus gastos: tipo de despesa e exclusão por mês

> Feature: o lançamento individual de "Meus gastos" passa a ter o tipo de despesa do grupo (À Vista, Parcelada, Fixa), com exclusão que respeita o tipo e o mês. Pedido novo do usuário (2026-12-13), na sequência da feature `docs/feature/concluidas/202612/20261206-controle-de-gastos-pessoais/` (item 170 do backlog).

Versão: 1.0 · Criado em: 20261213

---

## 1. Problema

Em "Meus gastos" (`/meus-gastos`), o formulário "Adicionar despesa" pede só descrição, valor, data e categoria (`frontend/src/components/SpendingExpenseDialog.tsx`; tabela `ex_personal_expenses`, `backend/app/Http/Requests/PersonalExpenseRequest.php`). Todo lançamento individual vale uma vez só, no mês da data. Quem controla um gasto que se repete (aluguel, assinatura) ou uma compra parcelada precisa relançá-lo todo mês. A despesa de grupo já tem os três tipos (`ex_expenses.expense_type`: `IN_CASH` À Vista, `IN_INSTALLMENTS` Parcelada, `FIXED` Fixa), e a lista de "Meus gastos" não mostra o tipo de nenhum item.

## 2. Requisitos

### 2.1 Tipo no cadastro do lançamento individual

O formulário ganha o campo **Tipo**: À Vista (padrão), Parcelada ou Fixa, com a mesma semântica do grupo.

- **À Vista:** vale uma vez, no mês da data. É o comportamento de hoje; os lançamentos já gravados continuam À Vista, sem ação do usuário.
- **Parcelada:** o valor informado é o **total**; o campo **Parcelas** aparece só neste tipo. O total é dividido em N parcelas, uma por mês a partir do mês da data (dia limitado ao último dia do mês), com o mesmo rateio e arredondamento das parcelas do grupo (`backend/app/Support/InstallmentSchedule.php`). Mínimo 2 parcelas e máximo `InstallmentSchedule::MAX_INSTALLMENTS` (120), os limites do grupo. Cada parcela entra no total do mês em que vence.
- **Fixa:** o valor informado é o valor **mensal**. O lançamento aparece em todo mês, do mês da data em diante, no mesmo dia (ou no último dia do mês, se o dia não existir), até ser encerrado (2.3).
- A data continua entre 01/01/2020 e o último dia do mês atual. Parcelada e Fixa começam, portanto, no mês atual ou antes; as parcelas e ocorrências posteriores aparecem quando a navegação chega a esses meses (hoje a tela não avança além do mês atual).
- A categoria vale para todas as ocorrências do lançamento.

### 2.2 Tipo na lista

Cada item de "Meus gastos" mostra o tipo: **À Vista**, **Parcelada n/N** ou **Fixa**, tanto nas visões "Por dia" e "Por categoria" quanto nos lançamentos individuais e nas cotas de grupo. Nas cotas de grupo é só exibição: o cálculo delas não muda. A parcela "n/N" que a cota de grupo já tem continua igual.

### 2.3 Exclusão por tipo, só no lançamento individual

Excluir é feito no mês que está na tela:

| Tipo | Regra |
|---|---|
| À Vista | Exclui o lançamento (como hoje). |
| Fixa | Encerra o lançamento **a partir do mês que está na tela**: esse mês e os seguintes deixam de mostrá-lo; os meses anteriores continuam com ele. Excluir no mês inicial equivale a excluir o lançamento todo. |
| Parcelada | Só pode excluir enquanto o **mês atual ainda é o mês da primeira parcela**. Depois que esse mês passou, a exclusão é recusada, com mensagem clara, e as parcelas continuam. |

A confirmação de exclusão diz o que vai acontecer conforme o tipo ("Encerra esta despesa fixa a partir de <mês>", "Excluir" simples; para parcelada já iniciada, o botão Excluir não é oferecido e o motivo é explicado).

### 2.4 Edição

- O tipo e o número de parcelas **não mudam** depois do cadastro.
- Parcelada já iniciada (mês atual depois do mês da primeira parcela): só descrição e categoria podem ser editadas; valor e data ficam travados.
- Fixa: o valor editado vale para todos os meses exibidos (a projeção usa o valor atual, como na fixa do grupo). A data inicial pode ser editada.
- À Vista: como hoje.

### 2.5 Regras que não mudam

- **Despesas de grupo, seu cadastro, exclusão, ciclos, rateio e a regra de encerrar recorrência** ficam intactos. Nada da exclusão por mês vale para a cota de grupo na tela do usuário.
- Privacidade: todo acesso continua filtrado pelo usuário do token; lançamento alheio ou inexistente responde o mesmo 404; nada de valor ou descrição em log.
- A exclusão de conta continua removendo todos os lançamentos do titular (`PersonalSpendingPurger`).
- Contrato de API em snake_case, valores já calculados no servidor; o app Flutter (`app/`) ainda não consome esse contrato, e a feature só registra o novo contrato.

## 3. Decisões e pontos abertos

| # | Ponto | Adotado | Observação |
|---|---|---|---|
| D1 | Semântica da Parcelada e da Fixa | Igual ao grupo | Decidido pelo usuário em 2026-12-13. |
| D2 | Regra de exclusão por tipo | Tabela de 2.3 | Decidido pelo usuário em 2026-12-13. |
| D3 | Limite de parcelas | 2 a 120, igual ao grupo | Reuso de `InstallmentSchedule`; confirmar na revisão. |
| D4 | Data máxima do cadastro | Fim do mês atual, como hoje | Confirmar na revisão: não se cadastra lançamento que começa em mês futuro. |
| D5 | Parcelada já iniciada | Só recusar a exclusão | "Cancelar parcelas restantes" ficaria como item de backlog, se o usuário quiser. |

## 4. Fora de escopo desta feature

- Qualquer mudança nas despesas de grupo ou na exclusão/ocultação de cotas de grupo em "Meus gastos".
- Mudar o tipo de um lançamento já criado.
- Cancelar só as parcelas restantes de uma parcelada iniciada.
- Navegar para meses futuros em "Meus gastos".
- Implementar o contrato novo no app Flutter.
