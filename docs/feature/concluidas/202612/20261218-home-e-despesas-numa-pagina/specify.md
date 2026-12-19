# Specify — Home e Despesas numa página só

> Feature: acabar com a tela Home do grupo e levar para a tela de Despesas o que só a Home tinha (cartões de totais do ciclo e selo de status), de modo que o usuário veja os totais, filtre a lista e aja nas despesas **na mesma tela**. Pedido novo do dono do produto em 2026-12-18, previsto como "segunda feature" no §8 de `docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/specify.md`. Só frontend; sem mudança de API.

Versão: 1.1 · Criado em: 20261218 · Atualizado em: 20261218

**v1.1 (2026-12-18):** a D4 foi corrigida ao ler `layouts/simpleNavItems.ts` no plan: fora do grupo o item "Despesas" **já existe** (linha 20), então a "Home" é **removida** nos dois menus, em vez de renomeada (renomear deixaria dois itens iguais). A intenção da D4 ("sem item duplicado") não muda. Aprovado por ele em 2026-12-18 na v1.0; a correção está explícita aqui e no plan §4.

**Status: proposta, aguardando aprovação.** O que ele disse com as próprias palavras está em §1 e na tabela de decisões como "pedido dele"; tudo o mais é proposta minha, marcada como tal, para ele aceitar ou trocar.

---

## 1. Problema

Dentro do grupo, o usuário alterna entre duas telas que olham **o mesmo ciclo**:

- **Home** (`/groups/:id/summary`): mostra o selo de status, os três cartões de totais (Total, Pago, A pagar) e uma lista de despesas **só de leitura**, mais o painel lateral Saldo / À pagar.
- **Despesas** (`/groups/:id/expenses`): mostra o seletor de ciclo, o aviso de ciclo fechado, a busca e os filtros, a lista com **todas as ações** (ver, editar, marcar como paga, desfazer, comprovante, excluir, remover despesa fixa), "Fechar mês" / "Reabrir mês", "Nova despesa" e o mesmo painel lateral.

O que ele quer, nas palavras dele: **"ver os totais, filtrar a lista na mesma tela e poder pagar as despesas"**, sem "ficar alternando entre as telas", para **"melhorar a usabilidade e permitir as ações de forma mais rápida"**. As funcionalidades são "as mesmas existentes na tela de despesa hoje": nada de novo em pagamento (Pix, comprovante, aceitar ou recusar continuam em Pagamentos).

A tela que fica é a de **Despesas**.

## 2. Achados confirmados

### 2.1 As duas telas já compartilham a maior parte

- Mesmo hook `useGroupCycle(groupId)` (`pages/GroupSummary.tsx:14`, `pages/ExpenseManager.tsx:100`), então `summary.totals` já está carregado na Despesas.
- Mesmo `CycleClosingAlert` (`ExpenseManager.tsx:603`) e mesmo `SummarySidePanel` (`ExpenseManager.tsx:727`).
- O que **só a Home** tem: o selo de status (`components/CycleDetailPanel.tsx:26-28`, via `cycleStatusChip`), os cartões `CycleTotalsCards` (`CycleDetailPanel.tsx:33`) e a lista de leitura `CycleExpenseList` (`CycleDetailPanel.tsx:40`), que repete, mais pobre, a lista da Despesas.
- `GroupSummary.tsx` tem 60 linhas; `ExpenseManager.tsx`, 1016.

### 2.2 `CycleTotalsCards` e `CycleExpenseList` têm outro uso

O Relatório de Fechamento (`components/ClosingReportPanel.tsx`) usa os dois (`CycleExpenseList` na linha 213; `CycleTotalsCards` está documentado como reaproveitado por ele). Os dois **não podem ser apagados**; só o `CycleDetailPanel` e o `GroupSummary` perdem o último uso.

### 2.3 A Despesas tem tema próprio

Cada página de Despesas se envolve em `DespesasThemeScope` (`ExpenseManager.tsx:545`). Os cartões de totais passam a renderizar dentro desse tema, então precisam ser conferidos visualmente (cor de "Pago" e "A pagar", largura em 320 a 1440 px).

### 2.4 Quem leva para a Home hoje

| Origem | Referência |
|---|---|
| Menu do grupo, item "Home" | `layouts/group/GroupSidebar.tsx:35` |
| Menu fora do grupo, item "Home" | `layouts/simpleNavItems.ts:19` (`/summary`) |
| Barra superior interna, "Resumo" | `components/Navbar.tsx:23` (`/summary`) |
| Clique numa notificação | `components/NotificationsMenu.tsx:106` |
| Aceitar convite | `components/ReceivedInvitations.tsx:104` |
| Trocar de grupo no seletor | `layouts/GroupShellLayout.tsx:60` |
| Atalho sem grupo (escolhe o grupo mais ativo) | `pages/SummaryEntry.tsx:27`, rota `App.tsx:74` |
| Rota da Home | `App.tsx:55` |

Já existe `ExpensesEntry` (`App.tsx:73`) com a mesma lógica de escolher o grupo mais ativo e abrir a Despesas, então `SummaryEntry` fica redundante.

### 2.5 Texto de ajuda que cita a Home

`MANUAL.md:40`, `:46-47` (com a imagem `03-resumo.jpg`) e `:196` falam da "Home" do grupo; o `MANUAL.pdf` é gerado a partir deles.

## 3. Regras adotadas (pedido dele ou consequência direta)

- **R1.** A Despesas passa a mostrar, **acima dos filtros**, o selo de status do ciclo e os três cartões de totais (Total, Pago, A pagar). *(pedido dele: ver os totais)*
- **R2.** Os totais são os do **ciclo inteiro** (`summary.totals`) e **não mudam com a busca nem com os filtros**. *(já é assim: a API devolve o ciclo, e o filtro é local)*
- **R3.** A lista, os filtros, as ações por despesa, "Fechar mês" / "Reabrir mês", "Nova despesa" e o painel lateral ficam **como estão**. *(pedido dele)*
- **R4.** A Home deixa de existir como tela. Não há API nova nem mudança de contrato.
- **R5.** Pagamentos continua como está.

## 4. Decisões

Todas são **proposta minha**, para ele aprovar ou trocar.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Ocultar os totais | (a) sempre visíveis; (b) botão de ocultar, escolha guardada no navegador; (c) botão sem guardar | **(b)** | Foi a ideia levada ao specify anterior; não exige backend. A chave de `localStorage` fica para o plan. |
| D2 | Links antigos da Home (`/groups/:id/summary` e `/summary`) | (a) 404; (b) redirecionar para `/groups/:id/expenses` e `/expenses` | **(b)** | Notificações e convites já enviados e favoritos continuam funcionando. |
| D3 | Origens da §2.4 (notificação, convite, troca de grupo) | (a) abrir a Despesas direto; (b) continuar apontando para a Home e deixar o redirecionamento resolver | **(a)** | Evita um salto extra e deixa de depender do redirecionamento. |
| D4 | Item "Home" dos menus | (a) remover; (b) renomear para "Despesas" | **(a) nos dois menus** (grupo e fora do grupo): "Despesas" já existe em ambos (`GroupSidebar.tsx:36`, `simpleNavItems.ts:20`) | Sem item duplicado. *(v1.1: a v1.0 propunha renomear fora do grupo, o que duplicaria o item.)* |
| D5 | Barra superior "Resumo" (`Navbar.tsx:23`) | (a) apontar para `/expenses`; (b) remover | **(a)**, com o rótulo "Despesas" | Mantém o atalho. Achado: nenhuma tela fora dos testes importa o `InternalLayout`, que é quem usa o `Navbar`, então ele parece código morto; o plan confirma e, se for, só se acerta o alvo para não deixar link quebrado (a remoção do código morto fica fora desta feature). |
| D6 | Data repetida: o cartão "Total" mostra o intervalo do ciclo (`CycleTotalsCards`), igual ao seletor logo acima | (a) manter; (b) esconder só na Despesas | **(b)** | Evita ler a mesma data duas vezes na mesma tela; no Relatório de Fechamento continua. Decisão técnica do plan. |
| D7 | Texto de ajuda | (a) atualizar `MANUAL.md` e `manual.html` e regenerar o PDF; (b) deixar | **(a)**, em task separada e por último | O manual descreve uma tela que deixa de existir. |

## 5. Fora de escopo desta feature

- **Pagamentos**: continua como está. Se vale juntá-la à Despesas é outra decisão, de outra feature.
- **Pix, comprovante, aceitar ou recusar** na Despesas: não entram. As ações são as que a Despesas já tem.
- **Bloco compartilhado de ciclo** (seletor, aviso, selo e totais) usado também em Pagamentos: opção C do brainstorm, fica para depois.
- **Mudança de backend ou de contrato da API**: nenhuma.
- **Redesenho visual da Despesas** além de acomodar o selo e os cartões.
- **Backlog 139** (Painel e `/me/overview` não enxergam quem paga por quem) e **193** (`gross-debts` sem consumidor no web): seguem abertos.

## 6. Critérios de aceite

1. Em `/groups/:id/expenses` aparecem o selo de status e os cartões Total, Pago e A pagar do ciclo exibido; trocar de ciclo pelas setas atualiza os dois.
2. Buscar ou filtrar a lista **não altera** os totais.
3. O botão de ocultar esconde os cartões, e a escolha sobrevive a recarregar a página (D1).
4. `/groups/:id/summary` e `/summary` abrem a Despesas (D2); notificação, convite e troca de grupo abrem a Despesas (D3).
5. Nenhum dos dois menus (grupo e fora do grupo) tem mais "Home"; o `Navbar` aponta para a Despesas (D4, D5).
6. Nenhuma ação da Despesas se perde: ver, editar, marcar como paga, desfazer, comprovante, excluir, remover fixa, fechar e reabrir mês, nova despesa.
7. O Relatório de Fechamento continua mostrando totais e lista como hoje.
8. Layout conferido em 320, 360, 390, 768 e 1440 px, com o tema da Despesas.
9. `tsc` limpo, suíte do frontend sem regressão nova. O teste instável `MySpending.analytics` já falha na `dev` limpa e não conta.

## 7. Riscos

- **Redirecionamento e histórico:** a troca para `replace` evita que o botão "voltar" caia num redirecionamento em laço; o teste de cada origem da §2.4 cobre isso.
- **Testes de navegação:** 20 arquivos de teste citam a Home, as rotas ou o item de menu (`GroupSummary`, `SummaryEntry`, `CycleDetailPanel`, `NotificationsMenu` e variantes, `ReceivedInvitations`, `GroupShellLayout`, `Sidebar`, `MobileNavDrawer`, `SimpleShellLayout`, `noPrint`, vários de `Payments`); a maioria só ajusta o alvo, e os de `GroupSummary`, `SummaryEntry` e `CycleDetailPanel` são migrados ou removidos.
- **Densidade:** a Despesas já tem cabeçalho, seletor, aviso, filtros e lista; os cartões somam altura no celular. Por isso a opção de ocultar (D1) e a conferência em 320 px.
