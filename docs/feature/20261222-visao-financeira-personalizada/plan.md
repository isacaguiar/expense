# Plan — Visão financeira personalizada

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.1 · Criado em: 20261222

**Resumo.** Feature **só de frontend**, sem rota, campo, migration nem cálculo novo (Constitution §4.1 não é tocada). Recorta no cliente dados que o backend já devolve (`summary.balances`, `summary.settlements`, `GET /members` com `responsibles`). Decisões D4 a D8 do specify aprovadas como recomendadas em 2026-12-22.

---

## 1. Quem é o "meu conjunto" (specify R1, R3, R9, §2.3, §2.4)

- Função pura nova `frontend/src/utils/personalScope.ts`: `buildPersonalScope(members, viewerId)` devolve `{ ids: number[], payingForIds: number[] }`. `payingForIds` = membros cuja lista `responsibles` contém `viewerId`; `ids` = `viewerId` + `payingForIds`, sem repetição (`Set`), o que cobre R3. Sem `viewerId`, escopo vazio (a tela cai na Visão do grupo, §3).
- **Por que no cliente e não no backend:** o vínculo e os valores já estão no cliente e a API não muda (R8). Um endpoint "minha visão" duplicaria a regra de pertencimento, que já mora em `GroupMemberController::index` + `orderSettlementsForViewer`, e o specify exclui contrato novo. A alternativa (campo `mine` por acerto no `summary`) é mais robusta contra ciclo selado, mas muda o contrato e o snapshot; fica como evolução se o RK3 incomodar.
- O vínculo vem de `GET /api/groups/{id}/members`. `ExpenseManager` não o lê hoje; `Payments.tsx:57-69` já o faz. Extrair essa leitura para um hook compartilhado (`useGroupMembers`) em vez de copiar, e refazer `Payments` sobre ele só se o teste atual continuar verde sem edição; senão deixar `Payments` como está e o hook novo só para a Despesas.

## 2. Recorte de saldos e acertos (R2, R4, R10)

- No mesmo arquivo: `filterBalancesToScope(balances, scope)` e `filterSettlementsToScope(settlements, scope, viewerId)`. Regra do acerto (R2): fica se `from_user_id ∈ scope.ids` **ou** `to_user_id === viewerId`. Entram só filtros e `Array.filter`; nenhuma função recalcula nada.
- `pendingTotalCents(settlements, scope)`: soma, **em centavos inteiros** (`Math.round(amount * 100)`, o cuidado de `utils/cycleOrdering.ts`), dos acertos com `from_user_id ∈ scope.ids` e ainda **não quitados**. "Não quitado" reaproveita o predicado que `SettlementList`/`PayableSettlementList` já usam para escolher entre "Pagou a você" e "Deve pagar a você" (extrair para `utils/settlementStatus.ts` se hoje estiver embutido no JSX). Acerto `awaiting_acceptance` (enviado por quem paga por outro, ainda sem aceite do credor) **continua pendente** até o aceite, para casar com o que o backend considera (`summaryIsFullySettled`); conferir no teste da TASK-983.
- `pendingByPerson(settlements, scope)` devolve `{ userId, cents }[]` para o detalhe (R5); o total é a soma dessa lista, **a mesma função**, o que garante R10 por construção.
- Ordem das linhas do detalhe: o usuário primeiro, depois quem ele paga, por nome (`localeCompare('pt-BR')`, como `cycleOrdering.ts`).

## 3. Seletor de visão e carregamento (R12, RK4, D4, D6)

- `SummarySidePanel` ganha a prop `scope` (`PersonalScope | null`) e o estado `view: 'mine' | 'group'`. Com `scope === null` (vínculo ainda não carregou, ou sem usuário), o seletor fica desabilitado e vale `'group'`, nunca uma Minha visão incompleta (CA-10).
- Padrão `'mine'` quando há `scope` e nenhuma preferência salva (D4). A escolha é lida/gravada em `localStorage` na chave `expense.summaryView.<groupId>` (D6); valor inválido ou `localStorage` indisponível cai no padrão, sem erro. O padrão do projeto já usa `localStorage` para sessão e totais ocultos (`ExpenseManager` tem `totalsHidden`); reaproveitar o mesmo estilo de hook, sem biblioteca nova.
- Seletor: `ToggleButtonGroup` do MUI com dois botões ("Minha visão", "Visão do grupo"), `aria-label` no grupo e `aria-pressed` nos botões, o estado dito em texto (não só cor, CA-14). Em 375 px, `fullWidth` e uma linha.

## 4. "Meu total a pagar" e detalhe (R4, R5, R6, CA-2, CA-13)

- Novo componente `MyPayableCard` no topo da Minha visão, dentro de `SummarySidePanel`: valor em `warning.main` (cor semântica já usada no "A pagar" de `CycleTotalsCards`), legenda "Inclui quem paga por você" só quando `scope.payingForIds.length > 0`, e botão "Detalhar" (`aria-expanded`, `aria-controls`) que abre um `Collapse` (detalhamento progressivo, sem modal) com uma linha por pessoa: `UserAvatar`, nome, "Você" ou "Paga por você" e o valor. Escolha de `Collapse` em vez de `Dialog`/`Popover`: no painel estreito de 4/12 colunas não cria camada nova, e o resto do painel já é inline.
- Linhas com valor zero **aparecem** (o usuário vê que a pessoa não deve nada), menos quem não é do conjunto.
- Os três cartões de `CycleTotalsCards` não são tocados, salvo o rótulo "Total de despesas do grupo" (D5, R6). O rótulo vale também no Relatório de Fechamento, que usa o mesmo componente; checar os testes que procuram o texto antigo ("Total de despesas") e atualizá-los na mesma task.

## 5. Atalho na lista (D7, opcional)

- Ao tocar no valor de "Meu total a pagar", chamar em `useExpenseFilters` os setters que já existem: `setDebtorKeys(scope.ids.map(String))` (confirmar o formato da `key` em `utils/expenseFilters.ts:35-56`) e `setStatusFilter('pending')`. Nenhum filtro novo. Um chip "Filtro do meu total — desfazer" restaura `[]` e `'all'`. R7 vale: os totais e o painel não reagem.
- É a única task que mexe na lista; fica separada e pode ser cortada sem afetar o resto.

## 5.1 Pagamentos (specify §3.4, v1.1)

- **Hook e seletor compartilhados.** Na TASK-991, em vez de pôr o estado só dentro de `SummarySidePanel`, extrair `hooks/usePersonalView(groupId, scope)` (devolve `view`, `setView`, `isAvailable`, lendo e gravando `localStorage` na chave `expense.summaryView.<groupId>`) e o componente `PersonalViewToggle`. As duas telas os usam; é o que torna a preferência uma só por grupo (R16).
- **Recorte.** `PaymentSettlementsPanel` recebe `scope` e `view` por prop e aplica `filterSettlementsToScope` **antes** de `splitSettlementsByConfirmation`, para as contagens (R14) e a repartição saírem do mesmo conjunto. Em `Payments.tsx` o `scope` sai de `buildPersonalScope(members, currentUserId)`; `payForUserIds` (já calculado ali, `:116-123`) continua alimentando a ordem e os botões, sem mudança.
- **Sem `scope`** (vínculo ainda não carregou): Visão do grupo e seletor desabilitado, como na Despesas (CA-10).
- **Não tocar:** `PayableSettlementList` (ações, Pix, comprovante), `ExpenseFilterBar` e a lista de despesas.
- **Testes:** `PaymentSettlementsPanel.test.tsx` novo caso por CA-15 a CA-18; os testes atuais do painel (`.test`, `.responsible`, `.decision`, `.rowLayout`) passam **sem edição**, porque sem `scope` o comportamento é o de hoje.

## 6. Testes (specify §6)

- **Unidade** (`personalScope.test.ts`): usuário sem vínculos (CA-1); dois que o indicam, 210/90/50 = 350 (CA-2); acerto de terceiro excluído (CA-3); a receber mantido (CA-7); membro com dois responsáveis uma vez só (CA-8); centavos (R$ 0,10 + R$ 0,20 = 0,30 sem erro de ponto flutuante); `awaiting_acceptance` pendente; grupo vazio (CA-12).
- **Componente** (`SummarySidePanel.test.tsx`, `MyPayableCard.test.tsx`): padrão Minha visão, seletor, persistência (CA-9), fallback sem vínculo (CA-10), detalhe expandido e `aria-*`, mudança de acerto quitado (CA-11).
- **Página** (`ExpenseManager.test.tsx`): totais iguais nas duas visões (CA-5); busca e filtro não mexem no painel (CA-6).
- **Regressão:** `Payments`, `PayableSettlementList`, `ClosingReportPanel` e `CycleTotalsCards` seguem verdes; só o texto do D5 muda nos testes que o citam.
- **E2E/manual:** validação local pelo usuário em 375 px e desktop, com um grupo de três pessoas e um vínculo (rodar no `validacao-local-stack-isolada`); sem Playwright novo, porque o projeto não tem E2E automatizado.

## 7. Documentação

- Atualizar o manual do usuário e a seção da tela de Despesas se existirem (conferir `docs/` e `frontend/public/manual`); nota em `01-specify.md` só se a regra de visão ficar baseline (decisão do usuário no fechamento).
- Nenhum ADR: não há mudança de stack nem de arquitetura.

## 8. Riscos tratados

- RK2 (R$ 0,01): o total é a soma dos `amount` dos acertos que o backend já arredondou, e a lista do detalhe é a mesma soma (§2). Nunca somar `balances`.
- RK3 (vínculo de hoje em ciclo selado): documentado no specify; a tela de ciclo selado não ganha aviso (decisão do usuário só se pedir).
- Colisão de numeração de TASK com a feature de quitação antecipada (`TASK-977` a `982` ainda em outra branch): as tasks daqui usam a faixa `TASK-990` a `995`; conferir antes do merge com `git grep "TASK-99"` em `origin/dev`.

## 9. Ordem de execução

`TASK-990` (funções puras) → `TASK-991` (hook, seletor e carregamento, na Despesas) → `TASK-992` (total e detalhe) → `TASK-993` (rótulo do grupo, independente) → `TASK-994` (atalho, opcional, depende de 991) → `TASK-996` (recorte do painel de Pagamentos, depende de 990) → `TASK-997` (seletor e vínculo em Pagamentos, depende de 991 e 996) → `TASK-995` (fechamento, por último). Não há dependência de backend nem de migration; o critério de ordem é construir de dentro para fora (lógica pura antes da interface).
