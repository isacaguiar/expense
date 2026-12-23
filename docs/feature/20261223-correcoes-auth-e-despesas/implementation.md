# Implementation — Correções de auth e despesas

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261223

---

## 1. Desvios do fluxo padrão (se houver)

<Deixe vazio/apague esta seção se a feature segue `04-implementation.md` sem exceção.>

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| — | — | — | — | — | (nenhuma task executada ainda) |
## Banco de teste

MySQL 8.0.17 isolado no container `mysql-expense-test` (porta 3307) e `backend/.env.testing` (ignorado pelo git), conforme a receita de validação local. `migrate:fresh --env=testing` concluído antes do primeiro teste. Ao fim da feature: apagar o `.env.testing` e remover o container.

## TASK-1009: `stopRecurrence` só para criador ou credor (BL-126)

`ExpenseController::stopRecurrence` passou a usar `findExpenseForMember` + `authorizeExpenseOwner` (os mesmos de `update` e `destroy`), no lugar de `Expense::findOrFail` + `authorizeGroupMembership`. A busca do `Group` ficou, porque o método usa `$group->closing_day`.

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `./vendor/bin/phpunit tests/Feature/ExpenseControllerStopRecurrenceTest.php` (antes da correção) | RED esperado: 8 testes, 2 falhas — membro que não é criador nem credor recebeu 200 (esperado 403) e despesa excluída recebeu 200 (esperado 404) |
| 2026-12-23 | mesmo comando, depois da correção em `ExpenseController.php` | `OK` nos 8 testes; o caso do credor que não é criador (200) passa antes e depois |
| 2026-12-23 | `./vendor/bin/phpunit` em `ExpenseControllerStopRecurrenceTest`, `FormerMemberSecurityReviewTest`, `MemberExitBlockersTest`, `GroupMemberControllerTest` | `OK (56 tests, 566 assertions)` |
| 2026-12-23 | `./vendor/bin/pint --test app/Http/Controllers/ExpenseController.php tests/Feature/ExpenseControllerStopRecurrenceTest.php` | PASS, 2 arquivos |

Os cinco testes que já existiam passaram sem edição.
