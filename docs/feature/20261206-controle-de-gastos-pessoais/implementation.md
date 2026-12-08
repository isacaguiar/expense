# Implementation — Meus gastos

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261206

---

## 1. Desvios do fluxo padrão (se houver)

Nenhum até aqui. Execução uma task por vez, com parada depois de cada uma, no modo nativo, na branch `feature/20261206-controle-de-gastos-pessoais` (commits locais; um único PR contra `dev` no fim). Ambiente de teste: contêiner `mysql-expense-test` (porta 3307) e `backend/.env.testing` (ignorado pelo git), a apagar no fim da feature.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-708 | Concluída | 2026-12-07 | Claude | `php -l` nos arquivos novos: sem erro. `./vendor/bin/pint --test`: PASS, 304 arquivos. `php artisan migrate:fresh --env=testing --force` (porta 3307 conferida antes): as duas migrations `DONE`. `./vendor/bin/phpunit tests/Feature/PersonalSpendingTablesTest.php tests/Unit/SpendingCategoryTest.php`: OK, 8 testes, 33 asserções. `migrate:rollback --step=2`: as duas tabelas somem (`Schema::hasTable` false/false); `migrate` de novo: voltam (true/true). `./vendor/bin/phpunit` (suíte inteira): OK, 1961 testes, 10255 asserções, 6 min 35 s. | Um teste meu falhou na primeira rodada: a despesa era criada pela mesma usuária que o teste excluía, e `ex_expenses.user_creator_id` não tem cascata. Corrigi o cenário (despesa de um terceiro), não a migration. A exclusão de quem criou despesa continua sendo assunto do item 072. Migration só aplica em produção no merge em `main` (ADR-008). |
| TASK-709 | Concluída | 2026-12-08 | Claude | `php -l` e `./vendor/bin/pint --test`: PASS, 306 arquivos. `./vendor/bin/phpunit tests/Feature/PersonalSpendingServiceLiveOccurrencesTest.php`: OK, 15 testes, 47 asserções (CA-02 e CA-03 no nível do serviço: terça parte em À Vista, arredondamento 33,33, quem adiantou entra pela própria cota, quem só pagou por terceiros fica sem item, parcela adiantada/nascida quitada com cota cheia, Fixa projetada com ocorrência congelada, com fim e no dia 31; acesso: saiu do grupo, grupo excluído, despesa excluída, não participa). `./vendor/bin/phpunit` (suíte inteira): OK, 1976 testes, 10302 asserções, 8 min 8 s. | `liveOccurrences()` devolve `share_cents` em inteiro (as somas das tarefas seguintes rodam em centavos) e não filtra por snapshot: ciclo selado e snapshot antigo entram na TASK-711. |
| TASK-710 | Concluída | 2026-12-08 | Claude | `./vendor/bin/pint --test`: PASS, 306 arquivos. `./vendor/bin/phpunit tests/Feature/PersonalSpendingParityWithCycleEntriesTest.php`: OK, 2 testes, 20 asserções: 3 usuários × 6 janelas (cada mês de set a dez, a virada do mês de 20/11 a 19/12 e 15/10 a 14/02), o serviço devolve as mesmas ocorrências (despesa, data, valor) que `CycleSummaryService::entries()` por grupo, restritas ao participante, com À Vista, Parcelada retroativa com parcelas nascidas quitadas, Fixa sem fim com ocorrência congelada no dia 31, Fixa que termina e que começa na janela, despesa excluída, outro grupo e despesa sem a Carla; um segundo teste garante que os 3 tipos aparecem no cenário (a comparação não é vazia). **Prova de que o teste tem dentes:** troquei no serviço o dia da Fixa por `15`, o teste falhou (`Failures: 1`, usuário e janela citados), e reverti com `git checkout`. `./vendor/bin/phpunit` (suíte inteira): OK, 1978 testes, 10322 asserções, 6 min 56 s. | Só teste: nenhum código de produção mudou. A regra de data está repetida de propósito (plan D1); este teste é o que impede as duas de divergirem. |
