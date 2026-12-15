# Specify — Painel unificado de grupos (Painel + Meus Grupos)

> Feature: juntar o Painel (`/painel`) e o Meus Grupos (`/meus-grupos`) numa única página de entrada, `/painel`, em que o usuário escolhe o grupo já vendo os números de cada um, e de onde também chega a "Meus gastos". Pedido novo, saído de um brainstorm em 2026-12-14 sobre a duplicação entre as telas de grupo (Home, Despesas, Pagamentos, Painel e Meus Grupos). É a **primeira de duas features**: a segunda, unir a Home do grupo com Despesas, tem brainstorm e pasta próprios.

Versão: 1.0 · Criado em: 20261214

---

## 1. Problema

O usuário que tem grupos passa por duas listas de grupos que se sobrepõem:

- o **Meus Grupos** (`/meus-grupos`) é para onde o login leva todo mundo; lista os grupos com responsável e integrantes e dá a gestão (editar, participantes, despesas, excluir), a busca, o "Novo grupo" e os convites recebidos, mas **não mostra números** — para saber se há algo a pagar é preciso abrir o grupo;
- o **Painel** (`/painel`) mostra os números por grupo (a pagar, a receber, já confirmado, já recebido) e deixa pagar dali, mas **não tem gestão, busca, "Novo grupo" nem convites**.

Escolher o grupo sem os números é decidir às cegas, e o Painel, que tem os números, fica fora do caminho do login. Além disso o pagamento já existe em três telas do grupo (Despesas, Pagamentos, Painel) e a árvore "credor → devedores" do Meus Grupos tem um botão "Informar pagamento" que só pinta a tela e não grava nada.

A intenção é **uma página só**, sem terceira lista: o usuário entra, vê um cartão por grupo com o que importa para escolher e abre o grupo. A página também passa a ser a porta para "Meus gastos".

## 2. Achados confirmados

### 2.1 Duas listas de grupos com funções complementares

- `frontend/src/pages/Dashboard.tsx` (rota `/meus-grupos`, `App.tsx:70`): busca (`:235`), "Novo grupo" com limite de grupos criados (`:242-254`), `ReceivedInvitations` (`:232`), tabela ou cartões (`:261-313`), ações por grupo — editar, participantes, despesas, excluir (`:142-157`) — e, por grupo, a linha expansível com `GroupGrossDebtsPanel` (`:206-210`, `:300-306`). O nome do grupo leva a `/groups/:id/summary` (`:172-181`).
- `frontend/src/pages/MyPanel.tsx` (rota `/painel`, `App.tsx:68`): um `GroupPositionCard` por grupo, na ordem do servidor. O cartão (`GroupPositionCard.tsx`) mostra nome, ciclo, chip de status, "Em dia", quatro totais, o aviso de algo em aberto, o botão "Ver ciclos" → `/groups/:id/payments` (`:193`) e o "Ver detalhes" com "Você paga", "Você recebe" e "Seus itens", com Pix e envio de comprovante.

### 2.2 Os dados estão em dois endpoints, sem sobreposição suficiente

- `GET /api/me/overview` (`routes/api.php:46`, `throttle:overview`): `OverviewGroup.group` traz só `{ id, name }`; até 50 grupos, com `truncated` quando há mais (`types/overview.ts:104-122`); já vem ordenado pelo servidor, com algo em aberto primeiro e depois por nome.
- `GET /api/groups`: `GroupListItem` traz `members` (`id`, `name`, `email`, **sem `avatar_url`**), `creator`, `created_by`, `expenses_max_date_payment` e `cycle_snapshots_exists` (`types/group.ts:77-81`), e a lista é completa (sem teto de 50).

Nenhum dos dois sozinho alimenta o cartão unificado; juntos, por `group.id`, alimentam.

### 2.3 Para onde `/meus-grupos` é o destino hoje

Login (`LoginPage.tsx:36` e `:80`), cadastro (`RegisterPage.tsx:183`), salvar e cancelar do formulário de grupo (`GroupForm.tsx:79` e `:145`), sair do formulário de participantes (`GroupMembersForm.tsx:247` e `:435`), o clique na notificação de convite (`NotificationsMenu.tsx:101`), o item "Meus Grupos" do submenu Configurações (`accountSettingsNavItems.ts:8`) e o redirect de `/dashboard` (`App.tsx:71`). O texto do e-mail de convite diz que o convite "aparece em **Meus Grupos**" (`backend/resources/views/email/invitation.blade.php:64`), e um teste do backend confere esse texto (`InvitationMailPendingTextTest.php:47`).

### 2.4 `GroupGrossDebtsPanel` não tem lugar no cartão leve

Árvore credor → devedores em valores brutos, com navegação de ciclo própria; o "Informar pagamento" é "só um estado visual local: nunca chama a API" (`GroupGrossDebtsPanel.tsx:26-31`). A informação de "quem deve a quem" já está na aba "À pagar" do grupo. Só o web consome o endpoint de gross-debts (`useGroupGrossDebts.ts`); o backend o mantém com testes próprios (`ExpenseControllerGrossDebtsTest.php`, entre outros).

### 2.5 O que só o cartão atual do Painel usa

`MyItemsList` e `ReceivableList` (só `GroupPositionCard` e seus testes) e `useConfirmSettlement` (só `GroupPositionCard`; `Payments` envia o comprovante por conta própria). `PayableSettlementList`, `PixPaymentDialog`, `PaymentProofDialog` e `usePaymentActions` são compartilhados com Pagamentos e Despesas e **não saem**.

### 2.6 O cartão atual assume o usuário como devedor de tudo

`GroupPositionCard.tsx:106-112` monta os acertos com o usuário logado como devedor de todos; é o backlog 139 (o Painel não enxerga quem paga por quem). O cartão leve deixa de oferecer os botões de pagamento, então o problema encolhe, mas **não é resolvido** aqui (§8).

### 2.7 Testes que fixam as telas atuais

13 arquivos de teste citam `/meus-grupos` (58 ocorrências; 29 em `SimpleShellLayout.test.tsx`, 5 em `LoginPage.test.tsx`, 5 em `NotificationsMenu.test.tsx`), além de `Dashboard.test.tsx`, `MyPanel.test.tsx` e os testes dos componentes removidos. O plano separa o que é troca mecânica de rota do que é teste de comportamento a reescrever.

## 3. Requisitos

### 3.1 Uma página, `/painel`

- **R1.** `/painel` lista **todos** os grupos do usuário, um cartão por grupo, e substitui o `/meus-grupos`. Sai o `Dashboard.tsx`.
- **R2.** `/meus-grupos` e `/dashboard` passam a redirecionar para `/painel` (favoritos antigos e links já enviados continuam funcionando).

### 3.2 Cabeçalho da página

- **R3.** No topo: um acesso a "Meus gastos" (leva a `/meus-gastos`), os convites recebidos (`ReceivedInvitations`, como hoje), a busca por nome do grupo e o "Novo grupo", com o mesmo limite e a mesma dica de hoje quando o limite é atingido.
- **R4.** O acesso a "Meus gastos" é um bloco clicável com título e uma linha de apoio, **sem número** (não gera chamada nova).

### 3.3 O cartão do grupo

- **R5.** O cartão mostra: nome do grupo; intervalo do ciclo e chip de status (os mesmos de hoje, incluindo "Fecha em dd/mm" na carência); selo "Em dia" quando o servidor diz que nada está em aberto; os integrantes, em iniciais, no máximo 5 e o resto agrupado; **A pagar** e **A receber** (`owe.open` e `receive.open` do overview).
- **R6.** O botão principal é **"Abrir despesas"** → `/groups/:id/expenses`.
- **R7.** Com `owe.open > 0` aparece o atalho **"Pagar"** → `/groups/:id/payments`; sem nada a pagar ele não aparece.
- **R8.** Um menu ⋮ (com rótulo acessível) traz Editar → `/groups/:id/edit`, Participantes → `/groups/:id/members` e Excluir, que abre o diálogo atual, com o mesmo aviso de histórico preservado quando o grupo tem fechamentos.
- **R9.** O cartão **não** tem "Ver detalhes", nem Pix, nem envio de comprovante, nem a árvore de dívidas brutas.

### 3.4 Dados e falhas

- **R10.** A lista-base é a do `GET /api/groups`; os números vêm do `GET /api/me/overview` e se juntam por `group.id`. As duas chamadas saem em paralelo. Um grupo que só aparece no overview e não está no `/api/groups` é ignorado.
- **R11.** Grupo que o overview não trouxe (acima dos 50) aparece com "—" no lugar de A pagar e A receber, sem o selo "Em dia" e sem o atalho "Pagar". O aviso "os demais estão em Meus Grupos" some.
- **R12.** Se o overview falhar, os cartões aparecem sem os números, com um aviso e o botão "Tentar novamente"; se a lista de grupos falhar, é erro da página, como no Meus Grupos de hoje; `401` volta ao login como hoje.
- **R13.** Ordem: primeiro os grupos que vieram no overview, **na ordem que o servidor mandou**; depois os demais, por nome. Sem overview, por nome.
- **R14.** Sem nenhum grupo: a mensagem "Você ainda não participa de nenhum grupo." com o "Novo grupo" e os convites visíveis. Busca sem resultado: "Nenhum grupo encontrado."

### 3.5 Entrada e navegação

- **R15.** Login, cadastro, salvar e cancelar do formulário de grupo, sair do formulário de participantes e o clique na notificação de convite levam a `/painel`. Isso vale para quem tem um grupo só.
- **R16.** O item "Meus Grupos" sai do submenu Configurações; "Painel" continua no menu, dentro e fora do grupo.
- **R17.** Ninguém é redirecionado automaticamente para dentro de um grupo ao entrar. Aceitar um convite continua levando ao grupo, como hoje (`ReceivedInvitations.tsx:103`): é uma ação do usuário, não uma regra de entrada.

### 3.6 Preservação

- **R18.** Nenhuma mudança de backend, contrato de API, migration, regra de grupo, limite, soft delete ou permissão. Os endpoints `me/overview`, `groups`, `me`, `groups/:id` (DELETE) e `me/invitations` são chamados como hoje.
- **R19.** Os eventos de analytics não mudam; o `page_view` que era de `/meus-grupos` passa a ser de `/painel`.

## 4. Regras adotadas

| # | Regra | Origem |
|---|---|---|
| A1 | Cartão leve: números, não ações de pagamento. | Escolha do usuário (opção A) |
| A2 | A árvore de dívidas brutas sai com o Meus Grupos. | Escolha do usuário (opção a) |
| A3 | Lista-base `/groups`, enriquecida pelo overview, só frontend. | Escolha do usuário (abordagem 1) |
| A4 | Todo mundo entra no Painel, inclusive quem tem um grupo só. | Proposta do assistente, não contestada |
| A5 | O acesso a "Meus gastos" não mostra número. | Chamada do assistente: evita terceira requisição |
| A6 | Editar, Participantes e Excluir ficam visíveis a todos, como no Meus Grupos de hoje; quem decide é o servidor. | Chamada do assistente: preservar |
| A7 | O endpoint de gross-debts e seus testes do backend ficam; vira item de backlog. | Chamada do assistente: remover backend é outra decisão |
| A8 | Os totais "Já confirmado" e "Já recebido" saem do cartão (só A pagar e A receber ficam). | Consequência de A1; chamada do assistente |

## 5. Decisões abertas

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Texto do e-mail de convite e do diálogo de excluir, que citam "Meus Grupos" | **A.** Trocar por "Painel" (template do backend e um teste) · **B.** Manter "Meus Grupos" como título da seção de cartões, abaixo dos convites | **B** | Mantém a feature só de frontend e o e-mail continua verdadeiro: o convite aparece na página que tem a seção "Meus grupos". O texto do diálogo de excluir já é do frontend e acompanha. |

## 6. Exemplos de validação

| Cenário | Resultado esperado |
|---|---|
| 3 grupos; um com R$ 120,00 a pagar | Os 3 cartões; o grupo com valor em aberto vem primeiro, com "Pagar"; os outros por nome, com o selo "Em dia" se for o caso. |
| 60 grupos | Os 50 do overview com números, na ordem do servidor; os 10 restantes por nome, com "—" e sem "Pagar". Sem aviso de "mais de 50". |
| O overview responde `429` ou `500` | Os cartões aparecem com nome, integrantes e botões; os números ficam "—"; aparece o aviso com "Tentar novamente". |
| Nenhum grupo, um convite pendente | A mensagem de vazio, o "Novo grupo" e o convite com Aceitar e Recusar. |
| Usuário com um grupo só entra pelo login | Cai em `/painel`, vê um cartão, clica em "Abrir despesas". |
| Abre `/meus-grupos` de um favorito antigo | Vai para `/painel`. |
| Limite de grupos criados atingido | "Novo grupo" desabilitado, com a mesma dica de hoje. |

## 7. Critérios de aceite

1. `/painel` mostra um cartão por grupo do usuário, vindo do `/api/groups`, e nenhum grupo some quando o overview traz menos (R1, R10, R11).
2. O cartão exibe os campos de R5; "A pagar" e "A receber" batem com `owe.open` e `receive.open` do overview.
3. "Abrir despesas" vai a `/groups/:id/expenses`; "Pagar" aparece só com `owe.open > 0` e vai a `/groups/:id/payments` (R6, R7).
4. O menu ⋮ tem Editar, Participantes e Excluir; Excluir abre o diálogo e, confirmado, o cartão sai da lista com a mensagem de sucesso, como hoje (R8).
5. Não existe, no cartão, "Ver detalhes", Pix, comprovante nem árvore de dívidas (R9); `Dashboard.tsx`, `GroupGrossDebtsPanel`, `useGroupGrossDebts`, `MyItemsList`, `ReceivableList` e `useConfirmSettlement` foram removidos, com seus testes, e `npx tsc --noEmit` não acusa referência perdida.
6. Falha do overview e falha da lista se comportam como R12; `401` volta ao login.
7. Ordem conforme R13 e estados vazios conforme R14.
8. Login, cadastro, formulários de grupo e participantes e a notificação de convite terminam em `/painel`; `/meus-grupos` e `/dashboard` redirecionam (R2, R15).
9. O submenu Configurações não tem "Meus Grupos"; "Painel" continua no menu dentro e fora do grupo (R16).
10. Com um grupo só, o login não entra no grupo sozinho (R17).
11. A busca filtra por nome sem diferenciar maiúsculas de minúsculas; o "Novo grupo" respeita o limite e a dica de hoje (R3).
12. `git diff --stat -- backend/` está vazio (R18).
13. `npx tsc --noEmit` e `npm test` do frontend passam; os testes de rota que só citavam `/meus-grupos` como exemplo foram atualizados.
14. Em tela estreita (375 px) os cartões ficam em coluna única, sem rolagem horizontal, e o menu ⋮ e os botões são acionáveis por toque e por teclado.

## 8. Fora de escopo desta feature

- **Unir a Home do grupo com Despesas** (e os totais recolhíveis): é a segunda feature, com brainstorm próprio. Os itens "Home", "Despesas" e "Pagamentos" do menu, dentro e fora do grupo, ficam como estão aqui.
- **Pagamentos numa página ou em duas**: decisão da segunda feature.
- **Backlog 139** (Painel e `/me/overview` não enxergam quem paga por quem): continua aberto.
- **Remover o endpoint de gross-debts e seus testes do backend**: vira item de backlog (único consumidor web removido aqui).
- **Mostrar Editar e Excluir só a quem criou o grupo**: hoje são visíveis a todos e o servidor decide; mudar isso é outra decisão.
- **Avatar dos integrantes e responsável do grupo no cartão**: o `/groups` não traz `avatar_url` e o overview não traz integrantes; exigiria backend.
- **Lembrar o último grupo e entrar nele**: ideia para depois, se o uso mostrar que o clique extra incomoda.
- **Número em "Meus gastos"** no cabeçalho do Painel.
