# Specify — Edição de despesa sem corrida com o pagamento

> Feature: o `update()` de uma despesa deixa de apagar, sem erro, uma quota que o credor acabou de marcar como paga. Origem: item BL-078 do backlog (issue [#408](https://github.com/isacaguiar/expense/issues/408), achado A2 da revisão de segurança da TASK-403), promovido por ele em 2026-12-22 com escopo só neste item. A Triagem do BFF marcou o gatilho 1 (toca despesas, dado financeiro), por isso é feature e não bugfix leve.

Versão: 1.1 · Criado em: 20261222

---

## 1. Problema

Um pagamento que o credor confirmou pode desaparecer sem erro nem aviso: o saldo do grupo volta a cobrar o que já foi pago e o comprovante deixa de apontar para uma quota. A chance é pequena (janela de milissegundos), mas o dado é financeiro e só se recupera a mão.

## 2. Achados confirmados (código lido em 2026-12-22)

### 2.1 A conferência "alguma quota paga" está fora da trava

`ExpenseController::update()` lê `$anyQuotaPaid` em `ExpenseController.php:289` (`$expense->quotas()->where('paid', true)->exists()`), sem transação nem trava. Só depois, em `DB::transaction` (`:352`), apaga as quotas (`$expense->quotas()->delete()`, `:365`) e as recria com `paid => false` (`:367-373`). Um `pay()` do credor que grave entre a leitura e o `delete` tem a quota paga apagada e recriada não paga. O comentário em `:361` ("Seguro: só alcançado depois de confirmar acima que nenhuma quota está paga") só vale sem concorrência.

O bloco alcança dois caminhos que apagam e recriam: a troca de tipo (`$newQuotas` montado em `:303-339`) e a regeneração por valor, data ou número de parcelas (`regeneratedQuotas`, `:346`, helper em `:454`). FIXED fica fora (`:287`).

### 2.2 O `pay()` tem o defeito espelhado: grava sem trava e sem reler

`pay()` resolve a quota em `:1401` (`resolveQuotaForCycle`) e só depois faz `$quota->update($update)` (`:1424`), sem transação e sem `lockForUpdate()`. Se o `update()` da despesa apagar e recriar as quotas **entre** esses dois pontos, o `UPDATE` do `pay()` atinge 0 linhas: a resposta é de sucesso, a notificação `expensePaid` sai e o comprovante já foi gravado em disco, mas nada ficou pago no banco. É o mesmo dano visto do outro lado e **não** é fechado só com a releitura dentro do `update()`. O `unpay()` já usa o padrão certo (`Quota::whereKey(...)->lockForUpdate()->first()` dentro de transação, `:1510-1511`).

### 2.3 A checagem de adiantamento tem a mesma janela

A recusa por adiantamento (`blocksQuotas`, `:262`) também roda fora da transação. As linhas de `ex_quota_prepayments` apontam para a quota com `onDelete('cascade')` (`2026_11_29_000000_create_ex_quota_prepayments_table.php:35`), então apagar a quota apaga um adiantamento aceito ou pendente que um envio acabou de gravar. O efeito é o mesmo tipo de perda silenciosa de dado financeiro (o desconto no acerto some).

### 2.4 O que já existe e se reaproveita

- O 422 de hoje: "Não é possível editar uma despesa parcelada depois que a primeira parcela foi paga." (`:296`) e "Não é possível alterar o valor ou o tipo de uma despesa já paga." (`:300`).
- O padrão de trava do `unpay()` e do `updatePaymentProof` (`:1636-1640`): transação, `lockForUpdate()`, releitura, recusa dentro da trava.

## 3. Requisitos e decisões

### 3.1 Regras adotadas

| # | Regra |
|---|---|
| R1 | A conferência de "alguma quota paga" que vale é a feita **dentro** da transação, com trava (`lockForUpdate()`), imediatamente antes de apagar. A de antes da transação continua, para responder rápido. |
| R2 | Achando quota paga sob a trava, devolve o mesmo 422 e as mesmas mensagens de hoje, sem escrever nada (nem a despesa, nem os pagadores). |
| R3 | Despesa FIXED continua fora, como hoje. |
| R4 | **D1-B:** o `pay()` também escreve dentro de transação: trava a quota (`lockForUpdate()`), relê e, se ela sumiu, recusa sem gravar nada (nem arquivo de comprovante, nem aviso). |
| R5 | **D2-A:** a regra vale para a troca de tipo e para a regeneração por valor, data ou número de parcelas. |
| R6 | **D3-A:** teste determinístico que injeta o outro pedido com `DB::beforeExecuting` na consulta `FOR UPDATE` de `ex_quotas` (padrão de `PrepaymentRaceLocksTest`), sem duas conexões. |
| R7 | **D4-A:** a releitura sob trava também refaz a conferência de adiantamento (`blocksQuotas`) antes de apagar, com o mesmo 422 de hoje. |

### 3.2 Decisões

Aprovadas por ele em 2026-12-22: D1-B, D2-A, D3-A, D4-A (viraram R4 a R7). Nada em aberto.

## 4. Fora de escopo desta feature

- Despesa FIXED e a materialização das ocorrências (`materializeFixedOccurrenceQuota`).
- Outros endpoints que apagam quotas ou despesas (`destroy`, `stopRecurrence`) e a exclusão física do grupo (BL-095).
- A corrida entre `pay()` e `unpay()` sobre a mesma quota, que já é travada.
- Mudança de contrato de API, de mensagem ou de status code: tudo permanece igual (R2).
- Outros itens do backlog (BL-077 e BL-113, que também mexem no `update()`, ficam para features próprias).
