# Saldo do grupo e soma das linhas por despesa divergem em R$ 0,01: o resumo do ciclo arredonda uma vez, só no fim

ID: 199
Origem: feature 20261215-web-usa-rateio-do-backend (TASK-869, validação local de 2026-12-17): `backend/app/Services/CycleSummaryService.php:190`, `:283`, `:316`, `:347`
Criado em: 2026-12-18
Prioridade: BAIXA
Status: Aberto

## Descrição
Na validação local, um grupo com duas pessoas e três despesas abertas no mesmo ciclo mostrou "R$ 66,81 a receber / a pagar" no saldo, enquanto os valores por pessoa de cada linha, arredondados, somam R$ 66,82:

| Despesa | Valor da quota | Por pessoa, sem arredondar | Por pessoa, mostrado |
|---|---|---|---|
| À Vista R$ 100,00 | 100,00 | 50,000 | 50,00 |
| Parcelada 3x R$ 100,00, 1ª parcela | 33,33 | 16,665 | 16,67 |
| À Vista R$ 0,29 | 0,29 | 0,145 | 0,15 |
| **Soma** | | **66,810** | **66,82** |

O `CycleSummaryService` arredonda o `valuePerPerson` de cada linha (`:190`, `round($entry['value'] / $participantsCount, 2)`), mas o saldo e os acertos somam o valor **sem arredondar** (`$valuePerPerson = $entry['value'] / $participantsCount`, `:283`) e arredondam uma vez no fim (`round($balance['balance'], 2)`, `:316`; `round($amount - $reverse, 2)`, `:347`). É uma consequência do desenho, e arredondar só no fim é a conta mais exata, então isto não é erro de aritmética. O código já admite um resíduo de R$ 0,01 no adiantamento aceito (`:297-298`). O que falta é a regra dizer qual dos dois números manda quando alguém confere as linhas contra o total.

Inferido, não reproduzido: o item 075 (`concluidos/pagamento-individual-por-despesa.md`) descreve o Pix de "Pagar esta despesa" com "a parte dele (valor da parcela ÷ participantes, mesmo arredondamento do resumo)". Quem quitar as três despesas assim paga 66,82 enquanto o saldo pede 66,81, e sobra R$ 0,01 que a conta do acerto precisa tratar. Reproduzir pede um banco de teste e um teste de `CycleSummaryService` com esse trio de despesas; o contêiner da validação já foi removido.

Decisão a tomar no specify: (a) manter a conta e dizer na regra e na tela que o saldo é a soma exata arredondada no fim e as linhas são informativas; ou (b) arredondar por linha e somar as linhas arredondadas, de modo que o saldo bata com o que a tela mostra, ao custo de até R$ 0,005 por linha em relação à conta exata.

## Por que importa
Uma diferença de R$ 0,01 que quem confere conta por conta pode estranhar, e que pode gerar uma dúvida de suporte. Sem efeito no dinheiro além do centavo. Não é regressão da feature 20261215 (o `CycleSummaryService` não foi tocado por ela) nem do item 070.

Tipo sugerido: backend
