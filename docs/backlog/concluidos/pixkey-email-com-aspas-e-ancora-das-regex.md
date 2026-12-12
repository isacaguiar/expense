# `PixKey`: e-mail com aspas ou caractere de controle é aceito, e as regex aceitam `\n` final

ID: 179
Origem: revisão de segurança da TASK-764 da feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/` (achados 3 e 4, informativos, no código da própria feature); `backend/app/Support/PixKey.php`.
Criado em: 2026-12-11
Prioridade: BAIXA
Status: Concluído (feature 20261211-chave-pix-tipada-e-crc)

## Descrição
Dois endurecimentos pequenos em `PixKey`, achados na revisão e reproduzidos em PHP 8.1.9, sem banco:

1. **E-mail com aspas.** O tipo e-mail usa `filter_var(..., FILTER_VALIDATE_EMAIL)` (linha 87) e ele aceita local-part entre aspas, com `"`, `\` e caractere de controle: `"a\"b"@x.com` e `"a<0x01>b"@x.com` passam como válidos. O banco recusaria o código gerado com uma chave assim. O TLV não é corrompido nem injetável (é tudo ASCII e o tamanho é exato); é só correção funcional, justamente o defeito que a feature queria evitar.
2. **`$` aceita `\n` final.** As regex de 11 e 14 dígitos (linhas 71 e 75), a de celular e a de UUID (constantes das linhas 38 e 41) usam `$`, e `preg_match('/^\d{11}$/', "52998224725\n")` devolve 1 (com o modificador `D` devolve 0). Não é explorável hoje: `isValid` e `status` normalizam antes (o `trim` remove o `\n`) e os dois controllers só chamam essas duas. Mas `type()` é público e documentado como recebendo a chave já normalizada; um chamador futuro que passe valor cru geraria código com `\n`.

## Por que importa
O ponto 1 deixa passar uma chave que parece válida e falha no banco, e o ponto 2 é defesa em profundidade para uso futuro (o app Flutter, por exemplo, ou um novo chamador de `type()`). Nenhum dos dois afeta terceiros nem vaza dado.

## Decisões
**Adotadas em 2026-12-11** (ele aprovou a TASK-765 depois de ler a tabela com as recomendações): D1-A, D2-A e D3-A, feitas ainda na feature `chave-pix-tipada-e-crc`.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Quando corrigir | A) agora, como TASK-765 da feature `chave-pix-tipada-e-crc`<br>B) depois, como item próprio | **A** | É código recém-escrito, o contexto está fresco, são duas linhas e testes; depois do merge vira mais um PR por pouca coisa. |
| D2 | Como restringir o e-mail | A) depois do `filter_var`, exigir um conjunto restrito de caracteres no local-part (sem `"`, `\` nem controle)<br>B) trocar `filter_var` por uma regex própria | **A** | Mantém o validador padrão e só corta o que ele deixa passar de mais; B reimplementaria o que já funciona. |
| D3 | Âncora das regex | A) modificador `D` (ou `\z`) em todas<br>B) manter `$` | **A** | Custa uma letra por regex e fecha o `\n` final. |

## Riscos a vigiar
- Casos novos em `PixKeyTest`: e-mail com aspas, com `\`, com caractere de controle e e-mail comum; cada regex com `\n` final.
- O frontend não valida o e-mail com o mesmo rigor (só confere o formato e o tamanho); o `422` do servidor continua sendo quem decide, e a mensagem já existe.

## Fora deste item
- O `valor` do gerador (item 177) e a enumeração de e-mail (item 178).
- A ambiguidade entre celular sem `+55` e CPF: decisão de "tipo pela forma" já tomada, e o frontend obriga a escolher o tipo.

Tipo sugerido: backend

## Resolução

Concluído em: 2026-12-11
Feature: docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/   (arquivada após o merge do PR #343 em `dev` — `ADR-009`)
Tasks: TASK-765
PRs: https://github.com/isacaguiar/expense/pull/343 (mergeado em `dev`, 2026-12-12)
Nota: foi feito dentro da própria feature (D1-A), a pedido dele, depois da revisão de segurança da TASK-764. `PixKey` passou a recusar e-mail com aspas, colchetes e caractere de controle (conjunto de caracteres do local-part + `EMAIL_PATTERN`) e todas as regex fecham com `D`. **Aberto, não conferido:** o conjunto de caracteres aceito (RFC 5322 sem aspas) não foi comparado com o manual do DICT do Banco Central.
