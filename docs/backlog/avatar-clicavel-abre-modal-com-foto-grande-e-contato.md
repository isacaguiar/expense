# Avatar clicável abre um modal com a foto grande e o contato da pessoa

ID: 174
Origem: conversa de 2026-12-11 (frente 2 de 3 em volta da feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/`): usuários dizem que a foto do avatar é pequena demais para reconhecer a pessoa.
Criado em: 2026-12-11
Prioridade: MEDIA
Status: Aberto

## Descrição
Hoje o `UserAvatar` (`frontend/src/components/UserAvatar.tsx`) é só um círculo com a foto ou as iniciais e o nome em tooltip, usado em saldos, pagamentos, despesas e participantes. Este item faz o avatar abrir um modal com a **foto em tamanho grande** e os dados da pessoa: nome, e-mail, WhatsApp e chave Pix.

## Regras já adotadas (combinadas em 2026-12-11)
- **Foto grande** no modal, num tamanho que permita reconhecer a pessoa; sem foto, as iniciais em tamanho grande.
- **WhatsApp com botão** que abre a conversa (link `wa.me`): ele quer o WhatsApp à mão para uma pessoa tirar dúvida com a outra.
- **Chave Pix com "Copiar".**
- **Cliques em conflito:** o avatar só abre o modal onde não está dentro de outro elemento clicável. Fica **desligado** (sem clique e sem cursor de mão) dentro das opções de `Select`, como o `MenuItem` do "Pagador" em `ExpenseForm` (lá o clique escolhe a opção), e dentro do `PixPaymentDialog` (já é um modal, e o avatar só identifica). Os outros usos de `UserAvatar` (`BalanceCards`, `ClosingReportPanel`, `CycleExpenseList`, `PayableSettlementList`, `ReceivableList`, `SettlementList`, `ExpenseManager`, `ExpenseView`, `Payments`) são conferidos um a um no specify: linha inteira clicável conta como conflito.
- **Privacidade:** o que o modal mostra de Pix e WhatsApp obedece à opção do item 175.

## O que já existe (verificado no código em 2026-12-11)
- `GET /api/groups/{id}/members` (`GroupMemberController::index`) devolve o `User` inteiro de cada membro, escondendo só `password`, `remember_token`, `google_id` e `photo_path` (`User::$hidden`): e-mail, Pix, WhatsApp e `avatar_url` de cada membro já chegam ao navegador de todo membro do grupo. Para quem está no grupo, o modal não precisa de rota nova.
- Fora de um grupo (Painel, `PersonalOverviewService.php:189`) e nos saldos do grupo (`ExpenseController.php:1394-1395`) só o **credor** traz e-mail e Pix, e o saldo só enquanto ele ainda é membro.
- Depois da feature `20261211-chave-pix-tipada-e-crc` a chave Pix é guardada na forma limpa e o frontend tem a máscara de exibição (`displayStoredPixKey`, `frontend/src/utils/pixKey.ts`).

## Atualização depois da feature do item 175 (2026-12-13)
A seção anterior descreve o código **antes** da feature `docs/feature/concluidas/202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros/` (item 175). Com ela:
- `GET /api/groups/{id}/members` **omite `pix` e `whatsapp`** de quem escolheu não compartilhar e traz `has_pix` (há chave cadastrada) para todo membro; a própria pessoa vê os seus. Os participantes de `GET` e `PUT /expenses/{id}`, os saldos do grupo (`gross-debts`, agora em `ExpenseController.php:1420`) e o `/me/overview` seguem a mesma regra (`App\Support\ContactPrivacy`). O modal precisa tratar `pix` e `whatsapp` como **opcionais**: sem `whatsapp`, sem o botão `wa.me`; sem `pix`, sem "Copiar"; e nunca buscar a chave por outra rota (`GET /pix/generate` devolve o código com a chave dentro; ver o item 182).
- **A escolha de cada pessoa não aparece na lista** (D3-B da 175): `share_contact` está em `User::$hidden` e só `GET /me` e a resposta do `PUT /user/profile` o devolvem, e só para a própria pessoa. Assim o modal, ao não achar `pix` nem `whatsapp`, não sabe dizer "esta pessoa não compartilha o contato" (diferente de "não cadastrou"). Se o 174 quiser dizer isso, acrescenta um campo **aditivo** por membro (por exemplo `shares_contact`) e decide no specify se vale o custo. A forma do JSON já deixa inferir a escolha de quem tem chave (`has_pix: true` sem `pix`), então expor o campo não abre nada novo, só o torna explícito (achado 2 da revisão de segurança da TASK-800 da 175).
- O risco "Ordem com o item 175" fica resolvido quando a 175 chegar à `dev`: o modal já nasce sobre uma API que obedece à opção.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Avatar que aparece sem um grupo à vista (Painel) | A) abre o modal só com a foto grande e o nome, sem contato<br>B) busca o contato da pessoa por uma rota nova | **A** | O contato de quem não está num grupo em comum não deve sair, e B criaria uma rota de consulta de pessoas. |
| D2 | O que "Copiar" copia | A) a forma limpa (só dígitos, `+55…`)<br>B) o texto com máscara | **A** | É a forma que a API guarda e que os aplicativos de banco aceitam colada; a tela mostra com máscara. |

## Por que importa
Quem não reconhece a pessoa pela foto pequena não sabe quem deve ou a quem deve, e hoje não tem o contato à mão para tirar uma dúvida nem a chave para pagar sem sair da tela.

## Riscos a vigiar
- **Ordem com o item 175:** o modal torna visível o que hoje só viaja no JSON. Ele não pode sair antes (nem sem) a opção de ocultar, senão todo membro passa a ver o Pix e o WhatsApp de todos sem poder recusar.
- **Chave antiga inválida de outro membro:** o `pix_status` só existe para o próprio usuário; o modal pode mostrar a chave antiga de alguém como está. Decidir no specify se a API passa a informar isso ou se o modal só mostra.
- **Acessibilidade:** o avatar vira botão com nome acessível ("Ver dados de {nome}"), foco por teclado e `Esc` fecha o modal; o tooltip atual com o nome continua. Os testes que procuram o avatar por `alt` ou pelas iniciais mudam.
- **Linhas clicáveis:** onde o avatar está numa linha que já navega, o clique no avatar não pode propagar para a linha (ou fica desligado, como acima).
- **Analytics:** abrir o modal não envia nenhum dado de pessoa; se um evento for desejado, segue `docs/analytics/README.md`.

## Fora deste item
- A opção de privacidade (item 175), que é pré-requisito prático deste.
- Editar dados de outra pessoa ou mudar a foto dela.
- Rota nova de consulta de pessoas.

Tipo sugerido: frontend
