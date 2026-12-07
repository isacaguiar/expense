# Specify — Meus gastos

> Visão privada para reunir as cotas do usuário nas despesas dos grupos e seus lançamentos pessoais, com total mensal por categoria. Origem: [backlog 170 — Controle individual de despesas](../../backlog/controle-de-gastos-pessoais.md).

Versão: 1.1 · Criado em: 20261206 · Status: em revisão

v1.1 (decisão D7 do plan): como o fluxo de exclusão de conta (item 072) ainda não existe, "integrar" os registros privados a ele significa entregar um serviço que apaga os lançamentos e as classificações do usuário, pronto e testado, para o 072 chamar. O fluxo em si fica no 072.

## 1. Problema

Quem usa o Expense para dividir despesas já tem parte de seu histórico no produto, mas precisa consultar grupos e ciclos individualmente e registrar em outro lugar o que gastou sozinho. Quem não participa de grupos também precisa de um ponto de partida para acompanhar seus gastos.

O [Painel Financeiro Pessoal](../concluidas/202610/20261010-painel-financeiro-pessoal/specify.md) responde quanto cada usuário tem a pagar e a receber. A consulta usa o ciclo em foco de cada grupo. O valor exibido nos itens pode vir descontado de adiantamento aceito, e parcelas nascidas quitadas ficam fora da lista. Meus gastos considera as cotas originais por mês civil, independentemente da quitação. [Ciclo em foco](../../../backend/app/Services/PersonalOverviewService.php#L70) · [Cotas e adiantamentos](../../../backend/app/Services/PersonalOverviewService.php#L199)

## 2. Requisitos

### 2.1 Consulta mensal

- Disponibilizar **Meus gastos** na navegação autenticada, fora do contexto de grupo, na web responsiva. Abrir no mês civil atual e permitir consultar meses anteriores.
- Mostrar o total do período, os totais por categoria e a lista com descrição, data, valor em reais, categoria e origem **Pessoal** ou nome do grupo. Permitir filtrar por origem e categoria. O total e os subtotais devem refletir os filtros ativos e todos os itens que correspondem a eles, inclusive os que ainda não estiverem carregados na lista.
- Mostrar carregamento, erro de consulta com opção de tentar novamente e estado vazio. Oferecer **Adicionar despesa** também para quem ainda não participa de grupos.

### 2.2 Cotas dos grupos e mês de referência

- Incluir automaticamente a cota original do usuário em cada ocorrência autorizada, com o rateio e o arredondamento vigentes. O usuário que adiantou uma despesa entra pela própria cota se estiver no rateio. Uma despesa em que ele apenas pagou por terceiros gera zero gasto atribuído a ele.
- Atribuir cada ocorrência ao mês civil da sua data. A data prevista define o mês de cada parcela, e a data de cada ocorrência define o mês de uma despesa recorrente. Um ciclo que atravessa meses civis pode contribuir para mais de um mês. [Datas das ocorrências no serviço de ciclos](../../../backend/app/Services/CycleSummaryService.php#L38)
- Preservar o valor atribuído quando houver Pix, acerto, comprovante, reembolso, adiantamento ou quitação. Incluir parcelas retroativas nascidas quitadas. O mero vínculo como responsável por pagar outra pessoa mantém a cota com o participante original.
- Refletir as correções da origem nos dados em aberto e preservar os valores históricos dos ciclos selados conforme os registros oficiais. Para dados legados com atribuição ambígua, só contabilizar cotas comprovadamente do titular. Exigir autorização da origem para exibir ou totalizar cada ocorrência, inclusive após saída ou remoção de um grupo e após a exclusão de um grupo.

### 2.3 Lançamentos e categorias privadas

- Permitir criar, editar e excluir logicamente lançamentos com descrição, data, valor positivo em reais e categoria. A data informada determina o mês. Ao mover um lançamento de mês, refletir a remoção no mês anterior e a inclusão no novo. Preservar os dados digitados se o salvamento falhar.
- Oferecer as categorias Alimentação, Moradia, Transporte, Saúde, Lazer e Outros, além de **Sem categoria**. Cotas compartilhadas começam como **Sem categoria**. A classificação feita pelo titular vale para as parcelas e ocorrências que têm a mesma despesa de origem e é independente da classificação feita por outro usuário.
- Restringir leitura, totais e alterações ao titular. Manter a privacidade dos lançamentos e das classificações perante outros usuários, inclusive administradores dos grupos. A classificação pessoal só pode ser alterada enquanto houver acesso à despesa de origem. Entregar um serviço de remoção dos lançamentos e das classificações privadas de um usuário, para o fluxo de exclusão de conta (item 072) chamar, e manter valores, descrições e identificadores fora dos eventos de analytics.

### 2.4 Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| CA-01 | Cotas de R$ 100 e R$ 80 em dois grupos e lançamento privado de R$ 50 no mesmo mês | O total é R$ 230. A origem aparece em cada item. Ao filtrar pela origem pessoal, o total é R$ 50. Em cada seleção, a soma dos subtotais coincide com o total. |
| CA-02 | Compra de R$ 300 dividida igualmente entre três pessoas | Cada participante vê R$ 100, mesmo quando ele adiantou a compra, recebeu um reembolso ou quitou o acerto. Quem apenas pagou por terceiros tem zero cota. |
| CA-03 | Três parcelas com cota de R$ 40, uma adiantada e outra nascida quitada | Cada mês previsto recebe R$ 40 uma vez. O Pix ou a confirmação do pagamento gera zero lançamentos adicionais. |
| CA-04 | Recorrência em ciclos que cruzam a virada do mês | Cada ocorrência entra uma vez no mês da sua data. A seleção independe do ciclo em foco. |
| CA-05 | Alteração em despesa aberta e consulta de ciclo selado | A despesa aberta reflete a correção. O histórico autorizado do ciclo selado preserva a cota registrada. Uma cota legada ambígua jamais é atribuída por suposição. |
| CA-06 | Usuário sem grupos cria, edita, muda o mês e exclui um lançamento | A visão continua utilizável e cada mês afetado reflete a alteração. |
| CA-07 | Duas pessoas classificam a mesma despesa de grupo | Cada pessoa vê sua categoria em todas as ocorrências da despesa. A classificação privada deixa os dados do grupo intactos. |
| CA-08 | Outra conta tenta acessar dados privados ou o usuário perde acesso a uma ocorrência do grupo | A informação fica indisponível na lista, nos totais e nas operações de alteração. Os lançamentos privados do titular continuam disponíveis a ele. |
| CA-09 | Falha de consulta ou salvamento | A tela informa a falha, oferece nova tentativa e mantém os dados digitados no formulário após falha ao salvar. |

## 3. Fora de escopo desta feature

- Limites mensais por categoria, acompanhamento de renda e saldo bancário, Open Finance, conciliação de cartão e exportação.
- Recorrência e parcelamento automáticos de lançamentos privados e criação de categorias personalizadas.
- Categoria compartilhada entre membros no cadastro da despesa de grupo, tratada no [item 024](../../backlog/expense-campo-categoria.md).
- Interface nativa Flutter e mudanças nas regras de rateio, Pix, acertos ou do Painel Financeiro Pessoal.
