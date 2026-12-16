# Implementation — Web usa o rateio do backend

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261215

---

## 1. Desvios do fluxo padrão

- **Nada é empurrado antes da validação local.** `04-implementation.md` §1 item 4 manda `git push` da branch da feature depois de cada merge de task. Nesta feature a branch fica **só local** até o usuário aprovar a TASK-869 (validação local dele); o primeiro `git push` (com refspec explícito) e o PR são da TASK-871. A branch nasceu sem upstream de propósito.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-857 | Concluída | 2026-12-15 | Claude | `php artisan test --env=testing --filter="old_web\|without_type_fields_and_with_the_same_total"` → **2 passed (9 assertions)**. Mutação (`total_value` 100 → 150 no corpo do teste 2, restaurado por `cmp` contra a cópia): `1 failed (3 assertions)`, "Failed asserting that two arrays are identical" nos IDs de quota. `php artisan test --env=testing --filter=ExpenseControllerShowUpdateDestroyTest` → **62 passed (188 assertions)**. `./vendor/bin/pint --test tests/Feature/ExpenseControllerShowUpdateDestroyTest.php` → PASS. `git diff --stat` → 1 arquivo, 61 inserções, 0 remoções (só o teste; controller intocado). | **D5 confirmado no controller real:** o corpo do web antigo (`expense_type: IN_CASH`, `installments: 1`, `quotas`) devolve **422 com erro em `installments`**, despesa e IDs de quota intactos; o achado não caiu. Os dois testes nascem verdes de propósito (descrevem o servidor de hoje). **Ambiente:** o contêiner `mysql-expense-test` da 3307 já existia e é do ambiente do item 072 pausado (`.claude/worktrees/exclusao-de-conta/backend/.env.testing` aponta para ele), então **não foi tocado**; criei `mysql-expense-071` (mysql:8.0.17, `127.0.0.1:3309`, senha gerada por script e não impressa) e o `backend/.env.testing` (git-ignorado, sem `CACHE_DRIVER`/`MAIL_MAILER`). `migrate:fresh --env=testing` na 3309 → `DONE`. Alvo conferido por `config('database.connections.mysql.port')` = 3309 antes do `migrate:fresh`. Limpar ao fim (TASK-869): `docker rm -f mysql-expense-071` e apagar `backend/.env.testing`. |
