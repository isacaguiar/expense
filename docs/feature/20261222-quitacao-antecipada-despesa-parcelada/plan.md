# Plan — Quitação antecipada de despesa parcelada

> Traduz `specify.md` (v1.0, aprovado em 2026-12-22, com D1-A e as demais decisões como recomendadas) em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261222

---

## 0. Resumo e o que a leitura do código resolveu

**Abordagem:** a quitação é um **lote de adiantamentos da 075**: uma linha de `ex_quota_prepayments` por parcela em aberto, todas ligadas por um `batch_id`, com **um comprovante, um valor total e uma decisão** do credor. Nada de tabela nova de quitação: o cálculo do acerto, as travas e o estado derivado da 075 são reaproveitados como estão. O que muda é (a) uma coluna, (b) a elegibilidade da parcela **só no caminho da quitação** (D1-A), (c) um serviço novo que opera o lote, (d) quatro rotas e (e) a tela.

Os três gaps do specify §2.3 estão fechados (código lido em 2026-12-22):

| # | Gap | Resultado |
|---|---|---|
| G1 | Existe `Quota` por parcela desde o cadastro? | **Sim.** `ExpenseController::store` grava todas as parcelas de uma vez (`quotas()->create`, `ExpenseController.php:368`), com `date_expected` no ciclo do vencimento. A Parcelada (`expense_type = 'IN_INSTALLMENTS'`) já tem onde gravar o adiantamento. |
| G2 | `compute` trata parcela **não paga** com adiantamento aceito? | **Sim, sem mudança.** O laço de `compute` (`CycleSummaryService.php:269`) não filtra por `paid` (o comentário diz "NÃO filtrar por `$entry['paid']`") e subtrai `$prepaid[$participant->id]` de qualquer parcela. `acceptedPrepayments` busca por `quota_id`, sem olhar `paid`. O desconto funciona numa parcela que o credor ainda não pagou. |
| G3 | Lote cabe em linha por parcela ligada por id? | **Sim.** Mantém o índice único `(quota_id, user_id)`, o estado derivado e as travas por parcela (`blocksQuotas`). Só falta `batch_id` e tratar o lote como unidade na decisão (D5) e na retirada. |

Dois efeitos que a leitura achou e o specify não dizia:

| # | Achado | Efeito |
|---|---|---|
| A1 | `PrepaymentBadges` e as rotas da 075 decidem **por linha** (`accept`/`refuse`/`withdraw` com `cycles_ago`). Numa linha de lote isso permitiria aceitar uma parcela e recusar outra, contra a D5. | As rotas de linha **recusam** linha de lote (422) e a tela esconde os botões de linha quando a linha tem `batchId` (§4, §6). |
| A2 | `submit` reaproveita a linha recusada ou retirada. Se a linha era de um lote, ela manteria o `batch_id` e o comprovante do lote. | `submit` passa a gravar `batch_id = null` (§1). |

## 1. Modelo de dados (R4, R5, D5)

**Migration nova** em `backend/database/migrations/` (sem tabela nova):

| Coluna | Tipo | Observação |
|---|---|---|
| `batch_id` | `char(36)` null | UUID do lote; nulo no adiantamento avulso da 075 |

- Índice `quota_prepayments_batch_index (batch_id)`, nome explícito (o gerado passaria de 64 caracteres com o prefixo `ex_`, como na 075).
- **Sem coluna de total:** o total do lote é `SUM(amount)` das linhas e a quantidade é `COUNT(*)`. Evita dois números que possam divergir.
- **Armadilha do `ON UPDATE CURRENT_TIMESTAMP`** (item 147): a coluna é `char`, não `timestamp`, então não se aplica; `sent_at` continua nulo e a decisão continua por `UPDATE` que não o lista (`recordDecision`).
- `QuotaPrepayment::$fillable` ganha `batch_id`; a factory ganha estado `inBatch(string $id)`.
- **Estado do lote derivado das linhas** (sem coluna): o lote está `pending` se alguma linha está pendente e decidível, `accepted` se alguma foi aceita e nenhuma está pendente, `refused`, `withdrawn` ou `expired` quando todas estão. Só a decisão (D6) mistura estados.
- `QuotaPrepaymentService::submit` passa a gravar `'batch_id' => null` nos `$attributes` (A2): reenviar uma linha de lote como adiantamento avulso a solta do lote.

## 2. Elegibilidade da quitação (R1, R2, R3, D1-A, D2, D3, D7)

Serviço novo `App\Services\QuotaPayoffService` (sem HTTP, como `QuotaPrepaymentService`), que **usa** `QuotaPrepaymentService` (`canSend`, `amountFor`, `cycleBlock`, `isCycleDecidable`, `statusFor`). `cycleBlock` hoje é `private`; passa a `public` (sem mudar o comportamento) em vez de duplicar a regra do ciclo.

`payableQuotas(Expense $expense, int $debtorId): Collection` devolve as parcelas que entram, ou lança `PrepaymentRefused`. Confere:

1. Despesa não excluída e `expense_type === 'IN_INSTALLMENTS'` (R1 do issue: "Parcelada").
2. O devedor é participante (`ex_expenses_payers`) e não é o credor (`user_payer_id`).
3. Parcelas candidatas: `date_expected >= início do ciclo vigente` (D2-A: "da atual em diante"), **não** `born_paid`, ordenadas por `number`. A parcela do ciclo vigente entra se o ciclo ainda aceita (passo 4). **Não se exige `paid`** (D1-A): é a única diferença para `prepayableQuota`, que continua intacto e exigindo `paid`.
4. Cada candidata passa em `cycleBlock($group, $cycleStart)` do **seu** ciclo: ciclo fechado, selado, fechado manualmente ou com `SettlementConfirmation` tira a parcela da lista (não é erro; é parcela que já não aceita).
5. Fora quem o devedor **já pagou individualmente** (R3, D7-A): parcela em que ele tem adiantamento `accepted` ou `pending` (de lote ou avulso). Recusada ou retirada **reentra** (reaproveita a linha).
6. A lista final tem de ter ao menos uma parcela; senão 422 "Não há parcela em aberto para quitar." (cobre "já quitou tudo").

**Valor (R2):** `amount` por parcela = `amountFor($expense, $quota)` (parte arredondada a 2 casas, a regra da 075 D8); **total = soma desses valores**, nunca `total ÷ n`. Com isso o Pix bate com o que o `compute` desconta.

**Quem envia (R1):** `canSend` (o devedor ou quem o `canPayFor` autoriza); 403 antes de qualquer consulta de parcela.

`quote(Expense $expense, int $debtorId, int $senderId): array` devolve `{total, count, quotas: [{number, dateExpected, cycleStart, amount, paid}], excluded: [{number, reason}]}` para a tela mostrar o total e a lista **antes** do envio (R6), sem gravar nada. `excluded` traz o motivo (`already_prepaid`, `closed`), para a lista explicar por que uma parcela não entrou (R3).

## 3. Envio, decisão e retirada do lote (R4, R5, D4, D5, D6)

Tudo em `QuotaPayoffService`, todas as regras de estado **sob trava**, na ordem das da 075 (parcelas primeiro, depois as linhas, por `id` crescente para evitar deadlock entre dois lotes).

- **`submit(Expense, debtorId, senderId, path, note)`:** relê `payableQuotas` **dentro da transação** com as parcelas travadas (`lockForUpdate`), cria ou reaproveita a linha de cada parcela (reaproveitar zera `accepted_at`, `refused_at`, `withdrawn_at`, `refusal_reason`, como a 075), grava todas com o **mesmo `batch_id` novo, o mesmo `proof_path`, `note`, `sent_by`, `sent_at`** e `amount` por parcela. Atômico: tudo ou nada (D3). O arquivo anterior de linhas reaproveitadas sai por `ProofStorage::deleteIfUnreferenced` **depois** do commit (a 075 já conta o caminho compartilhado por linha não retirada).
- **`accept(Expense, debtorId, creditorId)`:** só o credor (403). Trava e relê as linhas pendentes do lote do devedor naquela despesa. **D6-B:** aceita as que ainda estão decidíveis (`isCycleDecidable`); as de ciclo que já fechou ficam como estão (viram `expired` na leitura). Nenhuma decidível → 422. Uma única gravação por `UPDATE` do query builder (`recordDecision` por linha ou `whereIn`).
- **`refuse(..., ?string $reason)`:** mesmas regras; grava `refused_at` e o motivo nas linhas **decidíveis**; as demais ficam expiradas. As parcelas voltam a ser devidas (não entram mais no `compute`) e quem enviou pode reenviar (D4-A).
- **`withdraw(Expense, debtorId, callerId)`:** quem enviou ou o devedor (403); grava `withdrawn_at` em todas as linhas do lote que **não estão aceitas** (pendentes, recusadas e expiradas); o aceito nunca (R4). Apaga o arquivo depois do commit se nenhuma linha viva o usa. Sem nenhuma linha retirável → 422 (já aceito, ou já retirado).
- **Linha de lote nas rotas da 075 (A1):** `QuotaPrepaymentService::decide` e `withdraw` lançam `PrepaymentRefused('Esta parte faz parte de uma quitação: decida a quitação inteira.')` quando `batch_id` não é nulo. Teste fixa nas três rotas.
- **Travas (R5):** nada a mudar. `blocksQuotas` olha `quota_id` e já trava `update`, `stopRecurrence`, `unpay` e `undoPurchase` das despesas com adiantamento aceito ou pendente decidível, inclusive em parcela não paga. Efeito conhecido e aceito: o credor não edita a despesa enquanto houver quitação pendente; quem enviou retira para liberar (documentar na tela do credor).
- **Corrida com `pay()` do credor:** sem mudança no cálculo (`compute` é independente de `paid`); um teste fixa que pagar uma parcela com quitação aceita não duplica o desconto.
- **Acerto (R7 da 075):** cada linha aceita desconta a parte da própria parcela no ciclo dela, e o par que zera some. `ClosingBreakdown`, `PersonalOverviewService` e o snapshot (`prepaid`) acompanham sem mudança, porque já leem `prepaid` por parcela.

## 4. API e contrato (R6, R7)

Rotas novas em `backend/routes/api.php`, no grupo `jwt.auth`, num `QuotaPayoffController` fino (autorização no controller, Constitution §2.4). O lote se identifica por **`expense_id` + `user_id`** (sem `cycles_ago`: atravessa ciclos).

| Rota | Corpo | Quem |
|---|---|---|
| `GET /expenses/{expenseId}/payoff?user_id=` | — | devedor ou `canPayFor` (a cotação, §2) |
| `POST /expenses/{expenseId}/payoff` | multipart: `comprovante` (obrigatório, `ProofStorage::UPLOAD_RULE`), `descricao` (≤ 500, opcional), `user_id` | devedor ou `canPayFor` |
| `POST /expenses/{expenseId}/payoff/accept` | `user_id` | só o credor |
| `POST /expenses/{expenseId}/payoff/refuse` | `user_id`, `reason` (≤ 500, opcional) | só o credor |
| `DELETE /expenses/{expenseId}/payoff` | `user_id` na query | quem enviou ou o devedor |

Ordem de resposta, a da `QuotaPrepaymentController`: 404 de despesa de fora → 422 de validação → **403** antes de qualquer consulta de parcela ou gravação de arquivo → 422 das regras (**todas antes de gravar o arquivo**; se a gravação falhar, o arquivo novo é apagado) → 404 sem lote.

**Leitura (aditivo, R7):** `QuotaPrepaymentService::present` ganha `batchId` (nulo no avulso) em cada linha de `expenses[].prepayments`, para a tela agrupar e esconder os botões de linha (A1). `decorate` ganha `canPayoff: true` na despesa Parcelada em que o espectador pode quitar por algum participante: **barato de propósito** (tipo `IN_INSTALLMENTS`, participante que não é o credor, que o espectador paga, sem lote pendente ou aceito dele); a lista real vem da cotação ao clicar. Nada removido; `compute` e snapshot não mudam.

## 5. Avisos (R4)

`Notifier::payoffSubmitted` (sino ao **credor**, um aviso por lote com nome, total e quantidade de parcelas, `oncePer` por despesa e devedor na janela de 24 h da 075) e `Notifier::payoffDecided` (a quem enviou e ao devedor: aceita ou recusada, sem o motivo). Ambos dentro de `guard` (best-effort, sem SQL no log), com a mesma regra de quem não se avisa a si mesmo. Texto novo em `notificationText.ts`. Sem WhatsApp (specify §4).

## 6. Web (R6)

Reaproveita `Payments.tsx`, `PixPaymentDialog` e o fluxo de comprovante da 075; nada de tela nova.

- **Tipos e hook:** `frontend/src/types/prepayment.ts` ganha `batchId` em `ExpensePrepayment`, o tipo da cotação e `PayoffAction`; `useQuotaPayoff` (irmão de `useQuotaPrepayment`: `quote`, `send`, `accept`, `refuse`, `withdraw`, uma ação por vez, 404/403 com texto próprio).
- **"Quitar despesa":** botão ao lado do "Adiantar" quando o servidor manda `canPayoff`. Ao clicar, chama a cotação e abre um diálogo com **o total, a lista de parcelas incluídas e as excluídas com o motivo** (R3/R6); confirmar leva ao Pix do total (`PixPaymentDialog` com `amount = total`) e depois ao envio do comprovante, como o avulso.
- **Estado do lote:** `PrepaymentBadges` agrupa as linhas com o mesmo `batchId` em **um bloco** ("Quitação de N parcelas · R$ total · Aguardando aceite"), com um só conjunto de ações (aceitar, recusar com motivo, retirar) que chama as rotas `payoff`. As linhas de lote **não** mostram os botões de linha (A1). Linha avulsa continua como na 075.
- **Painel (Meu painel):** sem mudança de lógica; `my_share_prepaid` e o estado pendente já leem as linhas. Conferir só o texto quando a linha é de lote.
- **Regras de exibição:** o credor nunca vê "Quitar despesa"; o aceito mostra "Quitada" sem ações.

## 7. Segurança e privacidade

- Rotas novas tocam dado financeiro e autorização: passar pelo agent `security-reviewer` ao fim do backend (TASK de revisão), como na 075 (TASK-701).
- `proofUrl`, `note` e `refusalReason` seguem só para as partes (credor, devedor e quem enviou), já garantido por `present`.
- `cotação` é só leitura, mas só devolve o que o espectador pode quitar (403 antes).

## 8. Ordem de execução

Há dependência técnica: migration e model → serviço (elegibilidade, depois envio e decisão) → rotas → leitura (`decorate`/`present`) → avisos → front (tipos e hook → diálogo de cotação e envio → bloco do lote) → docs. Os avisos podem andar em paralelo com o front depois das rotas. O critério de ordenação em `tasks.md` é a dependência, com a revisão de segurança depois das rotas e antes do front.
