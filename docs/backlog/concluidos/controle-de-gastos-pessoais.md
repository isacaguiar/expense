# Meus gastos — Controle individual de despesas

ID: 170
Origem: proposta de evolução do Expense discutida em 2026-12-06
Criado em: 2026-12-06
Prioridade: ALTA
Status: Concluído

## Descrição

Criar uma visão privada chamada **Meus gastos** para reunir, por mês, a parte do usuário nas despesas compartilhadas e os lançamentos que ele registra para si. A visão deve funcionar desde o primeiro acesso de quem já participa de grupos e servir também a quem usa o Expense sozinho.

## Por que importa

O [Painel Financeiro Pessoal](../feature/concluidas/202610/20261010-painel-financeiro-pessoal/specify.md) ajuda a acompanhar valores a pagar e a receber por grupo e ciclo. Meus gastos responde quanto a pessoa gastou no mês e em quais categorias. O aproveitamento do histórico dos grupos evita digitação repetida e torna a visão útil mesmo antes do primeiro lançamento privado.

A prioridade alta é uma decisão de produto. A entrega amplia o uso do Expense entre os acertos dos grupos e cria a base para o futuro orçamento pessoal. O item fica aberto para priorização e promoção pelo SDD.

Tipo sugerido: backend e frontend web

## Primeira entrega

- Adicionar **Meus gastos** à navegação autenticada fora do contexto de grupo. Abrir no mês atual e permitir navegar pelos meses anteriores, com total do mês, totais por categoria e lista detalhada. Cada item mostra descrição, data, valor da cota ou do lançamento e origem **Pessoal** ou nome do grupo. Oferecer filtros por origem e categoria, com indicação clara quando estiverem em uso.
- Permitir criar, editar e excluir logicamente lançamentos privados com descrição, data, valor positivo em reais e categoria. Após salvar, atualizar o mês afetado. Se a edição mover o lançamento de mês, os dois meses devem refletir a mudança. No estado vazio, oferecer a ação de adicionar uma despesa, inclusive para quem está sem grupos.
- Começar com categorias predefinidas, como Alimentação, Moradia, Transporte, Saúde, Lazer e Outros, além de **Sem categoria**. As cotas compartilhadas entram como **Sem categoria** até o usuário classificá-las na própria visão. A escolha é privada e persiste para as parcelas e ocorrências da mesma despesa de origem. O [item 024, categoria da despesa no grupo](expense-campo-categoria.md), pode seguir em separado.
- Entregar primeiro na web responsiva. O backend centraliza a consolidação mensal e a validação, com contrato reutilizável pelo Flutter quando houver entrega móvel. Prever carregamento, mês vazio, falha de consulta com possibilidade de tentar novamente e falha ao salvar com preservação dos dados digitados.

## Regras de cálculo e acesso

- O gasto compartilhado é a **cota original atribuída ao usuário em cada ocorrência**, calculada pelo backend com as regras de rateio e arredondamento existentes. Quem adiantou o total entra pela própria cota quando também participa do rateio. Se a pessoa apenas pagou por outros e ficou sem cota, o gasto pessoal dela é zero.
- Usar o **mês civil da data da ocorrência**. Em parceladas, usar a data prevista de cada parcela. Em recorrentes, usar a data de cada ocorrência. Em lançamentos privados, usar a data informada. Um ciclo de grupo pode atravessar dois meses e contribuir para ambos. Exibir o mês atual mesmo quando o ciclo em foco de um grupo é anterior.
- Pix, acertos líquidos, reembolsos, comprovações, adiantamentos aceitos e quitações são movimentações de pagamento. A cota continua entrando uma vez no mês da ocorrência, inclusive quando a parcela já nasceu quitada ou foi antecipada. O papel de responsável pelo pagamento de outra pessoa, por si só, mantém a cota com o participante do rateio.
- Consultar as ocorrências autorizadas na origem, com identidade estável por despesa e ocorrência. Reutilizar as regras de parcelas, recorrências e histórico selado do backend. O `GET /api/me/overview` é uma referência de regras e permissões, mas os seus itens se limitam ao ciclo em foco e a cota retornada pode vir líquida de adiantamento.
- Consultar, classificar e alterar dados privados no escopo autenticado do titular. Para dados compartilhados, respeitar as permissões vigentes na origem, inclusive após saída, remoção ou exclusão de grupo. A visão deve omitir ocorrências às quais a pessoa perdeu acesso e preservar seus lançamentos privados. Tratar os registros pessoais no fluxo de exclusão de conta e evitar valores, descrições e identificadores em eventos de analytics.

## Critérios de aceite

| Cenário | Resultado esperado |
|---|---|
| Dois grupos, com cotas de R$ 100 e R$ 80, mais lançamento privado de R$ 50 no mesmo mês | O total é R$ 230. A lista identifica cada origem e a soma das categorias reconcilia com o total. |
| Compra de R$ 300 dividida em três, paga pelo próprio usuário ou por outro participante | A cota do usuário é R$ 100 em ambos os casos. Receber ou pagar o acerto mantém o total de gastos. |
| Parcelada com três cotas de R$ 40 em meses distintos e uma parcela adiantada | Cada mês recebe R$ 40 pela data prevista da sua parcela. O Pix do adiantamento gera zero lançamentos adicionais. |
| Despesa recorrente e parcela retroativa já quitada | Cada ocorrência válida entra uma vez no seu mês. Pagamento e mudança de ciclo em foco preservam o valor da cota. |
| Ciclo de grupo abrange a virada de mês, ou há um mês anterior selado | Cada ocorrência aparece no mês da sua data, com valores históricos autorizados preservados no período selado. |
| Usuário sem grupos cria, edita, muda a data e exclui um lançamento | Os valores dos meses envolvidos são atualizados e o lançamento fica visível apenas para o titular. |
| Duas pessoas classificam a mesma despesa compartilhada em categorias diferentes | Cada uma vê a sua categoria. O valor, o rateio e a despesa no grupo permanecem iguais. |
| Outra conta tenta ler ou alterar um lançamento ou uma classificação privada, ou acessa uma ocorrência compartilhada sem permissão | A API recusa sem expor dados. A mesma regra vale para listas, totais e filtros. |
| Falha de rede durante a consulta ou o lançamento | A tela explica a falha e permite repetir a operação. Os dados já digitados permanecem no formulário. |

## Sequência proposta e validação

1. Na promoção, confirmar com exemplos reais como recuperar cotas originais no histórico aberto e selado, inclusive no legado. Definir a consulta mensal aditiva, a paginação e o contrato para lançamentos e categorias privadas. Medir a consulta com vários grupos e meses de histórico para evitar carregar todos os ciclos ou fazer uma chamada do cliente por grupo.
2. Implementar a consolidação mensal, os lançamentos privados e a classificação no backend. Cobrir as regras da tabela com testes de integração, incluindo isolamento entre contas, alterações na origem, exclusão de conta e não regressão de acertos e do Painel Financeiro Pessoal.
3. Entregar a tela web e validar os fluxos completos com uma conta sem grupos e outra com despesas compartilhadas, parceladas e privadas. Conferir a reconciliação entre os valores da lista, os filtros e os totais, além do comportamento em celular e desktop.

## Evolução posterior

Depois da primeira entrega, priorizar limites mensais por categoria e exibição de gasto, limite e valor disponível. Avaliar conforme o uso a recorrência de lançamentos privados, comparações entre meses e exportação. Renda, saldo bancário, Open Finance e conciliação de cartão ficam para uma discussão própria.

## Resolução
Concluído em: 2026-12-11
Feature: docs/feature/concluidas/202612/20261206-controle-de-gastos-pessoais/   (arquivada após o merge do PR #335 em `dev` — `ADR-009`)
Tasks: TASK-708 a TASK-727
PRs: https://github.com/isacaguiar/expense/pull/335
