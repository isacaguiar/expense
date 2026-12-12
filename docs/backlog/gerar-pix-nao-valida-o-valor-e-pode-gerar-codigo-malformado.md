# O gerador de Pix não valida o `valor` e pode devolver código malformado ou 500

ID: 177
Origem: revisão de segurança da TASK-764 da feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/` (achado 2, baixo, anterior à feature); `backend/app/Http/Controllers/PixController.php` (`gerarPix`) e `backend/app/Helpers/PixPayload.php` (`setAmount`, `formatField`).
Criado em: 2026-12-11
Prioridade: BAIXA
Status: Aberto

## Descrição
`GET /api/pix/generate` repassa `$request->valor` direto a `PixPayload::setAmount(string)` sem validar. Reproduzido em PHP 8.1.9, sem banco:

| `valor` | Resultado |
|---|---|
| ausente | `TypeError` (500) |
| `abc` | `TypeError` (500) |
| `1e100` | `number_format` devolve 104 caracteres; `formatField` usa `str_pad(strlen, 2)`, que não trunca, e o campo sai `54104…` com tamanho de 3 dígitos: TLV corrompido, o banco recusa |
| `-5` | gera `-5.00` |
| `1e500` | gera `inf` |

A feature `chave-pix-tipada-e-crc` só protegeu o campo `26` (teto de 99). Os campos `54`, `59`, `60` e `62` seguem sem teto.

## Por que importa
Só quem chama recebe o código ruim, sem vazar dado nem afetar terceiros, então a gravidade é baixa. Mas o 500 sem tratamento e o código malformado são o mesmo tipo de falha que a feature tratou na chave: o banco recusa o Pix e a pessoa não sabe por quê.

## Decisões em aberto
A fechar no bugfix ou no specify, se o item for promovido. É defeito em comportamento existente: o caminho é `/novo-bug` com Triagem (CLAUDE.md, item 1.1).

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Onde validar o `valor` | A) no controller: `email` obrigatório e `valor` como `required\|numeric\|min:0.01`, com teto, devolvendo `422`<br>B) só no helper, lançando exceção | **A** | O cliente recebe o erro claro e o helper continua simples. |
| D2 | Teto de tamanho dos demais campos do BR Code | A) generalizar o guard em `formatField`: se `strlen($value) > 99`, lançar `InvalidArgumentException` sem citar o valor<br>B) deixar só o campo `26` | **A** | Cobre `54`, `59`, `60` e `62` com uma linha e impede qualquer TLV com tamanho de 3 dígitos. |

## Riscos a vigiar
- Um teto máximo de `valor` precisa caber nas despesas reais do produto; conferir o maior valor aceito no cadastro de despesa antes de fixar o número.
- O `422` novo deve usar o formato `{ message }` do gerador (403, 400 e 422 de chave), para o frontend não mudar.
- Testes: `valor` ausente, não numérico, negativo, zero, `1e100` e `1e500` em `PixControllerTest`, e campo acima de 99 em `PixPayloadTest`.

## Fora deste item
- A chave Pix e o campo `26` (feature `chave-pix-tipada-e-crc`).
- O recebedor `Novemax` (item 173).

Tipo sugerido: backend
