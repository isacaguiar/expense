# Tasks — `update()` de despesa confere a competência da nova data

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks"). Último ID usado no projeto: TASK-1003 (conferido em `origin/dev` e nas pastas de feature).

Versão: 1.0 · Criado em: 20261222

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-1004 | Extrair a regra "todas as quotas em ciclo fechado" do `store()` para `rejectIfAllQuotasClosed`, sem mudar comportamento | backend | plan.md §3 | nenhum | Concluída |
| TASK-1005 | Conferir a competência da nova `date_payment` no `update()` de À Vista e Fixa, com os testes | backend | plan.md §1, §2 e §5 | nenhum | Concluída |
| TASK-1006 | Conferir as quotas finais da Parcelada (geradas ou enviadas) no `update()`, com os testes | backend | plan.md §1, §3 e §5 | nenhum | Concluída |
| TASK-1007 | Registrar a convenção em `06-context-backend.md` e subir a versão | doc | plan.md §6 | nenhum | Concluída |
| TASK-1008 | Revisar a segurança da mudança (`security-reviewer`) e corrigir os achados críticos e altos | backend | plan.md §7 | antes do merge (revisão de rota que trata dado financeiro) | Concluída (relatório aprovado por ele em 2026-12-22; BAIXOS aceitos, INFO-3 sem issue) |

## Critérios de aceite

- **TASK-1004**: o `store()` chama `rejectIfAllQuotasClosed(Group, iterable)` no lugar do bloco inline, com o mesmo texto de recusa e o mesmo 422; `ExpenseControllerStoreTest` e `ExpenseControllerStorePaymentTest` verdes sem alterar nenhum teste; `pint --test` verde.
- **TASK-1005**: `ExpenseUpdateClosedCompetenceTest` cobre: À Vista com `date_payment` para mês fechado por data (422 "Não é possível alterar dados de uma competência já fechada." e despesa e quota inalteradas); para mês com fechamento manual ativo (422); para mês aberto (200, quota na data nova); mesma data reenviada (200); À Vista com quota paga mudando só a data para mês fechado (422); Fixa vinda de outra competência para mês fechado (422), para mês aberto (200), ajustando o dia no mesmo mês fechado da gravada (200) e indo para outro mês fechado (422); edição só de descrição (200). Mutantes registrados: sem a conferência de À Vista falham 3 ou mais; condicionando a conferência a `$newQuotas` o caso da quota paga falha. `--filter 'ExpenseUpdateClosedCompetence|ExpenseControllerShowUpdateDestroy|ExpenseUpdatePayRace'` e `pint --test` verdes.
- **TASK-1006**: no mesmo arquivo de teste: Parcelada com nova data e todas as parcelas em ciclo fechado (422 com o texto "Esta despesa parcelada está inteira em competências já fechadas…", nada gravado); com ao menos uma parcela em ciclo aberto (200, retroativa continua valendo); troca À Vista→Parcelada com `quotas` todas em ciclo fechado (422) e com uma em ciclo aberto (200). Mutante: sem a conferência da Parcelada os dois casos de 422 falham. Regressão: suíte backend completa verde e `pint --test` verde.
- **TASK-1007**: `06-context-backend.md` ganha a frase do plan §6 e a versão sobe; `git diff` mostra só esse arquivo de docs.
- **TASK-1008**: relatório do `security-reviewer` com zero crítico e alto (ou corrigidos) e aprovação humana da revisão antes do merge.
