# Implementation — Remover a rota GET /api/dashboard

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261221

---

## 1. Desvios do fluxo padrão (se houver)

A feature segue `04-implementation.md`, sem desvio. Armadilha do ambiente: o `backend/vendor` do worktree **não pode ser uma junção** para o do checkout principal, porque o autoload do Composer resolve `App\` e `Tests\` para o caminho real (o checkout principal), e o PHPUnit passa a testar o código de lá em vez do worktree. Usar cópia real do `vendor` (530 MB).

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-928 | Concluída | 2026-12-21 | Claude | `git grep -n -i "dashboard" -- backend/app backend/routes backend/tests frontend/src`: só comentários, o redirecionamento do front (`App.tsx:70`), ícones e os testes do `Sidebar`, nenhum consumidor. Teste novo `DashboardRouteRemovedTest` (2 casos) escrito primeiro. **RED** (contra o código com a rota): `Expected response status code [404] but received 200` (com token) e `... received 401` (sem token), `Tests: 2 failed`. Removida a linha de `routes/api.php` e o `AuthController::dashboard()` (2 arquivos, 11 remoções). `php artisan route:list --path=api/dashboard`: "doesn't have any routes matching". **GREEN**: `php artisan test --filter="DashboardRouteRemovedTest|RoutesPointToExistingControllerMethodsTest|AuthController"`: **61 passando (177 asserções)**. `./vendor/bin/pint --test`: PASS, 382 arquivos. **Mutação com o código do worktree:** `git checkout HEAD --` dos dois arquivos devolve a rota e os 2 testes falham (200 e 401); restaurados, voltam a passar (`Tests: 2 passed`). Nenhum teste existente no diff. | O primeiro RED rodou, sem querer, contra o código do checkout principal (junção do `vendor`, ver §1) e o primeiro GREEN falhou por isso; trocada por cópia real do `vendor` e a mutação foi refeita no código do worktree. A contagem da suíte cheia fica para a TASK-931 (aqui só o subconjunto relacionado). |
| TASK-929 | Concluída | 2026-12-21 | Claude | `backend/README.md`: apagada a linha "DashBoard \| GET \| `/api/dashboard`" da tabela de rotas (tabela segue com o mesmo alinhamento, sem linha vazia). `docs/sdd/01-specify.md`: cabeçalho para **1.21 · 2026-12-21** e a frase passou a "`GET /me`, `POST /logout` — autenticados.". `git grep -n "api/dashboard" -- backend/README.md`: sem resultado (exit 1); `git grep -n "GET /dashboard" -- docs/sdd/01-specify.md`: sem resultado (exit 1). `git diff --name-only`: só os 2 arquivos; `02-plan.md` e features arquivadas fora do diff. | O `01-specify.md` não tem tabela de histórico de versões, então só o cabeçalho foi atualizado. |
| TASK-930 | Concluída | 2026-12-21 | Claude | `git mv` do item 089 para `docs/backlog/concluidos/`; `Status: Concluído` e seção "Resolução" (data, feature, TASK-928 a 931, PR a preencher na TASK-931, nota com a D2 opção A e o risco aceito sem conferência de logs). `docs/backlog/README.md`: a linha do 089 saiu do "Índice" e entrou em "Itens concluídos" (colunas ID, Arquivo, Título, Resolvido em, Feature, Tasks). `git diff HEAD --stat`: 2 arquivos, 11 inserções e 2 remoções. `git grep` de link para o caminho antigo `api-dashboard-stub...`: nenhum (exit 1; o item 193 cita o 089 só pelo nome, sem link). **`node scripts/sync-backlog-board.mjs` (simulação): `abertos nos arquivos: 130 | a criar: 0 | a fechar: 1`**, e o BL-089 (#414) saiu da lista de "existe", ou seja, é o que fecha. | O `--apply` só depois do merge em `dev` e com o OK dele. |
