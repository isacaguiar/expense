# Checklist do revisor

O `revisor` devolve PASS ou FAIL por item, com o comando executado e o resultado literal. "Parece certo" não é evidência.

A revisão acontece em **duas rodadas**: a do texto (itens 1 a 4 e 7, antes do PORTÃO 2) e a da página integrada (itens 5 e 6, mais a conferência de que a página repete os valores do `artigo.md` aprovado, antes do PORTÃO 3). Um item que depende da página não pode reprovar a primeira rodada por ela ainda não existir.

1. **Fatos do produto.** Limite de grupos grátis (`free_groups_limit`), planos (`plans`; Pro é "em breve"), nomes de telas e termos do app, fluxo do Pix (a transferência é entre os participantes, pelo banco de quem paga). Fonte: `site/src/config.php`, `site/public/manual.php` e o backend. Evidência: comando e resultado.
2. **Exemplos numéricos.** `php site/tools/conferir-rateio.php <pacote>/exemplo.json` sai 0 e as tabelas do `artigo.md` repetem os mesmos valores do JSON. Evidência: comando e resultado.
3. **Coerência com o produto.** O método do guia é o que o app calcula (rateio parcial, parcelas, saldo). O app liquida **par a par** (cada par de pessoas vira no máximo uma transferência, sem minimizar o total): se o `conferir-rateio.php` imprimir uma NOTA com outra lista, o texto precisa dizer que o acerto mostrado é simplificado e que o app pode listar mais transferências. Evidência: comando e resultado.
4. **Valor incremental.** O plano responde por escrito o que falta no site sem este guia e o texto não repete outro guia nem o manual. Evidência: comando e resultado.
5. **SEO e página.** Título e descrição próprios, canonical por `site_url`, uma `h1`, link de cadastro por `app_signup_url`, links internos sem 404, entrada no `sitemap.xml` quando já há guia publicado, nada de página privada do app indexável. `php site/tools/check-landing.php --page guias.php --page guia-<slug>.php`. Evidência: comando e resultado.
6. **Leitura no celular.** Tabelas legíveis em 320, 360 e 390 px (matriz de `site/tools/check-browser.mjs`). Evidência: comando e resultado.
7. **Promessas.** Sem garantia de resultado, sem afirmar o que o produto não faz, sem preço fora da config, sem o domínio errado `novemax.expense`. Evidência: comando e resultado.
