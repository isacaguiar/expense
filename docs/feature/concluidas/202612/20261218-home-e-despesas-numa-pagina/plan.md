# Plan — Home e Despesas numa página só

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261218

**Status: proposta, aguardando aprovação.** Só frontend (`frontend/`, `docs/`); nenhuma mudança de API, migration, contrato ou Constitution.

---

## 1. Totais e selo de status na Despesas (specify R1, R2, D6)

- **Onde:** `pages/ExpenseManager.tsx`, dentro do ramo `!loading && !error` e só com `summary` carregado, **depois do `CycleClosingAlert` (linha 603) e antes do `Grid` principal (linha 620)**. Ordem final da tela: seletor de ciclo, aviso de ciclo fechado, linha "selo + botão de ocultar", cartões de totais, filtros e lista, painel lateral. É a mesma ordem que a Home tinha, então o usuário não reaprende nada.
- **Selo:** o `Chip` com `cycleStatusChip[summary.cycle.status]` (`hooks/useGroupCycle.ts`), centralizado, como em `CycleDetailPanel.tsx:26-28` e em `Payments.tsx:360`. Não há componente compartilhado para o selo hoje; **não extraio um** (três usos de 4 linhas; extrair é a opção C do brainstorm, fora de escopo).
- **Cartões:** `CycleTotalsCards` (`components/CycleTotalsCards.tsx`) com `summary.totals`. Os valores vêm do ciclo inteiro e a lista filtrada é cálculo local (`useExpenseFilters`), então R2 (totais não mudam com filtro) **já é verdade por construção**; o teste só trava isso.
- **D6 (data repetida):** `CycleTotalsCards` ganha a prop opcional `showCycleRange?: boolean` (padrão `true`); a Despesas passa `false`, o Relatório de Fechamento (`ClosingReportPanel.tsx:144`) não passa nada e fica igual. O `cycle` continua na prop (só deixa de ser usado quando `false`), para não mudar a assinatura nem o outro uso. Rejeitei criar um segundo componente: duplicaria o markup.
- **Tema:** tudo já está dentro do `DespesasThemeScope` (`ExpenseManager.tsx:545`), então os cartões herdam o tema da Despesas. Conferência visual na validação local (§7).

## 2. Ocultar os totais (D1)

- **Hook novo** `hooks/usePersistedFlag.ts`: `usePersistedFlag(key, initial)` devolve `[valor, alternar]`, lê `localStorage` na montagem e grava a cada troca. Leitura e escrita em `try/catch` (navegador com armazenamento bloqueado não pode quebrar a tela: cai no valor inicial em memória).
- **Chave:** `expense.despesas.totalsHidden` (`'1'` oculto; ausente = visível). É preferência **do navegador**, não da conta: não vai ao servidor, vale para todos os grupos e não é dado pessoal. O `localStorage.clear()` do `Profile` (sair, desativar ou excluir conta) a limpa junto, o que é o comportamento certo.
- **Controle:** botão de texto "Ocultar totais" / "Mostrar totais" na mesma linha do selo, com `aria-expanded` e `aria-controls` apontando para o bloco dos cartões. Oculta **só os cartões**; o selo fica.
- **Estado inicial:** visíveis (D1-b). Como o hook lê o `localStorage` de forma síncrona, não há piscada de "visível" antes de "oculto".

## 3. Aposentar a Home e redirecionar (D2)

- **Rotas** (`App.tsx`):
  - `/groups/:id/summary` (linha 55) passa a renderizar um componente pequeno `SummaryRedirect` que lê `useParams` e devolve `<Navigate to={`/groups/${id}/expenses`} replace />`. Continua **dentro** do `GroupShellLayout` apenas porque a rota precisa do parâmetro; não há conteúdo.
  - `/summary` (linha 74) vira `<Navigate to="/expenses" replace />`, no mesmo padrão das rotas antigas já redirecionadas (`/meus-grupos`, `/dashboard`, linhas 70-71). O `ExpensesEntry` (linha 73) já escolhe o grupo mais ativo.
- **Arquivos removidos:** `pages/GroupSummary.tsx` e seu teste, `pages/SummaryEntry.tsx` e seu teste, `components/CycleDetailPanel.tsx` e seu teste. `CycleExpenseList` e `CycleTotalsCards` **ficam** (o Relatório de Fechamento usa os dois, specify §2.2).
- **`SummaryRedirect`:** arquivo próprio `pages/SummaryRedirect.tsx` com teste de 2 casos (substitui o id; mantém `replace`, para o "voltar" não cair num laço).

## 4. Origens que levavam à Home (D3, D4, D5)

| Origem | Mudança |
|---|---|
| `components/NotificationsMenu.tsx:106` | `navigate(`/groups/${groupId}/expenses`)` |
| `components/ReceivedInvitations.tsx:104` | idem |
| `layouts/GroupShellLayout.tsx:60` | idem (troca de grupo) |
| `layouts/group/GroupSidebar.tsx:35` | **remove** o item "Home" (a "Despesas" já existe na linha 36) |
| `layouts/simpleNavItems.ts:19` | **remove** o item "Home" (a "Despesas" já existe na linha 20) |
| `components/Navbar.tsx:23` | alvo `/expenses`, rótulo "Despesas" (ver abaixo) |

- **Correção ao specify D4:** o specify propunha, fora do grupo, **renomear** "Home" para "Despesas". Ao ler `simpleNavItems.ts` vi que o item "Despesas" **já existe** (linha 20), então renomear deixaria dois itens iguais. O certo é **remover** a "Home" nos dois menus. Mantém a intenção da D4 ("sem item duplicado"); o `specify.md` sobe para v1.1 registrando isso.
- **`Navbar`:** nada importa o `InternalLayout` fora dos testes (specify D5), então ele parece código morto. Acerto só o alvo para não deixar link quebrado, sem remover o arquivo (remoção de código morto fica fora desta feature; vira item de backlog se o plano de testes confirmar).
- **Título do cabeçalho:** o `GroupShellLayout.test.tsx:238` procura um `heading` "Home". Antes de editar, conferir de onde o título do cabeçalho do shell sai (não encontrei mapeamento fora do teste); se vier do rótulo do menu, o título da Despesas já cobre.

## 5. Comentários e textos que citam arquivos removidos

Mencionam `GroupSummary` ou o `CycleDetailPanel` apenas em comentário: `components/BalanceCards.tsx:17`, `CycleClosingAlert.tsx:6`, `SummarySidePanel.tsx:22` e `:35`, `hooks/useGroupCycle.ts:174`, `hooks/useCurrentUserId.ts:9`, `pages/ExpenseView.tsx:118`, `components/CycleTotalsCards.tsx:26` e `CycleExpenseList.tsx:18`. Reescrevo o trecho para "a tela de Despesas" (e o Relatório de Fechamento, onde for o caso). Uma task só, sem lógica. `useCurrentUserId` continua usado (Despesas, Pagamentos, Participantes).

## 6. Testes

- **Novos em `pages/ExpenseManager.test.tsx`** (arquivo de 113 testes, que já tem `totals` e `cycle.status` na fixture, linhas 58-59):
  1. mostra selo e os três cartões do ciclo;
  2. trocar de ciclo atualiza os dois;
  3. buscar e filtrar **não** altera os totais (R2);
  4. "Ocultar totais" esconde os cartões, mantém o selo, e a escolha sobrevive a remontar a tela (D1);
  5. `localStorage` indisponível não quebra a tela;
  6. a data do ciclo não aparece duplicada nos cartões (D6), e o Relatório de Fechamento continua mostrando-a.
- **Hook:** `usePersistedFlag.test.tsx` (lê, grava, valor inicial, armazenamento que lança).
- **Rotas:** `SummaryRedirect.test.tsx` e um teste de `App`/rota para `/summary` → `/expenses`.
- **Origens (D3):** atualizar o alvo esperado em `NotificationsMenu*.test.tsx` (4 asserções em 3 arquivos), `ReceivedInvitations.test.tsx:67`, `GroupShellLayout.test.tsx` (troca de grupo).
- **Menus (D4):** `GroupShellLayout.test.tsx:65-70` (link "Home" some) e `SimpleShellLayout.test.tsx:59` (idem). Os testes de `Sidebar`, `MobileNavDrawer` e `noPrint` só usam `/summary` como dado de exemplo; **não mudam**.
- **Removidos:** `GroupSummary.test.tsx` (16), `SummaryEntry.test.tsx` (4) e `CycleDetailPanel.test.tsx` (7). Antes de apagar, **mapear** cada caso: o que vale (ex.: a ordem em aberto primeiro, item 160) já está coberto no `CycleExpenseList.test.tsx` e no `ExpenseManager.test.tsx`; o que não estiver é migrado.
- **Regra de qualidade do projeto:** cada task começa com o teste vermelho executado, e a mutação ("dentes") confirma que o teste pega a regressão.

## 7. Verificação

- `npx tsc --noEmit` e `npx vitest related <arquivos>` por task; a suíte cheia só no fim (`--maxWorkers=1`), lembrando que `MySpending.analytics.test.tsx` falha na `dev` limpa por tempo e não conta.
- **Validação local no Chrome dele, antes do PR** (regra do projeto, ele valida): stack isolada (MySQL 3307, backend 8001, Vite 3001), com um grupo com despesas em aberto, pagas, parcelada e fixa; conferir os cartões no tema da Despesas, ocultar e recarregar, buscar e filtrar sem os totais mudarem, os redirecionamentos pelas 6 origens da §4, e **320, 360, 390, 768 e 1440 px**.
- Sem mudança de backend: `phpunit` não precisa rodar, só confirmar que o diff não toca `backend/`.

## 8. Documentação (D7)

- **`docs/sdd/01-specify.md`:** uma linha no baseline sobre a tela única (Despesas com totais), no lugar de onde a Home aparece.
- **`MANUAL.md` e `docs/manual/manual.html`:** atualizar `:40`, `:46-47` (a seção "Home (resumo do grupo)" e a imagem `03-resumo.jpg`) e `:196`; regenerar `MANUAL.pdf` com `docs/manual/gerar-pdf.ps1`. **Em task própria e por último**, para ele poder cortá-la (ele já disse para não priorizar o manual em outro contexto). A imagem do manual mostra a Home e precisa de uma captura nova da Despesas; se não der para gerar aqui, fica registrado como pendência dele, sem inventar imagem.

## 9. Ordem de execução

Há dependência técnica; a ordem proposta (cada item é uma task em `tasks.md`):

1. Hook `usePersistedFlag` (sem dependência).
2. Prop `showCycleRange` em `CycleTotalsCards` (sem dependência).
3. Despesas: selo, cartões e botão de ocultar (depende de 1 e 2) — **a entrega que ele pediu**.
4. Origens e menus apontam para a Despesas (D3, D4, D5).
5. Rotas antigas viram redirecionamento (`SummaryRedirect`, `/summary`) — **depois do 4**, para nenhuma origem depender do redirecionamento durante a transição.
6. Remover `GroupSummary`, `SummaryEntry` e `CycleDetailPanel` com a migração dos testes — depois do 5.
7. Comentários (§5) — depois do 6.
8. Docs (`01-specify.md`) e fechamento técnico: suíte cheia, `pr-readiness-checker`, validação local dele.
9. Manual (D7), última e opcional.

Critério: primeiro o que ele pediu (3), depois as portas de entrada (4, 5), depois a limpeza (6, 7), por último o texto de ajuda. Um PR único contra `dev` no fim; nada é empurrado sem aprovação dele.
