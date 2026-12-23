---
name: novo-artigo
description: Conduz o ciclo editorial de um guia do site público (item BL-062) — plano do editor-chefe, texto do redator, revisão independente do revisor, integração no site, PR e limpeza das branches — com três portões de aprovação humana. Use quando o usuário pedir um guia/artigo novo do site, com o slug como argumento.
---

O usuário passou como argumento o slug do guia (kebab-case, sem acento), ex.: `/novo-artigo como-dividir-despesas-de-viagem-em-grupo`. Regras, autoria e checklist: `docs/editorial/README.md` e `docs/editorial/checklist-revisao.md`; decisão: `docs/sdd/decisions/ADR-014-agentes-editoriais.md`.

**Só o usuário aprova e faz o merge.** Aprovação é uma frase explícita na conversa ("aprovado", "pode seguir", "ajusta X e segue"); silêncio, ou a falta de objeção, não é aprovação. Pedido de ajuste volta ao agente do passo e o portão se repete. Cada portão aprovado entra em `aprovacoes.md` do pacote, com a data e a frase do usuário.

## Antes de começar

1. Confirme que o guia está na pauta do BL-062 (`gh issue view 394 --repo isacaguiar/expense`) ou foi pedido nesta conversa. Se não estiver, pare e pergunte.
2. `git fetch origin` e confirme que `docs/editorial/` e `.claude/agents/revisor.md` existem em `origin/dev`; se a infraestrutura (feature `guias-educativos-agentes-editoriais`) ainda não foi mergeada, pare e avise.
3. Crie a branch `conteudo/<AAAAMMDD>-<slug>` a partir de `dev` atualizada (`git checkout dev && git pull origin dev`) e o pacote `docs/editorial/artigos/<AAAAMMDD>-<slug>/`.

## Ciclo

1. **Plano.** Chame o agente `editor-chefe` com o slug e a pauta; grave o plano devolvido em `plano.md` do pacote. Se ele devolver `REJEITAR` ou `CONSOLIDAR`, mostre o motivo e pare.
2. **PORTÃO 1.** Mostre o plano e peça a aprovação. Não escreva texto antes dela.
3. **Texto.** Chame o agente `redator` com o plano aprovado; ele grava `artigo.md` e `exemplo.json` no pacote.
4. **Revisão.** Chame o agente `revisor` (outro agente: nunca o `redator` nem você) sobre o pacote; grave o relatório devolvido em `revisao.md`. Qualquer FAIL volta ao `redator`, e a revisão se repete até não haver FAIL. Se não convergir em três rodadas, pare e mostre o impasse ao usuário.
5. **PORTÃO 2.** Mostre o texto revisado e o `revisao.md` e peça a aprovação do texto.
6. **Integração.** Crie `site/public/guia-<slug>.php` a partir do texto aprovado, acrescente a entrada em `site/src/guias.php` e, se for o primeiro guia publicado, ligue "Guias" em `nav` e `footer_nav` de `site/src/config.php` e a URL em `site/public/sitemap.xml`. Rode `php site/tools/conferir-rateio.php <pacote>/exemplo.json`, `php site/tools/check-editorial.php`, `php site/tools/check-landing.php --page guias.php --page guia-<slug>.php` e o agente `pr-readiness-checker`. Registre comando e resultado reais.
7. **PORTÃO 3.** Mostre o resumo do diff e peça aprovação para o commit, o push e a abertura do PR. Sem o OK, nada sai da máquina.
8. **PR.** Commit em português (`feat(site): guia <título>`), `git push origin conteudo/<AAAAMMDD>-<slug>:conteudo/<AAAAMMDD>-<slug>` (sempre com refspec) e PR contra `dev`, com a descrição citando o pacote e o `revisao.md`. Avise o usuário e **pare**: o merge é dele.

## Depois do merge (só quando o usuário avisar que mergeou)

1. `gh pr view <n> --repo isacaguiar/expense --json state`: precisa dizer `MERGED`. Qualquer outro estado, pare e avise.
2. `git checkout dev && git pull origin dev`.
3. `git branch -d conteudo/<AAAAMMDD>-<slug>`: se recusar, pare e avise; nunca force a remoção.
4. `git push origin --delete conteudo/<AAAAMMDD>-<slug>`: só a branch deste artigo.
5. Mova o pacote para `docs/editorial/concluidos/<AAAAMM>/<AAAAMMDD>-<slug>/` (em PR próprio de arquivamento, com a aprovação do usuário, como nas features, `ADR-009`).

## Limites

- O agente nunca faz merge, deploy nem tag, e nunca comenta, fecha ou edita a issue #394 sem o OK do usuário (escreve em repositório público).
- Nada de segredo no diff; repositório público.
