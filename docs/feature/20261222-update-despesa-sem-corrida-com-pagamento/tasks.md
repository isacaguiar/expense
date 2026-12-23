# Tasks — Edição de despesa sem corrida com o pagamento

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks"). Último ID usado no projeto: TASK-998 (conferido em `origin/dev` e nas demais branches).

Versão: 1.0 · Criado em: 20261222

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-999 | Reler as quotas sob trava no `update()` e recusar quota paga ou adiantamento antes de apagar, com os testes da corrida | backend | plan.md §1 e §3 | nenhum | Concluída |
| TASK-1000 | Gravar o `pay()` sob trava e devolver 409 (sem arquivo órfão nem aviso) quando a quota sumiu, com o teste da corrida | backend | plan.md §2 e §3 | nenhum | Concluída |
| TASK-1001 | Conferir se o frontend mostra a mensagem do 409 do `pay` e, se não mostrar, registrar o achado | frontend | plan.md §5 | nenhum | Concluída |
| TASK-1002 | Registrar a convenção em `06-context-backend.md` e subir a versão | doc | plan.md §4 | nenhum | Concluída |
| TASK-1003 | Revisar a segurança das duas mudanças (`security-reviewer`) e corrigir os achados críticos e altos | backend | plan.md §0 | antes do merge (revisão de rota que trata dado financeiro) | Concluída (relatório aprovado por ele em 2026-12-22; BAIXO-1 aplicado, BAIXO-2 virou a issue #544) |

## Critérios de aceite

- **TASK-999**: `ExpenseUpdatePayRaceTest` cobre, com a injeção por `DB::beforeExecuting` na consulta `FOR UPDATE` de `ex_quotas`: regeneração por valor, troca de tipo e regeneração por data com quota paga na corrida (422 com o texto de hoje, quota segue paga, despesa e pagadores intactos); adiantamento aceito na corrida (422 "Esta despesa tem adiantamento e não pode ser alterada.", quota e adiantamento preservados); `update` sem corrida (200, quotas refeitas) e FIXED (sem recusa) como regressão. Mutantes registrados: sem a releitura sob trava os casos de quota paga falham; sem a conferência de adiantamento sob trava o do adiantamento falha. `--filter 'ExpenseControllerShowUpdateDestroy|ExpenseUpdatePayRace'` e `pint --test` verdes.
- **TASK-1000**: no mesmo arquivo de teste, `pay` com a quota apagada e recriada entre a resolução e a gravação devolve 409, não deixa nenhuma quota paga, remove o comprovante gravado em disco e não dispara `expensePaid`; `pay` sem corrida segue igual (`ExpenseControllerPayTest` verde). Mutante: sem a trava no `pay()` o caso do 409 falha. `pint --test` verde.
- **TASK-1001**: com o 409 do `pay`, a tela de Pagamentos mostra o texto do servidor ao credor (teste do componente ou leitura do tratamento de erro citada no registro). Se não mostrar, o registro descreve o achado e a decisão dele (backlog ou ajuste), sem mexer no código fora do escopo.
- **TASK-1002**: `06-context-backend.md` ganha a linha de convenção do plan §4 e a versão sobe; `git diff` mostra só esse arquivo de docs.
- **TASK-1003**: relatório do `security-reviewer` com zero crítico e alto (ou corrigidos) e aprovação humana da revisão antes do merge.
