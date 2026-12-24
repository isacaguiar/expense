# Plano do artigo — Como calcular quem deve a quem quando várias pessoas pagam

Pacote: `docs/editorial/artigos/20261224-como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam/` · Autor: `editor-chefe` (gravado pelo orquestrador) · Status: aguardando PORTÃO 1

## Decisão

**CRIAR, com recorte estreito e condicional.** A conta "pagou − sua parte" já está nos guias 1 e 2, mas só em cenários em que cada pessoa pagou uma coisa e todo pagador participa do próprio gasto. O tema da pauta tem busca própria e três casos que nenhum guia mostra. Uma página que repetisse saldo e acerto como método único seria CONSOLIDAR/REJEITAR. O valor é **moderado**. Alternativa: REJEITAR e acrescentar link cruzado nos guias 1 e 2 (ATUALIZAR de duas linhas). Se o recorte parecer fino demais, a saída é REJEITAR, não alargar o texto.

## Valor exclusivo

1. **Pagador que não participa** da própria despesa (permitido pelo app). Hoje só há uma frase em `manual.php:176` e `index.php:302`.
2. **Quem pagou mais de uma vez e quem não pagou nada**, na mesma tabela (guias 1 e 2 têm um pagador por pessoa).
3. **Várias pessoas pagando a mesma conta**: o app aceita **um pagador por despesa** (`ExpenseController.php:678`; `ExpenseForm.tsx:299-314`). Conta paga em partes por duas pessoas vira dois lançamentos (orientação, não recurso do produto).
4. **Armadilha do formulário (corrigida em 2026-12-24, ver "Correções ao plano"):** "Quem participa desta despesa?" vem com **todos os membros marcados** e o pagador vem como o usuário logado (`ExpenseForm.tsx:85-97`). O erro a evitar é esquecer de **desmarcar** quem não participou do gasto.
5. **O método como auditoria**: total pago = soma das partes; saldos somam zero.

## Vizinhos considerados e fronteira

| Vizinho | O que já cobre | Fronteira deste guia |
|---|---|---|
| Guia 1, viagem | rateio parcial, saldo, acerto par a par | Não reensinar rateio parcial; só como consequência (a carne), com link. |
| Guia 2, república | fixa/à vista/parcelada, Fechar o mês, Histórico | Sem parcela, fixa, ciclo ou Histórico; linkar na primeira vez que surgirem. |
| Guia 4, Pix (pauta) | saldo, QR Code, Copia e Cola, comprovante | **Termina no saldo e na lista de acertos.** Uma frase: o pagamento acontece no banco de quem paga; o Expense não move dinheiro. Sem link até o guia 4 existir. |
| Home | `cenario-casais` l.154, `cenario-casa` l.166, trips l.192-218, exemplo l.459-472 | Nomes e valores novos; ligar ao `/#cenario-casa` só como "se a sua é uma casa". |
| `recursos.php:37,43-46` | cota sem peso; saldo por pessoa | Mesmo vocabulário: "saldo", "a receber", "a pagar". |
| `manual.php` | `#entender-divisao` 166, `#rateio-parcial` 173, `#saldos` 187, `#pagar` 195 | Linkar `#entender-divisao` e `#saldos`; não parafrasear. |
| `precos.php` / `config.php` | limite de grupos | Não citar preço, limite nem Pro. CTA padrão (`guia-cta.php`). |

## Estrutura

Abertura situacional: churrasco de sábado, quatro amigos adiantam coisas diferentes e um deles não paga nada. Resposta curta: para cada pessoa, some o que pagou, some a parte dela e subtraia.

1. A conta em uma linha (saldo = pagou − soma das partes; três perfis que quebram a intuição).
2. Os lançamentos do exemplo (tabela: gasto, quem pagou, valor, quem divide).
3. Passo 1: quanto cada pessoa pagou (soma por pagador).
4. Passo 2: a parte de cada pessoa (grade gasto × pessoa, com a célula vazia da Iara na carne).
5. Passo 3: o saldo e a prova (Pagou / Sua parte / Saldo; saldos somam zero; total pago R$ 860,00 = soma das partes).
6. Passo 4: o acerto (lista par a par igual à do app; o grupo pode combinar menos Pix).
7. E quando duas pessoas pagam a mesma conta? (um pagador por despesa, dois lançamentos).
8. Como fica no Expense (Pagador, "Quem participa desta despesa?" vem com todos marcados, item "Saldos", abas Saldo / À pagar; link para o manual).
9. Onde a conta costuma errar (não desmarcar quem ficou de fora; pagador errado; gasto repetido; gasto esquecido).

Sem seção sobre parcelas e sem Pix. Extensão como a dos guias 1 e 2 (cerca de 5 tabelas).

## Fatos do produto a conferir (com arquivo)

1. Saldo = pagou − parte, por despesa: `CycleSummaryService.php:268-312` (parte = valor ÷ participantes, l.283; pagador-participante pulado, l.287-289).
2. Pagador fora dos participantes é aceito e gera dívida de todos os participantes: `CycleSummaryService.php:287-311`; `manual.php:176`; `ExpenseController.php:679-680`.
3. Um pagador por despesa: `ExpenseController.php:678`; `ExpenseForm.tsx:299-314`. Texto: "lance cada parte como uma despesa", sem prometer divisão de pagamento.
4. Participantes: `ExpenseForm.tsx:85-90` marca todos os membros ao carregar; `:96-97` o pagador vem como o usuário logado; `:153` exige ao menos um; rótulos `:300` e `:317`. (Corrigido, ver "Correções ao plano".)
5. Resumo: "Resumo financeiro" ("Total do grupo", "Pago pelo grupo", "A pagar pelo grupo", "Saldos"), abas "Saldo" e "À pagar" (`FinancialSummaryCard.tsx:171, 224-245, 266-269`); "R$ X a receber"/"a pagar" (`BalanceCards.tsx:35-36`). Grafia da aba: "À pagar", como no código.
6. **"Pago pelo grupo" ≠ "quanto cada pessoa pagou"** (`CycleSummaryService.php:246-250`; `ExpenseController.php:1473-1475`). A coluna da tabela se chama "Pagou" e não é ligada ao card "Pago pelo grupo"; se citar o card, frase neutra como nos guias 1 e 2. (O `revisor` reconfere.)
7. O saldo não muda quando os Pix saem; é "Prévia" até fechar (`FinancialSummaryCard.tsx:162, 193-199`). Pertence ao guia 4: **cortar daqui.**
8. Acerto par a par: `CycleSummaryService.php:323-355`.
9. Divisão igual, sem peso: `manual.php:169-171`, `recursos.php:37`.
10. Pix sai do banco de quem paga; o Expense não move dinheiro: `manual.php:141-143`. Reutilizar a frase dos guias 1 e 2.
11. Não afirmar: ordem dos cartões na tela, formato de "Meu saldo" na Minha visão, nada sobre ciclo/fechamento.

## Exemplo numérico (churrasco de sábado)

Quatro amigos: Heitor, Iara, Jonas, Kelly.

| Gasto | Quem pagou | Valor | Quem divide | Parte de cada |
|---|---|---|---|---|
| Carne | Iara | R$ 360,00 | Heitor, Jonas, Kelly (Iara é vegetariana e não participa) | R$ 120,00 |
| Bebidas | Heitor | R$ 300,00 | os 4 | R$ 75,00 |
| Carvão e gás | Heitor | R$ 80,00 | os 4 | R$ 20,00 |
| Pão, saladas e sobremesa | Jonas | R$ 120,00 | os 4 | R$ 30,00 |

Total R$ 860,00.

| Pessoa | Pagou | Sua parte | Saldo |
|---|---|---|---|
| Heitor | 380,00 (300 + 80) | 245,00 (120 + 75 + 20 + 30) | recebe 135,00 |
| Iara | 360,00 | 125,00 (75 + 20 + 30) | recebe 235,00 |
| Jonas | 120,00 | 245,00 | deve 125,00 |
| Kelly | 0,00 | 245,00 | deve 245,00 |

Prova: 135 + 235 − 125 − 245 = 0; total pago 860 = soma das partes.

Acerto par a par (o que o app mostra), seis transferências: Heitor→Iara 25,00; Jonas→Iara 90,00; Kelly→Iara 120,00; Jonas→Heitor 65,00; Kelly→Heitor 95,00; Kelly→Jonas 30,00.

Exemplo trabalhado: Heitor e Iara. Iara deve R$ 95,00 a Heitor (bebidas 75 + carvão 20) e Heitor deve R$ 120,00 a Iara (carne); diferença R$ 25,00, de Heitor para Iara.

`conferir-rateio.php`: `OK exemplo fecha`, sem NOTA (lista idêntica à do app). Jonas paga e recebe no mesmo acerto: uma frase. Alternativa de três Pix (Kelly→Iara 235, Kelly→Heitor 10, Jonas→Heitor 125), opcional, só como "o grupo pode combinar".

## Ligação com home e cadastro

- Home: frase ligando ao `/#cenario-casa`; guias 1 e 2 como links de contexto.
- CTA: `guia-cta.php` padrão (`signup_click`, `final`); sem CTA próprio. Sem preço, plano ou limite.

## Slug e metadados

- Slug: `como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam`
- H1: "Como calcular quem deve a quem quando várias pessoas pagam"
- `<title>` curto (limite T1 de 70 com " — Shared Expense"), por exemplo "Quem deve a quem quando várias pessoas pagam — Shared Expense".
- Descrição: "Quem pagou, quanto cada um deve e o saldo de cada pessoa, numa conta passo a passo: churrasco com quem pagou mais de uma vez e quem não pagou nada."
- Publicado e atualizado: 2026-12-24. Autoria "Equipe Expense", sem citar IA.
- Entrada em `site/src/guias.php` depois do guia 2; URL no `sitemap.xml`.

## Riscos

1. Canibalização dos guias 1 e 2 (risco principal): `revisor` confere que as seções 3 a 6 não reexplicam o guia 1 e o linkam.
2. Terminologia "Pagou" (adiantou) ≠ "Pago pelo grupo" (credor confirmou).
3. Nada toca preço, plano ou promessa do produto.

## Correções ao plano (2026-12-24, depois da revisão rodada 1)

O `revisor` achou no código que o plano estava errado num fato e que o texto precisava ser mais enxuto:

- **Participantes não nascem vazios.** `ExpenseForm.tsx:85-90` faz `setParticipantIds(res.data.map(member => member.id))`: todos vêm marcados, e o pagador vem como o usuário logado (`:96-97`). O teste `ExpenseForm*.test.tsx:254` fixa isso. A armadilha é o inverso: esquecer de desmarcar quem não participou (a Iara na carne). Continua verdade: o formulário exige ao menos um participante (`:153-154`) e o pagador pode ficar fora dos participantes.
- **"Saldos" não é um card:** é uma célula da faixa de valores do resumo que abre as abas "Saldo" e "À pagar" (`FinancialSummaryCard.tsx:145, 238-245`). O texto não chama de card.
- **Dívida do participante:** cada participante deve a **sua parte**; juntos devem o total. Nada de "o valor inteiro".
- **Extensão e repetição:** alvo de 800 a 1.000 palavras de corpo; as seções do passo a passo linkam o guia de viagem em vez de reensinar o acerto par a par, sem repetir literalmente as frases dos guias 1 e 2.
