# Specify — Privacidade do Pix e do WhatsApp aos membros do grupo

> Feature: cada pessoa escolhe, no perfil, se mostra o próprio Pix e WhatsApp aos membros dos grupos em que está. O padrão é **Sim** para todos; com **Não**, a API deixa de entregar esses dois dados a quem não é a própria pessoa. Origem: item 175 do backlog (`docs/backlog/opcao-de-privacidade-do-pix-e-whatsapp-aos-membros.md`), a frente 3 de 3 aberta na conversa de 2026-12-11 que gerou a `chave-pix-tipada-e-crc`. Precisa sair **antes** do modal do avatar (item 174).

Versão: 1.2 · Criado em: 20261212 · v1.1 em 20261212 (correção achada ao escrever o plan: a lista de membros também alimenta o botão de pagar) · v1.2 em 20261213 (correção da D2 e do texto da opção: o código de pagamento contém a chave e o gerador atende quem divide grupo com a pessoa, decisão C da TASK-800)

---

## 1. Problema

Pix e WhatsApp são dados pessoais, e hoje todo membro de um grupo recebe os de todos os outros, sem a pessoa poder recusar. O pedido dele (2026-12-11) é dar controle a quem quiser, sem tirar o contato que ele considera útil, porque uma pessoa pode precisar chamar a outra no WhatsApp para tirar uma dúvida. Quem não mexer em nada continua como hoje.

O que dá pressa é o item 174: o avatar clicável vai abrir um modal com o contato, ou seja, vai passar a **mostrar na tela** o que hoje só viaja no JSON. A opção tem que existir antes dele, senão o modal exibiria o Pix e o WhatsApp de todos sem ninguém poder recusar.

## 2. Requisitos

### 2.1 Por onde o contato de uma pessoa chega a outra hoje (verificado no código em 2026-12-12)

| # | Rota | O que sai | Onde |
|---|---|---|---|
| 1 | `GET /api/groups/{id}/members` | o `User` inteiro de cada membro: `pix`, `whatsapp`, `notify_whatsapp`, e-mail, papel e foto. Só `password`, `remember_token`, `google_id` e `photo_path` ficam fora, por `User::$hidden` | `GroupMemberController.php:32`; `User.php:36-41` |
| 2 | `GET /api/expenses/{id}` e `PUT /api/expenses/{id}` | `payers[]` com o `User` inteiro de cada participante. Quem saiu do grupo já sai só com `id` e `name` (`hideFormerMemberFields`, R12 do item 086) | `ExpenseController.php:128-133`, `:358-362`; a função em `:190` |
| 3 | `GET /api/groups/{id}/expenses/gross-debts` | o credor com `email` e `pix` (nulos se ele já não é membro) | `ExpenseController.php:1394-1395` |
| 4 | `GET /api/me/overview` | `to_pay[].to_user`, o credor, com `email` e `pix` | `PersonalOverviewService.php:93` e `:188-190` |
| 5 | `GET /api/pix/generate` | o código Pix, que leva a chave dentro, a quem é a própria pessoa ou divide grupo com ela (`403` senão) | `PixController.php:16-22` |

Os demais caminhos que trazem pessoas montam listas só com `id`, nome, e-mail ou foto, e **não** levam Pix nem WhatsApp: resumo do ciclo (`CycleSummaryService`), relatórios de despesas, convites (`MyInvitationController`, `GroupInvitationController`) e `GET /api/groups` (`members:id,name,email`).

No frontend, **nenhuma tela lê o WhatsApp de outra pessoa**, e a chave Pix de outra pessoa só é lida para **habilitar o botão "Pagar via Pix"** (`creditor.pix` em `GroupGrossDebtsPanel.tsx:98` e `:102`, `GroupPositionCard.tsx:137`, `Payments.tsx:183`, `:297` e `:565`; tipos em `useGroupGrossDebts.ts:10` e `overview.ts:42`). A `Payments.tsx` lê a chave da **lista de membros** (rota 1), com um tipo próprio, `GroupMemberPix` (`Payments.tsx:70-78`); o tipo compartilhado `GroupMember` (`types/group.ts`) nem declara `pix` nem `whatsapp`. Hoje, portanto, o dado só viaja no JSON, visível no navegador de qualquer membro.

**Consequência para o desenho:** se a API passar a omitir a chave de quem escolheu Não, o botão "Pagar via Pix" desses credores ficaria desabilitado com a mensagem "ainda não cadastrou uma chave", que seria falsa. A tela precisa saber se a pessoa **tem** chave sem receber a chave (ver 2.4).

### 2.2 Regras adotadas (pedido dele, 2026-12-11, e consequências diretas)

| # | Regra |
|---|---|
| R1 | O padrão é **Sim** para todos, inclusive quem já tem conta. Sem tela de consentimento e sem aviso: quem quer privacidade desliga. |
| R2 | Com **Não**, o Pix e o WhatsApp são omitidos de quem não é a própria pessoa. E-mail e foto **não** entram nesta opção. |
| R3 | A opção fica no perfil (`Profile.tsx`), junto do WhatsApp e da chave Pix, e grava pelo `PUT /api/user/profile` que já existe. Sem rota nova. |
| R4 | Se o corpo do `PUT /api/user/profile` não trouxer o campo da opção, **a escolha atual é mantida**. Um cliente antigo (o bundle web em cache, um app futuro) não pode religar o compartilhamento sem querer. É diferente do que `notify_whatsapp` faz hoje, que vira falso quando falta (`UserController.php:69`). |
| R5 | A opção **não** mexe em `notify_whatsapp` nem nos avisos que o sistema manda à própria pessoa: esconder o número dos outros não desliga o que ela recebe. |
| R6 | A própria pessoa sempre vê o próprio Pix e WhatsApp (`GET /api/me`, perfil e a própria linha em qualquer lista). |
| R7 | Mudança **aditiva** (Constitution §4.1 e §4.2): coluna booleana nova com padrão verdadeiro; `GET /api/me` e a resposta do `PUT /api/user/profile` ganham o campo. Nenhum campo é removido nem muda de tipo; `pix` e `whatsapp` já podem ser nulos hoje (são opcionais), e passam a poder faltar ou vir nulos também por escolha da pessoa. |
| R8 | A omissão **não pode depender de lembrar de cada coluna**: uma coluna de contato nova em `ex_users` não deve vazar por esquecimento. É o critério que o `hideFormerMemberFields` já segue (lista de permitidos, não de proibidos) e que fica registrado em teste. |

### 2.3 O que a API omite (depende de D1)

Com a opção em **Não**, nas rotas 1 a 4 da tabela de 2.1 o `pix` e o `whatsapp` da pessoa não saem para quem pede, a não ser que quem pede seja ela mesma (R6). Fica como está a regra que já esconde o contato de quem saiu do grupo (R12 do item 086): ela só restringe mais, nunca libera.

### 2.4 O botão "Pagar via Pix" e o gerador (depende de D2)

A tela decide o botão por "a pessoa tem chave". Para isso a API passa a informar **se há chave cadastrada** (um booleano, o nome fecha no plan) nos **três** pontos que alimentam o botão: lista de membros (rota 1, que a página Pagamentos lê), saldos do grupo (rota 3) e Painel (rota 4). O botão e as mensagens continuam iguais para quem não tem chave. `GET /api/pix/generate` não muda de regra de acesso: continua gerando o código para quem divide um grupo com a pessoa (não só para quem deve pagar; texto corrigido na v1.2), e a chave só aparece dentro do código, no ato de pagar.

### 2.5 Tela do perfil

Um controle (caixa de seleção ou interruptor) com um texto curto: o que a opção esconde (Pix e WhatsApp), de quem (membros dos seus grupos), que **e-mail e foto continuam visíveis**, e que **qualquer pessoa dos seus grupos ainda consegue gerar um código de pagamento Pix para você, e esse código contém a sua chave** (D2; texto corrigido na v1.2, decisão C da TASK-800). Salva junto com o resto do perfil, no mesmo botão. A seção "Privacidade" que já existe no perfil é a do consentimento do Google Analytics; o controle novo não pode se confundir com ela (nome e posição fecham no plan).

### 2.6 Testes

Cada rota 1 a 4 com teste na opção **ligada** e **desligada**, olhando o JSON de quem pede (membro) e de quem é a própria pessoa. Um teste que **barra** coluna de contato nova sem passar pela opção (R8). O `PUT /api/user/profile` com e sem o campo (R4). Migration: quem já tem conta fica com Sim.

## 3. Decisões em aberto

A fechar na aprovação deste specify.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Onde a opção vale | A) só na tela (a API segue entregando tudo)<br>B) também na API: com Não, a API omite `pix` e `whatsapp` | **B** | Ocultar só na tela deixa o dado no JSON, visível no navegador de qualquer membro; só B cumpre "omitimos". Como nenhuma tela lê hoje o WhatsApp de outra pessoa e o Pix só habilita o botão (2.1), B quase não mexe no que o usuário vê. |
| D2 | Pix de quem escolheu Não, na hora de pagar | A) o gerador continua gerando o código para quem deve pagar; a chave aparece só no ato de pagar, e o texto da opção avisa<br>B) bloqueia: quem escolheu Não não recebe Pix pelo app | **A** | Bloquear tira o sentido de cadastrar a chave: o motivo de ter Pix no app é receber. A não revela a chave no JSON de nenhuma resposta, mas o código de pagamento a contém, e o gerador atende qualquer pessoa que divida grupo com quem escolheu Não (não só quem deve pagar), inclusive em grupo já apagado; o texto da opção diz isso e travar o gerador ficou como o item 182 do backlog (v1.2, decisão C da TASK-800). |
| D3 | Expor a escolha de cada pessoa na lista de membros (um `contato compartilhado: sim/não`) | A) sim, agora: o modal do 174 poderia dizer "esta pessoa não compartilha o contato"<br>B) não: o 174 acrescenta se precisar | **B** | Nada na tela de hoje usa isso. Seria campo aditivo (§4.1), então o 174 pode pedir depois sem refazer nada. |

## 4. Fora de escopo desta feature

- O modal do avatar (item 174), que depende desta feature e vem logo depois.
- Ocultar e-mail ou foto, e qualquer consentimento formal ou registro de quando a pessoa mudou a opção.
- Item 091 (enxugar o contato do credor no Painel e trocar o lookup de `GET /pix/generate` de e-mail para `user_id`): mexe nos mesmos pontos, mas é outro tipo de mudança (contrato do gerador e `PixPaymentDialog`) e tem prioridade baixa. Esta feature deixa a base pronta para ele, sem precisar refazer.
- `notify_whatsapp` e os avisos por WhatsApp (R5).
- O `PUT /api/user/profile` sem o campo `pix` ou `whatsapp` apagar os dois (comportamento anterior, achado da revisão de segurança da feature `chave-pix-tipada-e-crc`): R4 vale só para o campo novo.
- O app Flutter: um cliente futuro precisa saber que `pix` e `whatsapp` podem faltar por escolha da pessoa (registrado em `docs/sdd/07-context-mobile.md` junto com os docs, se a regra for aprovada).
