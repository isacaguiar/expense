# Editorial — guias do site público

Regras do time editorial do Expense (`editor-chefe`, `redator`, `revisor`) e do comando `/novo-artigo <slug>`. Decisão: `docs/sdd/decisions/ADR-014-agentes-editoriais.md`. Origem: item BL-062 (issue #394).

Objetivo de cada guia: atrair quem já procura resolver uma divisão de despesas e levá-lo ao exemplo e ao cadastro, sem prometer nada que o produto não faz.

## Ciclo e portões

Cada artigo é um ciclo e um PR próprios. Só o usuário aprova e faz o merge.

1. `editor-chefe` escreve o plano (`templates/plano-artigo.md`) em `docs/editorial/artigos/<AAAAMMDD>-<slug>/plano.md`.
2. **PORTÃO 1:** o usuário aprova o plano. Ajuste volta ao passo 1 e o portão se repete. Silêncio não é aprovação.
3. `redator` escreve `artigo.md` e `exemplo.json` dentro do plano aprovado.
4. `revisor` (agente diferente do redator) percorre os itens 1 a 4 e 7 de `checklist-revisao.md` e grava `revisao.md`. Qualquer FAIL volta ao redator.
5. **PORTÃO 2:** o usuário aprova o texto revisado.
6. Integração: página `site/public/guia-<slug>.php`, entrada em `site/src/guias.php` e a URL do guia no `sitemap.xml` (todo guia entra no sitemap); no primeiro guia, também "Guias" em `nav` e `footer_nav` e `guias.php` no sitemap. Rodam `conferir-rateio.php`, `check-editorial.php`, `check-landing.php` e o `pr-readiness-checker`. Uma **segunda revisão** do `revisor` confere a página (itens 5 e 6 e valores iguais ao `artigo.md` aprovado).
7. **PORTÃO 3:** o agente pede aprovação para commit, push e PR. Sem o OK, nada sai da máquina.
8. O usuário faz o merge. A limpeza está abaixo.

Cada portão aprovado é registrado em `aprovacoes.md` do pacote, com a data e a frase do usuário.

## Autoria

Os guias são assinados pela "Equipe Expense". Não citam IA e não atribuem revisão profissional a ninguém. Nada de nome de pessoa real nos exemplos: usar nomes fictícios.

## Exemplos numéricos

- Todo exemplo vem de um `exemplo.json` conferido por `php site/tools/conferir-rateio.php`.
- A divisão tem de ser exata em centavos (o app arredonda por pessoa; um guia não ensina arredondamento).
- Os saldos somam zero e as transferências quitam os saldos.
- Despesa de parte do grupo só entra no saldo de quem participou.
- Preço, limite de grupos grátis e planos vêm de `site/src/config.php`; o Pro é "em breve" e nunca aparece como contratável. O Pix sai do aplicativo do banco de quem paga; o Expense não move dinheiro.

## Pendências conhecidas

- A matriz de `site/tools/check-browser.mjs` (`PAGES_ALL`) só cobre home, Recursos, Preços e Ajuda. O item 6 do checklist (leitura no celular, 320 a 1440 px) precisa que o PR do **guia piloto** inclua `guias` e uma página de guia nela; até lá o item 6 não tem comando e o `revisor` deve marcá-lo FAIL com esse motivo, não inventar evidência.
- O conferidor garante os saldos e a quitação, não a lista de transferências do app (par a par); ver item 3 do checklist.

## Limpeza depois do merge

Só depois de o usuário avisar que mergeou:

1. `gh pr view <n> --repo isacaguiar/expense --json state` precisa dizer `MERGED`. Qualquer outro estado: parar.
2. `git checkout dev && git pull origin dev`.
3. `git branch -d conteudo/<AAAAMMDD>-<slug>` (nunca `-D`; se recusar, parar e avisar).
4. `git push origin --delete conteudo/<AAAAMMDD>-<slug>`, só dessa branch.
5. Mover o pacote para `docs/editorial/concluidos/<AAAAMM>/`.
