# Implementation — Política de backup do banco de produção

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261225

---

## 1. Desvios do fluxo padrão

Nenhum. Execução uma task por vez, com parada depois de cada uma, na branch `feature/20261225-politica-backup-banco-producao` (commits locais; um único PR contra `dev` no fim). Banco de teste: contêiner `mysql-expense-test` (3307) e `backend/.env.testing` (ignorado pelo git; apagar no fim).

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-1035 | Concluída | 2026-12-25 | Claude | `php artisan migrate:fresh --env=testing --force` → ok. `./vendor/bin/phpunit tests/Feature/AccountDeletionLedgerTest.php` → `OK (6 tests, 11 assertions)`; regressão `--filter 'Account\|DeleteAccount'` → `OK (177 tests, 603 assertions)`; `./vendor/bin/pint` nos 3 arquivos → limpo. | `App\Support\DeletionLedger` (`record`, `read`) grava `ledger/exclusoes.jsonl` por append com `LOCK_EX` depois do commit; só `user_id` e `at`. Falha de escrita vira `Log::error` com `user_id` e a classe da exceção. Os testes que não fazem `Storage::fake('local')` gravaram no `storage/app/ledger` real (ignorado pelo git); apaguei o arquivo. |
| TASK-1036 | Concluída | 2026-12-25 | Claude | `./vendor/bin/phpunit tests/Feature/ReapplyDeletionsCommandTest.php` → 8 testes; `--filter 'ReapplyDeletions\|DeletionLedger\|Account\|DeleteAccount'` → `OK (185 tests, 634 assertions)`; `./vendor/bin/pint --test` → `PASS 401 files`. Agent `security-reviewer` sobre o diff das tasks 1035 e 1036: **0 crítico, 0 alto, 0 médio, 2 baixos, 3 informativos** (só leitura). | `account:reapply-deletions` com `--dry-run`, idempotente, sem nome nem e-mail na saída, código 1 se houver bloqueio. `AccountLifecycleService::anonymize` ganhou `$replay` (só o comando o passa): a reaplicação não reenvia o e-mail nem regrava o registro. **Para o runbook (TASK-1040):** (1) rodar `--dry-run` antes e conferir que registro e dump são do mesmo ambiente (BAIXO-1: um registro de outro ambiente anonimizaria contas erradas, sem volta); (2) monitorar o `Log::error` "Falha ao gravar o registro de conta excluída", porque uma falha ali deixa a exclusão fora do registro e uma restauração a ressuscitaria (BAIXO-2); (3) conferir no servidor que `storage/app/ledger` não é legível por outros usuários. Informativo: o caso de corrida `already_anonymized` conta como "reaplicada" na saída; sem efeito de segurança. Um HMAC do e-mail no registro, para o comando conferir a conta, fica como ideia de backlog (só com OK dele). |
