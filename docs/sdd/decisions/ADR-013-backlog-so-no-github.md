# ADR-013: Backlog só no GitHub (issues são a fonte da verdade)

Status: Aceita
Data: 2026-12-22
Substitui: ADR-012 (backlog espelhado no board do GitHub Projects)

## Contexto

O ADR-012 manteve o backlog em arquivos `docs/backlog/*.md` (fonte da verdade) e espelhou os itens
abertos em issues e no projeto "Expense", por um script manual. Com mais de cem itens, o espelho
exigia uma rodada do script depois de cada PR, as issues só carregavam um link para o arquivo e a
fonte e a vista viviam em lugares diferentes. O mantenedor decidiu em 2026-12-22 que o backlog passa a
ser gerenciado no GitHub.

## Decisão

**1. A issue é a fonte da verdade.** Cada item é uma issue de `isacaguiar/expense` com a label
`backlog` e título `[BL-<ID>] <título curto>`. O corpo guarda o conteúdo completo (`Origem`, `Criado em`,
`Descrição`, `Por que importa`, `Tipo sugerido`). Itens novos não têm arquivo em `docs/backlog/`.

**2. Campos no projeto "Expense"** (`https://github.com/users/isacaguiar/projects/2`): Priority `P0`
(risco ou custo cresce com o tempo) / `P1` (vale fazer antes de um marco) / `P2` (manutenção, sem prazo);
Status `Backlog` → `In progress` (promovido) → `Done` (issue fechada). Labels `backlog` e
`tipo:<frontend|backend|infra|doc|bugfix>`.

**3. ID.** Numérico sequencial de 3 dígitos: o maior já usado + 1, sem reaproveitar número. A busca é por
`gh issue list --repo isacaguiar/expense --label backlog --state all --limit 1000 --json title`.

**4. Conclusão.** Com a feature do item integrada e o PR aberto, a issue recebe um comentário `Resolução`
(data, feature, tasks, PRs) e é fechada.

**5. Escrita em repositório público.** Criar, editar e fechar issue exige a aprovação do usuário, como o
`--apply` do ADR-012 exigia.

**6. Fim do espelho.** O script `scripts/sync-backlog-board.mjs` e a pasta `docs/backlog/` (itens
abertos e índice) saem do repositório; o conteúdo foi copiado para as issues em 2026-12-22 e o histórico
dos arquivos fica no git. `docs/backlog/concluidos/` permanece, congelado, como arquivo morto: vários
documentos de feature e ADRs apontam para ele e a maioria dos itens concluídos nunca teve issue.

## Consequências

- Uma fonte só: filtrar, priorizar e promover é na própria issue ou no board, sem rodar script.
- O conteúdo do item não passa mais por PR e revisão de `.md`: o histórico é o das edições da issue.
- Issues de repositório público ficam indexadas mesmo se apagadas depois; os títulos e agora os corpos
  dos itens abertos já eram públicos no repositório.
- Referências antigas a `docs/backlog/<arquivo>.md` em documentos históricos (features e bugfixes
  concluídos, ADRs) ficam sem alvo para itens que estavam abertos; o ID do item (`BL-<ID>`) leva à issue.

## Alternativas descartadas

- **Manter o espelho (ADR-012):** duas fontes e rodada manual do script.
- **Criar issue fechada para os 65 concluídos sem issue:** ruído e notificações num repositório público
  por itens que já têm arquivo e resolução escritos.
