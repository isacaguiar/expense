# Specify — `update()` de despesa confere a competência da nova data

> Feature: o `PUT /api/expenses/{id}` passa a recusar a edição que leva a despesa (ou as quotas) para uma competência já fechada, como o `store()` já faz ao criar. Origem: item de backlog BL-077 (issue #407), achado da TASK-401 da feature `rateio-parcelas-no-backend`.

Versão: 1.1 · Criado em: 20261222

> v1.1 (2026-12-22): decisões D1-A, D2-A, D3-A e D4-A aprovadas por ele; §3 vira "Decisões adotadas".

---

## 1. Problema

O histórico de uma competência fechada é imutável por desenho: `rejectIfCycleClosed` no `update()` e no `destroy()`, e `rejectIfCompetenceClosed` no `store()`. O `update()` só confere a competência da data **já gravada** (`ExpenseController.php:234`, `rejectIfCycleClosed($expense)` sobre `$expense->date_payment`). A **nova** `date_payment` do payload não é conferida. Um `PUT` move a despesa de uma competência aberta para uma fechada, e as quotas vão junto.

Desde a TASK-401 basta mandar só `date_payment`: o servidor refaz as quotas na data nova (`regeneratedQuotas`, `ExpenseController.php:485`). O web alcança isso: `ExpenseView.tsx` tem um `<input type="date">` editável (linha 410) e envia `date_payment` em todo salvamento (linha 309). Também vale mandar `quotas.*.date_expected` em ciclo fechado ao trocar o tipo.

Efeito: altera os valores de um mês já fechado. Se o ciclo não está selado, o resumo recalcula ao vivo e passa a mostrar a despesa ali; se está selado, a foto fica congelada e a quota nova fica fora dela.

## 2. Requisitos

### 2.1 Conferir o resultado final da edição

A conferência olha a data final e as quotas finais, não só o payload. Só roda quando a edição muda a data ou as quotas (uma edição de descrição ou de pagadores não é afetada). Reaproveita o 422 e o texto que o `store()` e o `rejectIfCycleClosed` já devolvem ("Não é possível alterar dados de uma competência já fechada.").

### 2.2 À Vista e Fixa: a regra do `store()`

Se a `date_payment` final é diferente da gravada, `rejectIfCompetenceClosed` sobre a nova data (fechada por data ou por fechamento manual ativo). Mesma regra de criar e de editar.

### 2.3 Parcelada: recusar só se todas as quotas finais caem em ciclo fechado

Como o `store()`: a Parcelada retroativa é permitida de propósito (ao menos uma parcela em ciclo aberto, `20260903-despesa-parcelada-retroativa`). Aplica-se às quotas finais, sejam as geradas pelo servidor ou as enviadas em `quotas`.

### 2.4 Quotas enviadas pelo cliente

`quotas.*.date_expected` entra na conferência (senão a brecha continua pelo `quotas`). O texto de recusa da Parcelada é o do `store()` ("Esta despesa parcelada está inteira em competências já fechadas…").

## 3. Decisões adotadas (D1 a D4, todas a opção A)

| # | Decisão | Opções | Adotada | Por quê |
|---|---|---|---|---|
| D1 | À Vista e Fixa | A) a mesma do `store()`<br>B) só recusar se a competência estiver selada | **A** | Uma regra só para criar e editar; B deixa editar mês fechado que ainda recalcula ao vivo. |
| D2 | Parcelada | A) a do `store()`: todas as quotas finais em ciclo fechado<br>B) qualquer quota nova em ciclo fechado | **A** | A Parcelada retroativa é permitida de propósito; B a quebraria na edição. |
| D3 | Quotas do cliente | A) conferir também<br>B) conferir só a `date_payment` | **A** | Senão a brecha continua por `quotas`. |
| D4 | Fixa: o `rejectIfCycleClosed` do topo pula a Fixa; o `store()` não pula. Editar a `date_payment` de uma Fixa para um mês fechado | A) conferir a nova data, como o `store()`<br>B) deixar como está (Fixa é recorrente, o template não é uma competência) | **A** | O `store()` recusa a Fixa criada em mês fechado; a edição não pode ser a porta dos fundos. A Fixa não regenera quotas, então só a data final é conferida. |

## 4. Fora de escopo desta feature

- O BL-113 (`store()` e `update()` não desfazem a selagem de ciclo quitado e ainda aberto), que toca no mesmo `update()`: item à parte.
- Mudar a conferência da data **já gravada** (`rejectIfCycleClosed` do topo) e a do `destroy()`.
- Qualquer mudança no `store()` ou no web (o 422 já é exibido pelo `apiErrorMessage`).
- Migration e rota nova: não há.
