# Tasks — Categoria sugerida da despesa

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261211 · Status: aprovado

Maior TASK usada antes desta feature: TASK-765 (conferido em `docs/` inteiro e no `tasks.md` da feature da chave Pix, que está em outro worktree). Execução uma task por vez, com parada depois de cada uma, na ordem do `plan.md` §9: banco, API da despesa, serviço, endpoint de classificação, front e documentação.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-766 | Criar a migration de `ex_expenses.suggested_category` (nula) e liberar o campo em `Expense::$fillable` | backend | plan.md §1 | antes do deploy/migration em produção | Concluída |
| TASK-767 | Criar a migration que torna `ex_expense_classifications.category` nula, com `down()` que apaga as linhas em branco | backend | plan.md §1 | antes do deploy/migration em produção | Concluída |
| TASK-768 | Validar e gravar `suggested_category` no cadastro e na edição da despesa | backend | plan.md §2 | nenhum | Concluída |
| TASK-769 | Incluir `suggested_category` na impressão digital de idempotência do cadastro | backend | plan.md §2 | nenhum | Concluída |
| TASK-770 | Fixar com testes as regras herdadas da edição: competência fechada, despesa fixa, não-dono e adiantamento | backend | plan.md §2 | nenhum | Concluída |
| TASK-771 | Resolver a precedência (escolha, em branco, sugerida, nada) em `PersonalSpendingService::items()` e subir o orçamento de consultas para 9 | backend | plan.md §3 | nenhum | Concluída |
| TASK-772 | Expor `suggested_category` e `suggested_category_label` nos itens de `GET /api/me/spending` | backend | plan.md §3 | nenhum | Concluída |
| TASK-773 | Aceitar `"none"` em `PUT /api/me/spending/classifications/{id}` e devolver a categoria efetiva | backend | plan.md §4 | antes do merge (revisão de segurança do endpoint) | Concluída |
| TASK-774 | Expor a lista de categorias do front a partir da tabela única e criar o componente `SuggestedCategoryField`, com o teste de paridade com o backend | frontend | plan.md §5 | nenhum | Concluída |
| TASK-775 | Acrescentar o campo ao `ExpenseForm` e ao corpo do cadastro (`buildExpenseBody`) | frontend | plan.md §5 | nenhum | Concluída |
| TASK-776 | Acrescentar o campo à edição da despesa (`ExpenseView`) e ao tipo `Expense` | frontend | plan.md §5 | nenhum | Concluída |
| TASK-777 | Estender os tipos e o `classify` para `'none'` e para os campos novos do item, propagando as props `onClassify` | frontend | plan.md §6 | nenhum | Concluída |
| TASK-778 | Ajustar o menu de `SpendingRow`: "Categoria não informada" grava `'none'` e "Voltar à sugerida" só aparece com sugerida | frontend | plan.md §6 | nenhum | Concluída |
| TASK-779 | Validar no navegador (desktop e 375px) os critérios CA-01 a CA-15 | frontend | plan.md §8 | nenhum | Concluída |
| TASK-780 | Atualizar a documentação (`01-specify.md` v1.16, §3.8, e `implementation.md`) | doc | plan.md §7 | nenhum | Concluída |

## Critérios de aceite

- **TASK-766**: `php artisan migrate` no MySQL de teste cria a coluna `string(20)` nula; `migrate:rollback` a remove; despesas existentes ficam com `null`. Teste de model: `Expense::create([... 'suggested_category' => 'food'])` persiste e relê `food`.
- **TASK-767**: depois da migration, gravar `ExpenseClassification` com `category = null` funciona; o `down()` com uma linha em branco existente não quebra e apaga essa linha; linhas com categoria sobrevivem ao `up()` e ao `down()`. Testado no MySQL de teste (ou o `ALTER TABLE` direto, se o `->change()` exigir dependência nova).
- **TASK-768**: `POST` e `PUT` com `suggested_category` válida gravam e a despesa devolve o valor; sem o campo, nada muda (no `PUT`, a sugerida existente é preservada); `null` no `PUT` limpa; valor fora da lista dá 422 com "Escolha uma categoria da lista."; `""` vira `null` (CA-01, CA-02, CA-09). Mutante: remover a regra `in` faz o teste de 422 falhar.
- **TASK-769**: reenvio idêntico com a mesma chave e a mesma categoria devolve a despesa existente; a mesma chave com outra categoria devolve 409; cadastro sem categoria continua com a mesma impressão de antes para o mesmo corpo (CA-12).
- **TASK-770**: `PUT` só com `suggested_category` em competência fechada dá 422 "competência já fechada"; em despesa fixa funciona; usuário que não é criador nem pagador recebe 403; despesa com adiantamento aceito aceita mudar a sugerida (CA-07, CA-08). São testes de comportamento que já vale; nenhum código de produção muda.
- **TASK-771**: teste de precedência por pessoa: escolha vence; linha em branco vence a sugerida; sem linha vale a sugerida; sem nada fica `null`; a escolha de outra pessoa nunca aparece; sugerida alterada muda só para quem não escolheu; sugerida inválida gravada volta `null`; item de ciclo selado também respeita a regra; lista, `by_category` e filtro (`food`, `none`) concordam item a item e a soma de `by_category` é o `total` (CA-03 a CA-06, CA-10, CA-14). `PersonalSpendingQueryBudgetTest` passa com `QUERY_BUDGET = 9` e com o mesmo número em 1 e em 50 grupos (CA-11). Mutante: inverter a ordem (sugerida antes da escolha) faz os testes falharem.
- **TASK-772**: o item de cota de grupo traz `suggested_category` (chave ou `null`) e `suggested_category_label` (texto ou `null`); o lançamento privado traz os dois `null`; uma sugerida que deixou de ser válida sai `null`.
- **TASK-773**: `PUT` com `"none"` grava a linha com `category` nula; com uma chave grava a chave; com `null` apaga a linha; valor fora da lista dá 422; a resposta traz a categoria efetiva (apagar a linha em despesa com sugerida devolve a sugerida) e o rótulo; despesa de outro grupo ou excluída segue 404 uniforme; nada vai para o log (CA-13). `security-reviewer` sem achado crítico ou alto.
- **TASK-774**: `SUGGESTABLE_CATEGORIES` (ou nome equivalente) sai da tabela única do front com chave e rótulo; o teste de paridade falha se as chaves divergirem das de `SpendingCategory::keys()`; `SuggestedCategoryField` mostra "Sem sugestão" mais as 6 categorias, chama `onChange` com a chave ou vazio, tem nome acessível e texto de ajuda associado ao campo.
- **TASK-775**: o corpo do cadastro leva `suggested_category` só quando preenchida; formulário sem escolha envia o mesmo corpo de hoje; o teste de `ExpenseForm` escolhe uma categoria e confere o campo no envio (CA-01, CA-02).
- **TASK-776**: a edição carrega a sugerida atual, envia a chave ou `null` ao limpar, e mostra o erro de competência fechada pelo caminho de erro que já existe; o tipo `Expense` aceita o campo.
- **TASK-777**: `tsc --noEmit` passa; `classify` envia `{ category: 'none' }`, `{ category: null }` ou a chave conforme o argumento; os componentes de lista repassam o tipo novo sem alterar o comportamento atual (testes existentes seguem verdes).
- **TASK-778**: no menu da linha, "Categoria não informada" dispara `onClassify(item, 'none')`; "Voltar à sugerida: {rótulo}" aparece só com `item.suggested_category !== null` e dispara `onClassify(item, null)`; as 6 categorias gravam a chave; o item "Voltar à sugerida" tem nome acessível com a categoria (CA-04, CA-05, CA-15). Mutante: mostrar "Voltar à sugerida" sem sugerida faz o teste falhar.
- **TASK-779**: no navegador, com dois usuários e dados de teste, CA-01 a CA-15 verificados e registrados em `implementation.md`; sem rolagem lateral em 375px; ambiente de teste desmontado depois.
- **TASK-780**: `docs/sdd/01-specify.md` em v1.16 com a categoria sugerida, a precedência e o contrato do `PUT` em §3.8; `implementation.md` com uma linha por task (comando e resultado real); `tasks.md` com todas as tasks Concluídas.
