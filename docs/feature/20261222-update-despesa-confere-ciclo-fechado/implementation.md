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
| TASK-1005 | Concluída | 2026-12-22 | Claude | `update()` confere a competência da nova `date_payment` de À Vista e Fixa (`rejectIfCompetenceClosed`), só quando a data muda e sem depender de `$newQuotas`. `ExpenseUpdateClosedCompetenceTest`: 10 testes. Regressão `--filter 'ExpenseUpdateClosedCompetence|ExpenseControllerShowUpdateDestroy|ExpenseUpdatePayRace|ExpenseControllerStore'`: `OK (199 tests, 762 assertions)`; `pint --test` PASS. Mutantes: sem a conferência, 5 falham; condicionada a `$newQuotas`, 3 falham (quota paga e Fixa); sem a exceção da mesma competência da Fixa, 1 falha. | A 1ª versão (D4-A) quebrou o teste existente `test_update_of_the_total_value_of_a_fixed_expense_leaves_its_quotas_alone` (Fixa 05/06 para 10/06, mês fechado, esperava 200). Ele escolheu a opção B (D4-B'): Fixa só é recusada ao ir para outra competência fechada. Specify v1.2 e plan §2 atualizados. |
| TASK-1006 | Concluída | 2026-12-22 | Claude | `update()` aplica `rejectIfAllQuotasClosed` às quotas finais da Parcelada (`$finalType === 'IN_INSTALLMENTS' && $newQuotas !== null`), geradas pelo servidor ou enviadas em `quotas` na troca de tipo. `ExpenseUpdateClosedCompetenceTest`: 15 testes (`OK (15 tests, 48 assertions)`). Mutante sem a conferência da Parcelada: 2 falham. Suíte backend completa: `OK (2657 tests, 13226 assertions)`; `pint --test` PASS 395 arquivos. | |
