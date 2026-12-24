# Como calcular quem deve a quem quando várias pessoas pagam

**Descrição:** Quem pagou, quanto cada um deve e o saldo de cada pessoa, numa conta passo a passo: churrasco com quem pagou mais de uma vez e quem não pagou nada.

**Autoria:** Equipe Expense · Publicado e atualizado em 24/12/2026

No churrasco de sábado, quatro amigos adiantaram coisas diferentes: um pagou a carne, outro as bebidas e o carvão, outro o pão e as saladas, e o quarto não pagou nada. Um deles nem come carne. Na hora de fechar, ninguém sabe quem deve a quem. Este guia faz a conta inteira, com os números, e mostra como ela aparece no Expense.

## 1. A conta em uma linha

Para cada pessoa, o saldo é **o que ela pagou menos a soma das suas partes**. Se der positivo, ela tem a receber; se der negativo, ela deve. Três casos enganam a intuição:

- **Quem pagou mais de uma vez** soma tudo o que adiantou, não só o último gasto.
- **Quem não pagou nada** não fica quite: a parte dele em cada gasto vira dívida.
- **Quem pagou sem participar** do gasto não tem parte nele. Cada participante deve a sua parte a essa pessoa e, juntos, devem o total.

Quando só parte do grupo divide um gasto, o [guia de viagem](/guia-como-dividir-despesas-de-viagem-em-grupo.php) trata esse rateio com calma.

## 2. Os lançamentos e as contas de cada um

Os amigos são Heitor, Iara, Jonas e Kelly. Iara é vegetariana e não participa da carne.

| Gasto | Quem pagou | Valor | Quem divide | Parte de cada |
|---|---|---:|---|---:|
| Carne | Iara | R$ 360,00 | Heitor, Jonas e Kelly | R$ 120,00 |
| Bebidas | Heitor | R$ 300,00 | os 4 | R$ 75,00 |
| Carvão e gás | Heitor | R$ 80,00 | os 4 | R$ 20,00 |
| Pão, saladas e sobremesa | Jonas | R$ 120,00 | os 4 | R$ 30,00 |

O total é R$ 860,00. A parte de cada um é o valor do gasto dividido por quem participa dele, com a mesma cota para todos. Agora, por pessoa:

- **Heitor** pagou 300 + 80 = R$ 380,00. Sua parte: 120 + 75 + 20 + 30 = R$ 245,00.
- **Iara** pagou R$ 360,00. Sua parte: 75 + 20 + 30 = R$ 125,00, porque ficou fora da carne.
- **Jonas** pagou R$ 120,00. Sua parte: R$ 245,00.
- **Kelly** pagou R$ 0,00. Sua parte: R$ 245,00.

| Pessoa | Pagou | Sua parte | Saldo |
|---|---:|---:|---:|
| Heitor | R$ 380,00 | R$ 245,00 | recebe R$ 135,00 |
| Iara | R$ 360,00 | R$ 125,00 | recebe R$ 235,00 |
| Jonas | R$ 120,00 | R$ 245,00 | deve R$ 125,00 |
| Kelly | R$ 0,00 | R$ 245,00 | deve R$ 245,00 |

## 3. A prova

Confira duas igualdades. Primeiro, o total pago: 380 + 360 + 120 + 0 = 860, igual à soma das partes (245 + 125 + 245 + 245 = 860). Segundo, os saldos: 135 + 235 − 125 − 245 = 0. Eles fecham em zero porque o que alguém deve é exatamente o que outra pessoa recebe.

Se uma das contas não bater, há um gasto faltando, um gasto repetido ou alguém marcado errado.

"Pagou" aqui significa apenas quem adiantou o dinheiro na hora. Não quer dizer que o devedor já tenha acertado a sua parte.

## 4. O acerto entre as pessoas

O saldo é o resultado de cada um com o grupo todo. O Expense também mostra o acerto de cada par, abatendo o que um deve ao outro. No exemplo, ficam seis transferências:

| Quem paga | Para quem | Valor |
|---|---|---:|
| Heitor | Iara | R$ 25,00 |
| Jonas | Iara | R$ 90,00 |
| Kelly | Iara | R$ 120,00 |
| Jonas | Heitor | R$ 65,00 |
| Kelly | Heitor | R$ 95,00 |
| Kelly | Jonas | R$ 30,00 |

Jonas paga a Iara e a Heitor e, no mesmo acerto, recebe de Kelly: ele também adiantou um gasto. O passo a passo dessa comparação par a par está no [guia de viagem](/guia-como-dividir-despesas-de-viagem-em-grupo.php). O pagamento sai do aplicativo do banco de quem paga; o Expense não recebe, não guarda nem repassa dinheiro.

## 5. E quando duas pessoas pagam a mesma conta?

No Expense, cada despesa tem **um pagador**. Se Heitor e Jonas racharam o mercado, cada um pagando uma parte, lance duas despesas: uma no nome de Heitor, com o que ele pagou, e outra no nome de Jonas, com o que ele pagou. Marque os mesmos participantes nas duas. O saldo sai certo, porque a conta olha quanto cada pessoa adiantou, não quantas pessoas adiantaram.

## 6. Como fica no Expense

Cada gasto do churrasco é uma despesa do grupo. Ao lançar, o campo **Pagador** indica quem adiantou o valor, e **Quem participa desta despesa?** indica quem divide. Duas coisas valem a atenção:

- A lista de participantes já vem com **todos os membros do grupo marcados**, e o pagador já vem preenchido com a pessoa logada. Na carne, é preciso **desmarcar a Iara**. O formulário exige ao menos um participante.
- O pagador pode ficar de fora dos participantes. Foi assim que Iara pagou a carne sem entrar na divisão.

O resumo do grupo, em **Resumo financeiro**, mostra o saldo de cada pessoa, a receber ou a pagar. A divisão é igual entre os participantes, sem pesos. As regras estão em [Como a divisão funciona](/manual.php#entender-divisao) e em [Saldos](/manual.php#saldos), no manual. Se o seu caso é o de uma casa, veja também o [cenário de casa](/#cenario-casa) e o [guia da república](/guia-como-dividir-aluguel-e-contas-da-casa-em-republica.php).

## 7. Onde a conta costuma errar

- **Não desmarcar quem ficou de fora.** Se a Iara continua marcada na carne, ela ganha uma parte que não consumiu e o saldo de todos muda.
- **Pagador errado.** Quem aparece como pagador é quem recebe; um engano inverte o sentido da dívida.
- **Gasto lançado em duplicidade.** O total passa do que foi pago e todo mundo fica devendo a mais.
- **Gasto esquecido.** O saldo fecha, mas errado: quem adiantou sem lançar fica sem receber.
