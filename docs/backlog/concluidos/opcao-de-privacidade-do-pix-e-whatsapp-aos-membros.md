# Opção do usuário para mostrar ou ocultar o Pix e o WhatsApp aos membros do grupo

ID: 175
Origem: conversa de 2026-12-11 (frente 3 de 3 em volta da feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/`): pedido do usuário de "permitir a visualização do Pix e WhatsApp, com o default como Sim; caso não queira, omitimos as informações".
Criado em: 2026-12-11
Prioridade: MEDIA
Status: Concluído

## Descrição
Cada pessoa escolhe, no perfil, se mostra o próprio Pix e WhatsApp aos membros dos grupos em que está. O padrão é **Sim** para todos, inclusive quem já tem conta. Com **Não**, esses dois dados são omitidos de quem não é a própria pessoa.

## Regras já adotadas (pedido dele, 2026-12-11)
- Padrão **Sim**; quem quer privacidade desliga.
- Com Não, as informações são omitidas: Pix e WhatsApp. O e-mail e a foto não entram nesta opção.
- A opção fica no perfil (`frontend/src/pages/Profile.tsx`), junto do WhatsApp e da chave Pix.
- **Regra proposta (a confirmar no specify):** a opção não mexe nos avisos por WhatsApp (`notify_whatsapp`); ocultar o número dos outros não desliga o que o próprio sistema envia à pessoa.

## O que já existe (verificado no código em 2026-12-11)
- `GET /api/groups/{id}/members` (`GroupMemberController::index`) devolve o `User` inteiro, escondendo só `password`, `remember_token`, `google_id` e `photo_path`: e-mail, Pix e WhatsApp de cada membro já chegam ao navegador de todo membro do grupo, com a opção ou sem ela.
- O credor leva e-mail e Pix nos saldos do grupo (`ExpenseController.php:1394-1395`, só se ainda é membro) e no Painel (`PersonalOverviewService.php:189`). O item 091 já propõe enxugar esse contato.
- O frontend já trata `pix` nulo do credor (`pix: string | null` em `useGroupGrossDebts.ts` e `Payments.tsx`).
- `GET /api/pix/generate` monta o código com a chave por dentro: quem vai pagar precisa dela.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Onde a opção vale | A) só na tela<br>B) também na API: com Não, a API omite `pix` e `whatsapp` e devolve `has_pix` (booleano) | **B** | Ocultar só na tela deixa o dado no JSON, visível no navegador de qualquer membro; só B cumpre "omitimos". B mexe nos três pontos acima, em campos que já podem vir nulos. |
| D2 | Pix de quem escolheu Não, na hora de pagar | A) o `GET /pix/generate` continua gerando o código para quem deve pagar (o código leva a chave, só a quem vai pagar naquele momento)<br>B) bloqueia: quem escolheu Não não recebe Pix pelo app | **A** | Bloquear tira o sentido de cadastrar a chave (receber). A mostra a chave só no ato de pagar, e o texto da opção precisa avisar isso. |

## Por que importa
Pix e WhatsApp são dados pessoais, e hoje todo membro os recebe sem poder recusar. O pedido é dar controle a quem quiser, sem tirar o contato que ele considera útil para tirar dúvida entre membros.

## Riscos a vigiar
- **Ordem com o item 174:** a opção vem antes do modal do avatar, ou junto dele; o modal sem ela passaria a exibir o contato de todos.
- **Contrato (Constitution §4.1):** omitir `pix` e `whatsapp` muda o conteúdo de campos existentes, não o formato. O frontend já trata o nulo; um app móvel futuro precisa saber que ele pode vir nulo por escolha da pessoa.
- **Coluna nova:** um booleano em `ex_users` com padrão verdadeiro (migration aditiva), exposto em `GET /me` e `PUT /user/profile`. Quem já tem conta fica com Sim sem tela de consentimento.
- **Cobertura de testes:** cada ponto que expõe contato (membros, saldos, Painel, `/pix/generate`) precisa de teste com a opção ligada e desligada, e um teste que barra campo novo de contato sem passar pela opção.
- Item 091 mexe nos mesmos pontos; decidir a ordem para não refazer o enxugamento duas vezes.

## Fora deste item
- O modal do avatar (item 174).
- Ocultar e-mail ou foto.
- Consentimento formal ou registro de quando a pessoa mudou a opção.

Tipo sugerido: backend + frontend

## Resolução
Concluído em: 2026-12-14
Feature: docs/feature/concluidas/202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros/   (a pasta migra para lá quando o PR da feature mergeia em `dev` — `ADR-009`)
Tasks: TASK-790 a TASK-809
PRs: https://github.com/isacaguiar/expense/pull/348
Desdobramentos: itens 181 (campos da lista de membros que nenhuma tela lê) e 182 (travar o gerador de Pix), abertos pela revisão de segurança desta feature.
