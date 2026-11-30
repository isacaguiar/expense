# Plan — Adiantamento de parcela

> Traduz `specify.md` (v1.0, aprovado em 2026-11-29) em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261129

---

## 0. Resumo e o que a leitura do código mudou no Specify

**Abordagem (D1-A):** uma tabela nova `ex_quota_prepayments`, **uma linha por parcela (`quota`) e participante**, presa à parcela e não ao par do acerto. O estado é **derivado** (sem coluna `status`), como em `SettlementConfirmation`. O `CycleSummaryService::compute` passa a **descontar os adiantamentos aceitos** do bruto e dos saldos antes de netar o par; pendente, recusado, retirado e expirado nunca entram no cálculo. A regra mora em um serviço novo, `QuotaPrepaymentService`; o controller só orquestra (Constitution §1 item 3).

A leitura do código (feita para este plan, 2026-11-29) confirmou o Specify e achou **seis ajustes**. Todos estão nas decisões da §11 para ele aprovar; os dois primeiros entram no Specify como v1.1.

| # | Achado | Efeito |
|---|---|---|
| A1 | `undoPurchase` (`ExpenseController.php:1577`, `ExpensePaymentService::undoPurchase`) é um **terceiro caminho** que limpa o pagamento, e é o **único** que alcança parcelas futuras (o `unpay` só aceita `cycles_ago >= 0`). O Specify R6 só citava `unpay`. | A trava de R6 cobre `unpay`, `undoPurchase`, edição e `stopRecurrence` (§4). |
| A2 | A edição **não** está bloqueada como o Specify §2.5 supunha. Só a Parcelada com parcela paga é travada por inteiro (`ExpenseController.php:263`). Numa À Vista ou Fixa **paga**, hoje se pode mudar os participantes (`payers`), o credor (`user_payer_id`) e a data (`date_payment`): só `total_value` e o tipo são barrados (`:267`). A exclusão já está barrada para qualquer despesa com parcela paga (`:469`). | Trava nova na edição (§4). A exclusão ganha só um teste que a fixa. |
| A3 | `reopen` **não apaga** as `SettlementConfirmation` do ciclo (`:1231`). Um ciclo fechado manualmente, com acerto já pago, e depois reaberto, deixaria um adiantamento pendente "reviver" e ser aceito por cima do acerto pago: pagamento em dobro. | Regra nova na elegibilidade: ciclo que **já tem** `SettlementConfirmation` não aceita envio nem decisão (§2). Fecha a pendência de R12. |
| A4 | O histórico de comprovantes do acerto (`SettlementProofHistoryService`, 10 entradas) é preso ao par e ao ciclo do acerto e **não serve** a este registro (D12 do Specify). | Sem teto próprio: **1 linha por parcela e participante**, e o arquivo anterior é apagado a cada reenvio. O disco fica limitado por construção (§1). |
| A5 | O WhatsApp usa **template aprovado pela Meta** por tipo de aviso (`config('services.whatsapp.templates.*')`). Um aviso novo exige um template novo aprovado fora do código. | WhatsApp sai da v1 (§6); o sino entra. Desvio de D11 a aprovar. |
| A6 | Não existe evento de "o ciclo fechou" (o fechamento por data é só o relógio), então o aviso de **expiração** do D3 não tem de onde sair sem um aviso preguiçoso dentro de um `GET`. | O estado "expirado" aparece na tela, sem sino próprio (§6). Desvio de D11 a aprovar. |

---

## 1. Modelo de dados (Specify R2, R5, D6, D7, D8, D12)

**Tabela `ex_quota_prepayments`**, migration nova em `backend/database/migrations/`, sem tocar `ex_settlement_confirmations` nem o índice único dela.

| Coluna | Tipo | Observação |
|---|---|---|
| `id` | id | |
| `group_id` | FK `ex_groups`, cascade | filtro e autorização |
| `quota_id` | FK `ex_quotas`, cascade | a parcela (a âncora da trava) |
| `expense_id` | FK `ex_expenses`, cascade | busca por despesa sem juntar |
| `user_id` | FK `ex_users`, cascade | o devedor (de quem é a parte) |
| `creditor_id` | FK `ex_users`, cascade | quem decide: `expense.user_payer_id` no envio |
| `sent_by` | FK `ex_users`, cascade | quem enviou (o devedor ou quem paga por ele); sempre preenchido |
| `cycle_start` | date | ciclo da parcela, gravado no envio (a parcela paga não muda de data) |
| `amount` | decimal(10,2) | a parte **arredondada a 2 casas** (D8) |
| `proof_path` | string | obrigatório (D10) |
| `note` | text null | nota opcional |
| `sent_at` | timestamp | ver a armadilha do `ON UPDATE` abaixo |
| `accepted_at`, `refused_at`, `withdrawn_at` | timestamp null | a decisão |
| `refusal_reason` | string(500) null | motivo opcional (D6) |
| `timestamps` | | |

- **Índice único `(quota_id, user_id)`.** Um registro por parcela e participante (R3: "o participante ainda não tem adiantamento nela"). Reenviar **reaproveita a linha**: zera `accepted_at`, `refused_at`, `withdrawn_at`, `refusal_reason` e troca o arquivo. Índice de apoio `(group_id, cycle_start)`.
- **Sem hard delete.** Retirar (D7) grava `withdrawn_at`; a linha fica. O Specify não precisa do aval de hard delete que a feature do acerto precisou.
- **Armadilha do `ON UPDATE CURRENT_TIMESTAMP`** (`SettlementConfirmationService::recordDecision`, item 147): a primeira coluna `timestamp NOT NULL` ganha `ON UPDATE` num MySQL com `explicit_defaults_for_timestamp` desligado. Por isso `sent_at` é `nullable()` com valor sempre gravado pelo código, e a decisão grava por `UPDATE` do query builder que **não lista** `sent_at`. Teste com a opção ligada e desligada, como no 147.
- **Estado derivado** (`QuotaPrepayment::status()`): `withdrawn_at` → `withdrawn`; `refused_at` → `refused`; `accepted_at` → `accepted`; senão `pending`. Quem lê com o ciclo à mão também sabe `expired` (pendente cujo ciclo já fechou, §2).
- **Arquivo (D12-A resolvida).** Reenviar e retirar apagam o arquivo anterior com `ProofStorage::deleteIfUnreferenced`, **depois** de o banco apontar para o novo (mesma ordem de `pay()`). O recusado fica com o arquivo até o reenvio ou a retirada (D6). O aceito fica para sempre. Resultado: no máximo **um** arquivo vivo por parcela e participante; nenhum teto de reenvios é necessário.

**Model** `App\Models\QuotaPrepayment` (`status()`, `scopeAccepted()`, `scopeBlocking()` = aceito, ou pendente de ciclo ainda decidível, relações `quota`, `user`, `sentByUser`, `proof_url` por `ProofStorage`/URL assinada como `SettlementConfirmation`). **Factory** para os testes.

## 2. Regras de elegibilidade e estado (R3, R5, R9, R12, D3, D5)

Serviço novo `App\Services\QuotaPrepaymentService` (sem HTTP, como `SettlementConfirmationService`), exceção `PrepaymentRefused` (422, como `SettlementDecisionRefused`).

`prepayableQuota(Expense $expense, int $debtorId, int $cyclesAgo): Quota` devolve a parcela ou lança `PrepaymentRefused`. Confere, nesta ordem:

1. A parcela do ciclo existe: `cycleFor(closing_day, now, $cyclesAgo)` com `$cyclesAgo` **negativo para o futuro** (o `summary` já aceita) e `$expense->quotas()->whereBetween('date_expected', [start, end])`. Não materializa ocorrência Fixa: sem `Quota` não há adiantamento (R4).
2. `paid` e **não** `born_paid` (R3). A `born_paid` não gera dívida, então não há o que adiantar.
3. O devedor é participante (`ex_expenses_payers`) e **não** é o credor.
4. O ciclo da parcela **não está fechado**: `BillingCycle::statusFor !== 'closed'`, **sem** fechamento manual ativo e **sem** selo. Carência conta como aberto (a competência só fecha em `closesAt`), igual a `rejectIfCompetenceClosed`.
5. **Ciclo sem nenhuma `SettlementConfirmation`** (`group_id` + `cycle_start`), de qualquer par. É a correção do achado A3: o `reopen` não as apaga, e o adiantamento não pode conviver com um acerto já pago.

As mesmas cinco conferências valem na **decisão** (aceitar e recusar) e na **retirada**, de novo **dentro da transação com a linha travada** (`lockForUpdate`), como o aceite do acerto (F6). Resta uma janela de milissegundos entre um aceite e um `close()` manual simultâneos, a mesma que o acerto já aceita; fica registrada como risco conhecido.

- **Quem envia (D5):** o devedor, ou quem `MemberResponsibleService::canPayFor(groupId, auth, devedor)` autoriza (403 antes de qualquer outra consulta, como em `confirmSettlement`). `sent_by` guarda quem enviou.
- **Quem decide (R5):** só o credor da despesa (`creditor_id`), 403 para os demais.
- **Quem retira (D7):** `sent_by` ou o devedor; só `pending` ou `refused`; o aceito nunca.
- **Valor (R1, D8):** `amount = round(quota.value_quota ÷ max(participantes,1), 2)`, recalculado no envio e no reenvio.
- **Expiração (D3):** derivada, sem job. `expired` = `pending` e o ciclo fechou (por data, manual ou selo) ou ganhou `SettlementConfirmation`. Não conta no cálculo, e não bloqueia `unpay` nem edição (o ciclo já está fechado). Se um fechamento manual for **reaberto** sem acerto pago, o pendente volta a valer; nada foi pago no acerto, então não duplica.
- **Reenvio após recusa (D6):** vale com o ciclo ainda decidível; troca o arquivo, limpa a recusa e o credor é avisado de novo (§6).

## 3. Cálculo do acerto (R7, R8, D8)

**`CycleSummaryService::entries`** passa a devolver `quotaId` em cada entrada (`$quota->id ?? null`; campo aditivo, a Fixa projetada não tem). Nenhum chamador existente lê chaves que não conhece.

**`CycleSummaryService::compute`**, no laço de `$entries`: uma consulta só traz os adiantamentos **aceitos** das `quotaId` do ciclo. Para cada participante com adiantamento aceito, o que entra em `$balances` e em `$owed` é `valuePerPerson - amount` (a parte registrada e arredondada sai, e o resíduo de até R$ 0,01 cai no `round($net, 2)` do acerto, D8). O divisor dos demais **não muda**, `totals` **não muda** e o par que zera some de `settlements` (R8: `summaryIsFullySettled` já trata "sem acertos" como quitado, sem alterar essa função).

- **Campo estável no `expenses[]`** (aditivo, R10): `prepaid: [{userId, amount}]`, **só quando há aceito** (a chave não existe sem ele; snapshots antigos e o `compute` sem adiantamento saem idênticos). É dado definitivo (aceito não volta), então pode ir ao snapshot. Os estados mutáveis (pendente, recusado, expirado) **nunca** entram no `compute` nem no snapshot; vão só na resposta (§5), como `canUndoPurchase`.
- **Consumidores que somam o bruto e precisam do desconto** (senão a tela não reconcilia com o `settlements`):
  - `ClosingBreakdown::build` (Relatório de Fechamento): subtrai `prepaid` da fatia do devedor. Classe pura; teste de reconciliação com `settlements`.
  - `PersonalOverviewService::itemsOf`: `my_share` líquida do aceito e um campo aditivo `my_share_prepaid` (§8). Os totais `owe` e `receive` do Painel vêm de `settlements` e **acompanham sozinhos**; a nota da 075 pede um teste de reconciliação `owe` × `settlements`.
- **Sem mudança:** `grossDebts` (só olha parcela **não** paga, e adiantamento exige paga) e o relatório mensal legado `GroupExpenseReportController::reportByGroupAndYearMonthlySettlement` (cálculo independente por nome, sem uso no front; fora de escopo).

## 4. Travas do aceito e do pendente (R6, D4; achados A1 e A2)

Bloqueia o que tenha adiantamento **aceito**, ou **pendente de ciclo ainda decidível** (`scopeBlocking`). Recusado, retirado e expirado não bloqueiam. Mensagem única em 422, no padrão do controller ("Esta parcela tem adiantamento e não pode ser alterada.").

| Caminho | Onde | Trava |
|---|---|---|
| `unpay` | `ExpenseController::unpay` (`:1525`), depois de achar a `quota` | 422 se a parcela tem adiantamento bloqueante |
| `undoPurchase` | `ExpensePaymentService::undoPurchase`, **dentro** da transação, sobre as quotas já travadas | `PurchaseUndoRefused` se **qualquer** parcela da compra tem adiantamento bloqueante (cobre as futuras, que o `unpay` não alcança) |
| edição (`update`) | `ExpenseController::update`, logo depois de `rejectIfCycleClosed` | 422 se o payload traz `payers`, `user_payer_id`, `total_value`, `date_payment`, `expense_type`, `installments` ou `quotas` e **alguma parcela** da despesa tem adiantamento bloqueante. **`description` continua livre.** Inclui o credor e a data, que o Specify não citava (achado A2) |
| `stopRecurrence` | `ExpenseController::stopRecurrence` (`:916`) | 422 se alguma parcela com `date_expected >= corte` tem adiantamento bloqueante (a ocorrência sumiria do ciclo) |
| `destroy` | já barrado por parcela paga (`:469`) | **sem código novo**; um teste fixa que despesa com adiantamento não é excluída |

## 5. API e contrato (R10, R11, D10)

Rotas novas em `backend/routes/api.php`, dentro do grupo `jwt.auth` (a autorização é no controller, Constitution §2.4), num `QuotaPrepaymentController` fino. A parcela é identificada por **`expense_id` + `cycles_ago`** (inteiro, **pode ser negativo**), como `pay`/`unpay`; não se expõe `quota_id`.

| Rota | Corpo | Quem |
|---|---|---|
| `POST /expenses/{expenseId}/prepayment` | multipart: `comprovante` (**obrigatório**, `ProofStorage::UPLOAD_RULE`), `descricao` (≤ 500, opcional), `cycles_ago`, `user_id` (devedor; sem ele, quem chama) | devedor ou `canPayFor` |
| `POST /expenses/{expenseId}/prepayment/accept` | `user_id`, `cycles_ago` | só o credor |
| `POST /expenses/{expenseId}/prepayment/refuse` | `user_id`, `cycles_ago`, `reason` (≤ 500, opcional) | só o credor |
| `DELETE /expenses/{expenseId}/prepayment` | `user_id`, `cycles_ago` na query | quem enviou ou o devedor |

Ordem de resposta (a mesma do `SettlementDecisionController`): 404 para despesa de fora do grupo do usuário (`findExpenseForMember`) → 422 de validação → **403** de autorização **antes** de qualquer consulta de parcela ou gravação de arquivo → 422 das regras do serviço → 404 se não há adiantamento. **Todas as recusas acontecem antes de gravar o arquivo**; se a gravação falhar, o arquivo novo é apagado (padrão de `confirmSettlement`).

**Resposta de leitura (aditivo, nada removido):** `summary`, `close` e `reopen` passam as `expenses` por um decorador novo, `withPrepayments`, ao lado de `withCanUndoPurchase`, **uma consulta só** para todas as despesas do ciclo. Cada despesa ganha, só quando há linha ou possibilidade: `prepayments: [{userId, userName, amount, status, sentBy: {id,name}|null, proofUrl, note, refusalReason}]` e `canPrepay: true` para quem pode enviar. `status` ∈ `pending | accepted | refused | withdrawn | expired`. **Só as partes leem** o arquivo, a nota e o motivo (o credor, o devedor e quem enviou); para os demais, `proofUrl`, `note` e `refusalReason` saem nulos (mesma regra de `refusedProof` do acerto). O decorador nunca entra em `compute` nem no snapshot.

## 6. Avisos (D11; achados A5 e A6)

`Notifier` ganha dois métodos, ambos dentro de `guard` (best-effort, sem SQL no log) e com `fanOut`:

- `prepaymentSubmitted` → sino ao **credor**. `oncePer` por parcela e participante (janela de 24 h, o padrão do complemento e do convite), para um responsável não encher o sino; um **reenvio após recusa** reinicia a janela. Nenhum aviso a quem enviou, e nenhum ao credor quando é ele mesmo quem enviou (R12 do item 143).
- `prepaymentDecided` (aceito ou recusado) → sino a **quem enviou e ao devedor**, menos a quem decidiu. O motivo da recusa **não** vai no sino (como no acerto).

**Desvios de D11, a aprovar (§11):** (a) **sem WhatsApp** na v1: exige um template novo aprovado pela Meta (`services.whatsapp.templates`), fora do código; vira item de backlog. (b) **sem aviso de expiração:** não há evento de fechamento, e um aviso preguiçoso dentro de um `GET` traria efeito colateral em leitura; a tela mostra "Expirou" e o acerto já traz o valor cheio.

## 7. Telas do web (R11)

Reutilizar o que existe; nada de diálogo novo onde já há um:

- **Pagamentos (`pages/Payments.tsx`).** Em cada linha de despesa de um ciclo aberto ou futuro, quando `canPrepay`: ação **"Adiantar minha parte"** (e, para quem paga por outro, a do devedor). Abre o `PixPaymentDialog` com o valor `amount` do adiantamento (a conferir na task: ele hoje recebe um `settlement`) e, em seguida, `PaymentProofDialog`/`PaymentProofFields` para o comprovante obrigatório. O credor vê **Aceitar** e **Recusar** (com o `RefuseReasonDialog`), no padrão do `PayableSettlementList`. O estado (pendente, aceito, recusado, expirado, retirado) aparece como selo na linha, e "Retirar" para quem enviou.
- **Hook novo** `useQuotaPrepayment` (enviar, aceitar, recusar, retirar; uma ação por vez e `busy`, como `useSettlementDecision`), com a mensagem do servidor em `error` e textos por status 403 e 404.
- **Sem mudar o significado do `paid` do credor:** o selo do adiantamento é um elemento à parte na linha, nunca troca o "Paga" do credor (nota da 075).
- **Navegação a ciclo futuro:** `useGroupCycle` já navega com `cyclesAgo` negativo e o `summary` devolve `status: 'future'`; o `cycles_ago` da rota é o mesmo da tela.

## 8. Painel (R11)

`PersonalOverviewService::itemsOf` ganha, de forma **aditiva**, `my_share_prepaid` (valor aceito do próprio usuário na parcela) e `prepayment` (`{status, amount}` do próprio usuário). `my_share` passa a ser líquida do aceito. A tela `MyPanel`/`MyItemsList` mostra o selo. **Sem** mudar `paid`, `owe`, `receive` nem `has_open` além do que o `compute` já entrega. Aviso novo em `NotificationsMenu`/`notificationText.ts` para os dois tipos do §6.

## 9. Segurança e privacidade

- Autorização **no controller** e antes de gravar arquivo ou linha (403 do credor e do `canPayFor`); `security-reviewer` na integração das tasks de rota e `pr-readiness-checker` antes do PR (Constitution §5.2).
- Upload só por `ProofStorage` (tipos, tamanho, disco privado); URL do arquivo assinada e curta, e só as partes recebem a URL.
- Nenhuma dado sensível em log (só tipo do aviso e classe da exceção, como o `Notifier`).
- **Anti-falsificação:** o comprovante falso é a ameaça (alguém se declara pagador). A defesa é a de sempre: nada vale sem o **aceite do credor** (R5), e o recusado volta a "a pagar" sem hard delete.
- **Migration:** aplica no merge em `main`; vale a janela "deploy antes de `migrate`" do ADR-008, que o PR deve citar como a feature `responsavel-do-devedor` citou.

## 10. Testes (por camada)

- **Backend (PHPUnit, banco de teste local):** migration (colunas, único, o `ON UPDATE` ligado e desligado); `QuotaPrepaymentService` (cada regra da §2, incluindo ciclo futuro, `born_paid`, Fixa projetada, credor ≠ devedor, `SettlementConfirmation` presente, concorrência de aceite); `compute` (desconto, par que zera e some, líquido que **inverte**, resíduo de centavos, `totals` intactos, divisor dos demais intacto); cada trava da §4 com e sem adiantamento (um teste que **quebra se a trava sair**, e um para cada estado que **não** bloqueia); rotas (403 antes do arquivo, 404, 422, cadeia enviar → recusar → reenviar → aceitar, retirar, arquivo antigo apagado); `withPrepayments` (privacidade de `proofUrl`); `ClosingBreakdown` e `my_items` reconciliando com `settlements`; avisos (`oncePer`, quem não é avisado).
- **Frontend (Vitest + Testing Library):** hook; linha com "Adiantar minha parte" só quando `canPrepay`; os cinco selos; aceitar e recusar do credor; retirar; Painel; `notificationText`.
- **Comandos de fechamento** (registrados em `implementation.md`): `./vendor/bin/phpunit` (1 worker por falta de memória), `./vendor/bin/pint --test`, `npx tsc --noEmit`, `npx vitest run --maxWorkers=1`.

## 11. Decisões deste plan, a aprovar

As D1 a D12 do Specify seguem como aprovadas. Estas são **novas**, nascidas da leitura do código.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| P1 | Travar também a **edição** de participantes, credor, data e valor (achado A2), e o `undoPurchase` (A1) | A) sim, como na §4<br>B) só o que o Specify R6 citava | **A** | Sem isso, o credor "perdoa" o adiantamento aceito editando a despesa ou desfazendo a compra, e R6 ("aceito é definitivo") vira letra morta. |
| P2 | Ciclo com `SettlementConfirmation` não aceita envio nem decisão (A3) | A) sim<br>B) só olhar `reopen`<br>C) apagar as confirmações no `reopen` | **A** | Resolve o pagamento em dobro sem mexer no acerto. C mudaria o fluxo do acerto, fora de escopo (Specify §4). |
| P3 | Sem teto próprio de reenvios, **um arquivo vivo por parcela e participante** (D12, A4) | A) sim, o arquivo anterior é apagado a cada reenvio<br>B) teto de 10 com histórico como o acerto | **A** | O histórico do acerto é preso ao par e ao ciclo. O recusado ainda é guardado até o reenvio (D6) e o aceito para sempre. |
| P4 | Retirar = `withdrawn_at`, sem apagar a linha | A) sem hard delete<br>B) `DELETE` físico | **A** | Constitution §1.5. Dispensa um segundo aval de hard delete. |
| P5 | WhatsApp fora da v1 (A5) | A) só sino, e item de backlog para o WhatsApp<br>B) reaproveitar o template do acerto | **A** | B mentiria na mensagem (fala de acerto de ciclo). Um template novo depende da Meta. |
| P6 | Sem aviso de expiração (A6) | A) estado "Expirou" na tela<br>B) aviso preguiçoso dentro do `summary` | **A** | Não há evento de fechamento, e escrever em um `GET` é o que o projeto evita. |
| P7 | A parcela é identificada por `expense_id` + `cycles_ago` (negativo = futuro) | A) como `pay`/`unpay`<br>B) expor `quota_id` | **A** | Nada de novo no contrato; é o `cycles_ago` que a tela já usa. |
| P8 | `ClosingBreakdown` e `my_items` descontam o aceito | A) sim (campo estável `prepaid` no `compute`)<br>B) deixar bruto | **A** | Sem isso o Relatório de Fechamento e o Painel não reconciliam com `settlements`. |

## 12. Ordem de execução

Há dependência técnica, nesta ordem (as tasks seguem a numeração a partir de TASK-690, `tasks.md`):

1. **Dados e regra:** migration, model, factory, `QuotaPrepaymentService` e a exceção (§1, §2). Base de tudo.
2. **Cálculo:** `entries` com `quotaId`, `compute` com o desconto e `prepaid`, `ClosingBreakdown` (§3). Depende de 1. É o núcleo de risco: vem cedo e com o teste de reconciliação.
3. **Travas** (§4). Depende de 1; independente de 2 e pode ir logo depois dele.
4. **Rotas** de enviar e retirar, depois **aceitar e recusar** (§5). Dependem de 1; as travas de 3 devem estar prontas antes de a rota ser alcançável.
5. **Decorador `withPrepayments`** e `canPrepay` (§5). Depende de 4.
6. **Avisos** (§6). Depende de 4.
7. **Painel `my_items`** (§8). Depende de 2 e 5.
8. **Revisão de segurança** (`security-reviewer`) sobre as rotas e travas: gate humano da integração do backend.
9. **Front:** tipos e hook, linha em Pagamentos, aceitar e recusar, Painel e avisos (§7, §8). Depende de 5 a 7.
10. **Docs:** Specify v1.1 (as P1 e P2 viram regras), `01-specify.md` se a regra de negócio entra no baseline, `implementation.md`, e o item de backlog do WhatsApp (P5).

Critério de ordenação: **risco primeiro** (cálculo e travas antes da tela) e **o backend inteiro antes do front**, para o front nascer sobre um contrato já testado. Tasks atômicas, uma por vez, com parada depois de cada uma.
