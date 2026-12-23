# Implementation — <Nome da Feature>

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261222

---

## 1. Desvios do fluxo padrão (se houver)

<Deixe vazio/apague esta seção se a feature segue `04-implementation.md` sem exceção.>

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-1004 | Concluída | 2026-12-22 | Claude | `ExpenseController::store()` passa a chamar `rejectIfAllQuotasClosed(Group, iterable)`; mesmo texto e mesmo 422. `phpunit --filter ExpenseControllerStore`: `OK (111 tests, 473 assertions)` sem alterar nenhum teste; `pint --test`: PASS 394 arquivos. | Refatoração pura. Banco de teste: contêiner `mysql-expense-test` na 3307, `migrate:fresh --env=testing` EXIT=0. |
