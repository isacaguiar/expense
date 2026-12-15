# Plan — Exclusão de conta

> Traduz `specify.md` (v1.3, aprovado em 2026-12-15; D1 a D8 aprovadas em 2026-11-16) em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.2 · Criado em: 20261116 · Atualizado em: 20261215

**Status: v1.2, rascunho aguardando aprovação.** A feature foi retomada em 2026-12-15, com o specify v1.3 aprovado (D9 na opção A). A v1.2 acrescenta o **"Meus gastos" e o adiantamento de parcela** (C7 e C8, §0): mudam o §0, o §3, o §8, o §9, o §10, o §11 e o §12; o resto é o da v1.1. Abaixo, o histórico da v1.1:

**v1.1 (2026-11-16): execução adiada por decisão do mantenedor.** A v1.0 foi aprovada em 2026-11-16, com o aval de hard delete (§12). A v1.1 acrescenta duas correções (§0): a **C5**, ao reativar, os tokens emitidos antes da desativação **não** podem voltar a valer; e a **C6**, o diálogo de desativar precisa de uma rota de leitura para o aviso da RD5. Mudam o §0, o §1, o §2, o §3, o §4, o §8 e o §11; o resto é o da v1.0. Só backend, frontend, site e docs; nenhum código foi escrito.

---

## 0. Correções do Plan ao Specify

Ao ler o código para planejar (C1 a C4), ao escrever as tasks (C5 e C6) e ao retomar a feature com o specify v1.3 (C7 e C8), oito pontos precisam de ajuste. Nenhum muda uma decisão D1 a D9; a C5 e a C6 só corrigem o **mecanismo** do plan para cumprir a RD2 e a RD5, e a C7 e a C8 só dizem **como** ligar o que a R17 pede.

| # | Onde no specify | O que o código mostrou | Ajuste proposto |
|---|---|---|---|
| C1 | R1: `password` fica nulo | O próprio repositório evita senha nula: `Hash::check` com `null` lança `RuntimeException` e o login daria **500** (item 134; comentário em `GroupInvitationService.php:99-114`, que usa `placeholderPassword()`: bcrypt de 40 caracteres aleatórios, custo 4). | A conta anonimizada recebe **o mesmo tipo de hash inutilizável**, não `null`. R1 e CA-3 passam a dizer "senha inutilizável". |
| C2 | R1: "marca de conta excluída (formato do plan)" | `deleted_at` lembra `SoftDeletes`, que esconderia a linha das consultas do Eloquent e quebraria o ex-membro (o `User` precisa continuar legível: id e nome). | Coluna `anonymized_at`, sem o trait `SoftDeletes`. |
| C3 | CA-29: "cadastro com o e-mail de conta desativada aponta a recuperação" | No `start` do pré-cadastro, a regra `unique:ex_users,email` (`PreRegisterRequest.php:26`, mensagem `:41`) responde igual para qualquer e-mail existente. Diferenciar a desativada ali **vazaria o estado** da conta a quem digita o e-mail. A checagem de `PreRegistrationService.php:176-178` roda **depois** de o código do e-mail ser confirmado. | A mensagem específica ("use Esqueci minha senha") só aparece no `verify` do pré-cadastro, depois do código. No `start` ela continua a de hoje. |
| C4 | CA-30: login mostra a mensagem do 403 com atalho | `LoginPage.tsx:62-72` já exibe `data.error` para qualquer status diferente de 401 e 422, e `LoginFormCard.tsx:157` já tem "Esqueci minha senha". | Nenhuma mudança de código na tela de login: só a mensagem do 403 no backend e um teste de componente que a fixa. |
| C5 | RD2 e CA-24: "todo token emitido antes responde 401" | O middleware do plan v1.0 só olha o **estado atual** da conta. Se a pessoa desativa e reativa em menos de 60 min (a validade do token, `config/jwt.php:104`), um token emitido **antes** da desativação volta a valer, inclusive o de um aparelho roubado. | Terceira coluna, `sessions_valid_after`, gravada com `now()` na **reativação**; o middleware recusa o token cujo `iat` é anterior a ela. Um token anterior à desativação nunca revive. |
| C6 | RD5 e CA-30: o diálogo de desativar **avisa** se há parcela a receber ou fixa ativa | O plan v1.0 não tem nenhuma rota que entregue esse dado ao front; o `deactivate` não devolve `blocking` (D7-A) e o `destroy` só o devolve depois de tentar. | Rota de **leitura** `GET /api/user/account-impact`, que devolve o `dry-run` da anonimização (`{ groups_count, blocking: [...] }`, sem gravar nada e **sem lock**). Os dois diálogos a usam: o de desativar mostra o resultado como **aviso**, o de excluir mostra o que **impediria**, antes de a pessoa tentar. Aditiva (Constitution §4.1); o specify §3.3 não a lista, e ela entra aqui. |
| C7 | R17 e CA-41: o `--dry-run` mostra as contagens de "Meus gastos" que seriam apagadas | `PersonalSpendingPurger::forUser` (`backend/app/Services/PersonalSpendingPurger.php`) **apaga** e devolve a contagem; não há como perguntar "quantas" sem apagar. Chamá-lo no `dry-run` e desfazer seria gravar (e travar) numa leitura. As duas tabelas **não** usam `SoftDeletes` (`PersonalExpense` só tem `HasFactory`), então o `delete()` do purger já é físico e cobre os "excluídos logicamente" que o specify cita (a coluna de exclusão lógica é dado, não trait). | O purger ganha um método **aditivo** `countForUser(int $userId): array` (mesmas chaves, só `count()`), usado pelo `dry-run` e por `GET /user/account-impact`. `forUser` não muda. Na exclusão real, `forUser` roda **dentro** da transação do `anonymize`: o `DB::transaction` interno do purger vira parte da externa (Laravel só confirma na mais externa), então o rollback por bloqueio ou erro desfaz também "Meus gastos" (CA-41). |
| C8 | R17 e CA-42: o teste de "ninguém chama o purger" passa a aceitar um chamador | O teste atual (`PersonalSpendingPurgerTest::test_nothing_in_the_application_calls_the_purger_yet`) varre `app`, `routes`, `database`, `config` e `bootstrap` com a expressão `use ...PersonalSpendingPurger`, `new PersonalSpendingPurger` ou `PersonalSpendingPurger::` e exige lista vazia. | O teste é **renomeado** para `test_only_the_account_lifecycle_service_calls_the_purger` e passa a exigir que a lista seja **exatamente** `['Services/AccountLifecycleService.php']`. O comando de operador, o controller e a desativação chamam o **serviço**, nunca o purger, e é isso que o teste fixa. O comentário do teste e o do docblock do purger ("Nada chama este serviço nesta feature") são atualizados. |

## 1. Estado da conta (specify §2.4, R1, RD1)

- **Migration aditiva** `backend/database/migrations/2026_11_17_000000_add_account_state_to_ex_users_table.php`: `deactivated_at`, `anonymized_at` e `sessions_valid_after` (C5), `timestamp` nulos, sem índice (nenhuma consulta filtra por eles em massa; só a leitura por `id` já carregada). `down()` remove as colunas. É a **única migration** da feature.
- **`App\Models\User`:** casts `datetime` para as duas colunas, **fora de `$fillable`** (atribuídas só pelo serviço, como `whatsapp` no pré-cadastro), e dois helpers: `isDeactivated()` e `isAnonymized()`, mais `receivesNotices(): bool` (nenhuma das duas marcas), o ponto único da RK11.
- **Por que duas colunas e não um enum:** as duas transições têm instantes próprios (reativar limpa uma, a outra nunca volta), e o specify pede ordem entre elas (CA-31: a exclusão prevalece).

## 2. Autenticação (specify §2.4, §2.8, RD2, RD3, CA-24 a CA-27)

- **Middleware `account.active`** (`backend/app/Http/Middleware/EnsureAccountIsActive.php`), registrado em `Kernel.php` e **depois** de `jwt.auth` no grupo de rotas autenticadas de `routes/api.php`: responde **401** (`{ "error": "Não autorizado" }`, o mesmo corpo do login) quando `auth()->user()` tem `deactivated_at` ou `anonymized_at`, **ou** quando o `iat` do token (`auth('api')->payload()->get('iat')`) é **estritamente menor** que `sessions_valid_after` (C5). Cobre todos os tokens já emitidos, em qualquer aparelho, também depois da reativação (RD2, R5, CA-24). Como o `jwt.auth` do Tymon não está em `$middlewarePriority`, a ordem declarada é a executada; um teste prova isso com dois tokens emitidos antes da desativação.
- **Login por senha** (`AuthController::login`, `:30-43`): `attempt()` já **emite o token** quando a senha confere. Logo depois do bloco de e-mail não verificado, a desativada faz `Auth::guard('api')->logout()` (invalida o token recém-emitido, como `:38`) e responde **403** com a instrução de reativar (RD2, CA-25). Senha errada continua 401 (nada novo), e a conta anonimizada não loga porque o e-mail é falso e a senha é um hash inutilizável (C1).
- **Reativação pela recuperação** (`InvitationController::verify`, `:15-60`): quando `$isResetTokenValid` e `$user->deactivated_at !== null`, chama `AccountLifecycleService::reactivate` (`deactivated_at = null` e `sessions_valid_after = now()`, C5) junto da nova senha; com `invitation-token` **não** reativa (RK9, CA-26). A mensagem de sucesso vira "Conta reativada e senha definida." quando reativou (chave `message`, aditivo). `forgotPassword` não muda: a conta desativada continua com e-mail e recebe o link.
- **Reativação pelo Google** (`GoogleAuthController::handleLoginCallback`, `:186-213`): ao resolver `$user` existente e desativado, chama `AccountLifecycleService::reactivate` antes de `auth('api')->login($user)` (CA-27). O token novo sai no mesmo segundo de `sessions_valid_after` e vale, porque a recusa é por `iat` **estritamente menor**. A conta anonimizada não tem mais `google_id` nem o e-mail real, então o callback cria **conta nova** (R7, CA-8).

## 3. Serviço de ciclo de vida da conta (specify §3.2, R1 a R4, R12, R13, D3-B)

`App\Services\AccountLifecycleService`, o único lugar que altera estado de conta. Três operações:

- **`deactivate(User $user)`:** grava `deactivated_at`, **uma escrita**, sem lock de grupo (RD1, §3.5). Chama o aviso R13 depois do commit.
- **`reactivate(User $user)`:** limpa `deactivated_at` e grava `sessions_valid_after = now()` numa escrita só (C5). Usada pelo `verify` e pelo Google; é o único lugar que mexe nesses dois campos na reativação.
- **`anonymize(User $user, bool $dryRun = false): array`** (exclusão definitiva), em **duas fases na mesma transação**:
  1. **Travar e levantar bloqueios.** Reúne os grupos dela (membro **ou** com despesa em que é criadora, credora ou participante) e trava os de que ela é membro em ordem crescente de `id` (`Group::lockForUpdate()`; mesma ordem da saída, sem deadlock, §3.5). Para cada um, `MemberExitBlockers::for($group, $user->id)`. Se houver qualquer bloqueio em qualquer grupo, **nada foi gravado** e o retorno é a lista (`blocking`, 422).
  2. **Gravar.** Para cada grupo de que é membro: tira do pivô, `MemberResponsibleService::clearFor`, marca `deleted` se ficou sem membros (a lógica da saída, ver abaixo). `Group::where('created_by', $id)->update(['created_by' => null])` (R3). Apaga fisicamente as notificações dela, os convites **pendentes** dela como convidada e as linhas de `ex_user_pre_create` com o e-mail dela (R4). Troca o nome nos JSON de fechamento (D3-B) e nas notificações dos outros (R12). Chama `PersonalSpendingPurger::forUser($user->id)` (R17, C7) e guarda as contagens no retorno. Por fim anonimiza a linha de `ex_users` (R1, C1, C2). **Não** toca `ex_quota_prepayments` (R17, CA-40): o adiantamento fica como as parcelas, com o comprovante e a observação sob a D4.
  - **Depois do commit:** apaga o arquivo da foto (`AvatarStorage::delete`, falha vira log) e dispara o e-mail de aviso (R13) para o e-mail capturado **antes** da fase 2.
  - **`--dry-run`:** roda a fase 1 **sem `lockForUpdate`** e devolve um relatório de contagens (o que seria removido, **inclusive** `personal_expenses` e `classifications` via `PersonalSpendingPurger::countForUser`, C7) e os bloqueios, **sem abrir a fase 2** (CA-36, CA-41). É também o que a rota `GET /user/account-impact` usa (C6); a rota só repassa `blocking` e `groups_count` ao front e **não** expõe as contagens de "Meus gastos" (o diálogo as descreve em texto fixo, §8).
- **Desativação não toca "Meus gastos" nem o adiantamento** (R17, CA-42): `deactivate` só grava `deactivated_at`.
- **Rótulo único** `Conta excluída #<id>` (R1) numa constante do serviço, usada por R1, R12 e D3-B.
- **E-mail da linha anonimizada:** `excluida-<id>@excluida.invalid` (TLD `.invalid`, reservado e nunca entregável; único por causa do `id`), o que libera o e-mail real e o `google_id` (R7).
- **Extração, sem mudar comportamento:** a parte da saída que roda sob o lock (`GroupMemberController::destroy`, bloco da transação: confere bloqueios, `detach`, `clearFor`, `deleted` se vazio) vai para `App\Services\MemberExitService::exit(Group $locked, int $userId): array` (devolve os bloqueios, `[]` se saiu). O controller mantém autorização e resposta e passa a chamá-lo; o serviço de conta o reusa. A suíte do 086 (`GroupMemberController*Test`, `ExpenseControllerFormerMemberPayloadTest`) é a rede de proteção da extração.

### 3.1 Nome nos fechamentos selados (D3-B) e nas notificações dos outros (R12)

- **`App\Support\SnapshotNameScrubber`**, puro e com teste de unidade, recebe o JSON de um snapshot, o `id` e o nome antigo e devolve o JSON limpo. Regras, pelas chaves reais de `CycleSummaryService.php:170-199` e `:229-236`: `balances[<id>]`: `name` vira o rótulo e `avatarUrl` nulo; `expenses[].participantDetails[]` com `id` igual: `name` vira o rótulo e `avatarUrl` nulo, e o mesmo índice em `participants` (a lista de nomes é montada da mesma coleção, na mesma ordem); `expenses[].payerName` e `payerAvatarUrl` quando `userPayerId` é o id. Em snapshot **antigo** (sem `userPayerId` ou `participantDetails`), só resta o nome: troca-se por igualdade de texto, o efeito de homônimo do RK12. Valores, ids e `settlements` (que só têm ids e valores) não mudam.
- **Sonda antes de ligar (D3 condicional):** a primeira task desta frente semeia um snapshot **antigo** e um **novo**, aplica o scrubber e roda `ClosingBreakdown::build()` (`:35`, item 103). Se o relatório quebrar, a D3 volta a **A** e a política (R15) passa a dizer isso; o scrubber fica atrás de uma constante de configuração até a sonda passar.
- **Notificações (R12):** `UPDATE ex_notifications SET data = JSON_SET(...)` por chave (`data->actorName`, `data->debtorName`, `data->paidByName`) onde o valor é igual ao nome antigo e `group_id` está no conjunto de grupos dela (o da fase 1). Sem coluna de id nessas notificações, a troca é por nome dentro dos grupos dela (RK12).

## 4. API (specify §3.3, D1, RD8, R6, R11)

- **`App\Http\Controllers\AccountController`** (novo, para não inchar o `UserController`): `deactivate(Request)` e `destroy(Request)`. Rotas em `routes/api.php`, dentro do grupo `jwt.auth` + `account.active`: `POST /user/deactivate` e `DELETE /user`. A rota existente `DELETE /user/photo` não colide.
- **Confirmação (D1-A):** `password` obrigatório quando a conta tem senha (`Hash::check`, erro `errors.password`, 422); para conta sem senha (`password` nulo, o caso das criadas pelo Google), `email` obrigatório e igual ao da conta, sem diferenciar maiúsculas (erro `errors.email`, 422). Nada muda se a confirmação falhar (CA-2, CA-22). Como as contas do Google têm `password` **nulo** (`GoogleAuthController.php:218`), o critério "tem senha" é `password !== null`.
- **`GET /user/account-impact` (C6):** `AccountController::impact`, mesmos middlewares e o mesmo limiter. Chama `AccountLifecycleService::anonymize($user, dryRun: true)`, que **não grava e não trava** (leitura informativa; o `destroy` real recalcula sob lock) e devolve `{ "groups_count": n, "blocking": [...] }` no mesmo formato do 422 abaixo.
- **422 com `blocking`:** lista plana `[{ group_id, group_name, expense_id, description, reason }]`, montada dos bloqueios por grupo. O `reason` reusa `active_fixed` e `creditor_open_quotas`.
- **Limite:** `RateLimiter::for('account', ...)` em `RouteServiceProvider.php`, no padrão do `overview` (resolve `$request->user('api')?->id` por conta própria, pois o `ThrottleRequests` roda antes do `jwt.auth`): 5 por minuto por usuário. Rotas com `->middleware('throttle:account')`.
- **Sessão:** após desativar ou excluir, `auth()->logout()` coloca o token atual na blacklist (o middleware cobre os outros). Resposta 200 `{ "message": "Conta desativada." }` / `{ "message": "Conta excluída." }`.
- **Log (R11):** `Log::info('Conta desativada', ['user_id' => $id])` e `'Conta excluída'`, nunca e-mail nem nome. O `Log::info` de login e logout, que hoje grava o e-mail, **não** é alterado aqui (fora de escopo, §6).

## 5. Avisos e cadastro (specify §2.8, RD4, RD6, RK11, CA-28, CA-29)

- **`WhatsAppNotifier`:** ao montar os destinatários, filtra por `User::receivesNotices()` (CA-28). É o ponto onde `whatsapp` e `notify_whatsapp` são avaliados hoje.
- **E-mails:** os envios de hoje são o de **convite de conta nova** (`GroupInvitationService.php:249`, só para a conta criada na hora, que não alcança uma desativada), o código do pré-cadastro (`PreRegistrationService.php:279`, e-mail sem conta) e a recuperação e a confirmação de ativação (`InvitationController.php:53` e `:87`, pedidas pela própria pessoa). Nenhum dispara por evento de grupo para um membro existente. Um teste fixa isso (CA-29: convite a e-mail de desativada fica pendente, sem e-mail). Qualquer e-mail novo futuro passa por `receivesNotices()` (convenção da R16).
- **Sino:** `Notifier::fanOut` continua gravando (RD4).
- **Pré-cadastro:** em `PreRegistrationService.php:176-180`, se o usuário existente está desativado, a mensagem do `ValidationException` passa a "Esta conta está desativada. Use \"Esqueci minha senha\" para reativá-la." (C3).

## 6. E-mail único de aviso (specify R13, RD4, RK13, CA-35)

- **Mailables** `App\Mail\AccountDeactivatedMail` e `AccountDeletedMail`, no molde de `UserInvitedMail` (`Mail::to(...)->send(...)`), com views `resources/views/email/account-deactivated.blade.php` e `account-deleted.blade.php`, copiando o cabeçalho e o logo embutido (`$message->embed(...)`) do `password-reset.blade.php`. Texto: o que aconteceu, o que fazer se não foi a própria pessoa e, na desativação, como reativar. **Nunca** nome de terceiros, grupos ou valores.
- **Quando:** depois do commit, em `try/catch` que registra `Log::error` sem e-mail nem nome (RK13). O e-mail é capturado **antes** da anonimização e passado ao envio.
- **Teste de marca:** dois casos novos no `EmailBrandingTest.php` (sem "Novemax", com `cid:`), como os existentes.

## 7. Comando de operador e runbook (specify R14, D5-A, CA-15, CA-31, CA-36)

- **`php artisan account:delete {email} {--dry-run}`** em `backend/app/Console/Commands/DeleteAccount.php`, usando `AccountLifecycleService::anonymize`. Aceita conta ativa **ou** desativada (CA-31). `--dry-run` imprime contagens por tabela e os bloqueios (ids de grupo e despesa, nunca descrição, e-mail ou nome) e não grava nada. Sai com código ≠ 0 quando há bloqueio ou a conta não existe; conta já anonimizada responde "nada a fazer".
- **Runbook:** `docs/tutorials/EXCLUSAO-DE-CONTA-OPERADOR.md` (ao lado do `RODAR-SCRIPT-LARAVEL.md`, fora da pasta da feature para não ser arquivado com ela): confirmar a identidade respondendo do e-mail cadastrado, rodar o dry-run, executar, responder ao titular, e registrar só o `id` e a data.

## 8. Frontend (specify §3.6, CA-16 a CA-18, CA-30)

- **`frontend/src/pages/Profile.tsx`:** depois de "Privacidade", dois blocos com o texto da §3.6 do specify. Para não inchar o arquivo (332 linhas, `axios` direto), o formulário de confirmação e os diálogos vão em `frontend/src/components/AccountActionDialog.tsx` (parametrizado por `mode: 'deactivate' | 'delete'`), com o hook `frontend/src/hooks/useAccountActions.ts` (`POST /api/user/deactivate`, `DELETE /api/user`, no mesmo padrão de `usePaymentActions.ts`).
- **Diálogo:** campo de senha, ou de e-mail quando a conta não tem senha. O `GET /api/me` não traz essa informação (`password` está em `$hidden` de `User`), então ele ganha o campo **aditivo** `has_password` (boolean) no mesmo `array_merge` de `max_groups_per_user` (`AuthController.php:55-58`); o diálogo escolhe o campo por ele, sem tentativa às cegas. Ao abrir, o diálogo consulta `GET /api/user/account-impact` (C6): no modo desativar mostra o resultado como **aviso** da RD5 (sem impedir); no modo excluir mostra o que **impediria**, e desabilita o botão destrutivo enquanto houver bloqueio. Em 422 com `blocking` (corrida entre a consulta e o envio): lista cada grupo e despesa com o motivo em português e link para a despesa. Em sucesso: `localStorage.clear()` e `navigate('/')` (o que `auth/logout.ts` já faz no `finally`), com um parâmetro de mensagem para o login.
- **Texto do diálogo de excluir:** além do que o specify §3.6 já diz, informa em uma frase que **"Meus gastos" (lançamentos privados e classificações) é apagado de vez** e que o adiantamento de parcela que ela enviou **continua** com os outros envolvidos (R17, D9-A). O texto é fixo; o front não precisa das contagens.
- **Login:** sem mudança de código (C4); teste em `LoginPage.test.tsx` fixando que o `error` do 403 aparece.
- **Texto da reativação:** a tela de recuperação já mostra o `message` do servidor; confere na task se mostra a nova ("Conta reativada e senha definida.").

## 9. Site e política (specify D5-A, R15, CA-19, CA-20, CA-37)

- **`site/public/excluir-conta.php`** (nova), no molde de `contato.php` (cabeçalho, navegação, rodapé de `site/src/templates/`): explica as duas ações, o caminho pelo perfil, a reativação, e como pedir por e-mail (o `contact_email` de `site/src/config.php`, sem repeti-lo na página), com o checklist de identidade. Entra em `site/public/sitemap.xml`, no rodapé (`footer.php`) e em `contato.php`.
- **`site/src/legal/privacidade.php`:** §5 e §6 reescritas conforme a R15 (o que é apagado, **inclusive "Meus gastos"**, o que fica, **inclusive o adiantamento de parcela**, a limitação do contexto, prazo de logs e backups). O commit **redata** o documento (regra de `site/src/legal/README.md`), que aqui é o efeito certo; o texto só é escrito depois de conferidos o `LOG_CHANNEL` de produção e o prazo dos backups do cPanel (ações do mantenedor, §12).
- **`site/public/contato.php`:** o parágrafo "Privacidade e seus dados" aponta para a nova página.

## 10. Documentação (specify CA-21, CA-38, R16)

- `docs/sdd/06-context-backend.md`, em "Convenções fixas": toda tabela ou JSON que copie nome, e-mail, Pix ou WhatsApp de usuário entra na lista do `AccountLifecycleService`, e todo aviso novo passa por `receivesNotices()`. A Constitution **não** é editada.
- `MANUAL.md` e `docs/manual/manual.html`: onde desativar e onde excluir, e que excluir apaga "Meus gastos" mas não o adiantamento de parcela (o `MANUAL.pdf` é gerado por `docs/manual/gerar-pdf.ps1`; a regeneração é decidida na task, conforme o hábito do repositório).
- `docs/sdd/01-specify.md`: acrescentar a regra de exclusão e de desativação, se couber, sem reescrever o baseline.
- `docs/backlog/exclusao-de-conta.md` e a linha do 072 em `docs/backlog/README.md`: `Promovido para TASK-0xx` quando as tasks forem aprovadas.

## 11. Testes (mapa dos critérios de aceite)

Backend, PHPUnit, em `backend/tests/Feature` e `backend/tests/Unit`, no padrão dos testes existentes (`DatabaseTransactions`, factories):

| Arquivo (novo) | Cobre |
|---|---|
| `AccountDeactivateTest` | CA-22 a CA-25, CA-28 |
| `AccountReactivationTest` | CA-26 (os dois tokens), CA-27, CA-29, o 403 sem oráculo (CA-25) e a C5: token emitido antes da desativação **continua 401** depois de reativar, e o token novo vale |
| `AccountImpactTest` | C6: a rota lê sem gravar e sem lock, e devolve o aviso de fixa ativa e de parcela a receber (CA-30, RD5) |
| `AccountDeleteTest` | CA-1 a CA-9, CA-11 a CA-14 (atomicidade multi-grupo, token, e-mail livre, concorrência), **CA-39** ("Meus gastos" apagado e o de outros intacto), **CA-40** (adiantamento intacto) e **CA-41** (bloqueio desfaz o purger) |
| `AccountDeleteScrubTest` | CA-10, CA-32, CA-33 (snapshot novo e antigo, notificações) |
| `AccountResidueScanTest` | CA-34 (semeia e-mail, nome, Pix, WhatsApp, `google_id` e a **descrição de um lançamento privado** distintos em todas as tabelas e colunas JSON, exclui e varre o banco: só as exceções D3, D4 e a observação do adiantamento, R17) |
| `AccountNoticeMailTest` e `EmailBrandingTest` | CA-35 |
| `DeleteAccountCommandTest` | CA-15, CA-31, CA-36, e as contagens de "Meus gastos" no `--dry-run` (CA-41) |
| `PersonalSpendingPurgerTest` (existente, ajustado) | C8 e CA-42: só o `AccountLifecycleService` chama o purger; `countForUser` conta sem apagar (C7); `AccountDeactivateTest` prova que a desativação não apaga nada de "Meus gastos" |
| `SnapshotNameScrubberTest` (Unit) | regras de §3.1 |
| suíte do 086 existente | rede de proteção da extração de `MemberExitService` |

Frontend, vitest: `AccountActionDialog.test.tsx`, `useAccountActions.test.tsx`, `Profile.test.tsx` (blocos novos, CA-16 a CA-18) e `LoginPage.test.tsx` (CA-30). Site: `php -l` nos arquivos novos e conferência visual da página.

## 12. Gates e ações do mantenedor

| Quando | Gate | O quê |
|---|---|---|
| Aprovar este plan | **Aval de hard delete** (Constitution §1.5 e §5.2) | Esta feature faz `DELETE` físico **só** de dado pessoal: `ex_notifications` do usuário, convites dele como convidado com `status = pending` (`GroupInvitation::STATUS_PENDING`), linhas de `ex_user_pre_create` com o e-mail dele, o arquivo da foto. **Desde a v1.2** também os lançamentos privados e as classificações de "Meus gastos" (`ex_personal_expenses` e `ex_expense_classifications`, só da própria pessoa, pelo `PersonalSpendingPurger`; decisão D9-A aprovada em 2026-12-15). Os vínculos do pivô e "quem paga por quem" já são apagados pela saída de grupo existente. **Nunca** despesas, parcelas, adiantamentos de parcela, acertos, comprovantes nem grupos. |
| Antes do PR | `security-reviewer` | Toca autenticação, middleware e dado pessoal. |
| Antes do deploy | **Migration em produção** | Uma migration aditiva (§1). |
| Antes de escrever a política (R15) | Ação sua | Conferir o `LOG_CHANNEL` de produção e o prazo dos backups do cPanel. |
| No PR da feature | Validação local sua | Stack isolada (`.env.testing`, MySQL 3307) e o app aberto e logado para você testar antes do push. |

Comandos de validação por task: `./vendor/bin/pint --test`, `php artisan test --filter=...` (e a suíte cheia antes do PR), `npx tsc --noEmit`, `npx vitest run`.

## 13. Ordem de execução

Há dependência técnica; a ordem é esta (as tasks em `tasks.md` seguem a mesma):

1. **Base:** migration e modelo (§1), e a extração do `MemberExitService` (§3) com a suíte do 086 verde. Sem mudar comportamento.
2. **Sonda da D3** e o `SnapshotNameScrubber` com teste de unidade (§3.1). Decide D3-A ou D3-B antes de ligar.
3. **Autenticação e desativação** (§2, §4 parte `deactivate`, §5): middleware, login 403, reativação, avisos. É o que desbloqueia a pausa de ponta a ponta.
4. **Exclusão definitiva** (§3, §4 parte `destroy`, §6): serviço, rota, e-mail de aviso, varredura de resíduos.
5. **Comando de operador e runbook** (§7).
6. **Frontend** (§8), depois do contrato estável.
7. **Site, política e docs** (§9, §10), a política só depois das conferências da §12.
8. **Fechamento:** suítes cheias, `pr-readiness-checker`, `security-reviewer` e a validação local.
