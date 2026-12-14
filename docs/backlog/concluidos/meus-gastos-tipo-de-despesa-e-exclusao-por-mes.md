# Meus gastos: tipo de despesa (À Vista, Parcelada, Fixa) e exclusão por mês

ID: 183
Origem: pedido do usuário em 2026-12-13, depois de "Meus gastos" (item 170, v1.13.0) e da categoria sugerida (item 171, v1.14.0): o lançamento individual não permitia informar o tipo de despesa que o grupo já tem.
Criado em: 2026-12-13
Prioridade: MEDIA
Status: Concluído (TASK-810 a 820, feature 20261213-meus-gastos-tipo-de-despesa)

## Descrição
O formulário "Adicionar despesa" de Meus gastos passa a pedir o **tipo** do lançamento individual, com a mesma semântica do grupo:
- **À Vista:** vale uma vez, no mês da data (o comportamento de antes).
- **Parcelada:** o valor é o total, dividido em 2 a 120 parcelas mensais (o rateio do grupo, `InstallmentSchedule`, com o resto na última parcela).
- **Fixa:** o valor é mensal e repete até ser encerrada.

A lista mostra o tipo em cada item (`À Vista`, `Parcelada n/N`, `Fixa`), também nas cotas de grupo (só exibição).

**Exclusão, só no lançamento individual, no mês da tela:** À Vista exclui; Fixa encerra a partir do mês da tela (os meses anteriores continuam); Parcelada só exclui enquanto o mês atual ainda é o da primeira parcela, depois disso é recusada. Tipo e nº de parcelas não mudam depois do cadastro, e a Parcelada iniciada só aceita editar descrição e categoria. **A regra dos grupos não muda.**

## Por que importa
Quem controla aluguel, assinaturas ou compras parceladas tinha de relançar o gasto todo mês.

## Desfecho
Specify, plan e tasks em `docs/feature/concluidas/202612/20261213-meus-gastos-tipo-de-despesa/`. Itens baixos da revisão de segurança (TASK-815) que ficaram sem ação: parcelada de total muito pequeno gera parcelas de R$ 0,00 e o resto na última; sem teto de lançamentos por usuário (a expansão em PHP roda a cada consulta mensal, mitigada pelo limite de 30 requisições por minuto).

Tipo sugerido: backend + frontend
