# Revisão — rodada 1 (texto), 2026-12-23

Revisor: agente `revisor`. Itens 1 a 4 e 7: PASS. Itens 5 e 6: N/A (a página ainda não existe; rodada 2, antes do PORTÃO 3).

| # | Item | Resultado | Evidência principal |
|---|---|---|---|
| 1 | Fatos do produto | PASS | Rótulos "Pagador" e "Quem participa desta despesa?" em `manual.php:155-156`; divisão igual `169-171`; rateio parcial `174-176`; resumo `188-189`; QR Code e "não recebe, não guarda e não repassa dinheiro" `141-142`, `198`. |
| 2 | Exemplos numéricos | PASS | `php site/tools/conferir-rateio.php <pacote>/exemplo.json` → `OK exemplo fecha`, exit 0, sem NOTA; tabelas do artigo iguais ao JSON; saldos +330, +10, −110, −230 somam zero. |
| 3 | Coerência com o produto | PASS | `CycleSummaryService.php` 323-355: liquidação par a par; 6 transferências (Opção A); frase de Ana e Diego conferida (200 − 60 = 140). |
| 4 | Valor incremental | PASS | Plano responde o que falta no site; sem R$ 900/600/300 nem nomes da home; corpo com 832 palavras (arquivo 864). |
| 5 | SEO e página | N/A | Rodada 2. |
| 6 | Leitura no celular | N/A | Rodada 2; exige `guias` e a página na matriz de `check-browser.mjs`. |
| 7 | Promessas | PASS | Sem domínio errado, preço, plano, IA, link de cadastro ou "compartilhe o resumo"; autoria Equipe Expense. |

Observação para o PORTÃO 2: o texto escreve "Pix Copia e Cola" (como a home); o manual escreve "copia-e-cola". Coerente com o site, não reprovado.

# Revisão — rodada 2 (página integrada), 2026-12-23

Revisor: agente `revisor`, sobre `site/public/guia-como-dividir-despesas-de-viagem-em-grupo.php`.

| # | Item | Resultado | Evidência principal |
|---|---|---|---|
| 5 | SEO e página | PASS | `php site/tools/check-landing.php --page guias.php --page guia-como-dividir-despesas-de-viagem-em-grupo.php` → `85/85 itens OK` (H1 único, descrição, canonical, links locais, medição do cadastro, sitemap); `php site/tools/check-editorial.php` → `tudo OK` (guia e `guias.php` no sitemap, "Guias" no menu). |
| 6 | Leitura no celular | PASS COM RESSALVA | `node site/tools/check-browser.mjs --pages guia --sizes 320,360,390 --only L,R` → `32/32`. Na matriz completa (320 a 1440 px) sobram falhas idênticas na página Ajuda, sem relação com o guia: contraste 3,12 do CTA do cabeçalho (C1/C2), logo a 768 px (L6) e CLS 0,446 a 320 px (W1). |
| — | Página igual ao `artigo.md` aprovado | PASS | Comparação palavra a palavra do `<article>`: valores, 4 tabelas, listas e frases idênticos. Divergência achada: a página dizia "Shared Expense" (`brand_name`) onde o texto aprovado diz "Expense"; a página foi alinhada ao texto aprovado (literal "Expense"). |
| — | `conferir-rateio.php` | PASS | `OK exemplo fecha`. |

Decisão pendente para o PORTÃO 3: o nome do produto no corpo é "Expense" (texto aprovado); o título da página, o cabeçalho e o CTA usam "Shared Expense" (`brand_name`).
