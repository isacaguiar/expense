# Tasks — Home e Despesas numa página só

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261218

**Status: aprovado por ele em 2026-12-18; TASK-907 a 920 concluídas (a 920 depois da validação local aprovada por ele em 2026-12-18); PR #510 mergeado por ele em `dev` em 2026-12-19 (`e1da1b1936`, CI verde); feature arquivada (ADR-009).** Estas tasks assumem o `specify.md` v1.1 e o `plan.md` v1.0, ambos aprovados por ele em 2026-12-18.

Escopo: só `frontend/` e documentação. Nenhuma task toca `backend/`, migration, contrato da API ou `00-constitution.md`.

**Numeração.** TASK-907 em diante: a última usada na `origin/dev` é a TASK-906 (feature `exclusao-de-conta`); conferi que nenhum outro worktree usa número maior.

**Ordem (plan §9).** Base (907, 908), a entrega que ele pediu (909 a 911), portas de entrada (912 a 915), limpeza (916, 917), docs (918, 919) e o fechamento (920). **Desvio do plan §9:** o plan põe o manual (D7) por último, depois do fechamento; aqui o manual vem **antes** do fechamento para entrar no PR único e ser coberto pela conferência final. Continua cortável: se ele pedir para pular o manual, a TASK-919 sai e nada mais muda.

**Regras de execução.**
- **Parar após cada task e perguntar ao usuário se segue** (último parágrafo da mensagem de fechamento da task).
- Cada task é teste primeiro: teste que falha pelo motivo certo (**RED executado**), implementação, teste verde, **mutação ("dentes")** para provar que o teste pega a regressão, commit local, linha em `implementation.md` e status "Concluída" aqui.
- Commits só na branch `feature/20261218-home-e-despesas-numa-pagina`; **nada é empurrado e nenhum PR é aberto sem aprovação dele**; um PR único contra `dev` no fim, e o merge é dele.
- Ambiente: o worktree não tem `frontend/node_modules`; criar uma junção para o do checkout principal (git-ignorado) e removê-la com `Remove-Item` no fim, nunca `rm -rf`. Por task: `npx vitest related <arquivos>` e `npx tsc --noEmit`; a suíte cheia só na TASK-920 (`--maxWorkers=1`).
- Arquivos `.tsx` e `.ts` em LF; docs em CRLF.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-907 | Criar o hook `usePersistedFlag` (preferência guardada no navegador, tolerante a armazenamento bloqueado) | frontend | plan.md §2 | nenhum | Concluída |
| TASK-908 | Adicionar a prop `showCycleRange` ao `CycleTotalsCards` (padrão `true`) | frontend | plan.md §1 | nenhum | Concluída |
| TASK-909 | Mostrar o selo de status do ciclo na Despesas | frontend | plan.md §1 | nenhum | Concluída |
| TASK-910 | Mostrar na Despesas os cartões de totais do ciclo, sem a data repetida | frontend | plan.md §1 | nenhum | Concluída |
| TASK-911 | Criar o botão "Ocultar totais" / "Mostrar totais" na Despesas, com a escolha guardada | frontend | plan.md §2 | nenhum | Concluída |
| TASK-912 | Apontar a notificação, o convite aceito e a troca de grupo para a Despesas | frontend | plan.md §4 | nenhum | Concluída |
| TASK-913 | Tirar o item "Home" do menu do grupo e do menu fora do grupo | frontend | plan.md §4 | nenhum | Concluída |
| TASK-914 | Apontar o link "Resumo" do `Navbar` para a Despesas | frontend | plan.md §4 | nenhum | Concluída |
| TASK-915 | Redirecionar `/groups/:id/summary` e `/summary` para a Despesas | frontend | plan.md §3 | nenhum | Concluída |
| TASK-916 | Remover `GroupSummary`, `SummaryEntry` e `CycleDetailPanel`, migrando os testes que ainda valem | frontend | plan.md §3, §6 | nenhum | Concluída |
| TASK-917 | Reescrever os comentários que citam os arquivos removidos | frontend | plan.md §5 | nenhum | Concluída |
| TASK-918 | Atualizar o baseline em `docs/sdd/01-specify.md` | doc | plan.md §8 | nenhum | Concluída |
| TASK-919 | Atualizar o manual (`MANUAL.md`, `manual.html`) e regenerar o `MANUAL.pdf` | doc | plan.md §8 | nenhum (cortável a pedido dele) | Concluída |
| TASK-920 | Fechar a feature: suítes cheias, `pr-readiness-checker`, validação local dele e PR único | frontend | plan.md §7 | antes do merge (validação local dele; o merge é dele) | Concluída |

## Critérios de aceite

- **TASK-907**: `usePersistedFlag.test.tsx` cobre: devolve o valor inicial quando a chave não existe; lê `'1'` do `localStorage` na montagem; grava ao alternar e a leitura seguinte devolve o gravado; **não lança** quando `localStorage.getItem` ou `setItem` lançam (cai no valor em memória). RED executado (módulo inexistente). Mutação: não gravar, e ler sem `try/catch`, cada uma derruba pelo menos um teste. `tsc` limpo.
- **TASK-908**: com `showCycleRange={false}` o cartão "Total" **não** mostra o intervalo de datas; sem a prop (e com `true`) mostra, como hoje. `CycleTotalsCards.test.tsx` cobre os dois casos e o `ClosingReportPanel.test.tsx` segue verde sem mudança. Mutação: ignorar a prop derruba o teste novo.
- **TASK-909**: em `/groups/:id/expenses`, depois do aviso de ciclo e antes dos filtros, aparece o selo de `cycleStatusChip[status]` do ciclo exibido (`open`, `closed_manually` e `closed` com os rótulos de hoje), centralizado; trocar de ciclo pelas setas atualiza o selo; durante o carregamento e no erro **não** aparece. Teste novo em `ExpenseManager.test.tsx` para os três status e para carregando/erro. Mutação: trocar o status lido derruba o teste.
- **TASK-910**: a Despesas mostra os cartões Total, Pago e A pagar de `summary.totals` (valores e "% do total"), **sem** o intervalo de datas (`showCycleRange={false}`); trocar de ciclo atualiza os valores; **buscar e aplicar cada filtro (credor, devedores, tipo, status) não altera nenhum dos três valores** (R2). Testes novos em `ExpenseManager.test.tsx`. Mutação: calcular os totais sobre `filteredExpenses` derruba o teste de R2.
- **TASK-911**: ao lado do selo há um botão "Ocultar totais" (com `aria-expanded="true"` e `aria-controls` do bloco); ao clicar, os cartões somem, o texto vira "Mostrar totais" (`aria-expanded="false"`) e o selo continua; recarregar/remontar a tela mantém a escolha (chave `expense.despesas.totalsHidden`); `localStorage` que lança não quebra a tela (totais visíveis). Testes novos. Mutação: não ler a preferência na montagem e não gravar derrubam testes diferentes.
- **TASK-912**: clicar numa notificação de grupo chama `navigate('/groups/<id>/expenses')`; aceitar um convite navega para `/groups/<id>/expenses`; trocar de grupo no seletor do `GroupShellLayout` navega para `/groups/<novoId>/expenses` (mantendo o comportamento atual nos casos que hoje não navegam, como a notificação sem grupo). Asserções atualizadas em `NotificationsMenu.test.tsx`, `NotificationsMenu.acceptance.test.tsx`, `NotificationsMenu.complement.test.tsx`, `ReceivedInvitations.test.tsx` e `GroupShellLayout.test.tsx`. Mutação: voltar um dos três alvos para `/summary` derruba o teste correspondente.
- **TASK-913**: o menu do grupo (`GroupSidebar`, na barra lateral e na gaveta do celular) e o menu fora do grupo (`simpleNavItems`) **não têm** o item "Home"; "Despesas" continua em ambos, e a ordem dos demais itens não muda. `GroupShellLayout.test.tsx` (link "Home" some, "Despesas" fica) e `SimpleShellLayout.test.tsx:59` atualizados. **Antes de editar**, descobrir de onde vem o heading "Home" que o `GroupShellLayout.test.tsx:238` procura (plan §4) e registrar o achado em `implementation.md`. Mutação: reintroduzir o item derruba o teste.
- **TASK-914**: o `Navbar` aponta "Despesas" para `/expenses` (rótulo e alvo); `Navbar.test.tsx`, se existir, atualizado; se o `Navbar` for confirmado como código morto (nenhum import fora de testes), registrar em `implementation.md` e abrir item de backlog para removê-lo, **sem remover** nesta feature.
- **TASK-915**: `/groups/7/summary` abre `/groups/7/expenses` e `/summary` abre `/expenses`, ambos com `replace` (o "voltar" não cai no redirecionamento). Testes novos para `SummaryRedirect` (substitui o id; `replace`) e para a rota `/summary`. Mutação: sem `replace`, e id fixo, derrubam testes diferentes.
- **TASK-916**: `GroupSummary.tsx`, `SummaryEntry.tsx`, `CycleDetailPanel.tsx` e os três testes não existem mais; `grep` por `GroupSummary`, `SummaryEntry` e `CycleDetailPanel` em `frontend/src` só acha comentários da TASK-917 e nenhum `import`. **Antes de apagar**, mapear cada um dos 27 casos (16 + 4 + 7) para o teste que já o cobre (`CycleExpenseList.test.tsx`, `ExpenseManager.test.tsx`, os novos de 909 a 911 e 915) ou migrá-lo; a tabela do mapeamento vai em `implementation.md`. `CycleExpenseList` e `CycleTotalsCards` seguem usados pelo `ClosingReportPanel` (testes dele verdes). `tsc` limpo.
- **TASK-917**: `grep` por `GroupSummary` e `CycleDetailPanel` em `frontend/src` (fora do histórico do git) retorna 0 ocorrências; só comentários mudam (diff sem alteração de lógica); `tsc` e os testes dos arquivos tocados verdes.
- **TASK-918**: `docs/sdd/01-specify.md` descreve a tela única de Despesas com os totais do ciclo e que a Home deixou de existir, com um ponteiro para `docs/feature/20261218-home-e-despesas-numa-pagina/`; o diff de `00-constitution.md` é vazio.
- **TASK-919**: `MANUAL.md` (`:40`, `:46-47`, `:196`) e `docs/manual/manual.html` não chamam mais de "Home" uma tela que não existe e descrevem os totais na Despesas; `MANUAL.pdf` regenerado com `docs/manual/gerar-pdf.ps1`. A imagem `03-resumo.jpg` mostra a Home: se uma captura nova da Despesas não puder ser gerada, a imagem é retirada do texto e a pendência fica registrada, **sem inventar imagem**. O texto do PDF não é conferível aqui (sem `pdftotext`): registrar isso.
- **TASK-920**: `npx tsc --noEmit` limpo; suíte cheia do frontend sem regressão (só o `MySpending.analytics.test.tsx` pré-existente pode falhar, e deve ser comprovado igual na `dev` limpa); `git diff origin/dev --stat` sem nenhum arquivo em `backend/` e com `00-constitution.md` intocada; `pr-readiness-checker` sem bloqueador (numeração de tasks sem colisão, rastreabilidade, sem segredo); **validação local dele no Chrome** com a stack isolada: cartões no tema da Despesas, ocultar e recarregar, buscar e filtrar sem os totais mudarem, as 6 origens da §4 do plan, redirecionamentos antigos, 320, 360, 390, 768 e 1440 px. Só depois do aval dele: desmontar o ambiente, mover o item de backlog que couber, e o PR único contra `dev` (push com refspec explícito; merge dele).
