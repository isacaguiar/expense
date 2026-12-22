# Tasks — Quitação antecipada de despesa parcelada

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261222

Maior TASK usada antes desta feature: TASK-966 (a feature `20261218-evolucao-landing-page`, ainda não rastreada; `origin/dev` e as demais branches remotas chegam só a TASK-945; sem PR aberto). Execução uma task por vez, com parada depois de cada uma. Backend inteiro antes do front.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-967 | Criar a migration de `batch_id` em `ex_quota_prepayments`, ajustar o model e a factory (`inBatch`) e gravar `batch_id = null` em `QuotaPrepaymentService::submit` | backend | plan.md §1 | antes do deploy/migration em produção (aplica no merge em `main`, ADR-008) | Concluída |
| TASK-968 | Tornar `cycleBlock` público e implementar `QuotaPayoffService::payableQuotas` e `quote` (elegibilidade D1-A, exclusões e total) | backend | plan.md §2 | nenhum | Concluída |
| TASK-969 | Implementar `QuotaPayoffService::submit` (lote atômico, mesmo `batch_id` e comprovante) | backend | plan.md §3 | nenhum | Concluída |
| TASK-970 | Implementar `QuotaPayoffService::accept` e `refuse` (um aceite para o lote, D6-B) | backend | plan.md §3 | nenhum | Concluída |
| TASK-971 | Implementar `QuotaPayoffService::withdraw` e fazer as rotas de linha da 075 recusarem linha de lote | backend | plan.md §3 | nenhum | Concluída |
| TASK-972 | Criar `QuotaPayoffController` e as rotas `GET/POST/DELETE /expenses/{id}/payoff` e `payoff/accept|refuse` | backend | plan.md §4 | nenhum | Concluída |
| TASK-973 | Acrescentar `batchId` em `prepayments` e `canPayoff` em `decorate` (`summary`, `close`, `reopen`) | backend | plan.md §4 | nenhum | Concluída |
| TASK-974 | Criar os avisos `payoffSubmitted` e `payoffDecided` e ligá-los às rotas | backend | plan.md §5 | nenhum | Concluída |
| TASK-975 | Fixar com testes a reconciliação do acerto, `ClosingBreakdown` e Painel com quitação em parcela não paga, e o `pay()` do credor sem duplicar o desconto | backend | plan.md §3 | nenhum | Concluída |
| TASK-976 | Revisar a segurança das rotas e travas (`security-reviewer`) e corrigir os achados críticos e altos | backend | plan.md §7 | antes do merge (revisão da rota financeira) | Concluída: relatório aprovado por ele em 2026-12-22; 4 BAIXOS aceitos sem ação |
| TASK-977 | Criar os tipos (`batchId`, cotação, `PayoffAction`) e o hook `useQuotaPayoff` | frontend | plan.md §6 | nenhum | Concluída |
| TASK-978 | Mostrar "Quitar despesa" com o diálogo de cotação (total, incluídas e excluídas) e o fluxo Pix + comprovante | frontend | plan.md §6 | nenhum | Concluída |
| TASK-979 | Agrupar as linhas de lote em um bloco no `PrepaymentBadges` (aceitar, recusar, retirar o lote) e esconder as ações de linha | frontend | plan.md §6 | nenhum | Concluída |
| TASK-980 | Texto dos avisos em `notificationText.ts` e conferência do Painel com linha de lote | frontend | plan.md §5 e §6 | nenhum | Concluída |
| TASK-981 | Atualizar a documentação (`01-specify` e contexto backend/frontend) e fechar o item BL-076 | doc | plan.md §8 | nenhum | Docs concluídos; fechamento da issue depende do OK dele |
| TASK-982 | Escopar `withdraw` e `decide` ao lote mais recente do devedor (MÉDIO-1 da revisão de segurança da TASK-976) | backend | plan.md §3 e §7 | nenhum | Concluída |

## Critérios de aceite

- **TASK-967**: `migrate:fresh --env=testing` roda a migration sem erro e `down` a desfaz; o model aceita `batch_id`; `submit` grava `batch_id` nulo ao reaproveitar uma linha de lote (teste); suíte de `QuotaPrepayment*` verde.
- **TASK-968**: teste cobre: Parcelada com 6 parcelas e ciclo vigente na 3ª devolve da 3ª em diante; parcela `born_paid`, de ciclo fechado ou com `SettlementConfirmation` fica fora; parcela com adiantamento aceito ou pendente do devedor sai com motivo `already_prepaid`; recusada ou retirada reentra; credor, não participante e despesa não Parcelada dão 422; sem parcelas, 422; o total é a soma das partes arredondadas por parcela (caso de dízima).
- **TASK-969**: teste: o envio cria uma linha por parcela com o mesmo `batch_id`, `proof_path` e `sent_by`; falha numa parcela não grava nenhuma; 403 de quem não paga pelo devedor antes de consultar parcela; reenvio reaproveita linha recusada.
- **TASK-970**: teste: aceite grava `accepted_at` em todas as linhas decidíveis e `compute` desconta cada parcela; ciclo que fechou antes do aceite deixa só aquela linha expirada; nenhuma decidível dá 422; só o credor (403); a recusa devolve as parcelas ao acerto e permite reenviar.
- **TASK-971**: teste: retirar marca as linhas não aceitas e apaga o arquivo só se nenhuma linha viva o usa; aceito não se retira; `prepayment/accept|refuse` e `DELETE prepayment` em linha de lote respondem 422.
- **TASK-972**: testes de feature das cinco rotas na ordem 404, 422 de validação, 403, 422 de regra, 404 sem lote; arquivo apagado quando a regra recusa depois do upload; rotas dentro de `jwt.auth`.
- **TASK-973**: teste: `prepayments[].batchId` presente só em linha de lote; `canPayoff` só para quem pode quitar (Parcelada, devedor ou quem paga por ele, sem lote pendente ou aceito) e nunca para o credor; `summary` sem quitação sai idêntico ao de hoje (snapshot).
- **TASK-974**: teste: um aviso ao credor por lote (janela de 24 h), aviso de decisão a quem enviou e ao devedor sem o motivo, ninguém avisa a si mesmo, falha do `Notifier` não derruba a rota e não loga SQL.
- **TASK-975**: testes de reconciliação: `settlements` e `ClosingBreakdown` batem com a quitação aceita em parcelas não pagas; `owe` do Painel acompanha; `pay()` do credor numa parcela com quitação aceita não muda o acerto.
- **TASK-976**: relatório do `security-reviewer` com zero crítico e alto (ou corrigidos) e aprovação humana da revisão antes do merge.
- **TASK-977**: `vitest` do hook (enviar, aceitar, recusar, retirar, cotação, uma ação por vez, mensagens de 403 e 404) e `tsc --noEmit` sem erro.
- **TASK-978**: teste de tela: o botão só aparece com `canPayoff`; o diálogo mostra total, parcelas incluídas e excluídas com motivo; confirmar abre o Pix com o total e o envio do comprovante chama a rota.
- **TASK-979**: teste de tela: linhas com o mesmo `batchId` viram um bloco com um conjunto de ações; linha de lote não mostra botões de linha; linha avulsa segue como na 075.
- **TASK-980**: teste de `notificationText` para os dois avisos; Painel mostra o estado da linha de lote.
- **TASK-981**: docs atualizados, `implementation.md` com uma linha por task, e a issue #406 comentada e fechada só com o OK dele.
- **TASK-982**: teste: quem enviou um lote antigo (linhas sobrando em parcela que já não entra) não retira o lote novo de outro remetente (403); retirar e decidir agem só nas linhas do lote mais recente e deixam as do antigo como estão.
