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
