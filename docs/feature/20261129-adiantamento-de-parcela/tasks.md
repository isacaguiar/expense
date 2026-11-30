# Tasks — Adiantamento de parcela

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261129

Maior TASK usada antes desta feature: TASK-689 (conferido em `docs/` inteiro). Execução uma task por vez, com parada depois de cada uma. Backend inteiro antes do front.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-690 | Criar a migration, o model e a factory de `ex_quota_prepayments` | backend | plan.md §1 | antes do deploy/migration em produção (aplica no merge em `main`, ADR-008) | Concluída |
| TASK-691 | Implementar `QuotaPrepaymentService` (elegibilidade, estado derivado, envio, decisão, retirada) e `PrepaymentRefused` | backend | plan.md §2 | nenhum | Concluída |
| TASK-692 | Descontar o adiantamento aceito no `CycleSummaryService` (`quotaId` em `entries`, desconto em `compute`, campo `prepaid`) | backend | plan.md §3 | nenhum | Concluída |
| TASK-693 | Descontar `prepaid` no `ClosingBreakdown` | backend | plan.md §3 | nenhum | Concluída |
| TASK-694 | Travar `unpay` e `undoPurchase` com adiantamento bloqueante, e fixar a exclusão com teste | backend | plan.md §4 | nenhum | Concluída |
| TASK-695 | Travar a edição (`update`) e o `stopRecurrence` com adiantamento bloqueante | backend | plan.md §4 | nenhum | Concluída |
| TASK-696 | Criar as rotas de enviar e retirar o adiantamento (`QuotaPrepaymentController`) | backend | plan.md §5 | nenhum | Concluída |
| TASK-697 | Criar as rotas de aceitar e recusar o adiantamento | backend | plan.md §5 | nenhum | Concluída |
| TASK-698 | Decorar `summary`, `close` e `reopen` com `prepayments` e `canPrepay` (`withPrepayments`) | backend | plan.md §5 | nenhum | Concluída |
| TASK-699 | Criar os avisos de sino `prepaymentSubmitted` e `prepaymentDecided` e ligá-los às rotas | backend | plan.md §6 | nenhum | Concluída |
| TASK-700 | Acrescentar `my_share_prepaid` e `prepayment` aos `my_items` do Painel e fixar a reconciliação `owe` × `settlements` | backend | plan.md §8 | nenhum | Concluída |
| TASK-701 | Revisar a segurança das rotas e travas (`security-reviewer`) e corrigir os achados críticos e altos | backend | plan.md §9 | antes do merge (revisão da rota financeira) | Concluída |
| TASK-702 | Criar os tipos e o hook `useQuotaPrepayment` (enviar, aceitar, recusar, retirar) | frontend | plan.md §7 | nenhum | Pendente |
| TASK-703 | Mostrar o selo de estado e a ação "Adiantar minha parte" (Pix + comprovante) na linha de Pagamentos | frontend | plan.md §7 | nenhum | Pendente |
| TASK-704 | Dar ao credor Aceitar e Recusar (com motivo) e ao remetente Retirar na linha de Pagamentos | frontend | plan.md §7 | nenhum | Pendente |
| TASK-705 | Mostrar o adiantamento no Painel (`MyItemsList`) e os dois avisos no `notificationText` | frontend | plan.md §8 | nenhum | Pendente |
| TASK-706 | Fechar os docs: specify v1.1 (P1 e P2 viram regras), `implementation.md` e item de backlog do WhatsApp | doc | plan.md §12 | antes do merge | Pendente |

## Critérios de aceite

- **TASK-690**: a migration sobe e desce em banco de teste; a tabela tem as colunas e o índice único `(quota_id, user_id)` do plan §1; um teste confere a estrutura e que `sent_at` não é reescrito por um `UPDATE` que não o lista (com `explicit_defaults_for_timestamp` ligado e desligado); `QuotaPrepayment::status()` devolve `withdrawn`, `refused`, `accepted` e `pending` na precedência do plan, com um teste por estado; a factory cria uma linha válida; Pint limpo.
- **TASK-691**: testes cobrem cada conferência da §2 com sucesso e recusa (parcela inexistente, não paga, `born_paid`, devedor não participante, devedor = credor, ciclo fechado por data, fechado manual, selado, ciclo com `SettlementConfirmation`, ciclo futuro aceito); `amount` = parte arredondada a 2 casas; reenvio reaproveita a linha, limpa a recusa e apaga o arquivo anterior só depois de gravar o novo; aceitar e recusar só do credor e só de `pending`; retirar só por `sent_by` ou devedor, só de `pending` ou `refused`, nunca de `accepted`; `expired` derivado; `canPayFor` autoriza o envio por outro.
- **TASK-692**: com um adiantamento aceito, `compute` reduz `balances` e o acerto do par exatamente em `amount`, sem mudar `totals` nem o divisor dos demais; par que zera some de `settlements`; líquido que inverte muda de direção; resíduo de centavos cai no `round($net, 2)`; pendente, recusado, retirado e expirado não alteram nada; `expenses[].prepaid` só existe quando há aceito; `entries` expõe `quotaId` (nulo na Fixa projetada); a suíte existente de `CycleSummaryService` segue verde.
- **TASK-693**: `ClosingBreakdown::build` subtrai `prepaid` da fatia do devedor; teste de reconciliação com `settlements` num ciclo com adiantamento; entrada sem `prepaid` e snapshot antigo saem idênticos.
- **TASK-694**: `unpay` e `undoPurchase` devolvem 422 com adiantamento aceito ou pendente de ciclo decidível (incluindo parcela futura, que só o `undoPurchase` alcança) e funcionam com recusado, retirado e expirado; um teste mostra a falha se a trava for removida; `destroy` de despesa com adiantamento segue 422 (teste que fixa a regra).
- **TASK-695**: `update` com `payers`, `user_payer_id`, `total_value`, `date_payment`, `expense_type`, `installments` ou `quotas` devolve 422 quando há adiantamento bloqueante e `description` segue livre; sem adiantamento nada muda; `stopRecurrence` devolve 422 quando o corte derrubaria uma ocorrência com adiantamento bloqueante e passa nos demais casos.
- **TASK-696**: `POST` e `DELETE /expenses/{id}/prepayment` respeitam a ordem 404, 422 de validação, 403 antes de qualquer consulta de parcela e de gravar arquivo, 422 das regras; comprovante obrigatório; ciclo futuro por `cycles_ago` negativo; arquivo apagado se a gravação falha; envio por responsável exige `canPayFor`; teste de ponta a ponta enviar, retirar e reenviar.
- **TASK-697**: `POST .../prepayment/accept` e `.../refuse` só pelo credor (403 para os demais, antes de consultar), 404 sem adiantamento, 422 se já decidido ou ciclo não decidível; recusa guarda motivo e arquivo; reenvio após recusa volta a pendente; aceitar muda o `summary` (acerto reduzido); cadeia enviar → recusar → reenviar → aceitar testada.
- **TASK-698**: `summary`, `close` e `reopen` trazem `prepayments` e `canPrepay` só quando aplicável, com `status` ∈ pending, accepted, refused, withdrawn, expired; `proofUrl`, `note` e `refusalReason` só para credor, devedor e quem enviou (nulos para os demais); uma consulta de adiantamentos por resposta (teste de contagem de queries); nada disso entra em `compute` nem no snapshot.
- **TASK-699**: o envio avisa o credor com `oncePer` (24 h por parcela e participante; reenvio após recusa reinicia), sem avisar quem enviou nem o credor que enviou; a decisão avisa quem enviou e o devedor, menos quem decidiu, sem o motivo no texto; falha do aviso não quebra a ação (`guard`) e não loga SQL.
- **TASK-700**: `my_items` traz `my_share_prepaid` e `prepayment` aditivos e `my_share` líquida do aceito, sem mudar `paid`; teste de reconciliação mostra `owe` e `receive` iguais à soma de `settlements` num ciclo com adiantamento; `/api/me/overview` não perde nenhum campo existente.
- **TASK-701**: o agent `security-reviewer` roda sobre as rotas, o controller e as travas; nenhum achado crítico ou alto em aberto (os corrigidos têm teste); o relatório vai para `implementation.md`; a decisão sobre os médios é dele.
- **TASK-702**: os tipos espelham o contrato do plan §5; o hook faz as quatro chamadas com `FormData` no envio, uma ação por vez (`busy`), mensagem do servidor em `error` e textos por 403 e 404; testes do hook cobrem sucesso, 422, 403, 404 e dois cliques simultâneos.
- **TASK-703**: a linha mostra "Adiantar minha parte" só quando `canPrepay` (inclusive em ciclo futuro) e o selo do estado sem alterar o "Paga" do credor; o fluxo abre o Pix com o valor da parte e, depois, o comprovante obrigatório; testes cobrem cada estado do selo e o envio.
- **TASK-704**: o credor vê Aceitar e Recusar (com `RefuseReasonDialog`) só em `pending`; quem enviou vê Retirar em `pending` e `refused`; o `accepted` não oferece retirada; a lista recarrega depois de cada ação; testes por papel e estado.
- **TASK-705**: o Painel mostra o selo do adiantamento do próprio usuário em `MyItemsList`; `notificationText` renderiza os dois avisos novos; os testes existentes de Painel e notificações seguem verdes.
- **TASK-706**: o specify v1.1 registra P1 e P2 como regras e os desvios P5 e P6 de D11; `implementation.md` tem uma linha por task com comando e resultado reais; o backlog do WhatsApp existe em `docs/backlog/` com linha no README; o item 075 está atualizado conforme o fechamento do skill; suítes cheias (PHPUnit, Pint, `tsc`, Vitest) e `pr-readiness-checker` verdes antes do PR.
