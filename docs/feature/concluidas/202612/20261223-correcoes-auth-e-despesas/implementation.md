# Implementation — Correções de auth e despesas

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261223

---

## 1. Desvios do fluxo padrão (se houver)

<Deixe vazio/apague esta seção se a feature segue `04-implementation.md` sem exceção.>

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| — | — | — | — | — | (nenhuma task executada ainda) |
## Banco de teste

MySQL 8.0.17 isolado no container `mysql-expense-test` (porta 3307) e `backend/.env.testing` (ignorado pelo git), conforme a receita de validação local. `migrate:fresh --env=testing` concluído antes do primeiro teste. Ao fim da feature: apagar o `.env.testing` e remover o container.

## TASK-1009: `stopRecurrence` só para criador ou credor (BL-126)

`ExpenseController::stopRecurrence` passou a usar `findExpenseForMember` + `authorizeExpenseOwner` (os mesmos de `update` e `destroy`), no lugar de `Expense::findOrFail` + `authorizeGroupMembership`. A busca do `Group` ficou, porque o método usa `$group->closing_day`.

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `./vendor/bin/phpunit tests/Feature/ExpenseControllerStopRecurrenceTest.php` (antes da correção) | RED esperado: 8 testes, 2 falhas — membro que não é criador nem credor recebeu 200 (esperado 403) e despesa excluída recebeu 200 (esperado 404) |
| 2026-12-23 | mesmo comando, depois da correção em `ExpenseController.php` | `OK` nos 8 testes; o caso do credor que não é criador (200) passa antes e depois |
| 2026-12-23 | `./vendor/bin/phpunit` em `ExpenseControllerStopRecurrenceTest`, `FormerMemberSecurityReviewTest`, `MemberExitBlockersTest`, `GroupMemberControllerTest` | `OK (56 tests, 566 assertions)` |
| 2026-12-23 | `./vendor/bin/pint --test app/Http/Controllers/ExpenseController.php tests/Feature/ExpenseControllerStopRecurrenceTest.php` | PASS, 2 arquivos |

Os cinco testes que já existiam passaram sem edição.

## TASK-1010: esconder "Remover despesa fixa" de quem não é dono (BL-126, frontend)

`ExpenseManager.tsx` (botão "Remover despesa fixa"): a condição passou de `exp.isFixed && cycleIsEditable` para `exp.isFixed && cycleIsEditable && isOwner(exp)`, o mesmo `isOwner` que já governa `canEdit` e `canDelete`. A mensagem de erro de `stopFixedRecurrence` não mudou. Entra no mesmo PR da TASK-1009.

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `npx vitest run src/pages/ExpenseManager.test.tsx -t "remover despesa Fixa" --maxWorkers=1` (antes da correção) | RED esperado: 1 falha, 4 passaram — o botão aparecia para quem não é criador nem credor |
| 2026-12-23 | `npx vitest run src/pages/ExpenseManager.test.tsx --maxWorkers=1` (depois) | `138 passed (138)`, arquivo inteiro |
| 2026-12-23 | `npx tsc --noEmit` | sem erros |
| 2026-12-23 | `npx vite build` (saída em diretório temporário, para não tocar o `dist` versionado) | `built in 27.51s` |

Observação de ambiente: a primeira tentativa do Vitest com o worker padrão falhou com "Timeout waiting for worker to respond" (máquina sob carga, outra sessão rodando); com `--maxWorkers=1` rodou normalmente. Testes novos: o botão some para quem não é dono (despesa de outra pessoa) e aparece para o credor que não é o criador.

## TASK-1011: e-mail codificado nos links de recuperação e de convite (BL-121)

`InvitationController::forgotPassword` (`:95`) e `UserInvitedMail::build` (`:33`) passaram a montar o query string com `http_build_query(['email' => …, 'token' => …])`. O `+` sai como `%2B` e o `@` como `%40`; o frontend lê com `searchParams.get` (`AcceptInvitePage.tsx:32-33`) e recebe o e-mail cadastrado. O analytics já descarta o query inteiro (`sanitizePath.ts`), então a mudança de forma do link não vaza nada a mais.

**Desvio do plano (§2):** o plano dizia que os testes de e-mail existentes seguiriam verdes sem edição. Um deles não: `InvitationMailPendingTextTest::test_the_activation_button_the_link_and_the_footer_are_still_there` montava o link **esperado** pela mesma concatenação e passou a falhar, porque o `@` agora vem como `%40`. A expectativa foi trocada para `http_build_query`, o mesmo formato da produção. Não é afrouxamento do teste: ele continua exigindo o botão e o link em texto iguais e o token intacto. `EmailBrandingTest` não foi afetado (só renderiza a view com um link fixo).

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `./vendor/bin/phpunit tests/Feature/InvitationControllerForgotPasswordTest.php tests/Feature/InvitationMailPendingTextTest.php` (antes da correção, com os dois testes novos) | RED esperado: 12 testes, 2 falhas — o e-mail `nome+tag@exemplo.com` chegava como `nome tag@exemplo.com` nos dois links |
| 2026-12-23 | mesmo comando, depois da correção | falhou 1 (a expectativa antiga do link de ativação, acima); os 2 novos passaram |
| 2026-12-23 | `./vendor/bin/phpunit` em `InvitationControllerForgotPasswordTest`, `InvitationMailPendingTextTest`, `EmailBrandingTest`, `InvitationControllerMailViewsTest`, `InvitationControllerValidationTest`, `GroupInvitationCreateTest`, `GroupMemberInvitationMailTest`, depois de ajustar a expectativa | `OK (54 tests, 234 assertions)` |
| 2026-12-23 | `./vendor/bin/pint --test` nos 4 arquivos tocados | PASS |

Links já enviados com `+` continuam quebrados (D5-A): a pessoa pede um link novo.

## TASK-1012: login de conta sem senha responde 401 (BL-134)

`AuthController::login` ganhou, antes do `attempt`, uma consulta `User::where('email', …)->whereNull('password')->exists()`: se a conta não tem senha, responde o mesmo `401` com `{"error": "Não autorizado"}` e o mesmo `Log::warning('Falha no login: credenciais inválidas')` do ramo normal. O `is_string` impede que um `email` em array chegue à consulta. Custo: uma consulta indexada por e-mail a mais em cada login.

Decisões do plano (§3) mantidas: sem `Hash::check` fictício para igualar o tempo (no Laravel 10 o caso de e-mail inexistente também não o faz, então a diferença de tempo já existia); a ordem das checagens de e-mail não verificado e conta desativada não mudou para as demais contas. Isso vai para o `security-reviewer` (TASK-1016).

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `./vendor/bin/phpunit tests/Feature/AuthControllerLoginNullPasswordTest.php` (antes da correção) | RED esperado: 3 testes, 2 falhas — conta sem senha respondia 500 (`RuntimeException` do hasher) em vez de 401 |
| 2026-12-23 | mesmo comando, depois da correção | `OK`; o 401 tem o mesmo status e o **mesmo corpo** da senha errada (o teste compara `getContent()`) |
| 2026-12-23 | `./vendor/bin/phpunit` em `AuthControllerLoginNullPasswordTest`, `...RequiresVerifiedEmailTest`, `...DeactivatedAccountTest`, `...LoginLogTest`, `GoogleLoginDeactivatedAccountTest`, `GoogleAuthControllerTest` | `OK (41 tests, 137 assertions)` |
| 2026-12-23 | `./vendor/bin/phpunit tests/Feature/AccountAuthorizationMatrixTest.php tests/Feature/AuthControllerRegisterDeprecatedTest.php` | `OK (18 tests, 37 assertions)` |
| 2026-12-23 | `./vendor/bin/pint --test app/Http/Controllers/AuthController.php tests/Feature/AuthControllerLoginNullPasswordTest.php` | PASS, 2 arquivos |

## TASK-1013: `payers` e `user_payer_id` malformados dão 422 no `store()` (BL-125)

`ExpenseController::store` (`:676-678`): `user_payer_id` e `payers.*` ganharam a regra `integer` antes do `Rule::exists`. Um elemento em array falha em `integer` e a resposta é 422, sem chegar ao `sync`. Teste novo em `ExpenseControllerStoreMalformedInputTest`.

**Pendência do specify resolvida:** o BL-125 dizia "não verificado se `user_payer_id` como array também derruba o `store()`". Derruba: o RED mostrou 500 nos dois casos (`payers: [[id]]` e `user_payer_id: [id]`).

**Achado fora do escopo (não corrigido):** `user_creator_id` é validado (`required|exists:ex_users,id`, `:675`) mas **não é usado**: a despesa grava `user_creator_id => auth()->id()` (`:825`). Por isso um array nesse campo não dá 500, a despesa é criada (201). Escrevi um teste para o caso, vi que não é do mesmo defeito e o removi. O campo ignorado é candidato a item de backlog (só com aprovação do usuário, escreve em repositório público).

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `./vendor/bin/phpunit tests/Feature/ExpenseControllerStoreMalformedInputTest.php` (antes da correção) | RED esperado: `payers: [[id]]` e `user_payer_id: [id]` respondiam 500 (esperado 422); `payers: ['abc']` já dava 422; `user_creator_id` em array dava 201 (fora do escopo, ver acima) |
| 2026-12-23 | `./vendor/bin/phpunit` em `ExpenseControllerStoreMalformedInputTest`, `ExpenseControllerStoreTest`, `...StoreIdempotencyTest`, `...StorePaymentTest`, `...StoreNoticesTest`, `ExpenseControllerUpdateFormerMemberTest` (depois da correção) | `OK (129 tests, 555 assertions)` |
| 2026-12-23 | `./vendor/bin/pint --test app/Http/Controllers/ExpenseController.php tests/Feature/ExpenseControllerStoreMalformedInputTest.php` | PASS, 2 arquivos |

## TASK-1014: `LoginPage` usa `setSession` e não grava `refreshToken` (BL-046)

`LoginPage.tsx`: as duas gravações inline (`accessToken` e `refreshToken`) viraram `setSession(data)`, a mesma função que o login pelo Google e o cadastro já usavam. `session.ts` teve o comentário atualizado (dizia que o `LoginPage` ainda gravava inline). **Sem limpeza** de `refreshToken` já gravado nos navegadores, por decisão do usuário em 2026-12-23: nada lê a chave.

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `npx vitest run src/pages/LoginPage.test.tsx --maxWorkers=1` (antes da correção, com o teste novo e o payload real do backend: `access_token`, `token_type`, `expires_in`) | RED esperado: 1 falha, 17 passaram — `expected 'undefined' to be null` em `localStorage.refreshToken` |
| 2026-12-23 | mesmo comando, depois da correção | `18 passed (18)` |
| 2026-12-23 | `npx tsc --noEmit` | sem erros |
| 2026-12-23 | `npx vite build` (saída em diretório temporário) | `built` sem erros |

Observação de ambiente: a máquina estava com ~0,6 GB de memória livre e o Vitest falhou algumas vezes com "Timeout waiting for worker to respond" na partida do worker (`forks` e `threads`); repetir a execução resolveu. Não é falha de teste. O `beforeEach` do arquivo continua devolvendo `refresh_token: 'refresh-123'` (payload antigo e fictício); o teste novo usa o payload real e cobre o caso.

## TASK-1015: registro da decisão D3-A em `Notifier::expensePaid` (BL-127)

Só comentário no docblock de `Notifier::expensePaid`: quem saiu do grupo e ainda deve uma parcela continua recebendo o aviso de pagamento, com o nome do grupo e a descrição da despesa. Motivo: ele continua devedor (o item 086 deixa sair quem só deve) e precisa saber que o credor marcou a parcela. Decisão D3-A do usuário, 2026-12-23. Nenhum comportamento muda; a issue #458 fecha na TASK-1017.

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `git diff --stat` | só `Notifier.php` (comentário) e este arquivo |
| 2026-12-23 | `php -l` e `./vendor/bin/pint --test app/Support/Notifier.php` | sem erro de sintaxe; PASS |
| 2026-12-23 | `./vendor/bin/phpunit --filter NotifierTriggersTest` | `OK (20 tests, 82 assertions)` |

## TASK-1016: revisão de segurança (`security-reviewer`)

Revisão somente leitura de `871548df0f..HEAD` (TASK-1009, 1011, 1012, 1013; a 1015 é só comentário). **Zero críticos, zero altos, zero médios; 1 baixo e 3 informativos.** Nenhuma rota foi criada ou alterada.

| Severidade | Achado | Destino |
|---|---|---|
| Baixo | `AuthController::login` (35-40): conta sem senha responde sem `Hash::check`, então há diferença de tempo para conta com senha. O canal já existia entre e-mail inexistente e conta existente; o patch o estende às contas Google. Corpo e status são idênticos (401). | Decisão do usuário: aceitar o risco ou virar task própria (hash fictício no ramo sem senha, também para e-mail inexistente). |
| Info | `Log::warning` do ramo novo registra só o e-mail, mesmo padrão das linhas 29/43. | Sem ação. |
| Info | `stopRecurrence`: o 422 de `year`/`month` roda antes da autorização; não vaza existência. 404 para não membro e para despesa deletada, 403 só para membro, igual a `update`/`destroy`. | Sem ação. |
| Info | `store()` valida `user_creator_id` (`exists:ex_users,id`) mas grava `auth()->id()`: sem forja de criador; permite sondar ids de usuário pelo 422 (já enumeráveis por outros meios). | Limpeza em task própria, com o contrato do front; candidato a item de backlog (precisa do OK do usuário). |
| Info | Token de recuperação segue em `?token=` na query, caso já aceito pelo projeto. | Sem ação. |

Os três pontos que o revisor não conferiu (fora do diff), conferidos por mim:

- **Throttle do login:** `routes/api.php:31` declara `Route::post('/login', …)` sem `throttle` na rota. Pré-existente e fora do escopo desta feature; vira candidato a item de backlog (precisa do OK do usuário).
- **`group_id` no `store()`:** `'required|exists:ex_groups,id'` (linha 651) e `Group::findOrFail` (654) rodam antes das regras de `payers`; o `Rule::exists` (678, 680) usa esse valor já validado.
- **Blade dos e-mails:** `password-reset.blade.php` (28, 32) e o de ativação (70, 74) usam `{{ }}`, escapado.

Gate humano: revisão aprovada pelo usuário em 2026-12-23, aceitando o achado baixo (tempo de resposta no login).

## Validação final antes do PR

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `php vendor/bin/phpunit` (1ª vez, limite padrão de 128 MB) | estourou memória do PHP (ambiente) |
| 2026-12-23 | `php -d memory_limit=1G vendor/bin/phpunit` | `OK (2669 tests, 13262 assertions)` |
| 2026-12-23 | `./vendor/bin/pint --test` | PASS (397 files) |
| 2026-12-23 | `npx vitest run --maxWorkers=1` (suíte inteira) | 1153 passaram, 1 falhou e 4 arquivos não carregaram; 84 erros de worker ("Timeout terminating forks worker"), por falta de memória da máquina |
| 2026-12-23 | os 5 arquivos que falharam, rodados um a um (`CategoryIcon`, `PayableSettlementList.decision`, `RequireAuth`, `MySpending.analytics`, `PaymentsEntry`) | todos passam (7, 31, 2, 4 e 2 testes) |

Limitação: a suíte inteira do frontend não fechou verde numa só execução por causa da memória da máquina; o CI do PR é a confirmação em ambiente limpo.

## CI do PR #550: `ProofStorageTest` instável (fora do escopo, corrigido para destravar)

O CI Backend do PR falhou em 1 teste de 2669: `Tests\Unit\ProofStorageTest > store never uses the client extension even for content of an unknown type` esperou `.bin`/`.dat` e recebeu `.txt`. Nenhum arquivo do diff da feature toca `ProofStorage`. Causa: o teste gravava `random_bytes(64)` e, em parte dos sorteios, o PHP no Linux classifica o conteúdo como texto. Correção: conteúdo fixo com bytes nulos (`str_repeat("\x00\x01\x9f\xff", 16)`), que nunca é lido como texto. Só `backend/tests/Unit/ProofStorageTest.php` mudou, nenhum código de produção.

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-23 | `phpunit tests/Unit/ProofStorageTest.php` (3 execuções, Windows) | `OK (7 tests, 17 assertions)` nas três |
| 2026-12-23 | `pint --test` no arquivo | PASS |

## TASK-1017 e encerramento

PR #550 mergeado por Isac em `dev` (`a49e9e1f5a`, 2026-12-23). Com a aprovação dele, as seis issues foram fechadas com comentário citando o PR: #447, #451, #452, #458 e #381 com a correção, e #453 (BL-127) sem código, pela decisão D3-A. `gh issue view` confirma as seis `CLOSED` com um comentário cada. Pasta arquivada em `docs/feature/concluidas/202612/` (ADR-009).

Itens que seguem sem issue, à espera de decisão do usuário: `throttle` no `POST /api/login`; limpeza do `user_creator_id` validado e ignorado no `store()`; diferença de tempo no login (achado baixo, aceito).
