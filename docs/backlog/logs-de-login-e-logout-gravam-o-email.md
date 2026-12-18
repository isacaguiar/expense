# Os logs de login e logout gravam o e-mail da pessoa

ID: 191
Origem: feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/` (specify §2.6 e §2.9, RK6, conversa de 2026-11-16); `backend/app/Http/Controllers/AuthController.php`
Criado em: 2026-11-16
Prioridade: BAIXA
Status: Aberto

## Descrição
`AuthController` grava o e-mail em log a cada tentativa de login (`:21`), a cada falha de credencial (`:31`) e de e-mail não verificado (`:37`), a cada login bem-sucedido (`:47`) e a cada logout (`:74`). `InvitationController.php:96` grava o e-mail quando o envio da recuperação falha. O canal `daily` guarda 14 dias (`backend/config/logging.php:72`), mas o canal **efetivo em produção** (`LOG_CHANNEL`) não foi conferido: se for `single`, não há descarte.

A exclusão de conta (item 072) **não limpa logs** (fora de escopo): o e-mail de uma conta excluída continua nos arquivos pelo prazo de retenção, e a política de privacidade só pode **declarar** esse prazo.

Proposta: logar o `user_id` no lugar do e-mail onde o id existe (login com sucesso, logout) e, na falha de credencial, nada ou um hash do e-mail; conferir o `LOG_CHANNEL` de produção e definir um descarte. O teste `AuthControllerLoginLogTest` trava o conteúdo desses logs, então ele muda **de propósito**, junto da correção. Mesma família dos itens 060 (`GroupController::store` loga o `User` inteiro) e 059 (a Constitution cita um `Log::debug` de credenciais que não existe mais).

## Por que importa
Reduz o dado pessoal que sobrevive à exclusão de conta e à política de retenção, e tira de log um identificador que não precisa estar lá.

Tipo sugerido: backend
