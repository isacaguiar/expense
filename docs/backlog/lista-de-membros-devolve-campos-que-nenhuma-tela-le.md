# A lista de membros devolve campos que nenhuma tela lê

ID: 181
Origem: revisão de segurança da TASK-800 da feature `docs/feature/concluidas/202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros/` (achados 3 e 5, baixo e informativo); `backend/app/Http/Controllers/GroupMemberController.php` (`index`) e `backend/app/Http/Controllers/GroupController.php` (`index` e `show`).
Criado em: 2026-12-13
Prioridade: BAIXA
Status: Aberto

## Descrição
1. **Campos que sobram na lista.** `GET /api/groups/{groupId}/members` serializa o `User` inteiro de cada membro, menos o que está em `User::$hidden`. Depois da feature do item 175 isso já exclui `pix` e `whatsapp` de quem escolheu não compartilhar, mas continuam saindo, para todo membro do grupo, `role`, `invited_by`, `email_verified_at`, `notify_whatsapp`, `created_at` e `updated_at`. O tipo `GroupMember` do frontend (`frontend/src/types/group.ts`) declara só `id`, `name`, `email`, `avatar_url` e `responsibles`, e a revisão não achou tela que leia os outros (os `invited_by` que o frontend lê são de convite pendente, outro endpoint). Conferir de novo com `grep` ao promover.
2. **Sem teste que trave as listas de grupos.** `GroupController::index` e `show` só não vazam contato porque pedem colunas (`members:id,name,email`, `creator:id,email`); nenhum teste falha se alguém trocar isso pelo `User` inteiro. Um teste negativo (a resposta de `GET /groups` e de `GET /groups/{id}` não traz `pix` nem `whatsapp` de membro algum, com a opção em Sim e em Não) fecha a lacuna sem mudar contrato.

## Por que importa
Minimização: `notify_whatsapp` diz quem liga o aviso por WhatsApp, `invited_by` o encadeamento de convites e `email_verified_at` o estado de verificação de cada pessoa; nada disso serve às telas, e todo membro do grupo recebe. O impacto é baixo (são dados do próprio grupo e o e-mail já é visível por desenho), mas a lista de membros é o ponto da API que o item 175 mais mexeu, e a regra que ele criou (`ContactPrivacyColumnsTest`) só obriga a decidir sobre colunas **novas**, não sobre estas.

**Por que não coube na feature 175:** tirar campo de uma resposta existente é mudança de contrato (`00-constitution.md` §4, item 1: só campo ou rota aditivos, ou `/api/v2`, nunca alterar o contrato de um endpoint existente em produção sem depreciação assistida), e a 175 é aditiva por escolha (R7 do specify dela). Fica como decisão à parte.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | O que fazer com os campos | A) só o teste negativo do ponto 2 e deixar os campos como estão<br>B) lista de permitidos na lista de membros (`id`, `name`, `email`, `avatar_url`, `responsibles`, `has_pix` e `pix`/`whatsapp` pela privacidade), como o `hidePayersContact` já faz para quem saiu do grupo<br>C) B com depreciação assistida (avisar, esperar o cliente largar o campo, remover) | **A e B juntos, antes de o app Flutter publicar** | O web é o único cliente e não lê esses campos; o app ainda não existe (`07-context-mobile.md`), então é a janela em que remover custa menos. C só se aparecer um cliente que os leia. |

## Riscos a vigiar
- Tela ou teste que leia algum desses campos sem passar pelo tipo: `grep` em `frontend/src`, fixtures incluídas, para cada um.
- A lista de permitidos precisa incluir `has_pix` e `responsibles`, que o `index` acrescenta à mão, e valer também para `hidePayersContact` (despesa), para as duas respostas não divergirem.
- `ContactPrivacy::VISIBLE_TO_MEMBERS` lista hoje exatamente esses campos como "já saem"; ela encolhe junto com a lista, e o `ContactPrivacyColumnsTest` continua classificando toda coluna.

## Fora deste item
- O `Log::info` do `User` inteiro em `GroupController::store` (item 060).
- Minimizar o contato do credor no Painel (item 091).
- Informar, na lista, a escolha de cada pessoa sobre o contato (item 174).

Tipo sugerido: backend
