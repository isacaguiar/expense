# `GroupController::store` loga o model `User` inteiro em texto

ID: 060
Origem: docs/feature/20260922-limite-grupos-fonte-unica/ (achado do `security-reviewer` na TASK-353, fora do diff revisado)
Criado em: 2026-09-22
Prioridade: BAIXA
Status: Aberto

## Descrição

`GroupController::store()` (`backend/app/Http/Controllers/GroupController.php:51`) faz `Log::info('User authenticated:', ['user' => auth()->user()])`, gravando o model `User` inteiro (serializado por `toArray()`/`jsonSerialize()` ao ir pro log) em vez de campos específicos como `id`/`email`. Mesmo padrão de risco (dado pessoal em texto no log) já identificado e corrigido em `AuthController::login` — ver `00-constitution.md` §5.3, item "`AuthController::login` loga `$credentials` inteiro via `Log::debug`" (esse já tinha senha em claro, o que é mais grave; este aqui não expõe senha porque `password` está em `$hidden`, mas ainda grava nome/e-mail/etc. sem necessidade).

## Por que importa

Log não é o lugar certo para guardar dado pessoal completo de um usuário — cresce a superfície de quem tem acesso a esse dado (qualquer um com acesso aos logs) sem necessidade, já que o `auth()->id()` já identifica o usuário para fins de auditoria/debug.

## Atualização (2026-12-11)
Reconferido no código de `dev` (promoção #337, tag `v1.13.0`), depois de a feature Meus gastos (item 170) passar por esse controller sem tocar nessa linha:

| Ponto | Situação em 2026-12-11 |
|---|---|
| Linha | `GroupController::store`, `GroupController.php:51`: `Log::info('User authenticated:', ['user' => auth()->user()])`. O texto original citava a linha 43; o código andou. |
| O que vai ao log | O model `User` inteiro, menos `$hidden` (`password`, `remember_token`, `google_id`, `photo_path`): ficam `name`, `email`, `role` e os demais campos. Roda a cada criação de grupo, em produção. |
| `$userId` | O `$userId` da linha 15 pertence ao `index`, não ao `store`; no `store` o identificador é `auth()->id()`. |
| Outros logs do controller | Linha 16 (`index`, só o id), 77 e 81 (`Grupo criado!`, sem dado pessoal): sem problema. |
| Mesmo padrão em outro lugar | Varredura em `backend/app` por `Log::*` com `auth()->user()`, `$user` ou `$request->all()` inteiros: só esta ocorrência. Os logs do Google gravam `user_id` e `google_id`. O e-mail em claro do `AuthController` é o item 167. |

## Correção sugerida
Trocar por `Log::info('Criação de grupo solicitada', ['user_id' => auth()->id()])`, ou remover a linha (o log da linha 77 já registra o fato). Mudança de uma linha, sem contrato nem migration; um teste que capture o log e confirme que não há `email` nem `name` fecha o item. Cabe no fluxo enxuto do BFF (`/novo-bug`), sem Triagem que escale, salvo decisão diferente na promoção.

Tipo sugerido: backend
