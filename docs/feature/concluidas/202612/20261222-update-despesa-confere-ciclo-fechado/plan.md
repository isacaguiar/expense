# Plan — `update()` de despesa confere a competência da nova data

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261222

---

## 0. Visão geral

Uma única mudança de código, em `ExpenseController::update()`, mais uma extração pequena para o `store()` e o `update()` usarem a mesma regra. Sem migration, sem rota, sem mudança no web (o 422 já aparece pelo `apiErrorMessage`). O arquivo de teste novo é `backend/tests/Feature/ExpenseUpdateClosedCompetenceTest.php`.

## 1. Conferir o resultado final (specify §2.1)

- **Onde:** em `update()`, depois que `$changingType`, `$anyQuotaPaid` e `$newQuotas` estão decididos (hoje termina em `ExpenseController.php` ~linha 330) e **antes** da `DB::transaction`. Nada é gravado antes da recusa.
- **Variáveis do resultado final:** `$finalType = $changingType ? $data['expense_type'] : $expense->expense_type`; `$dateChanged = array_key_exists('date_payment', $data) && Carbon::parse($data['date_payment'])->toDateString() !== $expense->date_payment->toDateString()`.
- **Por que `$dateChanged` e não "a data veio no payload":** o web reenvia `date_payment` em todo salvamento; só a data diferente da gravada é movimento. A data gravada já passou pelo `rejectIfCycleClosed` do topo, então reenviá-la não precisa de conferência nova (specify R2 da issue).
- **Texto e status:** os mesmos de hoje (422, "Não é possível alterar dados de uma competência já fechada." e o texto da Parcelada inteira em ciclo fechado). Não há resposta nova.

## 2. À Vista e Fixa: a regra do `store()` (specify §2.2, D1-A e D4-A)

- Se `$finalType !== 'IN_INSTALLMENTS'` e `$dateChanged`: `rejectIfCompetenceClosed($expense->group, Carbon::parse($data['date_payment']))`, devolvendo a resposta se houver.
- **Não depende de `$newQuotas`:** uma À Vista com quota paga muda só a `date_payment` sem refazer quotas (a quota paga trava valor e tipo, não a data). Condicionar a `$newQuotas` deixaria essa porta aberta.
- **Fixa (D4-B', specify v1.2):** o `rejectIfCycleClosed` do topo a pula e o `store()` não. A data da Fixa é a âncora da recorrência, e uma Fixa antiga a tem num mês fechado. Por isso ela só é recusada quando a nova data cai numa competência **diferente** da gravada (`BillingCycle::cycleFor(...)['start']` diferente) e fechada; ajustar o dia dentro da mesma competência segue permitido (`ExpenseControllerShowUpdateDestroyTest`, `test_update_of_the_total_value_of_a_fixed_expense_leaves_its_quotas_alone`). A Fixa não regenera quotas, então só a data final é conferida.
- **Por que reaproveitar `rejectIfCompetenceClosed` e não escrever outra:** ele já cobre fechamento por data (`BillingCycle::statusFor`) e fechamento manual ativo (`isManuallyClosedAndActive`), "único ponto de checagem" por comentário do próprio código.

## 3. Parcelada: só recusar se todas as quotas finais caem em ciclo fechado (specify §2.3 e §2.4, D2-A e D3-A)

- Se `$finalType === 'IN_INSTALLMENTS'` e `$newQuotas !== null`: aplicar a regra "todas em ciclo fechado" sobre `$newQuotas`, que já traz as quotas finais, sejam as geradas pelo servidor (`regeneratedQuotas`/`generateQuotas`) ou as enviadas pelo cliente em `quotas` (D3-A). Uma conferência só cobre os dois casos.
- **`$newQuotas === null` numa Parcelada** significa edição sem mudança de data, valor ou parcelas: não há o que conferir.
- **Extração:** o `store()` tem hoje a regra inline (`$allQuotasClosed = collect($quotas)->every(... BillingCycle::statusFor(...) === 'closed')` mais a mensagem). Vira um método privado `rejectIfAllQuotasClosed(Group $group, iterable $quotas): ?JsonResponse` chamado nos dois lugares, para criar e editar não divergirem. O texto da mensagem não muda (os testes do `store()` em `ExpenseControllerStoreTest.php:549` e `ExpenseControllerStorePaymentTest.php:880` seguem intactos e são a rede da extração).
- **Por que não "qualquer quota" (D2-B):** quebraria a Parcelada retroativa, permitida de propósito (`20260903-despesa-parcelada-retroativa`).

## 4. O que fica de fora do código

- O fechamento manual que acontece **entre** a conferência e a gravação (corrida com `closeCycle`): fora desta feature, como já é no `store()`, que também confere antes de gravar. Se aparecer vontade de travar, é item de backlog à parte.
- `destroy()` e o `rejectIfCycleClosed` do topo: inalterados.

## 5. Testes

`ExpenseUpdateClosedCompetenceTest` (Carbon `setTestNow`, grupo com `closing_day` fixo, como `ExpenseControllerShowUpdateDestroyTest`):

| Caso | Esperado |
|---|---|
| À Vista, `date_payment` para mês fechado por data | 422 "competência já fechada"; nada gravado (despesa e quota iguais) |
| À Vista, para mês com fechamento manual ativo | 422 |
| À Vista, para mês aberto | 200, quota na data nova |
| À Vista, mesma data reenviada (como o web) | 200 sem conferência nova |
| À Vista **com quota paga**, só a data para mês fechado | 422 (a porta sem `$newQuotas`) |
| Fixa, `date_payment` para mês fechado vindo de outra competência | 422 |
| Fixa, para mês aberto | 200 |
| Fixa com a data em mês fechado, ajustando o dia no mesmo mês | 200 |
| Fixa com a data em mês fechado, indo para outro mês fechado | 422 |
| Parcelada, nova data com todas as parcelas em fechado | 422 com o texto da Parcelada |
| Parcelada, nova data com ao menos uma parcela em ciclo aberto | 200 (retroativa continua valendo) |
| Troca À Vista→Parcelada com `quotas` todas em fechado | 422 (D3-A) |
| Troca À Vista→Parcelada com `quotas` com uma em aberto | 200 |
| Edição só de descrição numa despesa qualquer | 200, sem conferência nova |

Mutantes obrigatórios: sem a conferência da À Vista, 3 ou mais falham; sem a exceção da mesma competência da Fixa, o caso do ajuste de dia falha; sem a conferência independente de `$newQuotas`, o caso da quota paga falha. Regressão: `ExpenseControllerStoreTest`, `ExpenseControllerStorePaymentTest`, `ExpenseControllerShowUpdateDestroyTest`, `ExpenseUpdatePayRaceTest` e a suíte backend completa.

## 6. Documentação

- `docs/sdd/06-context-backend.md`: uma frase na convenção de competência fechada dizendo que `update()` confere a data final e as quotas finais pelas mesmas funções do `store()` (versão sobe).
- `implementation.md` registra cada task com comando e resultado.

## 7. Revisão de segurança

A mudança é só recusa de gravação (mais restritiva), em rota que trata dado financeiro. O `security-reviewer` roda uma vez no fim, como na feature anterior.

## 8. Ordem de execução

1. Extração `rejectIfAllQuotasClosed` (refatoração pura, `store()` verde antes de tudo).
2. Conferência no `update()` com os testes novos.
3. Documentação.
4. Revisão de segurança.

A 2 depende da 1. Sem outra dependência.
