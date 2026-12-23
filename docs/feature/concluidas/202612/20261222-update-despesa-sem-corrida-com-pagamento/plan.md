# Plan — Edição de despesa sem corrida com o pagamento

> Traduz `specify.md` (v1.1, aprovado em 2026-12-22, com D1-B, D2-A, D3-A e D4-A) em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261222

---

## 0. Resumo

**Abordagem:** só backend, só `ExpenseController`, sem migration e sem rota nova. O `update()` passa a travar e reler as quotas **dentro** da transação, imediatamente antes de apagar, e recusa sem escrever nada se achar quota paga ou adiantamento. O `pay()` passa a gravar dentro de transação, travando a quota e relendo. As duas pontas seguem a ordem de trava que o resto do código já usa (quota primeiro, depois o que depende dela), então não cria deadlock novo.

Gatilhos da Triagem: só o 1 (despesas), por isso `security-reviewer` na revisão final. Sem migration (gatilho 2 desmarcado) e sem mudança de contrato, com **uma exceção só na corrida**: o `pay()` ganha um 409 quando a quota some entre a leitura e a escrita (§2).

## 1. `update()`: releitura sob trava (R1, R2, R5, R7)

**Onde:** `ExpenseController::update()`, bloco `DB::transaction` (`ExpenseController.php:352`).

**Mudança**
- A pré-checagem de `:289` e a de adiantamento (`:262`) ficam como estão, para responder rápido (R1).
- Quando `$newQuotas !== null` (é o único caso que apaga quotas, tanto na troca de tipo quanto na regeneração, R5), a transação começa com `$locked = Quota::where('expense_id', $expense->id)->lockForUpdate()->get()`, antes de `$expense->update(...)`.
- Sob a trava, `$locked->contains('paid', true)` recusa com os mesmos textos de hoje; `app(QuotaPrepaymentService::class)->blocksQuotas($group, $locked->pluck('id'))` recusa com "Esta despesa tem adiantamento e não pode ser alterada." (R7). A conferência de adiantamento só roda aqui quando a pré-checagem não rodou (ela só roda se o payload toca `PREPAYMENT_LOCKED_FIELDS`), então vale para qualquer caminho que apague.
- A closure devolve a recusa (string ou `null`) em vez de lançar; o `422` sai depois da transação. A recusa vem **antes** do `$expense->update()`, então nada é escrito (R2): nem a despesa, nem os pagadores.
- Texto da recusa por quota paga: o mesmo da pré-checagem, escolhido pelo tipo atual da despesa (`IN_INSTALLMENTS` -> "Não é possível editar uma despesa parcelada depois que a primeira parcela foi paga."; senão -> "Não é possível alterar o valor ou o tipo de uma despesa já paga."). As duas frases viram constantes da classe, usadas pela pré-checagem e pela releitura, para não divergirem.
- O comentário `:361` ("Seguro: só alcançado depois de confirmar acima...") passa a dizer que a confirmação é a releitura sob trava.

**Por que assim e não de outro jeito**
- Travar só as quotas (e não a despesa) segue o padrão de `unpay()` (`:1510-1511`) e de `updatePaymentProof` (`:1636`), e basta: quem escreve em quota (`pay`, `unpay`, adiantamento, decisão) trava a quota.
- Travar antes do `$expense->update()` evita escrever e depois desfazer; a recusa não precisa de rollback explícito.
- Lock order: o `update()` trava quotas e depois lê adiantamentos (`blocksQuotas`); o envio e a decisão do adiantamento travam a quota e depois a linha do adiantamento (TASK-707 da 075). Mesma ordem, sem ciclo.

## 2. `pay()`: escrita sob trava (R4)

**Onde:** `ExpenseController::pay()`, de `:1401` a `:1424`.

**Mudança**
- A resolução da quota (`resolveQuotaForCycle`) fica como está (ela decide a quota e, para FIXED, materializa a ocorrência).
- A gravação (`$quota->update($update)`) passa a rodar em `DB::transaction`: `Quota::whereKey($quota->id)->lockForUpdate()->first()`; se vier `null` (o `update()` da despesa apagou e recriou as quotas), devolve **409** "A despesa foi alterada enquanto o pagamento era enviado. Atualize a tela e tente de novo.", sem gravar nada.
- `$wasPaid` e `$previousProofPath` passam a ser lidos da quota **travada**, não da lida antes (o valor lido antes pode estar velho).
- O comprovante novo é gravado em disco **antes** (`ProofStorage::store`, `:1414`). Na recusa 409, o arquivo recém-gravado é removido com `ProofStorage::deleteIfUnreferenced`, para não ficar órfão. O aviso `Notifier::expensePaid` e o `dispatch` do WhatsApp só saem depois da gravação confirmada (já saem depois; só garantir que a recusa retorne antes).
- Nada muda no corpo de sucesso, nem no 422 de "sem ocorrência".

**Por que 409:** a quota que o cliente viu não existe mais porque a despesa mudou; é conflito de estado, não validação do que ele mandou. É a única resposta nova da feature e só aparece na corrida.

**Por que não reresolver e tentar de novo:** esconderia do credor que a despesa mudou (valor, data) e o pagamento cairia numa quota diferente da que ele viu. Recusar e pedir que atualize é o comportamento seguro para dado financeiro.

## 3. Testes (R6)

Padrão: `DB::beforeExecuting` na primeira consulta `FOR UPDATE` de `ex_quotas` (o helper `onFirstQuotaLock` de `PrepaymentRaceLocksTest.php:44`), com `DatabaseTransactions`. Arquivo novo `tests/Feature/ExpenseUpdatePayRaceTest.php` (extrair o helper para um trait só se a duplicação passar de um método). Sem a trava a consulta `FOR UPDATE` não existe e o outro pedido nunca é injetado, então o teste falha sem a correção.

| Caso | Injeta antes da trava | Esperado |
|---|---|---|
| `update` regenera por valor; quota paga entre a pré-checagem e a trava | marca a quota como paga | 422 com o texto de despesa paga; quota segue paga; despesa e pagadores intactos |
| `update` troca de tipo (À Vista -> Parcelada), mesma corrida | idem | 422; nada escrito |
| `update` regenera por data, mesma corrida | idem | 422 |
| `update` regenera; adiantamento aceito entre a pré-checagem e a trava | cria linha de adiantamento aceita | 422 "Esta despesa tem adiantamento e não pode ser alterada."; quota e adiantamento preservados |
| `update` sem corrida (regressão) | nada | 200, quotas refeitas como hoje |
| `update` FIXED (regressão) | nada | sem consulta de trava de quotas nem recusa (R3) |
| `pay` com a quota apagada e recriada entre a resolução e a gravação | apaga a quota (simula o `update`) | 409; nenhuma quota paga; arquivo de comprovante removido; sem `expensePaid` |
| `pay` sem corrida (regressão) | nada | 200 igual ao de hoje (suíte `ExpenseControllerPayTest` e `ExpenseControllerShowUpdateDestroyTest` seguem verdes) |

**Mutantes (obrigatórios, no registro):** (a) tirar a releitura sob trava do `update()` faz os 4 primeiros casos falharem; (b) tirar a conferência de adiantamento sob trava faz o do adiantamento falhar; (c) tirar a trava do `pay()` faz o do 409 falhar.

## 4. Docs

`docs/sdd/06-context-backend.md`: uma linha de convenção ("quota que `update` apaga é relida sob trava; `pay` grava sob trava e devolve 409 se a quota sumiu"), com bump de versão. `01-specify.md` não muda: não há regra de produto nova.

## 5. Riscos e o que não muda

- A trava deixa o `update()` esperar o `pay()` (e vice-versa) por milissegundos; sem efeito perceptível.
- Despesa com muitas quotas: `lockForUpdate()->get()` carrega as linhas de uma despesa (teto de `InstallmentSchedule::MAX_INSTALLMENTS`), sem impacto.
- Contrato: só o 409 do §2, só na corrida. O frontend já mostra a mensagem de erro de qualquer resposta de `pay`; conferir na task do §2 e, se não mostrar, tratar como achado novo (não expande esta feature).
- Sem migration, sem rota nova, sem hard delete.
