# Specify — Quitação antecipada de despesa parcelada

> Feature: o devedor de uma despesa Parcelada quita de uma vez o que tem em aberto nas parcelas, com um único Pix ao credor, em vez de adiantar parcela por parcela. Origem: item BL-076 do backlog (issue [#406](https://github.com/isacaguiar/expense/issues/406)), promovido por ele em 2026-12-22. Constrói sobre a feature `docs/feature/concluidas/202611/20261129-adiantamento-de-parcela/` (item 075, em produção na `v1.12.0`).

Versão: 1.0 · Criado em: 20261222

---

## 1. Problema

Norma e Isac pagaram à vista, por fora do app, todas as parcelas restantes da construção. Sem a quitação, teriam de registrar o adiantamento parcela por parcela, ou continuariam sendo cobrados de novo a cada fechamento de ciclo.

A 075 resolveu o adiantamento de **uma** parcela. Falta o atalho para **todas** as parcelas em aberto de uma despesa, com um só Pix e um só comprovante.

## 2. Achados confirmados (código lido em 2026-12-22)

### 2.1 A 075 só adianta parcela que o credor já marcou como paga

`QuotaPrepaymentService::prepayableQuota` (`QuotaPrepaymentService.php:57`) recusa com "A parcela ainda não foi paga pelo credor." quando `! $quota->paid` (`:75`), e recusa a `born_paid` (`:79`). As demais conferências (devedor participante e não credor, ciclo não fechado e sem `SettlementConfirmation`) estão no mesmo método.

**Consequência para esta feature:** a quitação é, por definição, sobre parcelas **futuras** que o credor ainda **não** pagou. Com a regra atual, nenhuma delas é elegível. O mecanismo da 075 "como está" não serve de base direta; ver a decisão **D1** (a mais importante desta feature).

### 2.2 O que o mecanismo da 075 já entrega e se reaproveita

- Tabela `ex_quota_prepayments`: uma linha por parcela e participante, estado derivado (`pending`, `accepted`, `refused`, `withdrawn`, `expired`), comprovante obrigatório, valor da parte arredondado a 2 casas (`amountFor`, `:44`).
- Desconto da parte **aceita** no `CycleSummaryService::compute`, antes de netar o par (R7 da 075); o par que zera some do acerto.
- Travas de `unpay`, `undoPurchase`, edição e `stopRecurrence` quando há adiantamento aceito ou pendente (R13 da 075), e o ciclo fechado ou com `SettlementConfirmation` não aceitando envio nem decisão (R9 e R14 da 075).
- Quem envia (`canPayFor`), só o credor decide, avisos pelo sino (`Notifier`), rotas `POST|DELETE /expenses/{id}/prepayment...`.

### 2.3 Gaps a conferir no plan

- Como a Parcelada guarda as parcelas futuras (existe uma `Quota` por parcela desde o cadastro, com `date_expected` no ciclo do vencimento?). Sem `Quota` não há onde gravar o adiantamento.
- Como o `compute` e as telas tratam uma parcela **não paga** com adiantamento aceito (hoje o adiantamento aceito só existe sobre parcela paga).
- Se o lote cabe em uma linha por parcela ligada por um identificador, ou pede estrutura própria.

## 3. Requisitos e decisões

### 3.1 Regras adotadas

Vêm da issue #406 (marcadas "não dependem de decisão") e da observação dele de 2026-12-22.

| # | Regra |
|---|---|
| R1 | **Só o devedor** (participante que não é o credor) quita, e por ele quem o `canPayFor` autoriza (mesma regra da 075). |
| R2 | **Valor nominal:** a soma das partes, sem desconto. A parte de cada parcela é `valor da parcela ÷ participantes`, **arredondada a 2 casas parcela a parcela** (o mesmo arredondamento do resumo e do adiantamento da 075), e o total é a soma desses valores. |
| R3 | **O total a ser pago só inclui o que ainda está em aberto para o devedor.** Parcela que ele já pagou individualmente (adiantamento aceito ou pendente da 075, ou ciclo já acertado) **não entra no total**, porque já foi paga. |
| R4 | **Confirmação, comprovante e desfazer seguem a 075:** só o credor aceita ou recusa, comprovante obrigatório, e o aceito é definitivo. |
| R5 | **Ciclo fechado ou selado não muda**, e a edição da despesa fica bloqueada enquanto há quitação aceita ou pendente (R13 da 075). |
| R6 | **Pix único** com o total, para o credor. O app mostra o total e a lista de parcelas incluídas antes do envio. |
| R7 | **Contrato aditivo** (Constitution §4.1): campos novos nas respostas, nada removido. |

### 3.2 Decisões abertas

Recomendações da issue marcadas com (issue); as demais são minhas e precisam da aprovação dele.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | **Elegibilidade da parcela futura** (achado 2.1): a 075 exige parcela já paga pelo credor, e a quitação é sobre parcelas que ele ainda não pagou | A) a quitação **dispensa** `paid` na parcela: grava um adiantamento por parcela em aberto, sem exigir que o credor tenha pago<br>B) exigir que o credor pague todas antes (`pay()` em ciclo futuro, hoje proibido)<br>C) quitar só parcelas já pagas pelo credor | **A** | É o único que atende o caso real (Norma e Isac), em que ninguém marcou nada. B reabre o "não existe pagamento antecipado" do `pay()` e pesa no credor. C deixa a feature quase vazia. A muda a elegibilidade **só** para o caminho da quitação; o adiantamento avulso da 075 continua exigindo parcela paga. |
| D2 | Primeira parcela incluída (issue D1) | A) a da competência vigente, se ainda não paga e o ciclo ainda aberto<br>B) só a partir da próxima | **A** (issue) | Evita cobrar duas vezes a parcela do mês. |
| D3 | Quitação parcial (issue D2) | A) tudo ou nada<br>B) escolher quantas parcelas pagar | **A** (issue) | B é uma v2 e cabe em outro item. |
| D4 | Credor recusa (issue D3) | A) as parcelas voltam a ser devidas e o devedor é avisado; o envio pode ser refeito<br>B) a quitação fica pendente até alguém agir | **A** (issue) | Estado final claro, sem parcela em limbo; é o que a 075 já faz com a recusa (D6 dela). |
| D5 | Aceite do credor | A) **um aceite só** para o lote inteiro (aceita ou recusa todas as parcelas juntas)<br>B) o credor decide parcela a parcela | **A** | Um Pix, um comprovante, uma decisão; B contradiz o "tudo ou nada" da D3. |
| D6 | Parcela do lote cujo ciclo fecha antes do aceite | A) o lote inteiro **expira** como na 075 (D3 dela): quem paga volta ao acerto cheio<br>B) só a parcela do ciclo fechado cai e as demais seguem | **B** | Com A, o fechamento do ciclo do mês descartaria a quitação de parcelas de anos futuros. Com B o credor aceita o que ainda é decidível e o resto fica. Aprovar no specify. |
| D7 | Quem já tem adiantamento avulso pendente em parte das parcelas | A) a quitação **exclui** essas parcelas do total (R3) e o credor decide cada uma separadamente<br>B) bloquear a quitação até resolver | **A** | Casa com R3 e não trava o devedor por causa de uma parcela. |

## 4. Fora de escopo desta feature

- **Quitação parcial** (escolher quantas parcelas): v2, outro item (D3).
- **Desconto por pagar à vista:** o valor é nominal (R2).
- Mudar o adiantamento avulso da 075 (elegibilidade, travas, telas), o acerto do ciclo, o índice único do acerto ou o selo do ciclo.
- Pagar parcela do ponto de vista do credor (`pay()` em ciclo futuro): continua proibido (D1-B descartada).
- WhatsApp: a 075 deixou de fora (item 168); aqui também só o sino.
- App Flutter (074): herda o contrato depois.
