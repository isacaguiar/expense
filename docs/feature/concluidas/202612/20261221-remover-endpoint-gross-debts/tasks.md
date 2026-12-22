# Tasks — Remover o endpoint GET /groups/{id}/expenses/gross-debts

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261221

**Status: specify v1.0, plan v1.0 e tasks v1.0 aprovados por ele em 2026-12-21; TASK-941 a TASK-945 concluídas; PR #525 mergeado por ele em `dev` em 2026-12-22 (`ed96483119`); issues #488, #437 e #411 fechadas e notas nas #417, #424 e #425; pasta arquivada (ADR-009).**** Numeração: a maior TASK usada no projeto é a 940 (feature `valor-e-data-do-cadastro-de-despesa`, em outro worktree); esta feature começa na 941. Antes de numerar de novo, conferir o `origin/dev` e os outros worktrees.

**Ordem pensada para a árvore ficar verde a cada commit:** primeiro as tasks que só mexem em testes (a rota ainda existe e continua passando), depois a remoção da rota e do método, que já encontra os testes arrumados.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-941 | Apagar os 2 arquivos de teste do endpoint e tirar `gross-debts` das 4 sondas de outras frentes, sem perder cobertura | backend | plan.md §3 | nenhum (integra na branch da feature) | Concluída |
| TASK-942 | Remover a rota `gross-debts` e o `ExpenseController::grossDebts`, com o teste do `404` escrito antes, e provar por mutação que a privacidade segue coberta | backend | plan.md §1, §2, §3, §4 | nenhum (integra na branch da feature) | Concluída |
| TASK-943 | Tirar o endpoint do `docs/sdd/01-specify.md` (nova versão) | doc | plan.md §5 | nenhum | Concluída |
| TASK-944 | Fechar os itens 193, 087 e 111 e anotar os 3 itens abertos que citam a rota | doc | plan.md §6 | nenhum | Concluída |
| TASK-945 | Fechar a feature: suíte cheia, `security-reviewer`, `pr-readiness-checker`, validação local dele e PR único | backend | plan.md §7 | antes do merge (validação local dele; o merge é dele) | Concluída |

## Critérios de aceite

- **TASK-941**:
  1. Antes de mexer, `phpunit --list-tests` na `dev` limpa dá a contagem base **N**, registrada no `implementation.md`.
  2. `ExpenseControllerGrossDebtsTest.php` e `ExpenseControllerGrossDebtsContactPrivacyTest.php` apagados com `git rm`.
  3. Em `ExpenseControllerFormerMemberPayloadTest.php` saem os 4 testes `test_gross_debts_*`, o helper `grossDebtsAs` e a menção no docblock; os 7 testes de `show` e `update` continuam e passam.
  4. A linha `gross-debts` sai das listas de `FormerMemberSecurityReviewTest` e `PendingInviteeSecurityTest`, e o comentário `FormerMemberSecurityReviewTest.php:20` é reescrito sem ela.
  5. No `PurchasePaymentNonRegressionTest`: as 2 entradas do NR-03 saem; o NR-07 e o teste de `:873` ficam só com o que é de `settlements`, `closing-report` e Painel, renomeados sem `gross_debts`. Nenhuma asserção de `settlements` foi removida.
  6. Com a rota **ainda existente**, a suíte dos arquivos editados passa, e `phpunit --list-tests` dá **N − 16** (12 dedicados + 4 do `FormerMemberPayloadTest`). Pint limpo.
- **TASK-942**:
  1. Antes de apagar, `git grep -n -i "gross-debts\|grossDebts" -- backend/app backend/routes backend/tests frontend/src` só traz o que o specify §2.3 e §2.4 já listava (agora só a rota, o método e os dois comentários de `ExpenseView.tsx`). Consumidor novo para a task.
  2. O `GrossDebtsRouteRemovedTest` (2 casos: `404` com token de um membro de grupo real e `404` sem token) é escrito primeiro e rodado contra o código atual. Os dois falham, com `200` e `401` registrados no `implementation.md` (RED).
  3. Depois de apagar a linha de `routes/api.php` e o método com o docblock, os dois casos passam (GREEN), e `php artisan route:list --path=gross-debts` não lista nada.
  4. **Mutação do teste:** `git checkout HEAD --` dos dois arquivos devolve a rota e o método, e os 2 casos falham; restaurada a remoção, voltam a passar.
  5. **Sem código órfão:** o `grep` por imports e helpers que só o método usava não acha nada solto (ou foi removido junto).
  6. **Mutação de privacidade (plan §3):** (a) `ContactPrivacy::pix()` devolvendo sempre a chave faz falhar `GroupMemberControllerContactPrivacyTest` ou `OverviewControllerTest`; (b) tirar o teste de membro em `PersonalOverviewService.php:197` faz falhar `FormerMemberSecurityReviewTest`. As duas mutações são revertidas depois. Se alguma passar sem teste vermelho, a task para e volta ao usuário.
  7. `RoutesPointToExistingControllerMethodsTest`, os testes de `AuthController*` e o `GrossDebtsRouteRemovedTest` passam, `phpunit --list-tests` dá **N − 14**, e Pint está limpo.
- **TASK-943**:
  1. Antes de editar, o `origin/dev` é conferido para escolher a próxima versão livre do `01-specify.md` (hoje 1.21 → 1.22, ou a seguinte se outra frente já tiver subido).
  2. `git grep -n -i "gross-debts\|saldos do grupo" -- docs/sdd/01-specify.md` não acha nada. O parágrafo da privacidade do Pix continua coerente (lista só `members`, `show`/`update` de despesa e `me/overview`, e o `has_pix` em "membros e Painel").
  3. Os ADRs e as features arquivadas não aparecem no diff.
> **Nota de 2026-12-22 (depois de implementada): o ADR-013 (PR #524, mergeado em `dev` enquanto este PR estava aberto) tirou o backlog de `docs/backlog/` e o passou para issues, e removeu o `sync-backlog-board.mjs`.** Os arquivos que esta task movia e anotava saíram na resolução do merge (o `docs/backlog/` desta branch ficou igual ao da `dev`), então não restou arquivo nenhum para os itens 193, 087 e 111. O que a task queria obter passa a ser feito nas issues, com a aprovação dele (escrita em repositório público): comentário `Resolução` e fechamento de #488 (BL-193), #437 (BL-111) e #411 (BL-087), e uma nota nas issues #417 (BL-090), #424 (BL-097) e #425 (BL-098). Nada disso foi feito ainda.

- **TASK-944**:
  1. Os itens 193, 087 e 111 estão em `docs/backlog/concluidos/` (movidos com `git mv`), `Status: Concluído` e seção "Resolução" (data, feature, tasks 941 a 945, PR a preencher na TASK-945). No 087 e no 111 a Resolução diz que o item **perdeu o objeto** com a remoção do endpoint.
  2. No `docs/backlog/README.md`, as 3 linhas saíram do "Índice" e entraram em "Itens concluídos" (colunas ID, Arquivo, Título, Resolvido em, Feature, Tasks).
  3. Os 3 itens abertos (`acoes-de-pagamento-identificam-o-ciclo-por-cycles-ago`, `corpo-do-404-do-find-or-fail-vaza-existencia-do-grupo`, `endurecer-upload-e-download-de-comprovante`) ganham uma nota datada de uma linha no topo; `Status` e texto original ficam.
  4. Nenhum link relativo `.md` quebrado (nem para o caminho antigo dos 3 itens movidos), e o diff mexe só nesses arquivos.
  5. A simulação `node scripts/sync-backlog-board.mjs` lista 3 issues em "a fechar" (193, 087 e 111). Se não houver acesso ao GitHub, registrar isso e repetir depois do merge.
- **TASK-945**:
  1. `./vendor/bin/pint --test` limpo e a suíte cheia do backend, em 1 worker, verde, com a contagem **N − 14**.
  2. O agent `security-reviewer` não aponta rota que tenha perdido o `jwt.auth`, e a mudança aparece como só remoção de superfície. Achado crítico ou alto bloqueia.
  3. `pr-readiness-checker` sem bloqueios, e `git diff origin/dev...HEAD` mostra 0 arquivo em `frontend/` e 0 migration.
  4. Varredura de credenciais nas linhas adicionadas do diff, sem achado.
  5. Validação local dele, com a stack isolada (`vendor` do worktree como cópia real, não junção): Painel, Despesas, Pagamentos e Participantes de um grupo abrem sem erro, e `GET /api/groups/{id}/expenses/gross-debts` responde `404`. Só o "aprovo" explícito dele vale.
  6. A stack de teste é desmontada (processos por PID, contêiner, `.env.testing`, `vendor` copiado), a branch é empurrada com refspec explícito e o PR único contra `dev` é aberto só com o OK dele. A descrição registra o risco aceito (specify D1, com a janela curta do log) e as duas mutações de privacidade.
