# Specify — Remover a rota GET /api/dashboard

> Feature: apagar a rota `GET /api/dashboard` e o método `AuthController::dashboard()`, um stub que não calcula nada. Origem: item 089 do backlog, ponto 1 (os pontos 2 e 3 saíram na feature `20261220-remover-navbar-e-internallayout`).

Versão: 1.0 · Criado em: 20261221

---

## 1. Problema

`GET /api/dashboard` (autenticada, `jwt.auth`) parece ser a visão financeira do usuário, mas devolve só `{"message": "Dashboard carregado com sucesso", "user": <model User>}`. Não calcula nada.

Custos de deixar como está:

- Confunde quem procura o dado financeiro da pessoa (aconteceu na análise do Painel). A fonte real é `GET /api/me/overview`, e a lista de grupos é `GET /api/groups`.
- Uma rota autenticada e inútil devolve o model `User` inteiro. Se alguém adicionar um campo ao model, ele passa a sair também por aqui, sem que ninguém olhe esta rota.
- O app Flutter (item 074) vai consumir o contrato da API. Melhor que ele não encontre um `/dashboard` vazio na documentação.

Risco da remoção: é uma quebra de contrato (Constitution §4.1). O impacto é baixo porque não há consumidor no repositório nem app publicado, mas ver a decisão D1 sobre a conferência nos logs de produção.

## 2. Achados confirmados

Conferidos no código atual (`dev` em `fb45d63ab2`).

### 2.1 A rota e o método

`backend/routes/api.php:57`: `Route::get('/dashboard', [AuthController::class, 'dashboard']);`, dentro do grupo `jwt.auth`. O método `AuthController::dashboard()` (`backend/app/Http/Controllers/AuthController.php:107`) lê `auth()->user()` e devolve a mensagem fixa e o model.

### 2.2 Nenhum consumidor no repositório

`frontend/src` não chama `/api/dashboard`. As únicas ocorrências de `/dashboard` no front são o redirecionamento `/dashboard` → `/painel` (`App.tsx:70`, com testes em `App.test.tsx`) e dois testes do `Sidebar` que usam `/dashboard` só como valor de um link de exemplo. A pasta `app/` (Flutter) ainda não existe no repositório.

### 2.3 Nenhum teste do backend cobre a rota

`backend/tests` não tem teste de `/dashboard` nem de `AuthController::dashboard`. O único acerto de "dashboard" em `backend/tests` é um comentário em `PurchasePaymentNonRegressionTest.php:603`.

### 2.4 `RoutesPointToExistingControllerMethodsTest` exige que rota e método saiam juntos

`backend/tests/Feature/RoutesPointToExistingControllerMethodsTest.php` falha se alguma rota registrada apontar para método que não existe. Remover só o método deixaria `GET /dashboard` quebrada e o teste ficaria vermelho. Remover só a rota deixa o método sem uso. Os dois saem na mesma task.

### 2.5 Documentação que cita a rota

| Onde | O que diz |
|---|---|
| `backend/README.md:98` | linha da tabela de endpoints: "DashBoard \| GET \| `/api/dashboard` \| Abrir o dashboard" |
| `docs/sdd/01-specify.md:43` | "`GET /me`, `POST /logout`, `GET /dashboard` — autenticados." |

O `01-specify.md` é o baseline de negócio e descreve o sistema como ele existe. Depois da remoção a frase fica errada, então a feature edita o baseline (v1.21), com este specify aprovado.

## 2.6 Requisitos

| # | Requisito |
|---|---|
| R1 | Remover a rota `GET /api/dashboard` de `routes/api.php` e o método `AuthController::dashboard()`, depois de repetir o `grep` na hora da task e confirmar que nada os usa. |
| R2 | Depois da remoção, `GET /api/dashboard` responde `404`, com e sem token (não há outro método registrado nesse URI, então não é `405`), e um teste novo trava isso. |
| R3 | O redirecionamento web `/dashboard` → `/painel` e os testes dele ficam. O front não é tocado. |
| R4 | Nenhum teste existente é editado. A suíte do backend fica verde (Pint, PHPUnit). |
| R5 | Atualizar a documentação que cita a rota: `backend/README.md` (linha da tabela) e `docs/sdd/01-specify.md` (frase acima, versão 1.21). |
| R6 | Fechar o item 089 (seção "Resolução" e mover para `docs/backlog/concluidos/`). |

## 2.7 Decisões

| # | Decisão | Escolha | Observação |
|---|---|---|---|
| D2 do item | O que fazer com a rota | **A, remover** (escolha dele, 2026-12-21) | B (manter e documentar como legado) deixaria o nome enganoso; C (virar o endpoint do Painel) duplicaria `/me/overview`. |
| D1 | Conferir os logs de produção antes de remover | **Não conferida.** Ele seguiu com a opção A sem pedir a conferência | O item 089 pedia conferir nos logs de acesso que ninguém chama a rota. Eu não leio logs nem `.env` de produção. O risco aceito: nenhum cliente no repositório e nenhum app publicado. Se alguém chamasse a rota, passaria a receber `404`. Fica registrado no PR. |

## 3. Fora de escopo

- `GET /api/me/overview`, `GET /api/groups` e qualquer outra rota. Nada é criado, só uma é removida.
- O redirecionamento web `/dashboard` → `/painel` (R3).
- O baseline `docs/sdd/02-plan.md` e as features arquivadas: histórico (ADR-002). A única exceção é a frase do `01-specify.md` (R5).
- `GET /api/groups/{id}/expenses/gross-debts` (item 193) e os demais itens do backlog.
- Deprecação por período, cabeçalho `Deprecation` ou redirecionamento no backend: não há consumidor para avisar.
