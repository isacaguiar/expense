# Implementation — Exclusão de conta

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261116

---

## 1. Desvios do fluxo padrão (se houver)

Ambiente de teste do worktree: o worktree não tem `backend/vendor` (ignorado). Montei `vendor/` como pasta real com **cópia** de `composer/`, `bin/` e `autoload.php` e **junções** para os demais pacotes do `vendor` do checkout principal (`composer.lock` idêntico). Uma junção única para o `vendor` inteiro **não serve**: o autoload resolve o caminho real e carregaria as classes `App\` do checkout principal. Os testes rodam com `APP_ENV=testing php vendor/bin/phpunit` (o `php artisan test` quebra com `ComposerAutoloaderInit... already in use` por causa das junções). MySQL de teste `mysql-expense-test` na 3307, `.env.testing` ignorado pelo git; ambos são desmontados na TASK-891.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-857 | Concluída | 2026-12-16 | Claude | RED: `phpunit --filter` com `UserAccountStateTest` e `AccountStateMigrationTest` deu 5 erros e 2 falhas (colunas e métodos inexistentes). Depois da migration e do modelo: `OK (9 tests, 36 assertions)`; `migrate:rollback --step=1` removeu as colunas e `migrate` as recriou; `pint --test` limpo; filtro por `AuthController`, `GoogleAuthController`, `InvitationController`, `PreRegister`, `UserController`, `UserGoogleSchema`, `UserPhoto`, `UserShareContact`, `ContactPrivacy`, `GroupMemberController` e `AccountState` `OK (328 tests, 1235 assertions)` | Migration `2026_12_16_000000_add_account_state_to_ex_users_table.php`. As três colunas ficam em `User::$hidden` (a guarda `ContactPrivacyColumnsTest` exige classificar toda coluna nova de `ex_users`; membros não podem ver que alguém desativou) e **fora** de `$fillable`. Teste de unidade estende `Tests\TestCase` porque o cast de data precisa da aplicação. Migration numerada 2026_12_16, depois da última da `dev` (2026_12_13). |
| TASK-858 | Concluída | 2026-12-16 | Claude | RED: `phpunit --filter=MemberExitServiceTest` deu 3 erros (classe inexistente). Depois da extração: `OK` nos 3; `pint --test` limpo; filtro (`MemberExitServiceTest`, `GroupMemberController*`, `ExpenseControllerFormerMemberPayloadTest`, `ExpenseControllerUpdateFormerMemberTest`, `*FormerMember*`) `OK (91 tests, 827 assertions)`, sem editar nenhum teste existente | `MemberExitService::exit(Group $locked, int $userId)` devolve os bloqueios (`[]` se saiu); o controller mantém autorização, lock e respostas e só chama o serviço dentro da transação. |
| TASK-859 | Concluída | 2026-12-16 | Claude | RED: `phpunit --filter=SnapshotNameScrubberTest` deu 7 erros (classe inexistente). Depois de criar `App\Support\SnapshotNameScrubber`: `OK (7 tests, 51 assertions)`; `pint --test` limpo | `scrub(array $snapshot, int $userId, string $oldName, string $label): array`, estático e puro. Snapshot novo: troca por id (homônimo de outro id fica); antigo: por igualdade de texto; `avatarUrl` só é anulado se o campo existe; `settlements`, valores e ids intactos; idempotente. Detalhe do formato real: `balances` é uma lista com `user_id` dentro do item, não indexada pelo id. |
| TASK-860 | Concluída | 2026-12-16 | Claude | `phpunit --filter=ClosingBreakdownScrubbedSnapshotTest`: `OK (4 tests, 16 assertions)`. Teste de dentes: sem `config/account.php` cai 1 teste (a configuração); trocando o scrubber para pôr o mesmo rótulo em todos, caem 3 (totais e fusão); depois revertido. `pint --test` limpo; `ClosingBreakdown` e `SnapshotNameScrubber` juntos `OK` | **Sonda passou: D3-B segue.** Snapshot novo e antigo, com duas contas excluídas (Ana e Carla) e só o Bruno como membro: totais por credor e por devedor idênticos aos de antes (nomes trocados pelos rótulos), mesma contagem de credores, ids preservados no novo, e as duas contas excluídas **não** se fundem. Fixa `config/account.php` com `scrub_snapshots = true`. A TASK-876 liga o scrubber de fato. |
