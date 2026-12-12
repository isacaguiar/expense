# O código Pix leva "Novemax" como recebedor, em vez de quem de fato recebe

ID: 173
Origem: conversa de 2026-12-11, na revisão do gerador de Pix da feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/`; `backend/app/Http/Controllers/PixController.php` (`gerarPix`).
Criado em: 2026-12-11
Prioridade: MEDIA
Status: Aberto

## Descrição
`gerarPix` monta o código com o nome do recebedor fixo `Novemax` (campo `59` do BR Code), a cidade fixa `SAO PAULO` (campo `60`) e um `txid` que começa com `NOVEMAX`. Quem recebe de fato é a pessoa dona da chave, não a Novemax. Dependendo do banco, é esse nome que aparece na tela de confirmação do pagamento, e quem paga vê "Novemax" onde esperava o nome do colega.

Este item troca o recebedor do código pelo da pessoa que recebe, depois de confirmar em bancos reais o que cada tela mostra.

## Regras já adotadas
- Nenhuma decisão de desenho ainda: o item nasceu como achado da revisão do gerador.
- O specify da feature (`specify.md`, fora do escopo) fala em "o destinatário que o banco mostra". Isso vem do formato do código (o campo `59` existe para ser mostrado), **não de uma tela vista**: nenhum banco foi aberto para conferir.
- O que a tela de confirmação mostra **não foi verificado em banco nenhum**. A primeira tarefa do item é gerar o mesmo código e pagá-lo (ou só abri-lo até a confirmação) em 2 ou 3 bancos e anotar o que cada um exibe: o nome do código ou o titular da chave. Se os bancos mostrarem o titular e ignorarem o campo, a mudança é neutra e o item pode ser descartado.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Nome no campo `59` | A) nome de quem recebe, sem acento e em maiúsculas, cortado em 25 caracteres (o limite do campo)<br>B) manter `Novemax`<br>C) `Novemax` só quando o nome não couber | **A** | Quem paga reconhece a pessoa; "Novemax" numa tela de confirmação parece cobrança de empresa. Vale só se o teste nos bancos mostrar que o campo aparece. |
| D2 | Cidade no campo `60` (até 15 caracteres) | A) manter `SAO PAULO`<br>B) `BRASIL`<br>C) cidade de quem recebe | **B** | O sistema não guarda a cidade de ninguém; afirmar `SAO PAULO` para todos é inexato e C pediria um campo novo no cadastro. |

## Por que importa
Pagar um colega por Pix depende de confiança no momento da confirmação. Ver "Novemax" no lugar do nome de quem vai receber pode fazer a pessoa desconfiar e abandonar o pagamento, ou pagar achando que paga uma empresa.

## Riscos a vigiar
- Os campos de texto do BR Code pedem caracteres sem acento (a confirmar no manual do BR Code ao promover): nome com `ç`, til ou emoji precisa ser normalizado antes de entrar. O tamanho de cada campo (`len` do TLV) é contado em bytes (`PixPayload` usa `strlen`), então um nome que passe de 25 bytes depois da normalização deve ser cortado.
- O nome da pessoa passa a ir no código copiado e colado. Quem gera é sempre alguém que compartilha grupo com o dono (o `403` do gerador já garante) e o código já carrega a chave, então não abre dado novo a estranhos.
- `PixPayloadTest` precisa cobrir nome no limite de 25 caracteres e com acento.

## Fora deste item
- O CRC e a validação da chave (feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/`).
- O prefixo `NOVEMAX` do `txid`: só serve de rastro, não aparece a quem paga.

Tipo sugerido: backend
