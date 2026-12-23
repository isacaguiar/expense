# Plan — Correções de auth e despesas

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 (rascunho, aguarda aprovação) · Criado em: 20261223

---

Base: `specify.md` v1.0 com as decisões D1 a D6 aceitas em 2026-12-23. Nenhum item exige migration, e nenhum muda a forma do payload de resposta de sucesso. Backend em Laravel 10 (`backend/composer.json`), frontend em React/Vitest.

## 1. BL-126: `stopRecurrence` só para criador ou credor (specify §2.2, D1-A, D2-A)

**Backend** (`ExpenseController::stopRecurrence`, `:1033`):

- Mantém a validação de `year`/`month` primeiro, como hoje.
- Troca `Expense::findOrFail` + `Group::findOrFail` + `authorizeGroupMembership` por `$expense = $this->findExpenseForMember($expenseId)` seguido de `$this->authorizeExpenseOwner($expense)`. É exatamente o par que `update` (`:231`) e `destroy` (`:556`) já usam, então a rota passa a obedecer à mesma regra e o código novo é de duas linhas.
- Resultado por caso: não membro, 404 (como hoje); despesa excluída, 404 (D2-A); membro que não é criador nem credor, 403 (novo); criador ou credor, 200 (inalterado).
- O restante do método usa `$group->closing_day`. `findExpenseForMember` não devolve o grupo, então a task mantém uma busca de `Group` para isso (`$expense->group`, sem nova consulta se já carregado). Não mudar a assinatura do helper: ele tem sete chamadores.

**Frontend** (`ExpenseManager.tsx:457`):

- O botão "Remover despesa fixa" passa de `exp.isFixed && cycleIsEditable` para `exp.isFixed && cycleIsEditable && isOwner(exp)`, reusando o `isOwner` de `:367`, como já fazem `canEdit` e `canDelete`. Sem isso o participante veria o botão e levaria 403 (specify §2.2).
- Não mexer na mensagem de erro de `:303`: com o botão escondido, o 403 só chega por corrida ou chamada manual, e a mensagem genérica serve.

**Testes** (`ExpenseControllerStopRecurrenceTest`):

- Novos: membro que não é criador nem credor recebe 403 e `fixed_recurrence_ends_at` não muda; despesa com `deleted = true` recebe 404; o credor que não é criador recebe 200.
- Os cinco existentes continuam verdes sem edição, porque neles o membro é o criador (`createExpense($group, $member, …)`).
- Frontend (`ExpenseManager.test.tsx`): o botão não aparece para quem não é dono; o teste de `:1028`, que já clica no botão, precisa de o usuário atual ser dono (conferir a fixture).
- Conferir que `FormerMemberSecurityReviewTest:206` e `MemberExitBlockersTest` seguem verdes.

**Por que não** esconder só no frontend: o defeito é de autorização no servidor; esconder o botão não impede a chamada direta. Os dois lados entram no mesmo PR.

## 2. BL-121: link com e-mail codificado (specify §2.1, D5-A)

- Em `InvitationController.php:95` e `UserInvitedMail.php:33`, montar o query string com `http_build_query(['email' => …, 'token' => …])` em vez de interpolar. O `+` sai como `%2B`, o `@` como `%40`, e `URLSearchParams.get('email')` no frontend devolve o endereço cadastrado. O token (hex) não muda.
- Nenhuma mudança no frontend: `AcceptInvitePage` e a tela de recuperação já leem com `searchParams.get`.
- **Teste:** um teste de backend por ponto, com e-mail `nome+tag@exemplo.com`, que lê o link gerado (`Mail::fake` / `Mail::send` capturado) e checa que `parse_str` devolve o e-mail original. Os testes atuais que montam o link à mão (`EmailBrandingTest:50,64`, `InvitationMailPendingTextTest:62`) só renderizam a view e **não** exercitam a montagem; seguem verdes, mas não protegem este bug, por isso o teste novo é obrigatório.
- Opcional, a task decide: extrair um helper pequeno para montar os dois links e testá-lo uma vez. Só vale se não passar de umas poucas linhas; do contrário, duas chamadas diretas bastam.
- **Fora:** links já enviados com `+` (D5-A). O usuário pede outro link.

## 3. BL-134: login de conta sem senha responde 401 (specify §2.3, D4-A)

- Em `AuthController::login` (`:19`), antes do `Auth::guard('api')->attempt`, buscar o usuário pelo e-mail informado; se existir e `password` for `null`, responder o mesmo 401 (`{"error": "Não autorizado"}`) e o mesmo `Log::warning('Falha no login: credenciais inválidas', …)` do ramo normal. Mesma mensagem, mesmo status, mesmo corpo: a resposta não pode distinguir os casos (R4).
- **Tempo de resposta:** o framework (Laravel 10) não equaliza o caso de e-mail inexistente, então a diferença de tempo para "e-mail inexistente" já existe hoje e este ramo não a piora de forma relevante. Decisão: **não** adicionar `Hash::check` fictício (o custo de código supera o ganho). A task registra isso no `implementation.md` e o `security-reviewer` confirma.
- **Por que A e não B/C:** capturar `RuntimeException` (B) pode esconder outros erros do hasher; hash provisório no cadastro do Google (C) não corrige as contas já criadas.
- **Cuidado:** a checagem de e-mail não verificado (`:37`) e a de conta desativada (`:50`) vêm **depois** do `attempt`. Um e-mail do Google sem senha é caso diferente (sem senha, não "não verificado"): o ramo novo responde 401 antes dos dois, sem alterar a ordem deles para as demais contas.
- **Teste** (`AuthControllerLoginNullPasswordTest`, novo, no padrão de `AuthControllerLoginRequiresVerifiedEmailTest`): conta com `password = null` e qualquer senha → 401 com a mesma mensagem; conta com senha e senha errada → 401 idêntico (corpo igual); conta com senha e senha certa → 200 (não regrediu).

## 4. BL-125: `payers` e `user_payer_id` malformados dão 422 (specify §2.4, R3)

- Em `ExpenseController::store`, `payers.*` (`:678`) e `user_payer_id` (`:676`) ganham a regra `integer` **antes** do `Rule::exists`: `['integer', Rule::exists(...)->where(...)]`. Um elemento em array falha em `integer` e a resposta é 422, sem chegar ao `exists` nem ao `syncWithoutDetaching`.
- Primeiro, a task escreve o teste que reproduz o 500 (`payers: [[<id de membro>]]`) e confirma se `user_payer_id: [<id>]` também derruba; só então corrige. Se `user_payer_id` não falhar, a regra `integer` nele continua sendo uma defesa barata, mas isso fica anotado como sem teste de bug.
- **Por que não** `Rule::in` como no `update()` (`:252`): o `store` não tem a união "credor atual mais quem já participa" que levou o `update` a `Rule::in` (`:459-475`); `exists` com `integer` resolve com menos mudança.
- **Teste:** `payers` com array aninhado, `payers` com string não numérica e `user_payer_id` como array → 422, não 500; payload válido segue 201. Casa com o padrão de `ExpenseControllerUpdateFormerMemberTest::test_a_malformed_participant_is_a_422_not_a_server_error`.

## 5. BL-046: `LoginPage` usa `setSession` (specify §2.6, D6-A)

- Em `LoginPage.tsx:79-80`, trocar as duas gravações por `setSession(data)` (já importável de `../auth/session`) e remover a linha do `refreshToken`.
- Em `session.ts`, atualizar o comentário que diz que o `LoginPage` "ainda grava a sessão inline": deixa de ser verdade.
- **Dado antigo:** navegadores que já têm `refreshToken = "undefined"` continuam com a chave. Decisão: **não** limpar no código (nada lê a chave, e uma limpeza vira mais código para manter). Se o produto quiser, `localStorage.removeItem('refreshToken')` em `setSession` é uma linha, e a task pede a sua decisão, não presume.
- **Teste** (`LoginPage.test.tsx`): após o login bem-sucedido, `accessToken` está gravado e `refreshToken` é `null`. O teste de `:240` do login pelo Google continua valendo.

## 6. BL-127: decisão registrada, sem mudança de comportamento (specify §2.5, D3-A)

- Nenhuma mudança em `Notifier::expensePaid` nem em `WhatsAppNotifier`: quem saiu do grupo e ainda deve continua recebendo o aviso, de propósito.
- Para a decisão não ser reaberta por outra revisão, a task acrescenta **um comentário** em `Notifier::expensePaid` dizendo que o devedor que saiu é avisado porque ainda deve (item 127, decisão de produto) e um parágrafo no `implementation.md`.
- Fechar a issue #453 com o motivo é escrita em repositório público: só com o seu OK explícito, no fim, junto das demais issues da feature.

## 7. Ordem de execução

Sem dependência técnica entre os seis itens. Cada um é uma task com teste próprio. O único par que **tem** de andar junto é o do §1: o backend e o frontend de BL-126 entram no mesmo PR, porque o backend sozinho deixa o botão visível para quem vai levar 403.

Ordem sugerida em `tasks.md`, por severidade e depois esforço:

1. BL-126 backend, depois BL-126 frontend (MEDIA, autorização).
2. BL-121 (MEDIA, perda de função).
3. BL-134 (BAIXA, mas rota pública de login).
4. BL-125.
5. BL-046.
6. BL-127 (comentário e decisão).

**Gates** (Constitution §5.2): as tasks de backend dos itens 1 a 4 passam pelo `security-reviewer` antes do PR (a revisão é gate humano). O merge em `dev` é do usuário. Fluxo de branch e checklist pré-PR: `docs/sdd/04-implementation.md` §1 e `ADR-003`. Validação: `pint --test`, `php artisan test` (uma suíte por vez, sem outra sessão rodando vitest ou MySQL em paralelo), `npx tsc --noEmit`, `vite build` e os testes do frontend tocados.

## 8. Riscos

| Risco | Mitigação |
|---|---|
| O frontend mostrava o botão a todos; sem a task de frontend a mudança do §1 vira regressão de UX | As duas tasks entram no mesmo PR, e o teste do frontend cobre os dois casos |
| Um teste existente de `stopRecurrence` ou de saída de membro usar um participante que não é dono | Os cinco testes atuais usam o criador; conferir `MemberExitBlockersTest` e `GroupMemberControllerTest:490` (só comentam a rota, usam `update` direto) |
| `http_build_query` mudar a ordem ou o formato do link e quebrar algum teste de e-mail | Os testes atuais montam o link à mão e não dependem da montagem; o teste novo é o que guarda o formato |
| O ramo novo do login mudar a ordem das checagens de e-mail não verificado e conta desativada | O ramo só dispara quando `password` é nulo, caso que hoje lança exceção; as demais contas seguem o caminho de antes |
