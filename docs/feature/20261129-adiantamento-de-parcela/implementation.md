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
