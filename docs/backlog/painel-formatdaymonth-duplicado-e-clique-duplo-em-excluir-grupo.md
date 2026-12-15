# Painel unificado: `formatDayMonth` duplicado e clique duplo em "Excluir grupo"

ID: 194
Origem: docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/implementation.md (TASK-823, TASK-829 e TASK-836); `frontend/src/components/PendingCyclesList.tsx:15`, `frontend/src/components/CycleClosingAlert.tsx:17`, `frontend/src/pages/MyPanel.tsx:74`, `frontend/src/components/DeleteGroupDialog.tsx:46`
Criado em: 2026-12-14
Prioridade: BAIXA
Status: Aberto

## Descrição
Dois acabamentos pequenos que a feature do Painel unificado achou e não fez, por não bloquearem nenhuma task dela. São independentes e podem virar duas tasks de uma só vez ou uma só.

**1. `formatDayMonth` ("05/12") existe em três lugares.** A TASK-823 passou a função para `frontend/src/utils/dates.ts` (exportada) e o `GroupCard` a usa de lá. Duas telas fora do escopo da feature seguem com cópia local:

- `PendingCyclesList.tsx:15`: idêntica à de `utils/dates.ts` (reordena a string, sem `Date`).
- `CycleClosingAlert.tsx:17`: o mesmo resultado, mas calculado por `parseLocalDate(...).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })`.

Correção provável: apagar as duas cópias e importar de `../utils/dates`, sem mexer nos testes existentes. É a mesma família do item 109 (cópias de `formatDate` que podem usar `formatShortDate`), com outro formato de data.

**2. Clique duplo em "Excluir" no diálogo de excluir grupo manda dois `DELETE`.** `DeleteGroupDialog.tsx:46` chama `onConfirm` a cada clique, e `MyPanel.tsx:74` (`handleConfirmDelete`) não tem trava de "já enviando". Um teste descartável da TASK-829 mostrou 2 chamadas a `axios.delete`. Em produção, a 2ª resposta tende a ser um `404` (o grupo já foi excluído) e cair no `catch`, que mostra o alerta "Falha ao excluir grupo." logo depois do sucesso; isso não foi reproduzido contra o backend, só inferido. O `Dashboard` antigo tinha o mesmo comportamento, então a feature manteve a paridade em vez de mudar o fluxo.

Correção provável: um estado `deleting` (ou uma `ref`, como em `useSettlementComplement`) que ignora o 2º clique e desabilita o botão enquanto o `DELETE` está em voo, com um teste de clique duplo que falha sem a trava.

**Anotação menor:** `frontend/src/layouts/Sidebar.test.tsx` (`:15`, `:47`, `:51`, `:53`) usa `/dashboard` como destino de exemplo do link "Grupos". O teste só prova o item ativo do `Sidebar` e não depende de a rota existir, mas a rota hoje só redireciona para `/painel`. Trocar o exemplo por `/painel` é de um minuto e pode ir junto de qualquer das duas correções.

## Por que importa
O item 1 é só manutenção: se o formato "DD/MM" mudar, há três lugares para lembrar. O item 2 é um defeito visível, mas raro e de baixo dano: o grupo é excluído de qualquer jeito, e o usuário só vê um alerta de falha enganoso depois de um clique duplo.

Dead code de navegação (`Navbar.tsx` e `InternalLayout.tsx`) não entra aqui: já é do item 089.

Tipo sugerido: frontend
