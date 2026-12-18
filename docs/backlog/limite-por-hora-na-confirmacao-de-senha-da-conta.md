# Limite por hora e contador próprio na confirmação de senha da conta

ID: 195
Origem: achado BAIXO-1 do `security-reviewer` na TASK-895 da feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/`; `backend/app/Providers/RouteServiceProvider.php` (limiter `account`) e `backend/routes/api.php`
Criado em: 2026-12-17
Prioridade: BAIXA
Status: Aberto

## Descrição
`POST /user/deactivate`, `DELETE /user` e `GET /user/account-impact` dividem o limiter `account` (5 por minuto por pessoa, chave `account:<id>`). Quem tem um token roubado pode tentar adivinhar a senha para excluir a conta: cerca de 7 mil tentativas por dia, sem janela maior. Além disso, a leitura inocente de `account-impact` gasta tentativas das duas rotas que conferem senha.

Proposta: um segundo limite `Limit::perHour(20)` só para `destroy` e `deactivate`, e um contador separado para `account-impact`. O teste `AccountAuthorizationMatrixTest` e `AccountDeleteTest` (o sexto pedido do minuto responde 429) mudam junto.

## Por que importa
A exclusão é irreversível; um teto por hora torna inviável adivinhar a senha com um token roubado.

Tipo sugerido: backend
