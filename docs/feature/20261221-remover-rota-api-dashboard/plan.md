# Plan — Remover a rota GET /api/dashboard

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261221

---

## 1. Remover a rota e o método (specify R1, §2.1, §2.4)

- **O que muda:** apagar a linha `Route::get('/dashboard', [AuthController::class, 'dashboard']);` de `backend/routes/api.php` (hoje linha 57) e o método `dashboard()` de `backend/app/Http/Controllers/AuthController.php` (hoje a partir da linha 107). Nada mais no controller muda. Os `use` ficam como estão, porque o método só usava `auth()` e `response()`.
- **Os dois saem no mesmo commit.** O `RoutesPointToExistingControllerMethodsTest` fica vermelho se o método sair e a rota ficar. Se só a rota sair, sobra método sem uso.
- **Antes de apagar:** repetir `git grep -n -i "dashboard" -- backend/app backend/routes backend/tests frontend/src` e confirmar que só restam os acertos já conhecidos (specify §2.2 e §2.3). Se aparecer um consumidor novo, a task para e o specify volta ao usuário.
- **Por que remover e não deixar `410 Gone` nem redirecionar:** não há consumidor para avisar (specify §3). Um `410` manteria código e rota que o item existe para tirar. Remover é o que o item pede (D2, opção A).

## 2. Teste que trava o `404` (specify R2, R4)

- **Arquivo novo:** `backend/tests/Feature/DashboardRouteRemovedTest.php`, ao lado dos testes de `AuthController*`. Não edita nenhum teste existente.
- **Casos:**
  1. `GET /api/dashboard` **com token válido** responde `404`.
  2. `GET /api/dashboard` **sem token** responde `404` (não `401`: a rota não existe mais, então o `jwt.auth` nem roda).
- **Por que dois casos:** com a rota existente, o primeiro dá `200` e o segundo dá `401`. Os dois valores viram `404` só quando a rota sai, então os dois testes ficam vermelhos hoje e verdes depois.
- **Como cria o token:** igual aos outros testes de `AuthController*` (`User::factory()->create()` e `auth('api')->login($user)`), com `DatabaseTransactions`.
- **Não duplica o `RoutesPointToExistingControllerMethodsTest`:** aquele confere que toda rota registrada tem método. Este confere que esta rota específica não volta, o que o outro não pega.
- **Ordem (teste primeiro):** escrever o teste, rodá-lo contra o código atual e registrar o RED (o `200` com token e o `401` sem token). Só então remover a rota e o método e registrar o GREEN. O RED faz o papel da mutação: ele já prova que o teste falha quando a rota existe, que é a mutação "reintroduzir a rota".

## 3. Documentação que cita a rota (specify R5, §2.5)

- `backend/README.md`, linha 98: apagar a linha "DashBoard | GET | `/api/dashboard` | Abrir o dashboard" da tabela de endpoints.
- `docs/sdd/01-specify.md`, linha 43: trocar "`GET /me`, `POST /logout`, `GET /dashboard` — autenticados." por "`GET /me`, `POST /logout` — autenticados." e subir o cabeçalho para a versão 1.21, com a data. Se o arquivo tiver um histórico de versões, acrescentar uma linha dizendo que a rota foi removida (item 089, esta feature).
- **Por que o `01-specify.md` entra:** ele descreve o sistema como ele existe. Deixar `GET /dashboard` ali depois da remoção documentaria uma rota que responde `404`.
- Não toca em `02-plan.md` nem em features arquivadas (specify §3).

## 4. Backlog (specify R6)

- Na aprovação das tasks, o `Status` do item 089 vira `Promovido para TASK-928` no arquivo e no `docs/backlog/README.md` (regra do `/promover-backlog`).
- No fechamento: acrescentar a seção "Resolução" ao 089, mover o arquivo para `docs/backlog/concluidos/` e passar a linha dele do "Índice" para "Itens concluídos" no README. A "Resolução" cita as tasks, a pasta da feature em `concluidas/202612/` e o PR (número preenchido ao abrir).
- O board (`node scripts/sync-backlog-board.mjs`, issue #414) roda depois do merge em `dev`. O `--apply` só com a aprovação dele.

## 5. Validação e fechamento (specify R4)

- **Backend:** `./vendor/bin/pint --test` limpo. `php artisan test` do teste novo, do `RoutesPointToExistingControllerMethodsTest` e dos testes de `AuthController*`. Depois a suíte cheia do backend, com 1 worker (a máquina fica sem memória com mais). A contagem esperada é a da `dev` limpa mais os 2 testes novos: rodar a suíte cheia na `dev` limpa antes de mexer, para ter o número real em vez de assumi-lo.
- **Revisão de segurança:** a mudança mexe em `routes/api.php` e em controller de auth, então o agent `security-reviewer` roda antes do PR (CLAUDE.md, item 4). A mudança só remove superfície autenticada, e a revisão confirma que nenhuma outra rota perdeu o `jwt.auth` por engano.
- **Validação local dele (Chrome e requisição):** com a stack isolada (MySQL 3307, backend 8001, Vite 3001), logar, abrir o Painel e as telas do grupo (nada muda) e conferir que `GET /api/dashboard` responde `404`. É a validação que ele aprova antes do PR.
- **Front:** não é tocado, então a suíte do front não roda. O `git diff origin/dev...HEAD` deve mostrar 0 arquivo em `frontend/`.
- **PR único** contra `dev`. A descrição registra o risco aceito sem conferência de logs de produção (specify D1) e que é só remoção no backend, sem migration. Depois do merge: arquivar a pasta (ADR-009) e rodar o board.
