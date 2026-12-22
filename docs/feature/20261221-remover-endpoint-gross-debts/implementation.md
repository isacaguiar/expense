# Implementation — Remover o endpoint GET /groups/{id}/expenses/gross-debts

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261221

---

## 1. Desvios do fluxo padrão (se houver)

A feature segue `04-implementation.md`, sem desvio. Armadilha do ambiente: o `backend/vendor` do worktree **não pode ser uma junção** para o do checkout principal (o autoload do Composer resolve `App\` e `Tests\` para o caminho real e o PHPUnit testa o código do principal). Usa-se cópia real (`robocopy`, ~530 MB), apagada com `cmd /c rmdir /s /q` no fim. O `robocopy` devolve código 1 quando copia com sucesso, e o painel mostra isso como "failed".

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-941 | Concluída | 2026-12-22 | Claude | **Base N** = `phpunit --list-tests` na `dev` limpa (`048c8570f9`): **2562**. `git rm` de `ExpenseControllerGrossDebtsTest.php` (6) e `ExpenseControllerGrossDebtsContactPrivacyTest.php` (6). `ExpenseControllerFormerMemberPayloadTest.php`: saíram os 4 testes `test_gross_debts_*`, o helper `grossDebtsAs` e a menção no docblock (reescrita); ficam 7 testes de `show`/`update`. `FormerMemberSecurityReviewTest.php` e `PendingInviteeSecurityTest.php`: tirada a linha `gross-debts` das listas de leituras, e o comentário do `:20` reescrito. `PurchasePaymentNonRegressionTest.php`: tiradas as 2 entradas do NR-03 (e a palavra do docblock); o NR-07 virou `test_settlements_keep_charging_a_paid_quota_until_the_debtor_confirms` (3 estados: pendente, paga e desfeita, todas as asserções de `settlements`); o teste de `:873` virou `test_closing_report_and_overview_with_a_purchase_registered_paid_through_the_api` (sai só a asserção de `gross-debts`; ficam `settlements`, `closing-report` e Painel). Com a rota **ainda existente**: `phpunit --list-tests` = **2546 (= N − 16)**; `php artisan test` dos 4 arquivos editados: **61 passando (1163 asserções)**; os 4 testes renomeados/reduzidos, rodados por filtro: 4 passando (89 asserções). `./vendor/bin/pint --test`: PASS, 380 arquivos (os 2 apagados a menos). `php -l` limpo nos 5 arquivos. | Nenhuma asserção de `settlements`, `closing-report` ou Painel foi removida. A cobertura de privacidade que o endpoint dava será provada por mutação na TASK-942, depois da remoção. |
