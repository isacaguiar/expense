# O gerador de Pix revela se um e-mail está cadastrado e conta grupo excluído como "grupo em comum"

ID: 178
Origem: revisão de segurança da TASK-764 da feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/` (achados 1 e 5, baixo e informativo, anteriores à feature); `backend/app/Http/Controllers/PixController.php` (`gerarPix` e `compartilhaGrupo`).
Criado em: 2026-12-11
Prioridade: BAIXA
Status: Aberto

## Descrição
Dois pontos de autorização do `GET /api/pix/generate`, ambos já existentes antes da feature:

1. **Enumeração de e-mail.** `User::where('email', …)->firstOrFail()` devolve `404` para e-mail inexistente e `403` para e-mail cadastrado sem grupo em comum. Qualquer usuário autenticado pode testar e-mails e descobrir quais têm conta. O cadastro é público (`/pre-register`), então qualquer pessoa vira usuário autenticado; só o limitador global de taxa freia.
2. **Grupo excluído.** `compartilhaGrupo` não filtra `deleted`: quem só compartilhou um grupo já excluído continua podendo gerar o Pix do ex-colega (a chave vai dentro do código "copia e cola") e ver o nome dele no `422`. Membro removido ou que saiu é tratado (`GroupMemberController` faz o `detach`).

## Por que importa
O impacto é baixo: o ponto 2 expõe uma chave que o ex-colega já tinha visto nos endpoints de membros e de despesa, e o ponto 1 só confirma a existência de uma conta. Mesmo assim o projeto tem a convenção de não confirmar a existência de um recurso a quem não tem relação com ele (item 085 do backlog, já feito para grupos).

## Relação com o item 091
O item 091 propõe trocar o lookup do gerador de e-mail para `user_id`. Se ele for feito primeiro, o ponto 1 deixa de existir por construção; se este vier antes, o ajuste é pequeno e o 091 o herda. Decidir a ordem ao promover.

## Relação com o item 182
O item 182 trava o `GET /pix/generate` para quem não tem dívida com o dono da chave e herda o D2 deste item (grupo excluído). É o mesmo trecho de `compartilhaGrupo`: combinar a ordem ao promover o primeiro dos dois.

## Decisões em aberto
A fechar no specify ou no bugfix, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | E-mail inexistente | A) `first()` e o mesmo `403`, com o mesmo corpo, de quem não compartilha grupo<br>B) manter o `404`<br>C) esperar o item 091 | **C**, e **A** se o 091 demorar | O 091 resolve de vez, mas depende do cliente passar a enviar o id; A fecha a lacuna já, sem mudar o cliente. |
| D2 | Grupo excluído | A) filtrar `deleted = 0` em `compartilhaGrupo`, como o `GroupController@index`<br>B) manter | **A** | Um grupo excluído não justifica mais cobrança; o custo é uma condição e um teste. |

## Riscos a vigiar
- O `403` único não pode mudar o texto que o frontend já trata; conferir `PixPaymentDialog` e o `Payments`.
- Teste novo de e-mail inexistente (hoje não há) e de grupo excluído, com o 403 esperado, em `PixControllerTest`.
- O limitador de taxa específico para o gerador é outra decisão (não cabe neste item).

## Fora deste item
- O `valor` do gerador (item 177).
- Minimizar o contato do credor no Painel (item 091).

Tipo sugerido: backend
