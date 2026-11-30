# Specify — Adiantamento de parcela

> Feature: o devedor paga, antes do fechamento do ciclo, a parte dele numa parcela que o credor já registrou como paga, e o acerto do ciclo da parcela passa a descontá-la. Origem: pergunta de um usuário ("posso antecipar uma parcela?") e o item 075 do backlog (`docs/backlog/concluidos/pagamento-individual-por-despesa.md`), promovido por ele em 2026-11-29 **com a D6 aceitando ciclo futuro**; o item 076 (quitar várias parcelas de uma vez) fica de fora.

Versão: 1.1 · Criado em: 20261129 · v1.1 em 20261130 (regras R13 a R16 vindas do plan; desvios de D11)

---

## 1. Problema

Hoje o devedor só acerta o que deve **depois que o ciclo fecha**: o comprovante do acerto (`SettlementConfirmation`) é um carimbo sobre o **líquido do par naquele ciclo**, e `confirmSettlement` recusa ciclo aberto. Quem quer quitar logo a parte dele numa parcela, inclusive de um ciclo que ainda vai chegar, não tem como: o app só aceita o pagamento no fim e cobra de novo o que foi pago por fora.

A pergunta que originou o pedido: um usuário quis **antecipar uma parcela**. Parcela é o pagamento da despesa referente a **um ciclo** (o do vencimento), então antecipar é pagar agora a parte que só será cobrada no fechamento daquele ciclo.

Duas coisas tornam isso não trivial, e por isso a feature precisa de um registro novo e não de um ajuste na confirmação do acerto:

- o acerto é **um carimbo por par e ciclo** (índice único), sem noção de valor parcial;
- a parcela pertence ao **ciclo do próprio vencimento**, que pode ser diferente do ciclo de hoje.

## 2. Achados confirmados (código lido em 2026-11-29)

### 2.1 A confirmação do acerto é um carimbo único por par e ciclo, sem valor parcial

`ex_settlement_confirmations` tem o índice único `settlement_confirmation_unique (group_id, cycle_start, from_user_id, to_user_id)` (`2026_08_25_220000_create_ex_settlement_confirmations_table.php:35`). `SettlementConfirmationService::submitProof` grava com `updateOrCreate` na chave do par: um segundo envio **substitui** o primeiro (o anterior vai ao histórico como "substituído"), não soma. A coluna `amount` é gravada (o líquido na hora) e **nunca é comparada**: `CycleSummaryService::summaryIsFullySettled` considera o par quitado se existe um comprovante que vale (`scopeCountsForSettlement`). Um pagamento parcial, como o modelo está, selaria o ciclo cedo demais ou seria ignorado.

### 2.2 O acerto só existe com o ciclo fechado

`ExpenseController::confirmSettlement` (`ExpenseController.php:1761`) devolve 422 "O acerto só pode ser confirmado depois que a competência é fechada" e rejeita ciclo já encerrado (selado). Fechado é por data (`status = closed`, depois da carência) ou por fechamento manual ainda vigente.

### 2.3 O cálculo não conhece pagamento

`CycleSummaryService::compute` (`CycleSummaryService.php:161`) monta `$owed[credor][devedor]` somando, por despesa, `valor ÷ participantes`, e depois **neta cada par** contra o sentido inverso: um acerto por par, na direção líquida. `Quota.paid` **não** altera a dívida (só `born_paid` tira uma parcela da conta). `totals` (total, pago, pendente) vem das entradas e não dos acertos.

### 2.4 A parcela pertence ao ciclo do vencimento, e `pay()` não alcança o futuro

`entries()` (`CycleSummaryService.php:44`) coloca cada parcela de despesa parcelada no ciclo do `date_expected` dela. `pay()` só aceita `cycles_ago >= 0` (ciclo vigente ou passado), e `ExpensePaymentService::isFuture` documenta que "não existe pagamento antecipado". A **única** parcela futura que já nasce paga é a de uma compra parcelada cadastrada já paga (R6 e D2 da feature `20261027-pagamento-no-cadastro-despesa`: a ocorrência inicial não pode ser futura, as seguintes podem). Uma ocorrência de despesa Fixa **projetada** não tem `Quota`, então nunca está paga; só a materializada (paga ou fechada) tem.

### 2.5 O que precisa ser travado quando há adiantamento

- **`unpay`** (`ExpenseController.php:1525`): o credor desfaz o pagamento da parcela do ciclo. Hoje nada o impede de desfazer uma parcela cuja parte o devedor já pagou.
- **`stopRecurrence`** (`ExpenseController.php:916`): só recusa ciclo fechado e grava `fixed_recurrence_ends_at`; `entries()` descarta ocorrência a partir desse corte. Uma ocorrência Fixa paga e adiantada sumiria do ciclo.
- Edição e exclusão de despesa com parcela paga: o specify da 075 diz que já estão bloqueadas (R6 dela). **A conferir no plan**, parcela a parcela.

### 2.6 O que já existe e se reaproveita

- Estado com aceite do credor: `SettlementConfirmation::status()` (`sent`, `awaiting_acceptance`, `refused`, `accepted`), `accept` e `refuse` do `SettlementConfirmationService` e o aviso `Notifier::settlementConfirmed` (`Notifier.php:321`).
- Quem paga por outra pessoa: `MemberResponsibleService::canPayFor` (`MemberResponsibleService.php:198`).
- Upload e comprovante: `ProofStorage` e `ProofStorage::UPLOAD_RULE` (como em `confirmSettlement`).
- `ex_participations` (modelo `Participation`: `state`, `group_id`, `quota_id`) **não serve**: não tem coluna de usuário.

## 3. Requisitos e decisões

### 3.1 Regras adotadas

Decididas por ele na conversa de 2026-11-29 (brainstorm que originou esta feature) ou consequência direta delas.

| # | Regra |
|---|---|
| R1 | **Adiantamento** é o pagamento da parte do devedor numa parcela. A parte é `valor da parcela ÷ participantes` (os de `ex_expenses_payers`), mesmo divisor do `compute`. |
| R2 | **Solução A:** um registro novo **por parcela e participante**, preso ao ciclo do vencimento da parcela. Não é uma `SettlementConfirmation` e não toca o índice único do acerto. |
| R3 | **Elegibilidade:** a parcela está paga (`Quota.paid`) e não é `born_paid`; o devedor é participante e não é o credor da despesa; o participante ainda não tem adiantamento nela; o ciclo da parcela **não está fechado** (por data nem manualmente) **nem selado**. Vale para o ciclo vigente e para ciclos futuros. |
| R4 | **A regra "despesa não recorrente" cai** (decisão dele): a elegibilidade é "parcela paga", que já garante o valor gravado. A Fixa projetada fica de fora sozinha (não tem `Quota`); a Fixa com ocorrência paga entra. |
| R5 | **Só vale depois do aceite do credor.** Enquanto pendente ou recusado, a parte conta como não paga. O credor da despesa é quem decide. |
| R6 | **Aceito é definitivo** (decisão dele: não permitir cancelamento depois do adiantamento). Com adiantamento aceito: o credor não desfaz o pagamento da parcela (`unpay`), a despesa não é editada em valor, parcelas ou participantes nem excluída, e `stopRecurrence` não corta a ocorrência. |
| R7 | **Efeito no cálculo:** a parte aceita sai do bruto `owed[credor][devedor]` e dos saldos **antes** de netar o par. O divisor dos demais não muda. `totals` não muda (o adiantamento é pagamento, não gasto). O líquido pode **inverter de direção**, e isso é correto. |
| R8 | **Par que zera é quitado:** com o líquido restante em zero o par some de `settlements`, e `summaryIsFullySettled` já trata ciclo sem acertos como quitado. Sem mudança nessa função além de ler o desconto. |
| R9 | **Ciclo fechado ou selado não aceita decisão nem envio novo.** O adiantamento só nasce e só é decidido com o ciclo da parcela ainda não fechado. |
| R10 | Contrato aditivo (Constitution §4.1): campos novos nas respostas, nada removido. |
| R11 | **Telas (web):** o devedor adianta a parte dele a partir da tela de Pagamentos e vê o estado no Painel (pendente, aceito, recusado, expirado); o credor aceita ou recusa na mesma tela. A parte aceita aparece como paga na linha da parcela, sem mudar o significado do `paid` do credor (a nota do Painel na 075 pede que fique explícito). O desenho das telas é do plan. |
| R12 | **Confirmação do acerto e adiantamento nunca coexistem no mesmo ciclo** por construção (R3 exige ciclo não fechado, o acerto exige ciclo fechado). A D2 da 075 ("bloquear se o par já tem acerto confirmado") deixa de ser regra própria. **A conferir no plan:** o `reopen` de um ciclo fechado manualmente com acerto já confirmado. |
| R13 | **Travas do aceito e do pendente (plan P1, achados A1 e A2):** além do `unpay`, ficam bloqueados o `undoPurchase` (único caminho que alcança parcela futura) e a **edição** de participantes, credor, data, valor, tipo, parcelas e `stopRecurrence` quando alguma parcela da despesa tem adiantamento aceito ou pendente. `description` continua livre. Sem isso o credor "perdoaria" o adiantamento editando a despesa, e R6 viraria letra morta. |
| R14 | **Ciclo com `SettlementConfirmation` não aceita envio nem decisão (plan P2, achado A3):** o `reopen` não apaga as confirmações do acerto, e um adiantamento pendente "reviveria" por cima de um acerto já pago (pagamento em dobro). A regra não altera o fluxo do acerto. Concretiza R12. |
| R15 | **Desvio de D11 (plan P5): sem WhatsApp na v1.** O WhatsApp usa template aprovado pela Meta por tipo de aviso, e reaproveitar o do acerto mentiria na mensagem. Só o sino. Item de backlog 168. |
| R16 | **Desvio de D11 (plan P6): sem aviso de expiração.** Não há evento de fechamento, e escrever em um `GET` é o que o projeto evita. A tela mostra o estado "Expirou" e o acerto já traz o valor cheio. |

### 3.2 Decisões abertas (tabela)

Marcadas **dele** as que ele já decidiu; as demais são recomendações a aprovar.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Como construir | A) registro por parcela e participante<br>B) despesa espelho<br>C) crédito por par | **A** (dele) | B cai no ciclo de hoje, sem aceite do credor e com poluição de totais; C perde a garantia de valor firme e a âncora para a trava. |
| D2 | Elegibilidade | A) parcela paga, qualquer tipo de despesa<br>B) parcela paga e não recorrente | **A** (dele) | O valor gravado já está definido. Registrado em R4. |
| D3 | Adiantamento pendente quando o ciclo fecha | A) **expira**: não conta, e o devedor é avisado; ele paga o líquido cheio no acerto<br>B) o credor pode aceitar depois do fechamento | **A** | Com B o aceite tardio conviveria com o comprovante do acerto e duplicaria o pagamento. O fechamento vira o corte. Aprovar no specify. |
| D4 | Credor desfaz o pagamento (`unpay`) com adiantamento **pendente** | A) bloqueado, como no aceito<br>B) permitido e o pendente é cancelado | **A** | O pendente já tem comprovante e o devedor pagou de fato; desfazer por baixo seria o pior caso. Quem quer fugir recusa e depois desfaz. |
| D5 | Quem envia | A) o devedor e, por ele, quem o `canPayFor` autoriza<br>B) só o devedor | **A** | Mesmo desenho do acerto: criança que não abre o app, adulto responsável paga. O aceite do credor segue valendo sempre. |
| D6 | Recusa do credor | A) volta a "a pagar", guarda o comprovante recusado e o motivo opcional, e quem enviou pode reenviar<br>B) apaga o registro | **A** | Igual ao fluxo do acerto (D4 da `quem-paga-se-declara`): a linha recusada fica, sem hard delete. |
| D7 | Devedor retira o adiantamento | A) enquanto pendente ou recusado, quem enviou ou o devedor retira; o aceito, nunca<br>B) nunca retira | **A** | Dá saída para o erro de arquivo ou de parcela, sem abrir cancelamento depois do aceite (R6). |
| D8 | Centavos | A) o valor registrado é o da parte **arredondada a 2 casas** (o que vai no Pix) e é esse valor que sai do bruto<br>B) guardar a parte sem arredondar | **A** | O comprovante e o Pix têm centavos. O resíduo de até R$ 0,01 por parcela cai no `round($net, 2)` do acerto. |
| D9 | Até onde no futuro | A) sem limite de ciclos<br>B) teto (por exemplo, o ciclo seguinte) | **A** | O limite natural é o número de parcelas já pagas pelo credor; um teto novo só criaria uma regra a explicar. |
| D10 | Comprovante | A) obrigatório (foto), nota opcional, mesmas regras do `confirmSettlement`<br>B) opcional | **A** | É a trava contra se perdoar sem pagar. |
| D11 | Avisos | A) sino ao credor no envio e a quem enviou e ao devedor na decisão e na expiração; WhatsApp ao credor como no acerto<br>B) só sino | **A** | O credor precisa saber que há algo a decidir. Vale a mesma ideia da janela do `Notifier` (`oncePer`, item 155 ponto 4): no máximo um aviso de envio por parcela e participante. |
| D12 | Teto de reenvios | A) o mesmo orçamento do histórico de comprovantes do acerto (10 por par e ciclo)<br>B) sem teto | **A** | Evita enchimento de disco por reenvios; reaproveita `SettlementProofHistoryService`. **A conferir no plan** se serve ao novo registro ou se precisa de teto próprio. |

## 4. Fora de escopo desta feature

- **Item 076** (quitar de uma vez as parcelas em aberto de uma despesa): vira um atalho sobre este registro, em feature própria.
- **Pagar parte de uma parcela** (valor parcial): o adiantamento é sempre a parte inteira (R1).
- **Parcela que o credor ainda não pagou:** exigiria `pay()` em ciclo futuro (hoje bloqueado de propósito). Não entra.
- **Despesa espelho** e **crédito por par** (D1 B e C): descartados.
- Mudar a confirmação do acerto, o índice único, o selo do ciclo ou o histórico de comprovantes do acerto.
- Ciclo fechado ou selado: continua imutável (R9).
- App Flutter (074): nasce depois e herda o contrato.
