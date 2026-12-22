# Implementation — Quitação antecipada de despesa parcelada

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261222

---

## 1. Desvios do fluxo padrão

Nenhum. Execução uma task por vez, com parada depois de cada uma, na branch `feature/20261222-quitacao-antecipada-despesa-parcelada` (commits locais; um único PR contra `dev` no fim). Banco de teste: contêiner `mysql-expense-test` (3307) e `backend/.env.testing` (ignorado pelo git; apagar no fim).

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-967 | Concluída | 2026-12-22 | Claude | `php artisan migrate:fresh --env=testing --force` → `2026_12_22_000000_add_batch_id_to_ex_quota_prepayments_table` `DONE`. `./vendor/bin/phpunit tests/Feature/QuotaPrepaymentBatchColumnTest.php` → `OK (4 tests, 7 assertions)`; regressão `--filter 'Prepayment'` → `OK (200 tests, 741 assertions)`; `./vendor/bin/pint --test` → `PASS 383 files`. Mutante: sem o `'batch_id' => null` no `submit`, o teste da linha de lote reenviada falha (1 falha). | O `QuotaPrepaymentMigrationTest` derrubava e recriava a tabela só com a migration de criação e deixava o banco sem `batch_id` (41 erros nos demais testes); passou a recriar também a migration nova (`recreate`). Migration aplica em produção no merge em `main` (ADR-008). |
| TASK-968 | Concluída | 2026-12-22 | Claude | `./vendor/bin/phpunit tests/Feature/QuotaPayoffServiceQuoteTest.php` → `OK (18 tests, 34 assertions)`; regressão `--filter 'Prepayment'` → `OK (202 tests, 746 assertions)`; `./vendor/bin/pint --test` → `PASS 385 files`. Mutante: sem o filtro `born_paid` o teste da parcela nascida paga falha (1 falha). | `cycleBlock` passou a `public` sem mudar o comportamento. Parcela `born_paid` fica fora da lista sem entrar em `excluded` (nunca foi devida); `excluded` traz só `already_prepaid` e `closed`. Checa `already_prepaid` antes de `closed`. |
| TASK-969 | Concluída | 2026-12-22 | Claude | `./vendor/bin/phpunit tests/Feature/QuotaPayoffServiceSubmitTest.php` → `OK (7 tests, 32 assertions)`; regressão `--filter 'Prepayment|QuotaPayoff'` → `OK (225 tests, 807 assertions)`; `./vendor/bin/pint --test` → `PASS 386 files`. Mutante: sem `DB::transaction` o teste de atomicidade falha (1 falha). | `submit` trava as parcelas do ciclo vigente em diante (por `id`), relê `payableQuotas` sob a trava e trava as linhas existentes; devolve `{batchId, prepayments, total, resent}`. Arquivos antigos das linhas reaproveitadas saem depois do commit. |
| TASK-970 | Concluída | 2026-12-22 | Claude | `./vendor/bin/phpunit tests/Feature/QuotaPayoffServiceDecideTest.php` → `OK (9 tests, 23 assertions)`; regressão `--filter 'Prepayment|QuotaPayoff'` e `pint --test` verdes (números no commit). Mutante: sem o filtro `isCycleDecidable` 2 testes falham. | `accept`/`refuse` decidem todas as linhas pendentes de lote do devedor na despesa (um aceite, D5); só as de ciclo decidível (D6-B), as demais ficam `expired`; sem lote 404, sem pendente ou sem decidível 422. Retorna `{decided, expired}`. Grava por `UPDATE` do query builder (não toca `sent_at`). |
| TASK-971 | Concluída | 2026-12-22 | Claude | `./vendor/bin/phpunit tests/Feature/QuotaPayoffServiceWithdrawTest.php` → `OK (9 tests, 18 assertions)`; regressão `--filter 'Prepayment|QuotaPayoff'` e `pint --test` verdes (números no commit). Mutante: sem a recusa de linha de lote em `lockedPrepayment` o teste das 3 rotas da 075 falha (1 falha). | `QuotaPayoffService::withdraw` retira as linhas de lote não aceitas e não retiradas (pendentes, recusadas, expiradas); 403 para quem não enviou nem é o devedor; 404 sem lote; 422 sem linha retirável. Apaga cada arquivo depois do commit (`deleteIfUnreferenced`). A recusa da 075 fica em `lockedPrepayment` (cobre accept, refuse e withdraw), antes do 403 do `withdraw`. |
| TASK-972 | Concluída | 2026-12-22 | Claude | `./vendor/bin/phpunit tests/Feature/QuotaPayoffRoutesTest.php` → `OK (7 tests, 52 assertions)`; regressão `--filter 'Prepayment|QuotaPayoff'` e `pint --test` verdes (números no commit). | `QuotaPayoffController` (`quote`, `store`, `accept`, `refuse`, `destroy`) e 5 rotas em `jwt.auth`. `store` confere 403/422 pela cotação antes de gravar o arquivo e o apaga se `submit` falhar. Sem avisos ainda (TASK-974). Teste da corrida usa um serviço anônimo cujo `submit` lança `PrepaymentRefused`. |
