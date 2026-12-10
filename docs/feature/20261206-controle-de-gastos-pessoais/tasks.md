# Tasks — Meus gastos

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261206 · Status: em revisão

Maior TASK usada antes desta feature: TASK-707 (conferido em `docs/` inteiro). Execução uma task por vez, com parada depois de cada uma. Backend inteiro antes do front (plan, ordem de execução). A nota de requisito no item 072 (plan §3.4) já foi registrada em `docs/backlog/exclusao-de-conta.md` junto com a aprovação do plan, por isso não vira task.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-708 | Criar as migrations, os models e a factory de `ex_personal_expenses` e `ex_expense_classifications`, e a constante `SpendingCategory` | backend | plan.md §3.1 | antes do deploy/migration em produção (aplica no merge em `main`, ADR-008) | Concluída |
| TASK-709 | Implementar em `PersonalSpendingService` a seleção das ocorrências vivas do mês civil (À Vista, Parcelada e Fixa) dos grupos em que o usuário é membro, e a cota `round(valor ÷ participantes, 2)` | backend | plan.md §2.1 (passos 1 a 3) | nenhum | Concluída |
| TASK-710 | Fixar com teste de paridade que o serviço devolve as mesmas ocorrências que `CycleSummaryService::entries()` na janela do mês | backend | plan.md §2.2 | nenhum | Concluída |
| TASK-711 | Ler do snapshot as ocorrências em ciclo selado e descartar a cota de snapshot antigo ambíguo | backend | plan.md §2.1 (passos 4 e 5) | nenhum | Concluída |
| TASK-712 | Incorporar ao serviço os lançamentos pessoais do mês e as classificações do usuário | backend | plan.md §2.1 (passo 6) | nenhum | Concluída |
| TASK-713 | Aplicar filtros de origem e categoria, somar em centavos, calcular `by_category`, ordenar e paginar | backend | plan.md §2.1 (passo 7) e §1.1 | nenhum | Concluída |
| TASK-714 | Criar `GET /api/me/spending` (`SpendingController::index`) com validação de `month`, `origin` e `category` e o limitador `spending` | backend | plan.md §1.1 | nenhum | Concluída |
| TASK-715 | Criar as rotas de criar, editar e excluir logicamente o lançamento privado (`PersonalExpenseController` e `FormRequest`) | backend | plan.md §3.2 | nenhum | Concluída |
| TASK-716 | Criar a rota `PUT /api/me/spending/classifications/{expenseId}` | backend | plan.md §3.2 | nenhum | Concluída |
| TASK-717 | Criar `PersonalSpendingPurger::forUser` e o teste que prova que apaga só os dados do titular | backend | plan.md §3.4 | nenhum (o serviço não é executado sobre dado real nesta feature; o gate do hard delete é do item 072) | Concluída |
| TASK-718 | Revisar a segurança das rotas novas (`security-reviewer`) e corrigir os achados críticos e altos | backend | plan.md §3.4 | antes do merge (revisão de rota com dado financeiro) | Concluída |
| TASK-719 | Medir a consulta mensal com 50 grupos e 12 meses e fixar o orçamento de queries com teste | backend | plan.md §2.1 | nenhum | Concluída |
| TASK-720 | Criar os tipos e o hook de dados de Meus gastos (consulta, lançamento e classificação) | frontend | plan.md §1.2 | nenhum | Concluída |
| TASK-721 | Registrar a rota `/meus-gastos` e o item "Meus gastos" nos menus fora de grupo e de grupo | frontend | plan.md §1.2 e D8 | nenhum | Concluída |
| TASK-722 | Criar a página com seletor de mês, filtros na URL, total do mês e totais por categoria | frontend | plan.md §1.2 | nenhum | Concluída |
| TASK-723 | Mostrar a lista paginada com origem, e os estados de carregamento, erro com nova tentativa e vazio | frontend | plan.md §1.2 | nenhum | Concluída |
| TASK-724 | Criar o diálogo de criar, editar e excluir lançamento, com dados preservados em falha de salvamento | frontend | plan.md §3.3 | nenhum | Concluída |
| TASK-725 | Mostrar o seletor de categoria nos itens compartilhados e ligá-lo à classificação | frontend | plan.md §3.3 | nenhum | Concluída |
| TASK-726 | Fixar com teste que a tela não envia descrição, valor ou id aos eventos de analytics | frontend | plan.md §1.2 | nenhum | Concluída |
| TASK-727 | Atualizar a documentação (baseline do `01-specify.md` e contrato em `implementation.md`) | doc | plan.md §4 | nenhum | Concluída |

## Critérios de aceite

- **TASK-708**: `php artisan migrate` cria as duas tabelas com os índices nomeados e `unique(user_id, expense_id)` na de classificações, e `migrate:rollback` as remove. A factory cria um lançamento válido. Teste de model: `SpendingCategory` expõe as 6 chaves e os rótulos, e rejeita chave desconhecida. Excluir o usuário ou a despesa apaga, em cascata, só as linhas ligadas a ele (teste).
- **TASK-709**: teste do serviço com uma despesa À Vista, uma Parcelada e uma Fixa: cada ocorrência entra uma vez no mês da sua data, com cota `round(valor ÷ participantes, 2)`. Despesa em que o usuário só pagou por terceiros não gera item. Usuário que saiu do grupo, removido, ou em grupo excluído, não recebe item algum, mesmo com a linha em `ex_expenses_payers`. Parcela adiantada ou nascida quitada entra com a cota cheia (CA-02, CA-03).
- **TASK-710**: o teste cria despesas dos 3 tipos, com ciclo que cruza o mês e recorrência com e sem fim, e compara o serviço com `entries()` por grupo na mesma janela: mesmas ocorrências (despesa, data, valor) para o participante. O teste falha se qualquer das duas regras mudar sozinha (CA-03, CA-04).
- **TASK-711**: teste com ciclo selado cuja despesa foi **editada depois do selo**: o mês mostra o valor do snapshot, uma vez só (sem dupla contagem com a versão viva). Teste com snapshot sem `participantDetails` e nome repetido entre membros: nenhuma cota atribuída. Teste com `closing_day` alterado depois do selo: a fronteira do snapshot continua valendo (CA-05).
- **TASK-712**: teste: o lançamento pessoal de outro usuário, o excluído (`deleted`) e o de outro mês não entram. A classificação do usuário aparece em todas as ocorrências da mesma despesa, e a de outro usuário não aparece. Sem classificação, a categoria é Sem categoria (CA-07).
- **TASK-713**: teste com a tabela do CA-01: cotas de R$ 100 e R$ 80 e lançamento de R$ 50 dão total R$ 230; filtrar por origem pessoal dá R$ 50; em cada seleção a soma de `by_category` é igual ao `total`. Teste de ordem (data decrescente, desempate por `key`) e de paginação (`total` e `by_category` cobrem os itens de todas as páginas). Somas em centavos: R$ 0,10 + R$ 0,20 dá R$ 0,30.
- **TASK-714**: `GET /api/me/spending` sem token responde 401; com token responde o contrato do plan §1.1. `month` mal formado ou fora de 2020-01 até o mês atual responde 422. `origin=group:{id}` de grupo alheio devolve lista vazia e totais zero (igual a grupo inexistente). O 31º pedido no mesmo minuto responde 429 (limitador por usuário). Rota registrada em `routes/api.php` dentro de `jwt.auth`, sem `apiResource` apontando para método inexistente.
- **TASK-715**: sem token, 401. Criar com `amount` ≤ 0, mais de 2 casas, descrição vazia ou longa, data fora da faixa ou categoria inválida responde 422. Criar, editar e excluir devolvem o item no formato do §1.1; excluir marca `deleted` e o item some do mês. Lançamento de outra conta responde 404 em editar e excluir, igual a inexistente, e a linha não muda. Mover de mês faz o item sair do mês antigo e entrar no novo (CA-06).
- **TASK-716**: com categoria válida, grava a classificação do usuário na despesa; `null` apaga. Duas contas classificam a mesma despesa em categorias diferentes e cada uma lê a sua, sem alterar a despesa, o rateio nem a linha do grupo (CA-07). Despesa de grupo em que o usuário não é membro vivo, em que não é participante ou que não existe responde o mesmo 404 (CA-08).
- **TASK-717**: teste: com dados de dois usuários, `forUser(A)` apaga os lançamentos (inclusive `deleted`) e as classificações de A e devolve as contagens; os de B, as despesas, cotas, participantes e grupos ficam intactos. Segunda chamada devolve zeros e não falha. Nenhuma rota, comando ou job chama o serviço (busca no código).
- **TASK-718**: relatório do `security-reviewer` anexado ao `implementation.md`, com 0 achado crítico ou alto em aberto. Os achados médios e baixos ficam registrados com decisão (corrigir ou backlog). Foco conferido: isolamento entre contas, 404 uniforme, ausência de dado alheio em lista, total e filtro, e que nenhum log grava valor, descrição ou id de despesa.
- **TASK-719**: teste de contagem de queries: com 1 grupo e com 50 grupos, a consulta de um mês executa o **mesmo número de queries** (valor fixo, registrado no teste). Medição registrada no `implementation.md` (tempo e memória) para 50 grupos × 12 meses, com ciclos selados. Se estourar o orçamento acordado no registro, a task fica aberta e a correção entra antes do front.
- **TASK-720**: `tsc` limpo. Teste do hook: sucesso, erro de rede e repetição; envio do lançamento e da classificação; nenhuma chamada além das rotas do plan.
- **TASK-721**: teste: `/meus-gastos` exige login; "Meus gastos" aparece nos dois menus e navega para a rota; o título do cabeçalho mostra "Meus gastos". Os testes antigos de ordem do menu (Painel primeiro) continuam passando.
- **TASK-722**: teste de tela: abre no mês atual; o botão de mês seguinte some no mês atual; trocar de mês e de filtro atualiza a URL e a consulta; recarregar mantém mês e filtros; filtro ativo tem indicação e "limpar"; o total e os subtotais vêm da API (CA-01).
- **TASK-723**: teste de tela: carregamento visível; erro mostra a mensagem e "Tentar novamente" refaz a consulta (CA-09); mês vazio mostra **Adicionar despesa**, também para usuário sem grupos; cada item mostra descrição, data, valor, categoria e origem (Pessoal ou nome do grupo); "carregar mais" busca a próxima página sem duplicar item. Conferência visual em celular e desktop.
- **TASK-724**: teste de tela: criar, editar (inclusive mudar de mês) e excluir com confirmação atualizam o mês afetado, e o mês antigo quando a data muda. Falha de rede ao salvar mostra o erro, mantém o formulário preenchido e permite repetir (CA-06, CA-09). Valor inválido bloqueia o envio com mensagem.
- **TASK-725**: teste de tela: trocar a categoria de um item compartilhado chama a rota e atualiza o item e os totais; em falha, o item volta à categoria anterior e mostra o erro. O item pessoal não tem esse seletor; tem editar e excluir.
- **TASK-726**: teste: ao renderizar a tela, criar, editar, excluir e classificar, nenhum `trackEvent` recebe descrição, valor, id ou categoria, e o `page_view` usa só `/meus-gastos`.
- **TASK-727**: `01-specify.md` descreve "Meus gastos" e sai de versão; `implementation.md` descreve o contrato de `GET /me/spending`, das rotas de lançamento e de classificação, e o `PersonalSpendingPurger`. Nenhum link quebrado (conferido por busca nos arquivos tocados).

## Ordem de execução

Backend sequencial, na ordem do plan: 708, 709, 710, 711, 712, 713, 714, 715, 716, 717, 718, 719. O front só começa depois de 714 (a 724 só depois de 715; a 725, só depois de 716): 720, 721, 722, 723, 724, 725, 726. Documentação por último: 727.
