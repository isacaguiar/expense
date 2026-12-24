# Revisão — Como calcular quem deve a quem quando várias pessoas pagam

## Rodada 1 — texto (2026-12-24)

Revisor independente (itens 1–4 e 7 do `checklist-revisao.md`; 5 e 6 são da rodada 2, N/A agora).

### Passada 1: FAIL em 1, 3, 4 e 7 (item 2 PASS)

Texto com 1.316 palavras. Achados:

- **Fato falso (bloqueante), item 1/7:** o texto dizia que a lista "Quem participa desta despesa?" nasce vazia e que o pagador não é incluído sozinho. No código (`ExpenseForm.tsx:85-90, 96-97`; teste `ExpenseForm*.test.tsx:254`) **todos os membros já vêm marcados** e o pagador vem como o usuário logado. A origem do erro era o **próprio plano** (fato "a conferir" repassado ao redator); o plano foi corrigido (seção "Correções ao plano"). A armadilha real é o inverso: esquecer de desmarcar quem não participou.
- **Item 3:** "os participantes devem a ele o valor inteiro" induzia a ler que cada um deve o total; o correto é cada participante deve a sua parte e, juntos, o total. "Card Saldos": "Saldos" é uma célula da faixa de valores do "Resumo financeiro" (`FinancialSummaryCard.tsx:145, 238-245`), não um card.
- **Item 4:** as seções do passo a passo refaziam a sequência do guia de viagem (par a par, "seis pares", Pix combinado) e repetiam frases literais dos guias 1 e 2; extensão acima do alvo.

Texto devolvido ao `redator` com as correções.

### Passada 2: PASS em 1, 2, 3, 4 e 7 (5 e 6 N/A)

- `php site/tools/conferir-rateio.php <pacote>/exemplo.json` → `OK exemplo fecha`, exit 0, sem NOTA (a lista de 6 transferências é a do app, `CycleSummaryService.php:323-355`).
- Tabelas do `artigo.md` comparadas com o JSON linha a linha: 4 despesas, total R$ 860,00, partes 245/125/245/245, saldos +135/+235/−125/−245, transferências 25/90/120/65/95/30.
- Fatos do produto reconferidos: participantes todos marcados e pagador = usuário logado (`ExpenseForm.tsx:85-100`), mínimo de um participante (`:153-154`), rótulos "Pagador" (`:300`) e "Quem participa desta despesa?" (`:317`), um pagador por despesa (`ExpenseController.php:678-679`), pagador fora dos participantes aceito (`CycleSummaryService.php:282-311`; `manual.php:176`), "Resumo financeiro" com saldo "a receber/a pagar" (`FinancialSummaryCard.tsx:171`, `BalanceCards.tsx:35-36`), âncoras `#entender-divisao`, `#saldos`, `#cenario-casa`.
- Item 4: sem canibalização; a única repetição literal dos guias 1 e 2 é a frase de segurança do Pix ("o Expense não recebe, não guarda nem repassa dinheiro"), que o plano manda reutilizar. Corpo: 914 palavras sem cabeçalho e traços de tabela; só prosa, 800 (alvo 800–1.000).
- Item 7: sem Pix como método, parcela, ciclo, fechamento, Histórico, preço, plano, limite, IA, nome real nem link para o guia 4.

Ressalvas não bloqueantes: "Pagador já vem preenchido com a pessoa logada" vale para despesa nova (o texto trata do lançamento); o aviso de que o saldo "fecha, mas errado" com gasto esquecido é alerta de uso, não promessa.

## Rodada 2 — página integrada (2026-12-24)

Revisor independente, sobre `site/public/guia-como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam.php`. Itens 5 e 6 e texto × página. O CSS não foi alterado neste guia.

- **Item 5: PASS.** `check-landing --quiet` 184/184; `--page guias.php --page guia-…-pagam.php` 85/85; `check-editorial` tudo OK; `conferir-rateio` OK exemplo fecha; âncoras `#entender-divisao` (`manual.php:166`), `#saldos` (`:187`) e `#cenario-casa` (`index.php:166`) existem; GET da página 200; entrada em `guias.php` e sitemap com o domínio correto.
- **Texto × página: PASS.** Nenhuma divergência de conteúdo (H1, descrição, autoria, data, parágrafos, listas, 3 tabelas e os 4 itens da seção 7). Diferenças aceitas: markdown→HTML, `R$&nbsp;`, `class="r"` na coluna Saldo e o `<title>` curto da aba ("Quem deve a quem quando várias pessoas pagam — Shared Expense", para caber nos 70 caracteres do T1).
- **Item 6: PASS com ressalvas do site.** `check-browser --pages guia-calculo --sizes 320,360,390,768,1440` → 313/323. Passam por inteiro K (82/82, sem tabela rolável), N, H, J, F, R, B, X e o conteúdo da página (h1, `R$ 860,00`, `R$ 245,00`, 3 tabelas, 1 CTA). As 10 falhas são do site, idênticas no `manual.php` (`--pages ajuda`, 314/323): C1/C2 (contraste 3,12 do botão "Criar conta grátis"), L6/W6 @768 (`logo-novemax.png`). **W1** (CLS de `MAIN.page` @360, 0,4077) é intermitente: na matriz do autor aparece também em `guias.php` (320/360/390) e, nas rodadas dos guias 1 e 2, em guia de viagem, república e `manual.php`; nesta passada do revisor não reapareceu no `manual.php`. Sem causa específica da página (CSS inalterado, sem imagem nem elemento incomum).
- Matriz do autor (`--pages guias,guia-calculo`, L,K,J,R,X,W): L 98/100, J 60/60, K 164/164, R 8/8, X 6/6, W 54/60; todas as falhas são L6/W6 @768 e W1 do site, também no índice `guias.php`.
