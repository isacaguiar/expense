# ADR-012: Backlog espelhado no board do GitHub Projects

Status: Substituída pelo ADR-013 (2026-12-22)
Data: 2026-12-15

## Contexto

`docs/backlog/` guarda um arquivo por item, com `ID`, `Prioridade`, `Status` e `Tipo sugerido`, e o
índice fica no `docs/backlog/README.md`. Com mais de cem itens abertos, filtrar por prioridade ou tipo e
ver o que já foi promovido ficou trabalhoso lendo só arquivos. O usuário criou o projeto "Expense" no
GitHub Projects (`https://github.com/users/isacaguiar/projects/2`, privado) para acompanhar.

Um board editado à mão viraria uma segunda fonte da verdade, que diverge do README
(`ADR-007`, fonte única por fato).

## Decisão

**1. A fonte da verdade continua sendo o arquivo `.md`.** O board é uma vista gerada dele. Ninguém edita
título, prioridade ou conteúdo de item direto no board ou na issue; a mudança vai no arquivo, por PR.

**2. Uma issue por item aberto**, com a label `backlog`, título `[BL-<ID>] <título do arquivo>` e corpo
curto com o link para o arquivo em `dev`. O conteúdo do item não é copiado.

**3. Mapeamento dos campos.**

| Arquivo | Board |
|---|---|
| `Prioridade: ALTA` / `MEDIA` / `BAIXA` | Priority `P0` / `P1` / `P2` |
| `Status: Aberto` | Status `Backlog` |
| `Status: Promovido para TASK-...` | Status `In progress` |
| `Tipo sugerido` (frontend, backend, infra, doc, bugfix) | labels `tipo:<tipo>` |
| arquivo movido para `concluidos/` | issue fechada |

**4. Sincronização manual e idempotente**: `node scripts/sync-backlog-board.mjs` (simulação) e
`--apply` (grava). A chave é o ID no título; rodar de novo não duplica. Sem `--apply` nada é alterado.
O script nunca escreve nos `.md`. Recusa rodar se dois arquivos tiverem o mesmo ID.

**5. Sem automação.** Nenhum workflow novo e nenhum token de projeto como secret do repositório. Quem
roda o script usa o próprio `gh` (escopos `repo` e `project`). Rodar depois de um PR que crie, promova ou
conclua itens do backlog.

**6. O `ID` do arquivo precisa ser único.** O script falha em ID repetido (aconteceu com o 056/057).

## Consequências

- Acompanhamento por prioridade, tipo e status sem manter uma segunda lista à mão.
- O espelho pode ficar defasado entre uma rodada e outra; o README e os arquivos valem sempre.
- Issues de um repositório público ficam indexadas mesmo se apagadas depois; os títulos já eram públicos
  no repositório.
- Mudar o mapeamento (por exemplo, um campo `Tipo` no projeto) é editar o script e esta ADR.

## Alternativas descartadas

- **Cards rascunho do projeto, sem issues:** mais simples, mas sem link, histórico nem referência por PR.
- **GitHub Action no merge:** exigiria um token com escopo de projeto guardado como secret. Descartada
  pelo usuário em favor da execução manual.
