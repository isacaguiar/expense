# Tasks — Remover a rota GET /api/dashboard

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261221

**Status: specify v1.0, plan v1.0 e tasks v1.0 aprovados por ele em 2026-12-21; TASK-928 a 931 concluídas; PR único aberto: https://github.com/isacaguiar/expense/pull/517.** Numeração: a pasta `docs/feature/20261218-evolucao-landing-page/` (de outra frente, sem rastreio no checkout principal) já usa TASK-924 a 927, então esta feature começa na 928.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-928 | Remover a rota `GET /api/dashboard` e o `AuthController::dashboard()`, com o teste do `404` escrito antes | backend | plan.md §1, §2 | nenhum (integra na branch da feature) | Concluída |
| TASK-929 | Tirar a rota do `backend/README.md` e do `docs/sdd/01-specify.md` (v1.21) | doc | plan.md §3 | nenhum | Concluída |
| TASK-930 | Fechar o item 089 do backlog (Resolução, `concluidos/`, README) | doc | plan.md §4 | nenhum | Concluída |
| TASK-931 | Fechar a feature: suíte cheia, `security-reviewer`, `pr-readiness-checker`, validação local dele e PR único | backend | plan.md §5 | antes do merge (validação local dele; o merge é dele) | Concluída (PR #517 aberto) |

## Critérios de aceite

- **TASK-928**:
  1. Antes de apagar, `git grep -n -i "dashboard" -- backend/app backend/routes backend/tests frontend/src` só traz os acertos do specify §2.2 e §2.3. Qualquer consumidor novo para a task e volta ao usuário.
  2. O `DashboardRouteRemovedTest` (2 casos: `404` com token e `404` sem token) é escrito primeiro e rodado contra o código atual: os dois falham, com `200` e `401` registrados no `implementation.md` (RED).
  3. Depois de apagar a linha de `routes/api.php` e o método do `AuthController`, os dois casos passam (GREEN), e `php artisan route:list --path=api/dashboard` não lista nada.
  4. O `RoutesPointToExistingControllerMethodsTest` e os testes de `AuthController*` passam sem edição. Nenhum teste existente aparece no diff.
  5. `./vendor/bin/pint --test` limpo.
- **TASK-929**:
  1. `git grep -n "api/dashboard" -- backend/README.md` não encontra nada e a tabela continua bem formada (sem linha vazia no meio).
  2. `docs/sdd/01-specify.md` diz "`GET /me`, `POST /logout` — autenticados.", e o cabeçalho está na versão 1.21 com a data de 2026-12-21.
  3. `git grep -n "GET /dashboard" -- docs/sdd/01-specify.md` não encontra nada. `02-plan.md` e as features arquivadas não aparecem no diff.
- **TASK-930**:
  1. O item 089 está em `docs/backlog/concluidos/` (movido com `git mv`), `Status: Concluído`, com a seção "Resolução" (data, pasta da feature em `concluidas/202612/`, tasks 928 a 931 e o PR a preencher ao abrir). A nota de 2026-12-20 do item fica como histórico.
  2. No `docs/backlog/README.md`, a linha do 089 saiu do "Índice" e entrou em "Itens concluídos" (colunas ID, Arquivo, Título, Resolvido em, Feature, Tasks).
  3. Nenhum link relativo `.md` quebrado nos dois arquivos, e o diff mexe só nesses arquivos.
  4. Quando houver acesso ao GitHub, `node scripts/sync-backlog-board.mjs` (simulação) lista a #414 em "a fechar". Se não houver acesso, registrar isso e repetir depois do merge.
- **TASK-931**:
  1. `./vendor/bin/pint --test` limpo e a suíte cheia do backend, em 1 worker, verde, com a contagem igual à da `dev` limpa (medida antes de mexer) mais 2 testes.
  2. O agent `security-reviewer` não aponta rota que tenha perdido o `jwt.auth`, e a mudança aparece como só remoção de superfície. Achado crítico ou alto bloqueia.
  3. `pr-readiness-checker` sem bloqueios, e `git diff origin/dev...HEAD` mostra 0 arquivo em `frontend/` e 0 migration.
  4. Varredura de credenciais nas linhas adicionadas do diff, sem achado.
  5. Validação local dele, com a stack isolada: login e Painel funcionam, as telas do grupo não mudam e `GET /api/dashboard` responde `404`. Só o "aprovo" explícito dele vale.
  6. A stack de teste é desmontada, a branch é empurrada com refspec explícito e o PR único contra `dev` é aberto só com o OK dele. A descrição registra o risco aceito sem conferência de logs de produção (specify D1).
