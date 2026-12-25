# Plano do artigo — Como acertar despesas em grupo pelo Pix

Pacote: `docs/editorial/artigos/20261224-como-acertar-despesas-em-grupo-pelo-pix/` · Autor: `editor-chefe` (gravado pelo orquestrador) · Status: aguardando PORTÃO 1

Todos os caminhos abaixo são relativos à raiz do repositório. O `editor-chefe` leu cada fato do app no código; o orquestrador reconferiu os de maior peso (fatos 5, 6 e 8) e o exemplo foi rodado em `conferir-rateio.php` (`OK exemplo fecha`, sem NOTA).

## Decisão

**CRIAR.** O guia tem recorte próprio: o caminho da lista "quem paga a quem" até o Pix de cada linha e o comprovante. Os guias 1 a 3 só citam o Pix numa frase ("quem deve usa o QR Code ou o Pix Copia e Cola... o Expense não move dinheiro"). O manual e Recursos listam recursos soltos; nenhuma página liga os passos nem explica o que o app mostra em cada estado. Valor: moderado a bom.

## Valor exclusivo

1. **Cada Pix é uma linha da lista par a par, não o saldo.** Quem tem saldo de −R$ 540 pode ter de fazer três Pix. `PayableSettlementList.tsx:338-341` chama `onPayWithPix(settlement)`; `Payments.tsx:655-661` passa `amount={pixTarget.settlement.amount}`.
2. **Quando o botão aparece.** "Pagar com Pix" e "Enviar comprovante" só existem com o ciclo **fechado e não encerrado**. Com o ciclo em andamento o devedor vê "Disponível após o fechamento do ciclo." (`PayableSettlementList.tsx:157, 353-357`; `Payments.tsx:606-609`). Nenhum guia nem o manual diz isso.
3. **De quem é a chave e o que o app não faz.** O QR sai da chave do credor, com o valor do acerto. O app não confirma o Pix no banco. O comprovante é imagem que o devedor anexa.
4. **Duas coisas com o mesmo ar:** "Pago pelo grupo" é a soma das despesas que o credor marcou como pagas; "Valores pagos" e "Comprovante enviado" são acertos com comprovante do devedor.
5. **O saldo não muda quando os Pix saem; é "Prévia" até fechar** (pendência herdada do guia 3).
6. **Privacidade da chave** (`share_contact`) e o que um código Pix expõe: a chave.

## Vizinhos considerados e fronteira

| Vizinho | O que já cobre | Fronteira deste guia |
|---|---|---|
| Guia 1, viagem (seção 5) | rateio parcial; acerto par a par; Pix numa frase | Não reensinar rateio nem a comparação par a par; linkar. |
| Guia 2, república (seções 5 e 6) | fechar o mês, Histórico, Acompanhamento; Pix numa frase | Não explicar ciclo nem parcelas; só "o ciclo precisa estar fechado", com link para `/manual.php#fechar-ciclo`. |
| Guia 3, quem deve a quem (seção 4) | saldo, prova, lista par a par | Termina na lista. O guia 4 parte dela. Não repetir tabela de saldo nem prova. |
| `manual.php` `#chave-pix` 125-144, `#pagar` 195-219, `#fechar-ciclo` 221-239, FAQ 297-320 | cadastro da chave; "Quem deve usa o QR Code..."; aceite do responsável; privacidade | Linkar `#chave-pix`, `#pagar`, `#fechar-ciclo`. Não parafrasear o aceite do responsável nem Adiantar parcela. |
| `recursos.php:47-48, 70-71` | "Acerto pelo banco, via Pix", "Comprovante com histórico", "Quem paga por você", "Contato sob o seu controle" | Mesmo vocabulário; o guia é o passo a passo com números. |
| `index.php:334-338` (FAQ "O aplicativo faz o Pix por mim?") e exemplo da home (455-472) | "Não. ... não recebe, não guarda e não repassa dinheiro" | Reutilizar a ideia, com nomes e valores novos. |
| `precos.php`, `config.php` | planos e limite | Não citar preço, limite nem Pro. CTA padrão de `guia-cta.php`. |

Fora de escopo (1 a 2 frases e link, no máximo): Adiantar minha parte e Quitar despesa (também geram Pix, `Payments.tsx:655-693`); aceite/recusa do comprovante de quem paga por outra pessoa; Histórico de comprovantes.

## Estrutura (alvo: 900 a 1.000 palavras de corpo, cerca de 4 tabelas)

Abertura situacional: fim de semana na casa de praia, a lista de "quem paga a quem" está pronta e falta o Pix. Resposta curta: cada linha da lista é um Pix, com o valor do acerto, pelo banco de quem paga; depois, anexe o comprovante.

1. **Cada linha da lista é um Pix.** Por que não pago meu saldo de uma vez? Exemplo (tabela de despesas e de saldos/lista enxuta). Ulisses deve R$ 540 e faz três Pix. Link ao guia 3 (conta) e ao guia 1 (par a par).
2. **Quando o Pix fica disponível.** Ciclo em andamento é "Prévia"; depois do fechamento, em **Pagamentos**, aba "Valores a pagar", surgem "Pagar com Pix" e "Enviar comprovante". Link `/manual.php#fechar-ciclo`.
3. **Pagar com Pix: QR Code ou Copia e Cola.** Janela "Pagar {nome}", "R$ X via Pix", "Escaneie com o app do seu banco ou copie o código abaixo.", botão "Copiar código Pix" / "Copiado!". A chave é a do credor; o valor vem do acerto. Sem chave: "{nome} ainda não cadastrou uma chave Pix." Chave inválida: o app recusa. O pagamento acontece no aplicativo do banco; o Expense não move dinheiro.
4. **Comprovante.** "Enviar comprovante": imagem JPG, PNG, GIF ou WEBP até 5 MB, descrição opcional até 500 caracteres. Estado "Comprovante enviado", acerto vai para "Valores pagos", "Ver comprovante" abre um modal. O app não confere o Pix no banco.
5. **O que muda e o que não muda na tela.** O saldo não muda quando o Pix sai ("Prévia" ou "Definitivo"). "Pagou a você" é rótulo do credor. "Pago pelo grupo" só sobe quando o credor marca a despesa como paga ("Confirmar pagamento"). O ciclo só vai para o Histórico com as despesas pagas e comprovante em cada par.
6. **Privacidade da chave.** "Mostrar meu Pix e WhatsApp aos membros dos meus grupos". Mesmo desligado, o código gerado contém a chave. Link `/manual.php#chave-pix`.
7. **Antes de pagar (lista curta, a primeira a cortar se passar de 1.000 palavras):** conferir nome e valor no app do banco; pagar uma linha por vez; guardar o comprovante; sem chave do credor, pagar por outro meio e ainda enviar o comprovante. Sem conselho de segurança do Pix.

Fechamento: CTA padrão (`guia-cta.php`).

## Fatos do produto (arquivo:linha lido)

1. **Chave do credor, valor do acerto.** `PixController.php:16-27` (gera com a chave de quem recebe), `:48` (`setAmount`), `:59-62` (devolve `qrcode` e `copiacola`); `Payments.tsx:200-216`; `PixPaymentDialog.tsx:48-92`.
2. **Permissão.** Só quem compartilha grupo com o credor gera o código (`PixController.php:21-23, 69-74`). Não olha `share_contact`.
3. **Chave tipada e CRC.** Inválida: `PixController.php:35-41`; sem chave: `:29-31`; CRC16: `PixPayload.php:103, 108-127`; aviso: `PixKeyAlert.tsx:66`; tipos no perfil: `Profile.tsx:366-380`, `manual.php:128-130`.
4. **Janela do Pix.** `PixPaymentDialog.tsx:100-104, 131-133, 151`; o diálogo "Não confirma pagamento nem altera `Quota.paid`" (`:42-47`).
5. **Onde o devedor abre.** Menu "Pagamentos" (`GroupSidebar.tsx:35`); abas "Valores a pagar (n)" e "Valores pagos (n)" (`PaymentSettlementsPanel.tsx:112-114`, repartição por `confirmedAt`); botões "Pagar com Pix" (`PayableSettlementList.tsx:340`), "Enviar comprovante" e "Reenviar comprovante" (`:348`), só para o devedor ou quem paga por ele (`:128-138`); só com `canConfirm` (ciclo `closed`/`closed_manually` e não encerrado, `Payments.tsx:606-609`); texto "Disponível após o fechamento do ciclo." / "Ciclo encerrado." (`:353-357`); rótulos "Ciclo fechado", "Ciclo em andamento", "Fechado (revisável)" (`useGroupCycle.ts:158-161`); "Fechar mês"/"Reabrir mês" (`ExpenseManager.tsx:637, 641`).
6. **Envio do comprovante.** Janela `Payments.tsx:812-814`; backend `ExpenseController.php:1858-1865` (campo `comprovante`, descrição até 500); `ProofStorage.php:34` (`mimes:jpg,jpeg,png,gif,webp|max:5120`, 5 MB), mensagem `:37-38`; seletor `PaymentProofFields.tsx:46-53` (`accept="image/*"`); só com ciclo fechado e não encerrado `ExpenseController.php:1883-1892`; teto de histórico em `SettlementConfirmationService.php:26, 30` (não citar o número).
7. **Quem vê.** Chip "Comprovante enviado" com link (`PayableSettlementList.tsx:268-289`); modal `useProofViewer.tsx:22-41`, `ProofViewerDialog.tsx:32`; URL assinada de 30 minutos (`SettlementConfirmation.php:131-141`, ADR-005; `ProofDownloadController.php:14-21`); histórico/recusa só às partes (`CycleSummaryService.php:454-470`). Não afirmar mais que "membros do grupo veem o estado e o link".
8. **Comprovante do próprio devedor não passa pelo aceite do credor.** Estado `sent` (`SettlementConfirmation.php:76-87`). Só o de quem paga por outra pessoa fica "Aguardando aceite do credor" e pode ser "Aceito pelo credor" ou "Recusado por {nome}" (`PayableSettlementList.tsx:248-266`; `manual.php:229-238`). **No máximo uma frase** no guia, com link para `/manual.php#fechar-ciclo`. O texto não pode dizer "o credor confirma que o Pix chegou".
9. **O saldo não muda quando o Pix sai.** `CycleSummaryService.php:267-312` (balances e settlements só de despesas e adiantamentos aceitos); o comprovante é só decoração dos acertos (`:420-447`); comentário `:271-277`; o acerto muda de aba (`PaymentSettlementsPanel.tsx:87`).
10. **Prévia e Definitivo.** `FinancialSummaryCard.tsx:162, 198`; resumo em Despesas (`ExpenseManager.tsx:49`), rótulo "Resumo financeiro" (`FinancialSummaryCard.tsx:171`).
11. **"Pago pelo grupo".** `FinancialSummaryCard.tsx:226`; `CycleSummaryService.php:248` (`totals.paid` = despesas com `paid=true`); quem marca é o credor, "Confirmar pagamento" (`ExpenseController.php:1473-1475`; `Payments.tsx:561, 632-634`; `usePaymentActions.ts:96-99`); chip "Paga"/"Pendente" `Payments.tsx:465`.
12. **Encerramento e Histórico.** Exige nada pendente em `totals.pending` e todo par com comprovante válido (`CycleSummaryService.php:493-540`, em especial `:509-512, 522-537`); `CycleSealingService.php:31`. Consequência: "combinar menos Pix" do que a lista faz os comprovantes não casarem com os pares e o ciclo não encerra sozinho.
13. **Rótulos do credor.** "Deve pagar a você" e "Pagou a você" (`PayableSettlementList.tsx:237`).
14. **Privacidade.** `Profile.tsx:418, 423-424` (ligada por padrão `User.php:70`); desligada, Pix e WhatsApp saem das respostas aos outros membros, e-mail e foto continuam (`ContactPrivacy.php:10-14, 31-42`); lista de membros manda só `has_pix` (`GroupMemberController.php:33-40`); `manual.php:134-138, 305-311`. Quem divide grupo ainda gera o código, que contém a chave.
15. **O app não move dinheiro.** `manual.php:141-143, 297-303`; `index.php:334-338`; `recursos.php:47`. Frase para reaproveitar: "O pagamento acontece direto entre as pessoas, pelos bancos delas. O Expense não recebe, não guarda nem repassa dinheiro."
16. **Quem paga por outra pessoa.** "Quem paga por mim", "Eu pago por…" (`GroupMembersForm.tsx:383, 386`), "Quem paga por você" (`:289`; `PaymentResponsibleDialog.tsx:140`). No guia, no máximo uma frase.

Não afirmar: nome do beneficiário que o banco mostra; se o QR é de uso único; se o banco deixa editar o valor; tempo para o Pix cair; limites do banco.

## Exemplo numérico (fim de semana na casa de praia)

Nomes novos: **Renata, Sérgio, Tânia, Ulisses** (nenhum aparece nos guias 1 a 3 nem na home).

| Gasto | Quem pagou | Valor | Quem divide | Parte de cada |
|---|---|---|---|---|
| Aluguel da casa de praia | Renata | R$ 1.200,00 | os 4 | R$ 300,00 |
| Mercado | Sérgio | R$ 480,00 | os 4 | R$ 120,00 |
| Passeio de lancha | Tânia | R$ 360,00 | Renata, Tânia e Ulisses | R$ 120,00 |

Total R$ 2.040,00.

| Pessoa | Pagou | Sua parte | Saldo |
|---|---|---|---|
| Renata | 1.200,00 | 540,00 (300 + 120 + 120) | recebe 660,00 |
| Sérgio | 480,00 | 420,00 (300 + 120) | recebe 60,00 |
| Tânia | 360,00 | 540,00 | deve 180,00 |
| Ulisses | 0,00 | 540,00 | deve 540,00 |

Prova: 660 + 60 − 180 − 540 = 0; total pago 2.040 = soma das partes.

Lista par a par igual à do app (6 transferências): Sérgio → Renata 180; Tânia → Renata 180; Ulisses → Renata 300; Tânia → Sérgio 120; Ulisses → Sérgio 120; Ulisses → Tânia 120.

Casos trabalhados: **Ulisses** (−540 = 300 + 120 + 120, três Pix); **Tânia → Renata R$ 180,00** (QR com a chave de Renata e R$ 180,00; janela "Pagar Renata / R$ 180,00 via Pix"); Sérgio paga a Renata e recebe de Tânia e Ulisses.

`exemplo.json` (conferido):

```json
{"pessoas":["Renata","Sérgio","Tânia","Ulisses"],
"despesas":[
{"descricao":"Aluguel da casa de praia","pagou":"Renata","valor":1200,"participantes":["Renata","Sérgio","Tânia","Ulisses"]},
{"descricao":"Mercado","pagou":"Sérgio","valor":480,"participantes":["Renata","Sérgio","Tânia","Ulisses"]},
{"descricao":"Passeio de lancha","pagou":"Tânia","valor":360,"participantes":["Renata","Tânia","Ulisses"]}],
"transferencias":[
{"de":"Sérgio","para":"Renata","valor":180},{"de":"Tânia","para":"Renata","valor":180},{"de":"Ulisses","para":"Renata","valor":300},
{"de":"Tânia","para":"Sérgio","valor":120},{"de":"Ulisses","para":"Sérgio","valor":120},{"de":"Ulisses","para":"Tânia","valor":120}]}
```

## Ligação com home e cadastro

- Home: uma frase ligando a `/#exemplo` ou à FAQ `faq-pix` (`index.php:334`); sem repetir o texto da FAQ.
- CTA: `guia-cta.php` padrão (`signup_click`, `final`). Sem preço, plano ou limite.
- Links internos: guias 1, 2 e 3; `/manual.php#chave-pix`, `#pagar`, `#fechar-ciclo`.

## Slug e metadados

- Slug: `como-acertar-despesas-em-grupo-pelo-pix`. H1: "Como acertar despesas em grupo pelo Pix".
- `<title>`: "Acertar despesas em grupo pelo Pix — Shared Expense" (≤ 70 caracteres, `check-landing` T1).
- Descrição (~155): "Da lista de quem paga a quem ao Pix de cada linha: QR Code, Pix Copia e Cola e comprovante, passo a passo, com um exemplo de fim de semana."
- Publicado e atualizado: 2026-12-24. Autoria "Equipe Expense", sem citar IA. Entrada em `site/src/guias.php` depois do guia 3; URL no `sitemap.xml`. "Expense" no corpo; "Shared Expense" só no `<title>`.

## Riscos e o que o revisor deve checar

1. "O credor confirma o Pix" é falso para o comprovante do próprio devedor (fato 8). O comprovante diz ao grupo que o devedor afirma ter pago; o app não consulta o banco.
2. Nenhuma frase pode sugerir que o app confirma, recebe ou guarda dinheiro; frase explícita de que o Pix sai do aplicativo do banco.
3. Botão só depois do fechamento (fato 5): complementa, e por omissão contraria, os guias 1 e 2 e `manual.php:198`. Decisão do usuário (pergunta 1).
4. Não repetir "combinar menos Pix" dos guias 1 e 2 (fato 12).
5. "Prévia" ≠ "Pago pelo grupo". "Pagou" é palavra de coluna nos guias 1 a 3 e rótulo "Pagou a você" no app: distinguir.
6. Sem promessa de segurança do Pix, sem dica de golpe, sem "o banco confirma", sem conselho financeiro.
7. Privacidade conforme o manual: quem divide grupo ainda gera o código e ele contém a chave; não prometer que desligar esconde a chave.
8. Formatos e limite (fato 6): o seletor aceita `image/*`, mas o servidor recusa outros formatos (HEIC, por exemplo). Não dizer "qualquer imagem".
9. Terminologia: "Pagamentos", abas "Valores a pagar" e "Valores pagos", "Pagar com Pix", "Enviar comprovante", "Comprovante enviado", "Pagou a você", "Deve pagar a você", "Pagar {nome}". A aba do resumo é "À pagar", diferente de "Valores a pagar".
10. Canibalização: seções 1 e 2 não reexplicam guias 1 e 3; seção 4 não copia `manual.php#pagar`. `grep` de frases repetidas contra guias, manual e Recursos.
11. Sem preço/Pro e sem o domínio errado `novemax.expense`.
12. Achado de produto (fora do guia): o código Pix usa `setMerchantName('Novemax')` e `setMerchantCity('SAO PAULO')` fixos, com txid `NOVEMAX…` (`PixController.php:43-49`). O banco pode mostrar esse nome ao pagador. O guia não diz nada sobre o nome do beneficiário. Possível issue de backlog, só com aprovação.

## Perguntas ao usuário (PORTÃO 1)

1. **Condição do ciclo fechado.** O guia 4 vai dizer que o Pix e o comprovante só abrem depois que o ciclo fecha (os guias 1 e 2 e o manual não dizem). Recomendação: dizer.
2. **"Combinar menos Pix".** O guia 4 omite a ideia (fato 12). Propor depois, em PR separado, uma correção de uma frase nos guias 1 e 2?
3. **Comprovante de terceiro.** Uma frase só, com link ao manual. Ok?
4. **Exemplo.** Fim de semana na casa de praia (Renata, Sérgio, Tânia, Ulisses) ou outro cenário?
