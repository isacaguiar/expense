# Plan — Painel unificado de grupos (Painel + Meus Grupos)

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261214

---

Só frontend (`frontend/src/`). Nenhum endpoint, contrato, migration ou arquivo do backend muda (R18); o texto do e-mail de convite fica como está porque a D1 foi fechada em **B** (a seção de cartões se chama "Meus grupos").

Chamadas marcadas como **[minha]** são do assistente e entram para o usuário conferir na aprovação.

## 1. Dados e junção — specify §2.2, R10 a R14

- **Hook novo `useMyGroups`** (`frontend/src/hooks/useMyGroups.ts`): leva do `Dashboard.tsx` a busca de `GET /api/groups` e de `GET /api/me` (`id` e `max_groups_per_user`, usados no limite do "Novo grupo"), com o mesmo tratamento de erro (`401` → `navigate('/', { replace: true })`, outro erro → "Falha ao carregar grupos."). Devolve `{ groups, currentUserId, maxGroupsPerUser, loading, error, removeGroup(id) }`. `removeGroup` só tira o grupo do estado local depois do `DELETE` (como o Dashboard faz hoje com `setGroups`). O `/api/me` continua sendo "best effort": se falhar, o limite não bloqueia, como hoje.
- **`useMyOverview` não muda** (já devolve `data`, `loading` da primeira carga, `error` e `reload`; o `401` já volta ao login). Só os comentários que falam em "depois de cada ação" são atualizados (§5).
- **Util puro `joinGroupsWithOverview(groups, overview)`** (`frontend/src/utils/painelGroups.ts`), devolvendo `PainelGroup[] = { group: GroupListItem; overview: OverviewGroup | null }[]`:
  1. a base é `groups` (R10); entrada do overview sem grupo correspondente é ignorada;
  2. ordem (R13): primeiro os grupos presentes no overview, **na ordem do array do servidor**; depois os demais, por nome (`localeCompare` com `'pt-BR'` e `sensitivity: 'base'`); com `overview` nulo, todos por nome;
  3. `overview: null` é o que o cartão lê como "—" (R11), tanto para grupo acima dos 50 quanto para overview que falhou.
  É puro de propósito: a ordem e a junção ficam testáveis sem render.
- **Carregamento [minha]:** a página mostra o spinner até a lista de grupos **e** o overview terminarem a primeira carga (`loading = groupsLoading || overviewLoading`). Mostrar os cartões antes e deixar os números chegarem depois reordenaria a lista na frente do usuário. Se o overview falhar, termina o carregamento e a página segue sem números (R12). O "Tentar novamente" chama `reload` do overview; durante a nova tentativa os números continuam "—" e, ao chegar, a ordem se ajusta (ação explícita do usuário, sem surpresa).
- **Por que dois hooks e não um:** os dois endpoints falham de formas diferentes (a lista é obrigatória, o overview é enriquecimento, R12) e o `useMyOverview` já tem testes e outros contratos. Juntar num hook só misturaria os dois estados de erro.

## 2. Cartão do grupo — specify §2.1, §2.5, R5 a R9

- **Componente novo `GroupCard`** (`frontend/src/components/GroupCard.tsx`), em vez de reescrever o `GroupPositionCard`: o cartão antigo tem 350 linhas de ações de pagamento que saem inteiras, e reescrever com o mesmo nome deixaria testes e comentários descrevendo o que não existe mais. O `GroupPositionCard` é removido (§5).
- Props: `{ item: PainelGroup; onDelete(group): void }`. Conteúdo:
  - cabeçalho: nome (`h3`) e, abaixo, o intervalo do ciclo (`dd/mm – dd/mm`) quando há `overview`; à direita, selo "Em dia" (`!overview.has_open`, só com overview) e o chip de status. O chip é o do cartão antigo: `cycle.status === 'open' && cycle.in_grace` → "Fecha em dd/mm" (`warning`), senão `cycleStatusChip[cycle.status]`. Sem overview, sem chip e sem intervalo;
  - integrantes: `AvatarGroup max={5}` com `getInitials(member.email)` e as cores `brandColors`, iguais às do Dashboard;
  - números: dois blocos, **A pagar** (`owe.open`, `error.main` quando > 0) e **A receber** (`receive.open`, `success.main` quando > 0), em `R$ 0,00`; sem overview, "—" (R11, A8). Os `data-testid` `total-owe` e `total-receive` do cartão antigo são mantidos;
  - ações: **"Abrir despesas"** (`Button contained`, `RouterLink` para `/groups/:id/expenses`) e **"Pagar"** (`Button outlined`, `RouterLink` para `/groups/:id/payments`) só com `overview.owe.open > 0`; ambos com `flexWrap` para caber em 375 px;
  - menu ⋮: `IconButton` com `aria-label` "Ações do grupo {nome}", `aria-haspopup="menu"` e `aria-expanded`, abrindo um `Menu` do MUI com **Editar** (`/groups/:id/edit`), **Participantes** (`/groups/:id/members`) e **Excluir** (chama `onDelete`). Visíveis a todos, como hoje (A6).
- **`formatDayMonth`** hoje é local ao `GroupPositionCard`; passa para `frontend/src/utils/dates.ts`, ao lado de `formatShortDate`, e é importada pelo `GroupCard`. Mesma implementação (sem passar por `Date`, por causa do fuso).
- **Componente novo `DeleteGroupDialog`** (`frontend/src/components/DeleteGroupDialog.tsx`): o diálogo e o aviso dos dois casos (`cycle_snapshots_exists`) saem do `Dashboard.tsx` sem mudar o texto, e passam a receber `{ group, onCancel, onConfirm }`. O `DELETE`, a mensagem de sucesso (`Snackbar`) e a falha ficam na página, como hoje. O texto do aviso continua dizendo "Meus Grupos" (D1 = B): a seção da página tem esse título.

## 3. A página `/painel` — specify R1, R3, R4, R14, D1

- **`MyPanel.tsx` é reescrita no lugar** (mesmo nome e mesma rota, menos churn no `App.tsx` e no teste), dentro de `DespesasThemeScope` como hoje. De cima para baixo:
  1. `ReceivedInvitations` (sem mudança; é autocontido e best effort);
  2. bloco **"Meus gastos"**: um `Card` clicável (`CardActionArea` com `RouterLink` para `/meus-gastos`), ícone `AccountBalanceWalletOutlined` (o mesmo do menu), título "Meus gastos" e uma linha de apoio "Seus gastos pessoais do mês, entre os grupos". Sem número (A5);
  3. barra: campo "Buscar grupo" e botão "Novo grupo" (`/groups/new`), com o limite e a `Tooltip` iguais às do Dashboard (`reachedCreationLimit`, computado com `currentUserId`, `created_by` e `maxGroupsPerUser`);
  4. título de seção "Meus grupos" (`h2`) e a lista de `GroupCard`;
  5. aviso do overview com falha (`Alert` `warning` com o botão "Tentar novamente"), logo acima da lista, quando `error` do overview não é nulo e a lista de grupos carregou (R12).
- **Estados (R14):** sem grupos, "Você ainda não participa de nenhum grupo." (e os itens 1, 2 e 3 continuam na tela); busca sem resultado, "Nenhum grupo encontrado."; erro da lista, `Typography color="error"` como no Dashboard; carregando, o spinner.
- **Layout [minha]:** os cartões ficam num CSS grid com `gridTemplateColumns: { xs: 'minmax(0, 1fr)', md: 'repeat(2, minmax(0, 1fr))' }`. O cartão leve é curto; uma coluna em tela larga desperdiçaria o espaço, e abaixo de `md` volta a ser uma coluna só (critério 14). O usuário vê isso na validação local e pode pedir coluna única sem custo.
- **Excluir:** o clique em "Excluir" do menu guarda o grupo no estado da página; `DeleteGroupDialog` confirma; sucesso chama `removeGroup`, fecha e mostra `res.data.message ?? 'Grupo excluído com sucesso.'`; falha mantém o `alert('Falha ao excluir grupo.')` de hoje (comportamento preservado, R18).

## 4. Rotas, entrada e menu — specify §2.3, R2, R15 a R17

- **`App.tsx`:** `/meus-grupos` e `/dashboard` viram `<Navigate to="/painel" replace />`; o `import Dashboard` sai.
- **Destinos que passam de `/meus-grupos` para `/painel`** (todos trocas de string, sem mudança de lógica): `LoginPage.tsx:36` e `:80`, `RegisterPage.tsx:183`, `GroupForm.tsx:79` e `:145`, `GroupMembersForm.tsx:247` e `:435`, `NotificationsMenu.tsx:101` (e o comentário da `:41`/`:99`).
- **`accountSettingsNavItems.ts`:** remove o item "Meus Grupos" e o `import` do `GroupsOutlinedIcon` (só ele o usava ali; `LoginBrandingPanel` tem o próprio).
- **Título do shell:** `SimpleShellLayout.tsx:36-37` acha o título pelo `to` dos itens do menu; `/painel` já é item de `simpleNavItems`, então o cabeçalho passa a dizer **"Painel"** sem mudar o layout. O submenu "Configurações" só abre sozinho quando um filho está ativo (`/profile` ou `/change-password`); em `/painel` ele começa fechado. Isso muda os testes do shell (§6), não o código.
- **Sem entrada automática (R17):** nenhuma lógica de "um grupo só vai direto" é criada. `ExpensesEntry`, `PaymentsEntry`, `SummaryEntry` e `MembersEntry` (itens do menu fora do grupo, que usam `mostActiveGroup`) **não mudam** nesta feature.

## 5. Remoções — specify §2.4, §2.5, R9

Só depois de a página nova estar de pé e os testes dela passando (§9). O `npx tsc --noEmit` é a rede: qualquer importador esquecido aparece como erro de compilação.

| Remover | Motivo |
|---|---|
| `pages/Dashboard.tsx`, `Dashboard.test.tsx` | substituído pela página nova (R1) |
| `components/GroupGrossDebtsPanel.tsx` (+ teste) e `hooks/useGroupGrossDebts.ts` | árvore de dívidas brutas sai (A2) |
| `components/GroupPositionCard.tsx` e seus dois testes (`GroupPositionCard.test.tsx`, `GroupPositionCard.rowLayout.test.tsx`) | substituído por `GroupCard` |
| `components/MyItemsList.tsx` (+ `MyItemsList.test.tsx` e `MyItemsList.prepayment.test.tsx`) e `components/ReceivableList.tsx` (+ teste) | só o cartão antigo os usava |
| `hooks/useConfirmSettlement.ts` (+ teste) | só o cartão antigo o usava (Pagamentos envia o comprovante por conta própria) |

**Ficam** (confirmado por busca): `PayableSettlementList`, `PixPaymentDialog`, `PaymentProofDialog`, `PaymentProofFields`, `usePaymentActions`, `useMyOverview`, `types/overview.ts` e `types/overview.fixtures.ts` (o contrato de `/me/overview` é o mesmo do app Flutter e não encolhe por causa do cartão), `ReceivedInvitations`. O comentário de `ExpenseView.tsx:111`, que cita `GroupGrossDebtsPanel`, é atualizado se ainda fizer sentido. O endpoint de gross-debts e seus testes no backend ficam (A7) e viram backlog (§7).

## 6. Testes — specify §2.7, critérios 1 a 14

**Novos**
- `utils/painelGroups.test.ts`: base `/groups`; ordem do servidor primeiro e o resto por nome; overview nulo; entrada do overview sem grupo ignorada; 60 grupos contra 50 no overview.
- `hooks/useMyGroups.test.tsx`: sucesso; `401` volta ao login; falha; `removeGroup`; limite (`max_groups_per_user`) e contagem por `created_by`.
- `components/GroupCard.test.tsx`: campos de R5, chip "Fecha em dd/mm", "Em dia", "—" sem overview, "Pagar" só com `owe.open > 0`, os dois links, o menu ⋮ com as três ações.
- `components/DeleteGroupDialog.test.tsx`: os dois avisos e o cancelar (vêm do `Dashboard.test.tsx`).
- `pages/MyPanel.test.tsx` reescrito: um cartão por grupo da lista; overview falho; vazio; busca; "Novo grupo" desabilitado com 3 criados / habilitado com menos / usando o limite do `/me` / habilitado enquanto o `/me` não responde (os 4 testes do Dashboard); convites acima da busca; "Meus gastos"; excluir com a mensagem do backend; `401`.

**Atualizados**
- Troca mecânica de rota e de texto: `LoginPage.test.tsx` (5), `RegisterPage.test.tsx` (2), `GroupForm.test.tsx` (2), `GroupMembersForm.exit.test.tsx` (2), `NotificationsMenu.test.tsx` (5; os dois `it` que dizem "Meus Grupos" mudam de nome), `RouteTracker.test.tsx` (3), `RequireAuth.test.tsx` (2), `GroupShellLayout.test.tsx` (2), `App.test.tsx` (1), `ReceivedInvitations.test.tsx` (1).
- `layouts/SimpleShellLayout.test.tsx` (**o ponto mais trabalhoso**, 29 ocorrências): a rota-exemplo passa a `/painel` e o título a "Painel"; o teste "nests Meus Grupos, Minha Conta e Alterar Senha" passa a conferir só os dois itens de conta e que "Meus Grupos" não existe mais no menu; os testes que contavam com o submenu "Configurações" já aberto em `/meus-grupos` passam a partir de `/profile` (ou clicam em "Configurações"); o teste de navegação que clica no link "Meus Grupos" (`:391`) passa a clicar em "Painel".
- Teste novo de redirect em `App.test.tsx`: `/meus-grupos` e `/dashboard` terminam em `/painel`.

**Não rodar tudo de uma vez primeiro.** A ordem é: o teste do arquivo que acabou de mudar, depois os testes dos arquivos vizinhos, e a suíte cheia só no fechamento, sem outra sessão rodando vitest (lição de uma feature anterior: duas sessões em paralelo causaram timeouts).

## 7. Documentação e backlog

- `docs/sdd/01-specify.md:68` (baseline): "em Meus Grupos há Convites recebidos… leva a Meus Grupos" passa a dizer Painel (a seção "Meus grupos" da página `/painel`). É a única referência em `docs/sdd/`.
- **Item de backlog novo** (A7): o endpoint de gross-debts do backend ficou sem consumidor no web; decidir se remove (e seus testes) ou se o app Flutter vai usar. Usa o próximo ID livre de `docs/backlog/README.md` (conferir o índice na hora; os IDs recentes passaram do 180). Entra no PR da feature, não no do arquivamento.
- `docs/feature/.../implementation.md` recebe o log por task, com os comandos reais.

## 8. Validação

1. `npx tsc --noEmit` e `npm test` (focado a cada task; cheio no fechamento, sem outra sessão rodando vitest).
2. `git diff --stat -- backend/` vazio (critério 12).
3. `pr-readiness-checker` antes do PR (checklist de `04-implementation.md`). O `security-reviewer` não se aplica: não há rota, controller ou middleware novo.
4. **Validação local dele antes de qualquer push ou PR**, na stack isolada (MySQL 3307, backend 8001, Vite 3001; outra sessão pode ocupar, e então 8002 e 3002), com dados de teste: usuário com 0, 1 e 3 grupos; grupo com algo a pagar; convite pendente; excluir grupo; estreito (375 px) e largo. A app fica aberta e logada no Chrome dele antes de eu limpar o ambiente; a limpeza (contêiner, `.env.testing`, servidores) é obrigatória no fim.
5. Os 60 grupos do critério de aceite se cobrem em teste (overview mockado com 50), não precisam de 60 grupos reais.

## 9. Ordem de execução

Há dependência técnica; a ordem de `tasks.md` segue o menor risco primeiro e só apaga no fim:

1. §1 dados (util `painelGroups`, hook `useMyGroups`), puros e testáveis sozinhos;
2. §2 `formatDayMonth` em `utils/dates.ts`, `GroupCard` e `DeleteGroupDialog`;
3. §3 a página `MyPanel` nova, com o teste novo, ainda com o `Dashboard` e o `GroupPositionCard` de pé;
4. §4 rotas, destinos e menu, com a migração dos testes (inclui o `SimpleShellLayout.test.tsx`);
5. §5 remoções, com `tsc` e a suíte como rede;
6. §7 documentação e backlog;
7. §8 fechamento: suíte cheia, `pr-readiness-checker`, validação local dele, PR.

Passos 1 e 2 não dependem um do outro; vão em tasks separadas na ordem acima por clareza, não por dependência.
