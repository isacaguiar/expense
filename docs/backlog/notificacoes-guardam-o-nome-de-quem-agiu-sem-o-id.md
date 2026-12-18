# As notificações guardam o nome de quem agiu como texto, sem o id

ID: 187
Origem: feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/` (specify §2.9 e RK12, conversa de 2026-11-16); `backend/app/Support/Notifier.php`
Criado em: 2026-11-16
Prioridade: BAIXA
Status: Aberto

## Descrição
`Notifier` grava em `ex_notifications.data` (JSON) o nome de quem agiu como **texto, sem id**: `actorName` (14 pontos de gravação, por exemplo `Notifier.php:56`, `:85`, `:115`, `:151`), `debtorName` (2) e `paidByName` (1). Duas consequências:

- A exclusão de conta (item 072, R12) só consegue tirar o nome da pessoa das notificações **dos outros** por igualdade de texto, dentro dos grupos em que ela esteve. Um homônimo no mesmo grupo também teria o nome trocado nessas notificações (RK12 da feature).
- Quem muda o nome no perfil continua aparecendo com o nome antigo nas notificações que já existem.

Proposta, aditiva (Constitution §4.1): gravar também `actorId`, `debtorId` e `paidById` nas notificações **novas**, e fazer a limpeza da 072 por id quando ele existir, mantendo a por nome para o histórico. Conferir se o frontend (`NotificationsMenu.tsx` e `notificationText.ts`, o texto do sino) pode passar a ler o nome pelo id sem custo de consulta por item.

## Por que importa
Dá precisão à anonimização (sem o efeito de homônimo) e é a base para qualquer limpeza futura de dado pessoal nas notificações. Pode entrar **antes** da 072 sem dependência; entrando antes, a R12 já nasce por id para tudo que for criado depois.

Tipo sugerido: backend (com frontend, se o sino passar a ler o nome pelo id)
