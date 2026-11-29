# Implementation — Adiantamento de parcela

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261129

---

## 1. Desvios do fluxo padrão (se houver)

Nenhum até aqui. Execução uma task por vez, com parada depois de cada uma, no modo nativo, na branch `feature/20261129-adiantamento-de-parcela` (commits locais; um único PR contra `dev` no fim).

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-690 | Concluída | 2026-11-29 | Claude | Banco: contêiner `mysql-expense-test` (3307) + `backend/.env.testing`; `php artisan migrate:fresh --env=testing --force` → a `2026_11_29_000000_create_ex_quota_prepayments_table` roda `DONE`. `./vendor/bin/phpunit tests/Feature/QuotaPrepaymentModelTest.php tests/Feature/QuotaPrepaymentMigrationTest.php` → `OK (17 tests, 52 assertions)`. Mutantes mortos: (1) `accepted` antes de `refused` em `status()` → 1 falha no `ModelTest`; (2) sem o índice único → 1 falha; (3) `sent_at` NOT NULL → 2 falhas no `MigrationTest`. `./vendor/bin/pint --test` nos 5 arquivos → PASS. | Gate humano: a migration só aplica em produção no merge em `main` (ADR-008). `QuotaPrepayment::scopeBlocking()` e `proof_url` do plan §1 **não** entraram: dependem da regra de ciclo decidível (TASK-691/694) e da rota de download do comprovante (TASK-696/698). O teste do `ON UPDATE` roda sem `DatabaseTransactions` (recria a tabela com a opção ligada e desligada). Backlog 075 passou a "Promovido para TASK-690". |
| TASK-691 | Concluída | 2026-11-29 | Claude | `./vendor/bin/phpunit tests/Feature/QuotaPrepaymentServiceTest.php` → `OK (46 tests, 133 assertions)`; com os 3 testes da TASK-690: `OK (63 tests, 185 assertions)`. Regressão de `ProofStorage`: `ProofStorageReferencesTest`, `ProofStorageHistoryReferenceTest`, `ExpenseControllerPaymentProofTest`, `ProofDownloadControllerTest` → `OK (57 tests, 207 assertions)`. 9 mutantes mortos (sem `born_paid`, sem checar acerto confirmado, pendente reenvia, decisão sem 403 do credor, decisão lista `sent_at`, retirar o aceito, apagar arquivo referenciado, sem selo, `expired` nunca). `./vendor/bin/pint --test` nos 5 arquivos → PASS. | `ProofStorage::deleteIfUnreferenced` passou a olhar `ex_quota_prepayments` (ignorando as retiradas, que guardam o caminho mas perdem o arquivo). Decisões de borda: reenvio com adiantamento **pendente** é recusado (precisa retirar antes); retirar e decidir reconferem o ciclo sob a trava, então o ciclo fechado bloqueia a retirada; o aceite só vale com ciclo sem nenhum `SettlementConfirmation`. Novo trait de testes `BuildsPrepaymentScenarios`. |
| TASK-692 | Concluída | 2026-11-29 | Claude | `./vendor/bin/phpunit tests/Feature/CycleSummaryPrepaymentTest.php` → `OK (12 tests, 28 assertions)`. Regressão do cálculo: `--filter "CycleSummary\|Summary\|Settlement"` → `OK (653 tests, 3025 assertions)`; `CycleSealingServiceTest`, `ExpenseControllerClosingReportTest`, `FocusCycleTest`, `GroupCycleSnapshotTest`, `OverviewControllerTest`, `PersonalOverviewServiceTest` → `OK (96 tests, 603 assertions)`. 7 mutantes mortos (não desconta, desconta só no saldo, considera não aceito, `prepaid` sempre presente, `quotaId` nulo, divisor muda, sem o arredondamento do acerto). `./vendor/bin/pint --test` → PASS. | `entries()` ganhou `quotaId` (nulo na Fixa projetada); `compute` lê os aceitos numa consulta (`acceptedPrepayments`) e desconta `amount` de `balances` e `owed`; `expenses[].prepaid` só existe com aceito. `totals` e o divisor dos demais não mudam; o par que zera some de `settlements` e o líquido que inverte muda de direção. `summaryIsFullySettled` não foi tocada. |
