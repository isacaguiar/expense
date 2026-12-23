# Specify — Correções de auth e despesas

> Feature: corrige seis defeitos pequenos e independentes de autenticação, convite e despesas, todos já registrados como itens de backlog (BL-121, 125, 126, 127, 134 e 046). Origem: revisão do backlog de 2026-12-23; cada item foi triado pelo BFF e escalou para feature porque toca auth / dado sensível (`docs/bugfix/README.md`, caixa 1).

Versão: 1.0 · Criado em: 20261223

**Decisões D1 a D6 aceitas pelo usuário em 2026-12-23**, conforme a recomendação de cada linha da seção 4. Efeito: o BL-127 (D3-A) **não gera código** (a issue fecha com a decisão registrada), e o BL-126 ganha uma task de frontend (seção 2.2).

---

## 1. Problema

Seis achados, nenhum bloqueia outra feature, mas cada um é um defeito real em comportamento que já existe:

| Item | Issue | Sintoma | Prioridade |
|---|---|---|---|
| BL-121 | #447 | Quem tem `+` no e-mail (`nome+tag@gmail.com`) não consegue redefinir a senha nem aceitar convite pelo link. | MEDIA |
| BL-126 | #452 | Qualquer membro encerra a despesa fixa de outra pessoa (`stop-recurrence`). | MEDIA |
| BL-134 | #458 | `POST /api/login` com o e-mail de uma conta criada pelo Google (sem senha) responde 500, e esse 500 denuncia a conta. | BAIXA |
| BL-125 | #451 | `POST /api/expenses` com `payers: [[id]]` responde 500 com erro de SQL em vez de 422. | BAIXA |
| BL-127 | #453 | Quem saiu do grupo continua recebendo o aviso "despesa paga" das despesas em que ainda é devedor. | BAIXA |
| BL-046 | #381 | `LoginPage` grava a string `"undefined"` em `localStorage.refreshToken`. | BAIXA |

Vão juntos numa feature, e não em seis bugfixes, porque cinco tocam `ExpenseController`, `AuthController` ou o fluxo de convite e passam todos pelo `security-reviewer`. Um ciclo de specify/plan serve aos seis. As tasks continuam independentes (uma por item), para poderem ser entregues em qualquer ordem.

### 1.1 Verificação prévia

Li o código em 2026-12-23, sem rodar nada. O que li:

- `backend/app/Http/Controllers/InvitationController.php`, `backend/app/Mail/UserInvitedMail.php`
- `backend/app/Http/Controllers/ExpenseController.php` (`store`, `update`, `stopRecurrence`, `findExpenseForMember`, `authorizeExpenseOwner`)
- `backend/app/Http/Controllers/AuthController.php`
- `backend/app/Support/Notifier.php`, `backend/app/Support/WhatsApp/WhatsAppNotifier.php`
- `frontend/src/pages/LoginPage.tsx`, `frontend/src/auth/session.ts`

Os achados abaixo estão confirmados **por leitura**. Nenhum foi reproduzido por requisição nesta sessão (a reprodução fica para o teste de regressão de cada task).

## 2. Achados confirmados

### 2.1 BL-121: o link não codifica o e-mail

O link é montado por concatenação em dois pontos:

- `InvitationController.php:95`: `…/recuperar-senha?email={$user->email}&token={$token}`
- `UserInvitedMail.php:33`: `…/aceitar-convite?email={$this->user->email}&token={$this->token}`

No query string o `+` vira espaço: `new URLSearchParams('email=a+b@x.com&token=1').get('email')` devolve `"a b@x.com"`, e o `/verify` responde 422. A mudança é no backend (montar com `http_build_query`); o frontend lê com `searchParams.get` e passa a receber o e-mail correto.

Links **já enviados** com `+` continuam quebrados: não há como consertá-los depois de enviados (ver D5).

### 2.2 BL-126: `stopRecurrence` não confere o dono

`ExpenseController::stopRecurrence` (`:1033`) faz `Expense::findOrFail`, sem filtrar `deleted`, e só chama `authorizeGroupMembership`. `update` (`:231`) e `destroy` (`:556`) usam `findExpenseForMember` (que filtra `deleted = false`) e depois `authorizeExpenseOwner` (criador ou credor, senão 403). Resultado: qualquer membro grava `fixed_recurrence_ends_at` na despesa fixa de outro, e ela deixa de gerar parcelas dali em diante. A rota também aceita despesa já excluída.

**Consequência no frontend (achado novo, 2026-12-23):** o botão "Remover despesa fixa" de `ExpenseManager.tsx:457` aparece para **qualquer membro** (`exp.isFixed && cycleIsEditable`, sem `isOwner`), ao contrário de editar e excluir (`canEdit`/`canDelete`, `:370-371`). Com a D1-A, um participante que clicar passa a receber 403 e ver só "Falha ao remover despesa fixa." (`:303`). A correção precisa esconder o botão de quem não é dono, na mesma entrega.

Agravante: o item 086 bloqueia a saída de quem participa de fixa ativa, e hoje o caminho mais curto para destravar é qualquer membro encerrar a fixa, em vez do dono.

### 2.3 BL-134: login de conta sem senha lança exceção

Contas criadas pelo Google nascem com `password` nulo (`GoogleAuthController.php:218`). Com `hashing.verify = true`, `Auth::guard('api')->attempt()` chama `Hash::check($senha, null)`, que lança `RuntimeException` ("does not use the Bcrypt algorithm"). `AuthController::login` (`:31`) não captura, então a resposta é 500, não 401. Efeito colateral: o 500 (contra 401 para e-mail inexistente ou senha errada) revela que o e-mail pertence a uma conta do Google.

### 2.4 BL-125: `payers` com elemento em array vira 500

`store()` valida `payers.*` com `Rule::exists('ex_groups_members', 'user_id')->where(...)` (`:678`). Para `"payers": [[5]]` o `exists` confere os ids de dentro do array e passa, e o `syncWithoutDetaching` falha no MySQL com `Unknown column '0'`: 500. O `update()` já recusa com 422 porque usa `Rule::in` (`:252`, `ExpenseControllerUpdateFormerMemberTest::test_a_malformed_participant_is_a_422_not_a_server_error`).

**Não verificado:** se `user_payer_id` como array (`:676`) tem o mesmo defeito. A task confere e cobre, se confirmar.

### 2.5 BL-127: aviso de despesa paga chega a quem saiu

`Notifier::expensePaid` (`:151`) monta os destinatários a partir de `$expense->payers`, e quem sai do grupo continua em `ex_expenses_payers`. Ele recebe `expense_paid` com nome do grupo, descrição, valor e quem pagou. O `WhatsAppNotifier` usa o mesmo `payers` (`:50`); só lido, não executado (a flag estava desligada). Não vaza acesso: o link leva a uma rota que dá 404 ao ex-membro.

É defensável (ele continua devedor, e o item 086 deixa sair quem só deve), por isso é uma decisão de produto (D3), não só código.

### 2.6 BL-046: `LoginPage` grava `refreshToken = "undefined"`

`LoginPage.tsx:80` faz `localStorage.setItem('refreshToken', data.refresh_token)`, mas o backend não devolve `refresh_token`. Hoje nada lê essa chave, então é inofensivo. É uma armadilha: código futuro que cheque `getItem('refreshToken')` recebe uma string truthy. `session.ts` já tem `setSession`, que grava só `accessToken`, e o comentário dele diz que migrar o `LoginPage` ficou como backlog.

## 3. Regras adotadas

Não dependem de decisão.

| # | Regra |
|---|---|
| R1 | Cada item tem task e teste de regressão próprios, e nenhum depende de outro. |
| R2 | O token continua indo no query string do link (BL-121), como a Constitution §6 item 3 aceita para o reset de 60 minutos. O e-mail volta a ser o cadastrado, byte a byte. |
| R3 | Entrada malformada vira **422**, nunca 500 (BL-125). |
| R4 | Login de conta sem senha responde o **mesmo 401** de credenciais inválidas, com a mesma mensagem (BL-134). |
| R5 | As mudanças de status de BL-126 (403/404 onde hoje é 200) e BL-134 (401 onde hoje é 500) são o contrato corrigido. O frontend web **depende** do comportamento antigo de BL-126 (botão visível a todos): a task de frontend da seção 2.2 acompanha a do backend e as duas entram no mesmo PR. |
| R6 | Todos os itens de backend passam pelo agent `security-reviewer`; a revisão é gate (Constitution §5.2). |

## 4. Decisões tomadas

Aceitas pelo usuário em 2026-12-23. A coluna "Recomendação" é a opção adotada.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | BL-126: quem encerra a recorrência | A) só criador ou credor, como `update`/`destroy`<br>B) qualquer membro (hoje) | **A** | Encerrar a cobrança é decisão de quem a criou. O participante bloqueado na saída passa a pedir ao dono, como já ocorre com as parcelas abertas. |
| D2 | BL-126: despesa já excluída | A) 404, como `findExpenseForMember`<br>B) aceitar | **A** | Alterar o que já não existe não tem efeito útil. A task reusa `findExpenseForMember`. |
| D3 | BL-127: avisar quem saiu | A) manter, ele ainda é devedor<br>B) não avisar quem não é membro<br>C) avisar sem nome do grupo e sem descrição | **A** (e fechar o item) | O devedor precisa saber que o credor marcou a parcela. B respeita o desejo de sair do grupo, mas deixa de avisar quem ainda deve. Se for A, não há código: o item vira registro de decisão e a issue fecha. |
| D4 | BL-134: como tratar conta sem senha | A) `login` checa `password === null` e responde 401 antes do `attempt`<br>B) capturar a `RuntimeException`<br>C) dar hash provisório às contas do Google | **A** | Checagem pequena, resolve também as contas já criadas, não mexe em configuração global. B pode esconder outros erros; C não corrige as contas existentes. Detalhe: o tempo de resposta continua diferente (sem `Hash::check`). A task decide se vale igualar com um hash fictício; o ganho é pequeno. |
| D5 | BL-121: links já enviados com `+` | A) aceitar, a pessoa pede um link novo<br>B) o frontend tenta recuperar o e-mail trocando espaço por `+` | **A** | B adivinha dado de autenticação e esconde o defeito. O convite novo e o "esqueci minha senha" já geram o link correto. |
| D6 | BL-046: como corrigir | A) `LoginPage` passa a usar `setSession` e deixa de gravar `refreshToken`<br>B) só apagar a linha | **A** | É o encaminhamento que o comentário de `session.ts` já registra, e deixa uma só sequência de login. Atualizar esse comentário na mesma task. |

## 5. Fora de escopo desta feature

- Unificar as quatro cópias do helper de membro de grupo (BL-099) e o corpo do 404 de grupo (BL-098): são refatoração e oráculo de existência, outros itens.
- Enumeração no pré-cadastro e demais oráculos de e-mail (BL-045, 119, 178): a D4 só fecha o do login.
- Teto do `cycles_ago` (BL-097): outra superfície, outra feature.
- Migrar todo o login para um fluxo de refresh token: o backend não tem refresh token; este item só tira a gravação falsa.
- Qualquer mudança de schema: nenhum dos seis exige migration.
