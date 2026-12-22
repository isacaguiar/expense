# Implementation — Edição de despesa sem corrida com o pagamento

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261222

---

## 1. Desvios do fluxo padrão

Nenhum. Sem migration e sem rota nova; a branch da feature sai de `origin/dev`.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-999 | Concluída | 2026-12-22 | Claude | `./vendor/bin/phpunit --filter ExpenseUpdatePayRaceTest` → `OK (8 tests, 35 assertions)`; regressão `--filter 'ExpenseController|ExpenseUpdate|Prepayment|QuotaPayoff|Payoff|Expense'` → `OK (916 tests, 3799 assertions)`; `pint --test` → `PASS 394 files`. Mutantes: com a releitura sob trava desligada (`if (false && …)`) 5 dos 8 testes falham (os 4 de quota paga e o do adiantamento); com só a conferência de `blocksQuotas` desligada falha 1 (o do adiantamento). | `ExpenseController::update()` relê as quotas com `lockForUpdate()` dentro da transação, antes do `$expense->update()`, quando `$newQuotas !== null`; recusa com 422 e os mesmos textos (agora constantes `INSTALLMENTS_PAID_REFUSAL` e `PAID_VALUE_OR_TYPE_REFUSAL`, usadas também pela pré-checagem) se achar quota paga, e com "Esta despesa tem adiantamento e não pode ser alterada." se `blocksQuotas`; nada é escrito antes da recusa. Despesa FIXED e edição que não regenera quotas não tomam a trava (2 testes). Texto da recusa por quota paga segue o tipo atual da despesa, como na pré-checagem; um `update` só de data numa À Vista paga cai no "valor ou o tipo" (impreciso, mantido por R2). |
