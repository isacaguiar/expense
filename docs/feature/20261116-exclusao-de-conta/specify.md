# Specify — Exclusão de conta

> Feature: o usuário passa a ter **duas ações sobre a própria conta**, pela API e por botões no perfil da web: **desativar** (pausa reversível, reativa por nova senha ou pelo Google) e **excluir definitivamente** (anonimização). Quem não tem acesso à conta tem uma página pública do site que diz como pedir. Hoje não existe nenhum caminho: só `DELETE /user/photo`. Promove o item 072 do backlog (`docs/backlog/exclusao-de-conta.md`): a exclusão é exigência da Google Play para o app (item 074, hoje adiado) e direito de eliminação da LGPD (art. 18), que a política de privacidade já promete por e-mail.

Versão: 1.3 · Criado em: 20261116 · Atualizado em: 20261215

**Status: v1.3, proposta, aguardando aprovação** (a v1.2 foi aprovada em 2026-11-16, D1 a D8 como recomendado; a v1.3 acrescenta a **D9**, a aprovar). A feature foi retomada em 2026-12-15, depois de pausada em 14/12 até o painel unificado "Meus grupos" terminar. Nada foi codado: o plan v1.1 e as tasks v1.0 precisam ser atualizados para a v1.3 e aprovados. Como retomar: item 072 em `docs/backlog/exclusao-de-conta.md`.

### Mudanças da v1.3 em relação à v1.2

A `dev` ganhou, depois de 16/11, três tabelas com `user_id` e uma coluna em `ex_users` que o inventário da v1.2 não conhece. A mudança é só de inventário e de regra para elas; as duas ações, o contrato da API e as D1 a D8 não mudam.

| Onde | Mudança | Por quê |
|---|---|---|
| §2.2, §2.6 | Inventário ganha `ex_quota_prepayments`, `ex_personal_expenses`, `ex_expense_classifications` e `ex_users.share_contact`. | Migrations de 29/11, 07/12 e 12/12, todas com `user_id` em cascata para `ex_users` (a de adiantamento também em `creditor_id`). |
| §2.10 (novo), R17 (nova), D9 (nova) | "Meus gastos" (lançamentos privados e classificações) é apagado na exclusão, usando o `PersonalSpendingPurger` que já existe. O adiantamento de parcela fica, como as parcelas. | O purger foi escrito para a exclusão chamar e hoje ninguém o chama; descrição de lançamento privado é texto livre da pessoa. |
| R4, R16, CA-34 | A lista do serviço de anonimização e a varredura de resíduos incluem as tabelas novas. | Sem isso a R16 deixaria passar exatamente o que a regra existe para pegar. |
| CA-39 a CA-42 (novos) | Critérios para Meus gastos, adiantamento, o teste do purger e `share_contact`. | Coerência com o acima. |
| RD1 | Desativar não toca em "Meus gastos". | Segue a RD1: desativar só grava a marca. |
| CA-34 | A varredura semeia também a descrição de lançamento privado. | Cobre a R17; a observação do adiantamento é exceção declarada. |

### Mudanças da v1.2 em relação à v1.1

| Onde | Mudança | Por quê |
|---|---|---|
| §2.9 (novo) | Onde o nome e o dado pessoal ficam copiados fora de `ex_users`: notificações dos outros, fechamentos selados, logs e backups. | Pergunta do mantenedor sobre a anonimização: a leitura achou lacunas que a v1.1 só tocava de passagem. |
| R1, R8, CA-9, D3-B, RK1 | O rótulo passa a ser **único por conta**: `Conta excluída #<id>`. | Dois "Conta excluída" iguais se fundem nos snapshots antigos, que identificam por nome (item 103). |
| R12 (nova), RK12 (novo), CA-32, CA-33 | O nome dela some também das notificações dos outros. | `ex_notifications.data` guarda `actorName`, `debtorName` e `paidByName` como texto, sem id (`Notifier.php`). |
| R13 (nova), RD4, RK13 (novo), CA-35 | Um e-mail único de aviso ao desativar e ao excluir. | Alerta contra token roubado (RK4, RK8). A RD4 ganha essa exceção. |
| R14 (nova), CA-36 | `--dry-run` no comando de operador e um checklist para o pedido por e-mail. | Evita excluir a conta errada num pedido manual (D5-A). |
| R15 (nova), CA-37 | A política de privacidade diz o que é apagado, o que fica e o prazo de logs e backups. | "Anonimizado" é, para o grupo, mais próximo de pseudonimização (§2.9). |
| R16 (nova), CA-34, CA-38 | Teste de varredura de resíduos e uma convenção em `docs/sdd/06-context-backend.md`. | Pega o próximo recurso que copiar dado pessoal. |
| §6 | "Baixar meus dados" antes de excluir fica fora, como item de backlog se o mantenedor pedir. | Acesso e portabilidade da LGPD são outra feature. |

### Mudanças da v1.1 em relação à v1.0

| Onde | Mudança | Por quê |
|---|---|---|
| Cabeçalho, §3.1 | A feature passa a entregar **duas ações**: desativar (nova) e excluir definitivamente (a v1.0, inalterada). | Pedido do mantenedor: exclusão lógica, com reativação por nova senha. Escolheu "duas ações separadas" em vez de uma só. |
| §2.8 (novo), RD1 a RD8 (novas), CA-22 a CA-31 (novos) | Regras, achados e critérios da desativação. | Desativar não é excluir: a Play diz que desativar ou "congelar" a conta não conta como exclusão, e os dados ficariam inteiros. Por isso as duas ações. |
| §3.3 | Rota nova `POST /api/user/deactivate`. A reativação reaproveita `verify` e o login Google, sem mudar contrato. | Aditivo (Constitution §4.1). |
| §3.4 | D1 vale para as duas ações; D6, D7 e D8 são novas. | Visibilidade para o grupo, credor com parcelas a receber e prazo da desativação. |
| §3.6, §4, §6 | Dois blocos no perfil; riscos RK8 a RK11; fora de escopo ampliado. | Coerência com o acima. |

---

## 1. Problema

Hoje uma pessoa não consegue sair do Expense levando os próprios dados. A política de privacidade (`site/src/legal/privacidade.php:72-76` e `:81-85`) diz que a exclusão de conta é pedida por e-mail, e o operador não tem ferramenta nenhuma para atender: um `DELETE` na tabela de usuários não funciona (§2.2) e um `UPDATE` à mão deixaria o login e os tokens vivos (§2.4).

Duas consequências:

- **Privacidade:** a promessa da política não tem como ser cumprida sem mexer no banco de produção à mão, o que o `exclusao-de-conta.md` já descartava.
- **Google Play:** apps que permitem criar conta precisam oferecer a exclusão dentro do app **e** uma URL web pública para o pedido (informação do item 072; conferir a política vigente antes do release do app). O app está adiado (nota de 2026-11-16 no item 074), mas esta feature é pré-requisito dele e vale sozinha pela LGPD.

### 1.1 Verificação prévia

- Não há rota, controller, serviço nem comando de exclusão de conta no backend (`backend/routes/api.php`: o grupo `/user` só tem `pix`, `profile`, `password`, `photo`), nem tela no `frontend/` e nem página no `site/`.
- A feature de saída de grupo (item 086, `docs/feature/concluidas/202610/20261030-saida-e-remocao-de-membro/`) já resolve o difícil: como alguém deixa um grupo sem quebrar as dívidas dos outros. Esta feature reaproveita essa regra (§2.3).

## 2. Achados confirmados

### 2.1 Não há como excluir a conta nem ferramenta para o operador

`routes/api.php` não tem exclusão de usuário. `site/public/contato.php` e `site/src/legal/privacidade.php` mandam o pedido para o e-mail de contato (`site/src/config.php`, chave `contact_email`), sem procedimento do outro lado.

### 2.2 Apagar a linha de `ex_users` é impossível e, se fosse possível, apagaria o histórico dos outros

- **Barram o `DELETE` (sem `ON DELETE`, o padrão é restringir):** `ex_expenses.user_creator_id` e `user_payer_id` (`2025_06_12_013849_create_ex_expenses_table.php:29-30`) e `ex_quotas.paid_by` (`2026_08_22_120000_add_paid_at_and_paid_by_to_ex_quotas_table.php:17`). Quem criou ou é credor de qualquer despesa não pode ser apagado.
- **Apagariam o que é dos outros, em cascata:** `ex_expenses_payers` (rateio de despesas alheias), `ex_settlement_confirmations` (`from_user_id` e `to_user_id`), `ex_settlement_proof_entries` (`from_user_id`, `to_user_id`), `ex_group_member_responsibles`, `ex_groups_members`, `ex_notifications` e `ex_group_invitations`. Desde a v1.3, também `ex_quota_prepayments` (`user_id` e `creditor_id`, adiantamento de parcela), `ex_personal_expenses` e `ex_expense_classifications` (ambas só da própria pessoa, §2.10).
- Só viram `NULL` sozinhos: `ex_groups.created_by`, `ex_users.invited_by`, `ex_group_invitations.invited_by`, `ex_settlement_confirmations.confirmed_by`, `ex_settlement_proof_entries.sent_by` e `acted_by`.

Logo, **excluir uma conta é anonimizar a linha e remover só o que é pessoal**, não apagar a linha.

### 2.3 Sair de um grupo já tem regra pronta, e a exclusão deve usá-la

`DELETE /groups/{groupId}/members/{userId}` (`GroupMemberController::destroy`) tira a pessoa do pivô dentro de uma transação com `lockForUpdate` no grupo, limpa os vínculos "quem paga por quem" (`MemberResponsibleService::clearFor`) e marca o grupo `deleted` se ele ficar sem membros. **Bloqueia com 422** quando a pessoa é credora de despesa com parcela de outro ainda não paga, ou participa de despesa fixa ainda ativa (`MemberExitBlockers`, lista de até 10). Quem saiu aparece nas respostas só com `id` e `name` (`ExpenseController::hideFormerMemberFields`; 086, CA-18).

### 2.4 Anonimizar a linha sozinho não derruba os tokens já emitidos

O `jwt.auth` é o middleware do pacote Tymon (`backend/app/Http/Kernel.php:69`), que resolve o usuário pelo id do token. O token vale 60 minutos (`config/jwt.php:104`), e `logout()` só põe o token **atual** na blacklist (`AuthController.php:70-78`). Se a linha continuar existindo, um token emitido em outro aparelho continuaria autenticando. A feature precisa de uma marca de conta excluída que o fluxo de autenticação respeite. (Comportamento do pacote a provar por teste na task de autenticação.)

### 2.5 O nome da pessoa também está copiado dentro dos fechamentos já selados

`ex_group_cycle_snapshots` guarda JSON de `balances`, `expenses` e `totals` (`2026_08_22_015116_create_ex_group_cycle_snapshots_table.php:22-24`), montado em `CycleSummaryService` com `name` e `avatarUrl` de cada membro e participante (`CycleSummaryService.php:195`, `:233`, e `participants` como lista de nomes). Anonimizar `ex_users.name` **não muda** esses JSON: os relatórios de ciclos fechados continuariam mostrando o nome real. Por outro lado, snapshots antigos (sem `userPayerId` ou `participantDetails`) identificam credor e devedor **pelo nome** (`ClosingBreakdown.php:35`, item 103 do backlog), então reescrever o nome tem risco (RK1).

### 2.6 Onde mais há dado pessoal da conta

| Onde | O quê | Observação |
|---|---|---|
| `ex_users` | `name`, `email` (único), `pix`, `whatsapp`, `notify_whatsapp`, `google_id` (único), `avatar_url`, `photo_path`, `password` | `email` e `google_id` únicos: a anonimização precisa liberá-los (R7) |
| Disco privado | `avatares/<userId>/<uuid>.<ext>` (`AvatarStorage`) | apagado hoje só por `deletePhoto` |
| `ex_notifications` | `data` (JSON) das notificações dela, que pode citar nomes de terceiros | cascata de `user_id`; as notificações de **outras** pessoas que citam o nome dela ficam (o plan confere o que o `Notifier` grava) |
| `ex_group_invitations` | convites recebidos (`user_id`) e enviados (`invited_by`) | |
| `ex_user_pre_create` | e-mail e telefone do cadastro, **sem expurgo** (item 044) | só as linhas do e-mail da conta entram aqui |
| `ex_personal_expenses`, `ex_expense_classifications` | "Meus gastos": lançamentos privados (descrição em texto livre, valor, data) e a categoria que a pessoa deu a despesas de grupo | só dela; o `PersonalSpendingPurger` apaga as duas (§2.10) |
| `ex_quota_prepayments` | adiantamento de parcela: quem adiantou (`user_id`) e a quem (`creditor_id`) | registro financeiro das duas partes; o comprovante (`proof_path`) e a observação (`note`) seguem a D4 (R17) |
| `ex_users.share_contact` | preferência de mostrar Pix e WhatsApp aos membros | um booleano sem dado pessoal; com `pix` e `whatsapp` nulos a opção perde o efeito |
| Logs | `Log::info/warning` com o e-mail em login e logout (`AuthController.php:21-74`) | fora de escopo (§6) |
| Comprovantes | `payment_proof_path` (`ex_quotas`), `proof_path` (`ex_settlement_confirmations`, `ex_settlement_proof_entries`) | arquivos privados que também são prova da **outra parte** (D4) |

### 2.7 Contas criadas pelo Google não têm senha

`GoogleAuthController.php:218` grava `password` nulo, e `UserController::changePassword` já responde 422 "Esta conta não tem senha local definida". A confirmação por senha, que o item 072 sugere, **não serve** para essas contas (D1). O item 134 (login por senha dessas contas dá 500) é vizinho, mas é outro defeito (§6).

### 2.7.1 O perfil e o site

`frontend/src/pages/Profile.tsx` (rota `/profile`, `App.tsx:76`) já tem uma seção "Privacidade" (`:278`) e nenhuma ação destrutiva. O site (`site/`) é PHP estático: `contato.php` diz "não tem formulário e não coleta nada", e o texto legal vive em `site/src/legal/` com a regra de que **todo commit ali redata o documento** (`site/src/legal/README.md`), o que aqui é o efeito certo.

### 2.8 O que a desativação toca no código de hoje

- **Reativar por nova senha já tem caminho.** `InvitationController::forgotPassword` (`:62-109`) manda o link por e-mail (token em cache por 60 min, uma solicitação a cada 15 min) e `verify` (`:15-60`) define a senha com esse token. A reativação é limpar a marca de desativada nesse ponto. O `verify` aceita também o token de **convite** (`invitation-token:`, `:32-33`), então só o token de **recuperação** (`password-reset-token:`, `:29-30`) pode reativar.
- **Login.** `AuthController::login` (`:30-43`) confere a senha e só depois recusa com 403 o e-mail não verificado. A desativada segue o mesmo padrão, e a mensagem só aparece com a senha certa: com senha errada continua o 401 de sempre (sem oráculo novo).
- **Google.** `GoogleAuthController::handleLoginCallback` (`:186-213`) acha a conta por `google_id` (ou por e-mail verificado pelo Google) e já emite o token. Conta do Google não tem senha (§2.7), então o login pelo Google é o caminho de reativação dela.
- **Avisos que precisam pular a desativada:** `WhatsAppNotifier` (quem tem `whatsapp` e `notify_whatsapp`), `Mail::to` em `GroupInvitationService.php:249` e o sino (`Notifier`).
- **O e-mail fica reservado.** `PreRegistrationService.php:176-178` recusa o cadastro com "Este e-mail já está cadastrado. Faça login para continuar."; para uma conta desativada a mensagem precisa apontar a recuperação, não o login.
- **Não existe agendador.** `backend/app/Console/Kernel.php` não agenda nada, não há cron nos workflows e o ADR-006 diz que a hospedagem não tem `schedule:run` confiável. Por isso a desativação **não** vira exclusão automática depois de um prazo (D8).

### 2.9 Onde o nome e o dado pessoal ficam copiados fora de `ex_users`

- **Notificações dos outros.** `ex_notifications.data` (JSON) guarda o nome de quem agiu como **texto, sem id**: `actorName` em 14 pontos de gravação (`backend/app/Support/Notifier.php:56`, `:85`, `:115`, `:151`, entre outros), mais `debtorName` e `paidByName`. A anonimização da linha dela não toca nas notificações das outras pessoas, e o sino delas continuaria mostrando o nome real.
- **Fechamentos selados.** `CycleSealingService.php:57-66` grava `totals`, `expenses`, `balances` e `settlements`. Só o **nome** e a **foto** da pessoa ficam copiados (`CycleSummaryService.php:195`, `:233`). Os `settlements` guardam só ids e valores (`:321-323`), então **Pix, e-mail e WhatsApp não ficam copiados** ali. Isso reduz o alcance da D3.
- **Logs.** O canal `daily` guarda 14 dias (`backend/config/logging.php:72`) e o e-mail aparece em log de login e logout (§2.6). O canal efetivamente usado em produção (`LOG_CHANNEL`) **não foi conferido**; se for `single`, não há descarte.
- **Backups.** Os backups do cPanel guardam a conta como ela era no dia, e o prazo não está documentado no repositório.
- **"Anonimizado" tem um limite.** Dentro do grupo, quem conhece o contexto (descrição, valor, data) consegue deduzir quem era a conta excluída. Para os membros isso é mais próximo de **pseudonimização**: o dado pessoal direto sai, o vínculo por contexto não. A política de privacidade precisa dizer isso com precisão (R15), sem prometer "tudo".

### 2.10 "Meus gastos" e o adiantamento de parcela (novo na v1.3)

- **`PersonalSpendingPurger` existe e ninguém o chama.** `backend/app/Services/PersonalSpendingPurger.php::forUser($userId)` apaga, numa transação, os lançamentos privados (inclusive os excluídos logicamente) e as classificações da pessoa, devolve as contagens e é idempotente. Foi escrito pela feature de controle de gastos pessoais (TASK-717) para esta exclusão chamar. As duas tabelas também têm `ON DELETE CASCADE`, mas como a linha de `ex_users` **não** é apagada (§2.2), a cascata nunca dispara: sem chamar o purger, os lançamentos privados ficariam inteiros sob o rótulo "Conta excluída".
- **Há um teste que garante que ninguém chama o purger** (`backend/tests/Feature/PersonalSpendingPurgerTest.php`, em torno da linha 126). Ao ligar o serviço, a feature **atualiza** esse teste para o novo chamador, em vez de apagá-lo.
- **`ex_expense_classifications` guarda a escolha de uma pessoa sobre despesa de grupo**, sem copiar nome nem texto livre; é dela só (a tabela de participantes é compartilhada, a classificação não).
- **`ex_quota_prepayments`** registra o adiantamento de uma parcela, com o devedor (`user_id`), o credor (`creditor_id`) e quem enviou (`sent_by`). Como as parcelas e os acertos, é registro financeiro que **pertence também à outra parte**. Guarda um comprovante (`proof_path`) e uma observação em texto livre (`note`) de quem enviou, que seguem a mesma regra dos comprovantes e das observações de pagamento: ficam (D4). Não tem nome, e-mail, Pix nem WhatsApp.

## 3. Requisitos

### 3.1 O que a feature entrega

**Excluir definitivamente** (a v1.0):

1. **Um serviço de exclusão** que anonimiza a conta e remove o que é pessoal, numa transação, usando a regra de saída de grupo da §2.3.
2. **`DELETE /api/user`**, autenticado e com confirmação, que chama o serviço.
3. **Botão "Excluir conta definitivamente" no perfil da web**, com diálogo que explica o que acontece e lista o que impede a exclusão.
4. **Página pública no site** com o caminho para pedir a exclusão, e ajuste dos textos de privacidade e contato (D5).
5. **Comando de operador** (artisan) que usa o mesmo serviço, para atender o pedido recebido por e-mail (D5).

**Desativar** (a pausa, nova na v1.1):

6. **Marca de conta desativada** em `ex_users`, que o login, os tokens e os envios de aviso respeitam (§2.8).
7. **`POST /api/user/deactivate`**, autenticado e com a mesma confirmação.
8. **Reativação** pela recuperação de senha (o `verify` que já existe) ou pelo login com o Google.
9. **Botão "Desativar conta" no perfil**, e a mensagem de conta desativada na tela de login.

**Para as duas ações** (novo na v1.2):

10. **E-mail único de aviso** ao desativar e ao excluir (R13).
11. **Limpeza do nome nas notificações dos outros** na exclusão (R12).
12. **`--dry-run` e checklist** do comando de operador (R14), e o **texto da política** (R15).
13. **Teste de varredura de resíduos** e a convenção em `docs/sdd/06-context-backend.md` (R16).

### 3.2 Regras adotadas

**Excluir definitivamente (R1 a R11):**

- **R1. Exclusão é anonimização, não `DELETE` da linha** (§2.2). `name` vira o rótulo **único por conta** `Conta excluída #<id>` (o mesmo na D3-B e na R12; único para duas contas excluídas não se fundirem nos snapshots antigos que identificam por nome, item 103); `email` vira um valor único que nunca é um endereço real; `password`, `pix`, `whatsapp`, `google_id`, `avatar_url` e `photo_path` ficam nulos; `notify_whatsapp` fica falso. A linha recebe uma marca de conta excluída (coluna nova, migration aditiva; o formato é decisão do plan).
- **R2. A pessoa sai de todos os grupos antes de ser anonimizada, pela mesma regra da saída** (§2.3). Se algum grupo bloquear, **nada é feito**: a resposta é 422 com a lista (grupo e despesa) e a conta continua como estava. Uma transação só, com o lock de cada grupo.
- **R3. Grupos que ela criou:** `created_by` vira nulo, o mesmo estado dos grupos antigos (só a saída própria remove alguém). Sem transferência de criador (D2). O grupo que ficar sem membros é marcado `deleted`, como na saída.
- **R4. O que é apagado de fato** (aval de hard delete, `00-constitution.md` §1.5 e §5.2): o arquivo da foto, as notificações da pessoa, os convites pendentes dela, os vínculos "quem paga por quem", as linhas de `ex_user_pre_create` com o e-mail dela e, desde a v1.3, os lançamentos privados e as classificações de "Meus gastos" (R17). **Nunca** se apagam despesas, parcelas, adiantamentos de parcela, acertos, comprovantes nem grupos.
- **R5. Tokens:** depois da exclusão, todo token emitido antes deixa de autenticar (401), em qualquer aparelho (§2.4).
- **R6. Confirmação obrigatória:** a senha atual quando a conta tem senha; para conta sem senha, vale a D1.
- **R7. O e-mail e o `google_id` ficam livres:** a pessoa pode abrir uma conta nova com o mesmo e-mail ou o mesmo Google, e ela é uma conta nova, sem ligação com a antiga.
- **R8. Quem aparece depois:** em despesas, resumo, painel e listas, a conta excluída é um ex-membro com o nome `Conta excluída #<id>` (R1) e só `id` e `name`, o contrato do 086 (§2.3). Quanto aos fechamentos já selados, vale a D3.
- **R9. Exclusão imediata e irreversível.** A tela avisa isso explicitamente. Não há carência nem desfazer, porque nada dos outros é apagado.
- **R10. Sem oráculo:** os erros da rota falam só da própria conta; nada novo sobre outras contas ou grupos além do que a saída de grupo já mostra a quem é membro.
- **R11. Limite e log:** a rota tem `throttle` próprio por usuário, e o log da exclusão registra só o `id` e a data, nunca e-mail nem nome.

**Reforços da anonimização, para as duas ações (R12 a R16, novos na v1.2):**

- **R12. O nome dela some das notificações dos outros** (§2.9). Na exclusão definitiva, nas notificações dos grupos em que ela foi membro, `data.actorName`, `data.debtorName` e `data.paidByName` **iguais ao nome antigo** passam a ser o rótulo da R1. Como não há id nessas chaves, a troca é por nome dentro dos grupos dela; um homônimo no mesmo grupo também teria o nome trocado nessas notificações (RK12, efeito aceito).
- **R13. Um e-mail único de aviso** ao **desativar** e ao **excluir**, para o endereço capturado **antes** da anonimização, depois do commit e em melhor esforço (uma falha vira log e não desfaz nada). O texto só diz que a conta foi desativada ou excluída, o que fazer se não foi a própria pessoa e, na desativação, como reativar. Não leva dado de terceiros. É a exceção da RD4.
- **R14. Comando de operador seguro.** O comando artisan da D5-A tem `--dry-run`, que lista o que seria removido ou bloqueado **sem gravar nada**. Um checklist curto, em `docs/`, orienta o pedido por e-mail: confirmar a identidade respondendo do e-mail cadastrado, rodar o dry-run, executar, responder ao titular.
- **R15. A política diz a verdade sobre "anonimizar".** `privacidade.php` descreve o que é apagado, o que fica para os outros (despesas, parcelas e acertos; comprovantes conforme a D4; nomes em fechamentos conforme a D3), que para os membros do grupo o contexto ainda pode permitir deduzir quem era (§2.9) e por quanto tempo ficam logs e backups. O canal de log de produção e o prazo dos backups do cPanel são **conferidos antes de escrever o texto**. A redação é minha; a decisão jurídica é sua, como na D4.
- **R16. Teste de varredura de resíduos.** Um teste semeia um usuário com e-mail, nome, Pix, WhatsApp e `google_id` distintivos em todas as tabelas e colunas JSON em que aparecem (inclusive snapshots e notificações), exclui a conta e procura essas strings no banco: só podem sobrar as exceções declaradas (D3 e D4). Uma convenção em `docs/sdd/06-context-backend.md` manda toda tabela ou JSON que copie nome, e-mail, Pix ou WhatsApp de usuário entrar na lista do serviço de anonimização. A Constitution **não** é editada. Desde a v1.3 a varredura também semeia **descrição de lançamento privado** e a **observação do adiantamento** (esta última é exceção declarada, R17).

**"Meus gastos" e adiantamento (R17, nova na v1.3):**

- **R17. A exclusão apaga "Meus gastos" e preserva o adiantamento.** Na exclusão definitiva, dentro da mesma transação da R2, o serviço chama `PersonalSpendingPurger::forUser` e apaga os lançamentos privados (inclusive os excluídos logicamente) e as classificações da pessoa; as contagens entram no relato do comando de operador (R14) e no `--dry-run`. Os registros de `ex_quota_prepayments` **ficam**, como as parcelas: pertencem também à outra parte, e o comprovante e a observação seguem a D4. A desativação **não** toca nessas tabelas. O teste `test_nothing_in_the_application_calls_the_purger_yet` é atualizado para o novo chamador. (Decisão D9.)

**Desativar (RD1 a RD8):**

- **RD1. Desativar só grava a marca `deactivated_at`.** Dados, grupos, Pix, vínculos "quem paga por quem", despesas e comprovantes não mudam. A pessoa continua membro de todos os grupos.
- **RD2. Conta desativada não autentica.** Login por senha **correta** responde 403 com a instrução de reativar; senha errada segue o 401 de sempre (§2.8). Todo token emitido antes responde 401, em qualquer aparelho (a R5, também para a desativação).
- **RD3. Como reativa:** (a) concluindo a recuperação de senha com o **token de recuperação**, que define a nova senha e limpa a marca; ou (b) fazendo login com o Google. **Login por senha não reativa**: a reativação exige a prova do e-mail (ou do Google), como o mantenedor descreveu. O token de **convite** nunca reativa. Reativar não restaura nada, porque nada saiu.
- **RD4. Sem aviso para quem está desativada:** nenhum e-mail e nenhum WhatsApp, **exceto o e-mail de recuperação** que ela mesma pede e o **e-mail único de aviso** da própria desativação (R13). O sino continua gravando, e ela vê o acumulado ao voltar.
- **RD5. Visibilidade e parcelas:** os outros membros continuam vendo a conta como antes (D6). Desativar **não é bloqueado** (D7): o diálogo **avisa**, reaproveitando a lista do `MemberExitBlockers` como aviso e não como impedimento, que as parcelas que ela recebe não serão confirmadas por ninguém enquanto estiver desativada e que as despesas fixas dela continuam cobrando.
- **RD6. O e-mail fica reservado.** O cadastro com o e-mail de uma conta desativada responde apontando a recuperação (§2.8), e um convite a esse e-mail fica pendente até ela reativar.
- **RD7. Excluir uma conta desativada:** a pessoa reativa antes e depois exclui, ou o operador usa o comando (D5-A).
- **RD8. Confirmação:** a desativação pede a mesma confirmação da exclusão: a senha atual, ou a forma da D1 para conta sem senha.

### 3.3 Contrato da API (proposta, aditiva)

- `DELETE /api/user` · corpo `{ "password": "..." }` (a forma para conta sem senha depende da D1).
- **200** `{ "message": "Conta excluída." }`.
- **401** sem token, ou token de conta já excluída.
- **422** senha incorreta (`errors.password`), ou **422** com `{ "message": "...", "blocking": [{ "group_id", "group_name", "expense_id", "description", "reason" }] }` quando a regra de saída bloqueia. É o formato do 086 acrescido do grupo, porque aqui são vários.
- **Desativar:** `POST /api/user/deactivate` · corpo `{ "password": "..." }` (a forma para conta sem senha depende da D1). **200** `{ "message": "Conta desativada." }`; **401** sem token; **422** senha incorreta (`errors.password`). Sem `blocking`: desativar não é impedido (D7).
- **Reativar:** sem rota nova. `POST /api/invitations/verify` (contrato existente) com o token de recuperação reativa; o login com o Google reativa. O login por senha de conta desativada passa a poder responder **403** `{ "error": "..." }` com a instrução de reativar, no padrão do 403 de e-mail não verificado.
- Nenhuma rota existente muda de contrato (Constitution §4.1 e §4.3): as respostas novas (403 no login, mensagem do cadastro) são aditivas.

### 3.4 Decisões em aberto

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| **D1** | Como confirmar a desativação e a exclusão de uma conta sem senha (criada pelo Google) | **A.** digitar o e-mail da conta, com o token válido. **B.** código enviado por e-mail e digitado na tela. **C.** refazer o login Google. | **A** | É proporcional à base atual (dezenas de usuários) e não depende de fluxo novo de e-mail. A B é mais forte contra token roubado (vale 60 min) e fica como evolução; o `security-reviewer` olha esta escolha antes do PR. |
| **D2** | Grupo criado pela pessoa que fica com outros membros | **A.** fica sem criador (`created_by` nulo). **B.** passa ao membro mais antigo. **C.** bloqueia a exclusão até ela transferir ou excluir o grupo. | **A** | É um estado que já existe (grupos antigos) e não cria regra de transferência. O custo: ninguém mais pode remover membros desse grupo, só a saída própria. |
| **D3** | O nome nos fechamentos já selados (`ex_group_cycle_snapshots`) | **A.** manter como foi selado (o nome real segue nos relatórios de ciclo fechado). **B.** trocar só o rótulo `name` da pessoa pelo rótulo único da R1 nos JSON, com `id` e valores intactos. | **B**, condicionada a uma sonda no plan | A eliminação da LGPD fica incompleta com A. O risco da B é o do item 103 (snapshot antigo identifica por nome); o rótulo único com o id evita que duas contas excluídas se fundam. O plan prova com teste que a B não quebra o relatório; se quebrar, volta a A e a política de privacidade passa a dizer isso. |
| **D4** | Arquivos de comprovante que a pessoa enviou | **A.** manter, já sem ligação com ela (a outra parte guarda a prova). **B.** apagar os arquivos que ela enviou. | **A** | O comprovante é prova de pagamento da outra parte e de ciclos selados. A política de privacidade passa a dizer que esses arquivos ficam. Este ponto é jurídico: a decisão é sua, eu não substituo um advogado. |
| **D5** | A página pública do site | **A.** página informativa com os passos (excluir pelo perfil) e o pedido por e-mail, atendido por você com o comando artisan. **B.** formulário público, com e-mail de confirmação e exclusão automática. | **A** | Com o app adiado e a base pequena, a B (endpoint público, e-mail, anti-abuso) custa muito para o ganho. Reabrir a B junto do item 074; conferir então a exigência vigente da Play para a URL de exclusão. |
| **D6** | O que os outros membros veem de uma conta desativada | **A.** nada muda: nome, foto e lugar nas despesas como antes. **B.** um selo "desativada" ao lado do nome nas telas do grupo. | **A** | A desativação é uma pausa pessoal e reversível; o selo cria uma tela nova e expõe um estado privado. O custo da A é o credor desativado parecer ativo (D7), mitigado pelo aviso ao desativar. A B fica como melhoria futura. |
| **D7** | Credor que desativa com parcelas a receber ou fixa ativa (RD5) | **A.** avisar no diálogo e permitir. **B.** bloquear, como na saída de grupo. **C.** permitir e liberar outro membro a confirmar enquanto ela estiver desativada. | **A** | É pausa reversível e ela pode voltar a qualquer hora; bloquear a transformaria numa saída de grupo disfarçada, e a C muda uma regra de dinheiro (só o credor confirma). O custo: parcelas ficam sem confirmação até ela reativar. |
| **D8** | Prazo máximo de uma conta desativada | **A.** sem prazo. **B.** exclusão automática depois de N meses. | **A** | A B exige agendador (hoje não existe, §2.8) e uma decisão de política de privacidade sobre N. Quem quiser o fim dos dados usa "Excluir definitivamente". Reabrir se a base de contas desativadas crescer. |
| **D9** | O que acontece com "Meus gastos" (lançamentos privados e classificações) da conta excluída, e com o adiantamento de parcela (v1.3) | **A.** apagar "Meus gastos" com o `PersonalSpendingPurger` e manter o adiantamento (R17). **B.** manter tudo anonimizado, como as despesas de grupo. **C.** apagar também o adiantamento que ela enviou. | **A** | "Meus gastos" é só dela e tem texto livre (a descrição), então mantê-lo sob o rótulo "Conta excluída" não serve a ninguém e deixa dado pessoal; o purger foi feito para isso e é contável. O adiantamento é registro financeiro da outra parte, como a parcela; apagá-lo (C) mudaria o saldo de um credor. O hard delete de "Meus gastos" cai no aval já dado em R4 (`00-constitution.md` §1.5), mas é a decisão que você confirma ao aprovar esta versão. |

### 3.5 Falhas e consistência

- **Atomicidade:** anonimização, saída dos grupos e limpeza das linhas pessoais numa única transação. Se qualquer grupo bloquear, nada muda (CA-4).
- **Arquivos depois do commit:** a foto é apagada do disco **depois** do commit, e uma falha do disco vira log, sem desfazer a exclusão (mesmo padrão da foto hoje).
- **Corrida entre dois membros saindo ou excluindo:** os locks de grupo são tomados em ordem crescente de `id`, para não haver deadlock com a saída de outro membro (cenário F6 do 086).
- **Duas exclusões da mesma conta ao mesmo tempo:** a segunda recebe 401 ou 404 e não deixa estado parcial.
- **Avisos aos outros:** a exclusão e a desativação não notificam ninguém por conta própria, como a saída voluntária do 086 (R8). Se for pedido, é outra decisão.
- **Desativar é uma escrita só** (`deactivated_at`) e não depende de lock de grupo, porque não mexe em grupo nem em dívida. Reativar é uma escrita só, junto da troca de senha do `verify`.
- **Reativação concorrente:** recuperação de senha e login Google ao mesmo tempo apenas limpam a mesma marca; nenhum dos dois deixa estado parcial.
- **Desativar e excluir ao mesmo tempo:** a exclusão definitiva vale sobre a desativada (a marca de exclusão prevalece) e a reativação de uma conta já excluída falha (a conta já foi anonimizada e o e-mail está livre).

### 3.6 Interface (web)

No fim do perfil, depois de "Privacidade", **dois blocos**:

```
Desativar conta
Pausa a sua conta: você não consegue entrar e não recebe e-mail nem WhatsApp.
Você continua nos grupos, com os seus dados como estão. Para voltar, use
"Esqueci minha senha" ou entre com o Google.
[ Desativar minha conta ]

Excluir conta definitivamente
Esta ação é imediata e não pode ser desfeita. Seus dados pessoais (nome, e-mail,
Pix, WhatsApp, foto) são apagados. As despesas, parcelas e acertos em que você
participou continuam nos grupos, e você passa a aparecer como "Conta excluída #<número>".
Quem conhece o contexto de uma despesa ainda pode deduzir que era você.
[ Excluir minha conta ]
```

- **Desativar:** o botão abre um diálogo com a senha (ou a forma da D1). O diálogo mostra o **aviso** da RD5 quando há parcelas a receber ou fixa ativa, e o botão "Desativar". Em sucesso, a sessão é limpa e a pessoa chega ao login com uma mensagem de conta desativada.
- **Excluir:** o botão abre um diálogo com a senha (ou a forma da D1) e o botão destrutivo "Excluir definitivamente". Se vier **422 com `blocking`**, o diálogo lista cada grupo e despesa que impede, com o motivo em português e um link para a despesa. Em sucesso, a sessão é limpa e a pessoa volta ao login com uma mensagem de confirmação.
- **Login:** o 403 da conta desativada aparece como a mensagem do servidor, com o atalho "Esqueci minha senha".

## 4. Riscos

| # | Risco | Mitigação |
|---|---|---|
| RK1 | Reescrever o nome nos snapshots (D3-B) quebra o relatório de fechamento de snapshot antigo, que identifica por nome (item 103), ou funde duas contas excluídas | Rótulo único por conta (R1) contra a fusão; sonda e teste no plan; se falhar, D3-A com texto na política |
| RK2 | Token de outro aparelho continua valendo depois da exclusão | R5, CA-5 e teste que emite dois tokens |
| RK3 | Telas que supõem nome e e-mail reais quebram com "Conta excluída" ou e-mail inválido | Reuso do contrato de ex-membro do 086 (id e name); busca por usos de `email` em respostas no plan |
| RK4 | Exclusão irreversível acionada por engano ou por token roubado | Senha (ou D1), diálogo explícito, `throttle`, `security-reviewer` |
| RK5 | A política de privacidade passa a descrever a retenção (D3, D4) e muda a data legal | Intencional: o texto muda de verdade; revisar antes do deploy |
| RK6 | Conta excluída ainda aparece em logs e backups | A feature **declara** o prazo na política (R15, CA-37) depois de conferir o canal de log e os backups em produção; **mudar** a retenção fica fora de escopo (§6) |
| RK7 | Dois membros saindo ou excluindo ao mesmo tempo | Locks ordenados por id e transação (§3.5, CA-13) |
| RK8 | Token de uma conta desativada continua valendo em outro aparelho | RD2, CA-24 e teste com dois tokens emitidos antes da desativação |
| RK9 | O `verify` reativa com o token de **convite**, o que reabriria a conta sem a prova do e-mail de recuperação | RD3 limita a reativação ao token de recuperação; CA-26 testa os dois tokens |
| RK10 | Credor desativado deixa parcelas dos outros sem confirmação por tempo indeterminado | Aviso no diálogo (RD5, D7-A); a reativação é imediata; D6-B e D7-C ficam como evolução se virar problema real |
| RK11 | Um caminho de envio esquecido continua mandando e-mail ou WhatsApp para a desativada | Um ponto único de decisão "este usuário recebe aviso?" nos três emissores (§2.8) e CA-28 cobrindo cada um |
| RK12 | A troca de nome nas notificações (R12) é por texto: um homônimo no mesmo grupo também tem o nome trocado | Efeito aceito e pequeno (só rótulo em notificação antiga); documentado na política (R15). Gravar `actorId` nas notificações novas fica como melhoria futura |
| RK13 | O e-mail de aviso (R13) falha ou cai em spam | É melhor esforço, não comprovante jurídico; a falha vira log e a exclusão vale mesmo assim |

## 5. Critérios de aceite

### 5.1 Backend

- **CA-1.** `DELETE /api/user` sem token responde 401.
- **CA-2.** Senha incorreta responde 422 e **nada** muda na conta nem nos grupos.
- **CA-3.** Conta sem bloqueio: 200; a linha de `ex_users` fica anonimizada como na R1; ela não é mais membro de grupo nenhum; as notificações e os convites pendentes dela somem; a foto sai do disco.
- **CA-4.** Conta que é credora de parcela aberta de outro, ou participa de fixa ativa, em qualquer grupo: 422 com `blocking` listando grupo e despesa, e **nenhuma alteração** em nenhum grupo (atomicidade).
- **CA-5.** Um token emitido antes da exclusão responde 401 em `GET /api/me`, mesmo emitido em outro aparelho.
- **CA-6.** A contagem de despesas, parcelas, acertos, comprovantes e grupos dos outros é **a mesma** antes e depois.
- **CA-7.** Grupo criado por ela e que segue com outros membros: `created_by` nulo e o grupo continua visível para eles. Grupo em que ela era a única membro fica `deleted`.
- **CA-8.** Depois da exclusão, o cadastro com o mesmo e-mail (e o login Google com a mesma conta) cria uma conta nova.
- **CA-9.** `GET /expenses/{id}` e o resumo de um grupo em que ela participou a mostram só com `id` e `Conta excluída #<id>`, sem e-mail, Pix, WhatsApp nem foto.
- **CA-10.** Fechamentos já selados conforme a D3 (B: o JSON da pessoa sai com o rótulo, e o relatório de fechamento de snapshot novo e antigo segue correto).
- **CA-11.** A rota tem `throttle` e responde 429 acima do limite.
- **CA-12.** O log da exclusão não contém e-mail nem nome.
- **CA-13.** Duas exclusões simultâneas da mesma conta: uma conclui, a outra responde 401 ou 404, sem estado parcial.
- **CA-14.** Conta sem senha segue a D1 escolhida: sem a confirmação certa, 422 e nada muda.
- **CA-15.** O comando de operador (D5-A) exclui pela mesma regra, devolve a mesma lista quando bloqueia e não imprime e-mail nem nome no log.

### 5.2 Frontend

- **CA-16.** O perfil tem "Excluir conta" com o aviso da §3.6 e o diálogo de confirmação.
- **CA-17.** Em 422 com `blocking`, o diálogo lista grupo e despesa com o motivo; senha errada mostra o erro no campo.
- **CA-18.** Em sucesso, token e dados locais são limpos e a pessoa chega ao login com a mensagem.

### 5.3 Site e documentação

- **CA-19.** `site/public/` ganha a página de exclusão (conforme a D5), ligada no rodapé, em `privacidade.php` e em `contato.php`.
- **CA-20.** `privacidade.php` §5 e §6 descrevem a exclusão pelo perfil, o que é apagado e o que fica (D3, D4); `contato.php` aponta para a página.
- **CA-21.** `MANUAL.md` e `manual.php` citam onde desativar e onde excluir a conta; `docs/sdd/01-specify.md` ganha a regra se couber; a Constitution **não** é editada.

### 5.4 Desativação

- **CA-22.** `POST /api/user/deactivate` sem token responde 401; com senha incorreta, 422 e **nada** muda.
- **CA-23.** Desativar com a senha certa responde 200 e grava `deactivated_at`; a contagem de despesas, parcelas, acertos, comprovantes, grupos, participações e vínculos "quem paga por quem" é **a mesma**, e ela continua membro de todos os grupos.
- **CA-24.** Todo token emitido antes da desativação, inclusive em outro aparelho, responde 401 em `GET /api/me`.
- **CA-25.** Login por senha **correta** de conta desativada responde 403 com a instrução de reativar; com senha **errada** responde o mesmo 401 de qualquer conta (sem oráculo).
- **CA-26.** `POST /api/invitations/verify` com o token de **recuperação** define a nova senha e reativa; com o token de **convite** a conta continua desativada.
- **CA-27.** O login com o Google reativa a conta desativada e emite o token.
- **CA-28.** Para conta desativada **não sai** nenhum e-mail nem WhatsApp (convite, comprovante, acerto), exceto o e-mail de recuperação que ela pede; o sino continua gravando as notificações.
- **CA-29.** O cadastro com o e-mail de uma conta desativada responde apontando a recuperação (não o login); um convite a esse e-mail fica pendente e aparece quando ela reativa.
- **CA-30.** (Web) O perfil tem os dois blocos com os avisos da §3.6; o diálogo de desativar mostra o aviso da RD5 quando há parcela a receber ou fixa ativa; o login mostra a mensagem do 403 com o atalho "Esqueci minha senha".
- **CA-31.** O comando de operador (D5-A) exclui também uma conta desativada, e a exclusão definitiva prevalece sobre a desativação.

### 5.5 Reforços da anonimização

- **CA-32.** Depois da exclusão, as notificações das outras pessoas, nos grupos em que ela foi membro, não têm o nome antigo em `data.actorName`, `debtorName` nem `paidByName`; passam a ter o rótulo da R1.
- **CA-33.** Duas contas excluídas têm rótulos distintos (`Conta excluída #<id>` com ids diferentes), inclusive no mesmo grupo e nos fechamentos já selados (D3-B).
- **CA-34.** A varredura de resíduos (R16) semeia e-mail, nome, Pix, WhatsApp, `google_id` e a descrição de um lançamento privado, distintos, em todas as tabelas e colunas JSON, exclui a conta e **não encontra** nenhum deles, exceto o que as D3, D4 e R17 declaram (nomes em snapshots conforme a D3, comprovantes e observações conforme a D4, observação do adiantamento conforme a R17).
- **CA-35.** O e-mail de aviso sai **uma vez** na desativação e **uma vez** na exclusão, para o endereço de antes da anonimização; a falha do envio não desfaz a operação e vira log sem e-mail nem nome.
- **CA-36.** `--dry-run` não altera nenhuma linha (as contagens por tabela são iguais antes e depois) e lista o que seria removido ou bloqueado; o checklist do operador existe em `docs/`.
- **CA-37.** `site/src/legal/privacidade.php` descreve o que a exclusão apaga, o que fica para os outros, a limitação do contexto (§2.9) e o prazo de logs e backups conferido em produção.
- **CA-38.** A convenção da R16 está em `docs/sdd/06-context-backend.md`, e a Constitution **não** foi editada.

### 5.6 "Meus gastos" e adiantamento (novo na v1.3)

- **CA-39.** Depois da exclusão, a conta não tem linhas em `ex_personal_expenses` (inclusive as excluídas logicamente) nem em `ex_expense_classifications`; os de **outras** pessoas ficam iguais (contagem antes e depois).
- **CA-40.** Os registros de `ex_quota_prepayments` em que ela é devedora, credora ou quem enviou **continuam** com os mesmos ids, valores, `proof_path` e `note`; a contagem é a mesma antes e depois.
- **CA-41.** A exclusão que bloqueia (CA-4) **não** apaga "Meus gastos": o purger roda na mesma transação e é desfeito junto. O `--dry-run` (R14) mostra as contagens de "Meus gastos" que seriam apagadas.
- **CA-42.** `PersonalSpendingPurgerTest::test_nothing_in_the_application_calls_the_purger_yet` é substituído por um teste que garante que **só** o serviço de exclusão chama o purger. A desativação não o chama.

## 6. Fora de escopo desta feature

- **O app Flutter** (item 074, adiado em 2026-11-16): a tela de exclusão dele vem junto do app.
- **Item 134** (login por senha de conta sem senha dá 500): só entra como decisão de como confirmar (D1), não é corrigido aqui.
- **Item 095** (`GroupController::destroy` apaga o grupo fisicamente a pedido de qualquer membro) e a exclusão de grupo.
- **Item 044** (expurgo geral de `ex_user_pre_create`): aqui só as linhas do e-mail da conta excluída.
- **Mudar a retenção de logs e backups.** A feature só a confere e a declara na política (R15).
- **Exclusão com formulário público e confirmação por e-mail** (D5-B) e **código por e-mail na tela** (D1-B).
- **Desfazer a exclusão** e **carência** (R9).
- **"Baixar meus dados" antes de excluir** (acesso e portabilidade da LGPD): outra feature. Vira item de backlog só se o mantenedor pedir.
- **Gravar `actorId` nas notificações novas**, que permitiria a R12 sem depender do nome (RK12).
- **Selo "desativada" para os outros membros** (D6-B), **liberar outro membro a confirmar parcelas** de um credor desativado (D7-C) e **aviso ao grupo** quando alguém desativa.
- **Exclusão automática depois de um prazo** (D8-B): exige agendador e decisão de política, e hoje não há cron.
- **Corrigir o oráculo de existência do `forgotPassword`** (`exists:ex_users,email`, `InvitationController.php:65`): é outro item; a desativação só garante que a conta desativada continua recebendo o e-mail de recuperação.
