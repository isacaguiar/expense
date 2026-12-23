# Implementation — Evolução da landing page do Shared Expense

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261218

---

## 1. Desvios do fluxo padrão (se houver)

Nenhum até aqui. Esta seção só ganha texto se a execução se afastar de `04-implementation.md` §1.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-946 | Concluída | 20261222 | Claude Sonnet 5.5 | Só leitura, nenhum código alterado (sem pint, phpunit nem tsc aplicáveis). `git grep -nE "signup_click\|example_click\|example_view\|personal_spending_view\|feature_preview_select\|faq_open"` fora da pasta da feature: **0 ocorrências**. `git grep -nE "trackEvent\(\|gtag\('event'"` sem testes: 5 chamadores (`AcceptInvitePage.tsx:82`, `ExpenseForm.tsx:201`, `GroupForm.tsx:76`, `LoginPage.tsx:36`, `RegisterPage.tsx:182`) mais `pageView.ts:33` e `trackEvent.ts:48`. `git grep -niE "search console\|google-site-verification"` em `site`, `docs/analytics`, `docs/sdd` e `frontend/index.html`: 0. `git grep -niE "guia"` em `site/src` e `site/public/*.php`: só `manual.php:9`. `git grep new_user -- backend/app`: `GoogleAuthController.php:164`. Lidos `consent.js`, `consent.ts`, `pageView.ts`, `RouteTracker.tsx`, `trackEvent.ts`, `header.php`, `helpers.php`, `MySpending.analytics.test.tsx` e `docs/analytics/README.md`. | Mapa na §3. Sem acesso ao GA4 nem ao Search Console nesta sessão: **nenhum número de campo**. O plan §6.1 lista `signup_click` e outros cinco eventos na tabela da jornada; **nenhum existe hoje**, são da TASK-964. |
| TASK-947 | Concluída | 20261222 | Claude Sonnet 5.5 | Stack isolada na worktree: container `mysql-expense-landing` (porta 3309), backend na 8003 e Vite na 3003; `migrate:fresh --env=testing` só depois de conferir a porta 3309 (21 tabelas). Dados pela API real: 3 usuários e o grupo Casa; `POST /api/expenses` do Supermercado, R$ 300 pagos pela Ana com os 3 participantes: **201**; 4 gastos privados: **201**; `PUT /me/spending/classifications/1` (Alimentação): **200**; `GET /me/spending?month=2026-12`: total **270** (Alimentação 125, Transporte 60, Saúde 45, Lazer 40). Capturas por CDP (Chrome 159 headless, `Page.captureScreenshot`). Servido com `php -S 127.0.0.1:8090 -t site/public`: as 3 imagens respondem **200 `image/png`** com os bytes do disco. Sem código alterado (sem pint, phpunit nem tsc aplicáveis). | Imagens e dados na §4. Conferido nas imagens: total do grupo R$ 300,00, Ana R$ 200,00 a receber, Bruno R$ 100,00 a pagar; Supermercado de R$ 100,00 em Alimentação nas duas visões de Meus gastos; 270 = 125 + 60 + 45 + 40; sem dado real, e-mail nem QR Code. |
| TASK-948 | Concluída | 20261222 | Claude Sonnet 5.5 | Servido com `php -S 127.0.0.1:8090 -t site/public` e, para comparar, o `HEAD` exportado (`git archive`) em outra porta. Medido em Chrome 159 headless por CDP (`Emulation.setDeviceMetricsOverride`, `Runtime.evaluate`): 9 páginas que compartilham o cabeçalho a 320 px, home e Preços a 360, 390, 768 e 1440 px, menu aberto e sem JavaScript a 320 px, e uma varredura de 18 larguras entre 641 e 1600 px contra o `HEAD`. Resultado final: **0 falhas** nas 20 combinações (sem rolagem horizontal, "Entrar" → `/app/`, botão → `/app/cadastro`, rótulo "Criar conta grátis") e **nenhuma largura pior que o `HEAD`**. `php -l` nos 4 PHP alterados: sem erros; chaves do `style.css` balanceadas (197/197); `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §5. Rótulo: `nav.php` "Cadastre-se" → "Criar conta grátis"; "Criar minha conta grátis" → "Criar conta grátis" em `index.php` (chamada final), `recursos.php` e `config.php` (cartão Gratuito). Mantidos: "Entrar", o destino de todos os CTAs (`app_signup_url`, nenhum `href` mudou) e "Começar pelo Gratuito" no cartão Pro. Achado e corrigido: o rótulo mais longo piorava o cabeçalho entre 641 e 976 px, então `.site-header-inner` e `.main-nav ul` passaram de `gap: 2rem` para `clamp(1.25rem, 2.2vw, 2rem)`. |
| TASK-949 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public` e o `HEAD` exportado (`git archive -o`) em outra porta para comparar. `python -I -X utf8 check_home949.py 3` (verificador do HTML renderizado, fora do repositório): **16 de 16 verificações OK** na página nova e **6 de 16 reprovadas** contra o `HEAD` (saída 1), ou seja, o verificador distingue a página antiga da nova. Medição em Chrome 159 headless por CDP a 320, 360, 390, 768, 1024 e 1440 px e a 320 px sem JavaScript: sem rolagem horizontal em nenhuma. `php -l site/public/index.php`: sem erros; `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §6. H1 único "Divida as despesas. Controle seus gastos."; o texto logo abaixo explica que a parte de cada participante aparece automaticamente em Meus gastos, sem novo lançamento; "Ver como funciona" → `#como-funciona`; acesso a `#exemplo` mantido como link no bloco de condições; limite (`free_groups_limit`) lido da configuração, convite distinguido da criação e "sem cartão"; chamada final reescrita para os dois usos. Não tocados: o cartão `#exemplo` (TASK-950) e o título e a descrição de busca (TASK-959). |
| TASK-950 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public` e o `HEAD` exportado (`git archive -o`) em outra porta. `python -I -X utf8 check_home950.py` (HTML renderizado, fora do repositório, 31 verificações): **31 de 31 OK** na página nova e **12 de 19 reprovadas** contra o `HEAD` (saída 1); o verificador da TASK-949 continua **16 de 16**. Chrome 159 headless por CDP a 320, 360, 390, 768, 1024 e 1440 px e a 320 px sem JavaScript: sem rolagem horizontal, 0 valores fora do cartão, números tabulares em todos os `dd`; repeti a captura em tons de cinza (`filter: grayscale(1)`) a 320 e 1440 px. `php -l site/public/index.php`: sem erros; chaves do `style.css` balanceadas; `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §7. `#exemplo` agora é a compra de supermercado na visão da Ana: R$ 300 pagos, R$ 100 por participante, saldo de R$ 200 a receber e R$ 100 em Meus gastos, com o Pix explicado. A viagem de R$ 900 não foi apagada: virou o bloco `#viagem`, depois da demonstração e antes da chamada final, como semente do bloco de cenários da TASK-957. Defeito achado e corrigido durante a verificação: a 320 px o "R$" ficava sozinho no fim da linha, então todos os "R$ n" dos dois cartões passaram a usar espaço não separável. |
| TASK-951 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public` e o `HEAD` exportado (`git archive -o`) em outra porta. `python -I -X utf8 check_recursos951.py` (HTML renderizado de `/recursos.php` e destino `/#exemplo`, fora do repositório, 29 verificações): **29 de 29 OK** na página nova e **13 de 29 OK** contra o `HEAD` (16 reprovadas, saída 1); os verificadores das TASKs 949 e 950 seguem **OK**. Chrome 159 headless por CDP a 320, 360, 390, 768, 1024 e 1440 px e a 320 px sem JavaScript: sem rolagem horizontal, 0 cartões fora da tela, o link "Ver o exemplo" numa linha só em todas as larguras. `php -l site/public/recursos.php`: sem erros; chaves do `style.css` balanceadas (204 de 204); `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §8. `recursos.php` passa a seguir o fluxo: pagador, "Escolha quem divide cada despesa", cota de cada participante, saldos e acerto pelo banco, com a visão pessoal ligada ao exemplo da home por `/#exemplo`. Âncoras novas e estáveis: `#grupos`, `#divisao`, `#saldos-e-acerto`, `#meus-gastos`, `#contato-e-avisos`. Defeito achado e corrigido na verificação: o link "Ver o exemplo" quebrava no meio a 390 px, e agora tem `white-space: nowrap`. |
| TASK-952 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`) na 8091 e uma cópia do `site` com `free_groups_limit` trocado para 7 na 8092. `python -I -X utf8 check_precos952.py` (HTML renderizado de `/precos.php`, fora do repositório): **23 de 23 OK** na página nova (com comparação ao `HEAD`), **13 de 21 OK** contra o `HEAD` (8 reprovadas, saída 1) e **20 de 20 OK** na cópia com limite 7, em que a página, a meta description e a home passaram a dizer 7 e nenhum "3" sobrou; os verificadores das TASKs 949, 950 e 951 seguem **OK**. Chrome 159 headless por CDP a 320, 360, 390, 640, 641, 768, 1024 e 1440 px, a 320 px sem JavaScript e a 320 px em tons de cinza: sem rolagem horizontal; o novo bloco muda de 1 para 2 colunas em 641 px, junto com o `.plan-grid`. `php -l site/public/precos.php`: sem erros; chaves do `style.css` balanceadas (212 de 212); `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §9. Antes da comparação de planos há um bloco "Grupos no plano Gratuito" que separa **Grupos que você cria (Até 3)** de **Grupos em que você é convidado**; o número vem de `config.php` e é o do backend. `config.php` (planos e limite), os dados dos planos e as perguntas ficaram idênticos aos do `HEAD`. Custo registrado: o bloco empurra os planos para baixo (249 px no desktop, 490 px a 320 px). |
| TASK-953 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public` e o `HEAD` exportado (`git archive -o`) na 8091. `python -I -X utf8 check_manual953.py` (HTML renderizado de `/manual.php` e dos links legais, do rodapé e do menu em 9 páginas, fora do repositório): **37 de 37 OK** na página nova (com comparação ao `HEAD`) e **16 de 35 OK** contra o `HEAD` (19 reprovadas); teste de mutação: com o rótulo "Termos de Serviço" trocado por "Termos de uso" só na cópia do `HEAD`, o verificador reprova o link e o rodapé em todas as páginas (32 links legais conferidos); os verificadores das TASKs 949, 950, 951 e 952 seguem **OK**. Chrome 159 headless por CDP a 320, 360, 390, 640, 641, 768, 1024 e 1440 px e a 320 px sem JavaScript: sem rolagem horizontal; e navegação real por âncora (`/manual.php#…`) a 390 e 1440 px para os 5 destinos novos ou aproveitados: todos caem dentro da tela. `php -l site/public/manual.php`: sem erros; chaves do `style.css` balanceadas (222 de 222); `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §10. Índice e ids preservados; três destinos novos em "Entender a divisão" (`#rateio-parcial`, `#parcelas`, `#saldos`) e um em "Pagar e comprovar" (`#adiantar-parcela`); atalhos e Contato/Sugestões logo abaixo do índice; "pagadores" saiu do manual. `config.php`, `nav.php` e `footer.php` sem alteração. Achado fora do site: o rodapé do login do app React usa "Termos de uso" e "Política de privacidade" (não alterado). |
| TASK-954 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`, `ee31633a38`) na 8091 e uma cópia para mutação na 8092. `python -I -X utf8 check_home954.py` (HTML renderizado de `/` e das quatro páginas de destino dos links, fora do repositório): **42 de 42 OK** na página nova e **17 de 38 OK** contra o `HEAD` (21 reprovadas); seis mutações, uma por vez, na cópia (âncora quebrada do manual; CSS que não empilha no celular; cartão que repete um item do pilar; privacidade removida; promessa de orçamento; número de grupos escrito à mão): **todas detectadas**, e 42 de 42 de novo depois de restaurar. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29**, 952 **21 de 21**, 953 **35 de 35**. Chrome 159 headless por CDP a 320, 360, 390, 640, 641, 768, 959, 960, 961, 1024 e 1440 px, a 320 e 1440 px sem JavaScript e navegando por `/#meus-gastos` a 390 e 1440 px: sem rolagem horizontal, nenhum texto vazando do cartão, 1 coluna até 960 px e 2 de 961 px em diante, e o cartão do Meus gastos a 16 px do topo ao chegar pela âncora. `php -l site/public/index.php`: sem erros; chaves do `style.css` balanceadas (234 de 234); `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §11. A seção `#meus-gastos` virou o pilar `#meus-gastos` dentro da nova `#pilares`, ao lado do pilar do grupo; os seis cartões da lista principal viraram uma faixa de três (fixas/parceladas/à vista, histórico, Pix) que não repete os pilares. Quatro links válidos para Recursos e para o manual ("Ajuda"). `config.php`, `nav.php` e `footer.php` sem alteração. Custo de espaço assumido: +699 px a 320 px e +262 px a 1440 px nas duas seções. A posição final da faixa de recursos fica com a TASK-958. |
| TASK-955 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`, `8aa73744f1`) na 8091 e uma cópia para mutação na 8092. `python -I -X utf8 check_home955.py` (HTML renderizado de `/`, fora do repositório): **33 de 33 OK** na página nova e **14 de 33 OK** contra o `HEAD` (19 reprovadas); nove mutações, uma por vez, na cópia (id do percurso trocado; percurso individual que passa a exigir grupo; 4º passo; `<ol>` virando `<ul>`; CSS que não empilha; CSS que esconde o 2º percurso; percurso sem `tabindex`; número branco sobre `--green`; atributo `hidden`): **todas detectadas**, e 33 de 33 de novo depois de restaurar. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29**, 952 **21 de 21**, 953 **35 de 35**, 954 **42 de 42**. Chrome 159 headless por CDP a 320, 360, 390, 640, 641, 768, 959, 960, 961, 1024 e 1440 px e a 320 e 1440 px sem JavaScript: sem rolagem horizontal, os dois percursos com 3 passos visíveis em todas, 1 coluna até 960 px e 2 de 961 px em diante. **Teclado com eventos reais** (`Input.dispatchKeyEvent`) a 1440 e 390 px, com e sem JavaScript: Enter em "Ver como funciona", Tab, Tab, Enter no 2º atalho, Tab e Shift+Tab; resultado na §12. `php -l site/public/index.php`: sem erros; chaves do `style.css` balanceadas (238 de 238); `git diff --check`: limpo. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §12. `#como-funciona` virou "Comece do seu jeito", com dois percursos de 3 passos sempre visíveis (grupo e individual, este sem exigir grupo), atalhos para cada um e "Criar conta grátis". Saíram os estilos `.steps`/`.step*`, que só a home usava. `config.php`, `nav.php` e `footer.php` sem alteração. Custo de espaço assumido: +697 px a 320 px e +325 px a 1440 px na seção. |
| TASK-956 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`, `958b27eae1`) na 8091 e uma cópia para mutação na 8092. `python -I -X utf8 check_home956.py` (HTML renderizado de `/` e cabeçalhos e dimensões reais dos três PNG, fora do repositório): **42 de 42 OK** na página nova e **20 de 42 OK** contra o `HEAD` (22 reprovadas); catorze mutações, uma por vez, na cópia (largura declarada diferente do arquivo; `loading` deixando de ser `lazy`; valor errado no alt; legenda sem o aviso da Carla; soma da legenda que não fecha; link ampliado sem nova aba; âncora quebrada; figura com `hidden`; telas que não empilham no celular; `transition` na imagem; arquivo trocado; alt duplicado; espaço comum em "R$ "; alt começando por "Imagem de"): **todas detectadas**, e 42 de 42 de novo depois de restaurar. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29**, 952 **21 de 21**, 953 **35 de 35**, 954 **42 de 42**, 955 **33 de 33**. Chrome 159 headless por CDP a 320, 360, 390, 640, 641, 768, 960, 961, 1024, 1280 e 1440 px e a 320 e 1440 px sem JavaScript: sem rolagem horizontal, 1 coluna até 960 px e 2 de 961 px em diante, nenhuma imagem acima do tamanho natural; **carregamento tardio** (nenhum dos três PNG é pedido na carga a 390 e 1440 px, com viewport de 900 px; os três chegam ao rolar até a seção); **CLS = 0** rolando a página inteira a 390 e 1440 px; **teclado com eventos reais** (`Input.dispatchKeyEvent`) a 1440 e 390 px, com e sem JavaScript, inclusive Enter no link ampliado abrindo o PNG numa aba nova (§13). `php -l site/public/index.php`: sem erros; chaves do `style.css` balanceadas (246 de 246); `git diff --check`: limpo; varredura de credenciais no diff: vazia. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §13. A seção sem id virou `#demonstracao` ("Veja as telas do aplicativo"), com três figuras (grupo, Meus gastos por dia e por categoria), legenda, alt próprio, `width`/`height` do arquivo, `loading="lazy"`, atalhos por âncora e um link para a imagem ampliada em cada uma. Nenhum PNG alterado nesta task (são os da TASK-947). `header.php`, `config.php`, `nav.php` e `footer.php` sem alteração. Custo de espaço assumido: +1309 px a 320 px e +869 px a 1440 px na seção. |
| TASK-957 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`, `de48a71419`) na 8091 e uma cópia para mutação na 8092. `python -I -X utf8 check_home957.py` (HTML renderizado de `/`, CSS e fonte PHP, fora do repositório): **74 de 74 OK** na página nova e **16 de 74 OK** contra o `HEAD` (58 reprovados); trinta e cinco mutações, uma por vez, na cópia (entre elas: parcela, total e saldo com valor errado em cada exemplo; Carla trocada por Bruno no Pix; nome do exemplo original dentro do parcial; link para guia; âncora inexistente no manual; valor sem espaço não separável; rótulo sem "fictício"; promessa de divisão proporcional à renda; Pix sem "aplicativo do banco"; cartões fora de ordem; "Viagens" como H2; `dt` vazio; link em outra aba; CSS sem as 3 colunas, sem empilhar até 960 px, sem a linha inteira de "Viagens", com cor solta, com contraste baixo, com `transition`, sem `text-wrap: balance`; seção renomeada ou movida para antes da demonstração; imagem no cartão; marcação vazando para Preços; comentário PHP sem a nota dos guias): **todas detectadas**, e 74 de 74 de novo depois de restaurar. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29**, 952 **21 de 21**, 953 **35 de 35**, 954 **42 de 42**, 955 **33 de 33**, 956 **42 de 42**. Chrome 159 headless por CDP a 320, 360, 390, 640, 641, 768, 960, 961, 1024, 1280 e 1440 px e a 320 e 1440 px sem JavaScript: sem rolagem horizontal nem rolagem interna dos cartões, 1 coluna até 960 px e 3 de 961 px em diante (viagens em 2), todo valor em uma linha só; **teclado com eventos reais** (`Input.dispatchKeyEvent`) a 1440 e 390 px, com e sem JavaScript, inclusive Enter no link do rateio parcial indo para `manual.php#rateio-parcial` na mesma aba (§14). `php -l site/public/index.php`: sem erros; chaves do `style.css` balanceadas (263 de 263); `git diff --check`: limpo; varredura de credenciais no diff: vazia. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §14. O bloco `#viagem` virou `#cenarios` ("Casais, casas, viagens e uso individual"), com três cartões (casais, casa ou república, uso individual) e, dentro dele, `#viagem` com dois exemplos separados: a viagem original de R$ 900 (R$ 300 por pessoa, Carla transfere R$ 300 para Ana via Pix pelo aplicativo do banco) e um passeio de barco em que só três de quatro dividem R$ 240. Quatro links, todos para âncoras do manual; nenhum guia (nenhum foi publicado). `header.php`, `config.php`, `nav.php`, `footer.php` e os PNG sem alteração. **Custo de espaço alto, a decidir:** +2730 px a 320 px, +2338 a 390, +1988 a 768 e +775 a 1440 na seção (a página cresce 29,5%, 28,2%, 28,0% e 15,2%). |
| TASK-958 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`, `d40feb687a`) na 8091, a home de antes da feature (`59f7e862df`) na 8093 e uma cópia para mutação na 8092. `python -I -X utf8 check_home958.py` (HTML renderizado de `/`, CSS e fonte PHP, fora do repositório): **81 de 81 OK** na página nova e **19 de 81 OK** contra o `HEAD` (62 reprovados, sem quebrar); cinquenta e seis mutações, uma por vez, na cópia (entre elas: uma pergunta a menos, a mais, repetida ou sem interrogação; resposta aberta de início; `tabindex`, `script` ou H3 dentro da seção; limite escrito à mão e limite da abertura diferente do da configuração; valores errados na divisão, no pagamento e nas parcelas; exemplo sem o rótulo de fictício; promessa de Pix feito pelo aplicativo e promessa de metas de orçamento; aviso da chave Pix removido; aviso de contar em dobro removido; âncora inexistente no manual; link da política sem o rótulo da configuração ou removido; `R$` sem espaço não separável; seções fora de ordem e fundos iguais seguidos; recursos de volta ao meio; marcação vazando para Preços; CSS com alvo de toque pequeno, sem foco visível, sem `[open]` visível, com transição fora de `prefers-reduced-motion`, com cor solta, sem empilhar até 960 px, sem `text-wrap: balance`, com chave sobrando e com o estilo do manual alterado): **todas detectadas**, e 81 de 81 de novo depois de restaurar. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29** (contra o `recursos.php` anterior à feature), 952 **22 de 22**, 953 **37 de 37**, 954 **42 de 42**, 955 **33 de 33**, 956 **42 de 42**, 957 **74 de 74**; nos de 954 a 957 só mudou a ordem esperada das seções (a faixa de recursos mudou de lugar, de propósito) e, no de 957, o fim do trecho de CSS que ele examina (§15). Chrome 159 headless por CDP a 320, 360, 390, 414, 600, 768, 900, 960, 961, 1100 e 1440 px, com as dez respostas abertas a 320, 390, 768 e 1440 px, a 320 e 1440 px sem JavaScript e chegando por âncora (`/#privacidade`, `/#duvidas`, `/#faq-gratuidade`, `/#beneficios`, `/#recursos`) a 390 e 1440 px: sem rolagem horizontal em nenhum caso, 1 coluna até 960 px e 2 de 961 px em diante, nenhum título de pergunta sobre a seta; **teclado com eventos reais** (`Input.dispatchKeyEvent`) a 1440 e 390 px, com e sem JavaScript: Tab, Enter, Espaço e Shift+Tab (§15). `php -l site/public/index.php`: sem erros; chaves do `style.css` balanceadas (295 de 295); `git diff --check`: limpo; varredura de credenciais no diff: vazia. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §15. `#beneficios` ("Mais recursos para o dia a dia") saiu do meio da página e passou para depois dos cenários; depois dela vêm `#privacidade` ("Privacidade: quem vê o quê": dois cartões, nota sobre a medição de uso e link à Política de Privacidade com o rótulo do `footer_nav`) e `#duvidas` ("Perguntas frequentes": dez `<details>` nativos, todos fechados, nos assuntos do Specify §2.3). O fundo de `#pilares` deixou de ser `section-soft` para os fundos continuarem alternando. O limite de grupos grátis vem de `config.php`. Defeitos achados e corrigidos: o link "Ler a Política de Privacidade" reprovou no verificador da TASK-953 (o rótulo precisa ser o da configuração) e o título de privacidade deixava "quê" sozinho numa linha a 390 px. **Interpretação a confirmar:** "lançamento duplicado" virou "preciso lançar a mesma compra no grupo e no Meus gastos?". `header.php`, `config.php`, `nav.php`, `footer.php`, as outras páginas e os PNG sem alteração. **Custo de espaço, a decidir:** +2771 px a 320 px, +2457 a 390, +1934 a 768 e +1683 a 1440 (a página cresce 23,1%, 23,1%, 21,3% e 28,6%); a feature inteira deixa a home em 2,6 a 2,7 vezes a de antes (+162% a +167%). |
| TASK-959 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`, `f2f4e2f4ca`) na 8091 e uma cópia da árvore com `brand_name` e `site_url` trocados na 8092. `python -I -X utf8 check_home959.py` (HTML renderizado de `/`, das 8 páginas internas, do sitemap e do robots, mais a árvore `site/` e a fonte PHP, fora do repositório): **39 de 39 OK** na árvore nova e **26 de 39 OK** contra o `HEAD` (13 reprovados, sem quebrar); quarenta e uma mutações, uma por vez, em cópia isolada (título antigo, marca escrita à mão, título sem marca, longo, com travessão ou com número; descrição curta, longa, sem Pix, sem Meus gastos, sem "sem grupo", com gratuidade, com o app movendo o dinheiro, com metas de orçamento, com recurso que a página não tem, sem ponto, com espaço duplo, com valor em reais, a antiga restaurada; `$pagePath` mudado ou removido; `og:title`, `twitter:description`, canonical, `og:site_name` e `og:url` fora da regra; `noindex`; imagem social trocada; `lang` em inglês; segundo `<title>`; título e descrição de outras páginas alterados; descrição padrão da configuração, sitemap e robots alterados; H1 e hero alterados; descrição repetida em Contato; arquivo novo em `site/`; comentário removido; alteração fora do trecho): **todas detectadas**, e 39 de 39 de novo depois de restaurar. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29**, 952 **22 de 22**, 953 **37 de 37**, 954 **42 de 42**, 955 **33 de 33**, 956 **42 de 42**, 957 **74 de 74**, 958 **81 de 81**. Navegador interno em `http://127.0.0.1:8090/`: `document.title`, descrição, `og:*`, `twitter:*` e canonical lidos do DOM; títulos e canonical de Recursos, Preços e Manual lidos por `fetch`; largura do título e da descrição medida no canvas (§16). `php -l site/public/index.php`: sem erros; `git diff --check`: limpo; varredura de credenciais no diff: vazia. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §16. Só `site/public/index.php` mudou em `site/` (`header.php` já deriva `<title>`, `og:title`, `twitter:title` e as três descrições de `$pageTitle` e `$pageDescription`, e a canonical vem de `site_url` + `$pagePath`). Título: **"Dividir despesas e controlar gastos | Shared Expense"** (52 caracteres; a marca vem de `$config['brand_name']`). Descrição (143 caracteres): **"Divida despesas entre quem participa, veja o saldo e acerte via Pix pelo banco. Sua parte entra sozinha no Meus gastos, que funciona sem grupo."** A primeira versão tinha 152 caracteres e 975 px (14 px, Arial) e foi encurtada para 910 px, perto da regra prática de 920 px. **Perda a decidir:** a descrição antiga citava "viagens, da casa ou da república"; a nova não cabe com isso, e esses usos seguem na página (cenários). `config.php`, `header.php`, as 8 páginas internas, o sitemap, o robots e a imagem social (TASK-960) sem alteração. |
| TASK-960 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive -o`, `53a4703c23`) na 8091 e uma cópia da árvore com `brand_name` e `site_url` trocados na 8092. Imagem gerada de `site/tools/og-home.html` por Chrome 159 headless via CDP (`render_og960.mjs`, fora do repositório: viewport 1200 × 630, escala 1, `Page.captureScreenshot`); três renderizações seguidas deram **o mesmo PNG, byte a byte** (sha256 `a114009cf254`). `python -I -X utf8 check_home960.py --render` (HTML renderizado de `/` e das 8 páginas internas, o PNG servido por HTTP, o PNG regenerado a partir da fonte, a árvore `site/` e a fonte PHP, fora do repositório): **44 de 44 OK** na árvore nova e **17 de 44 OK** contra o `HEAD` (27 reprovados, sem quebrar); quarenta e duas mutações, uma por vez, em cópia isolada (home voltando a `app-home.png`; largura e altura declaradas erradas; alt vazio, com valor diferente da imagem, com Pix, começando por "Imagem de", com mais de 420 caracteres, sem Meus gastos e com a marca escrita à mão; `og:image` relativa ou com query string; `twitter:image` e `twitter:image:alt` diferentes de `og:image` e de `og:image:alt`; padrão das outras páginas alterado (arquivo, largura, descrição, `twitter:image:alt`, `og:image:type`); `twitter:card` e `og:type` trocados; PNG trocado pela captura do app, truncado, com um byte alterado, apagado ou com 400 KB de lixo; fonte da imagem com R$ 350, com Pix, com texto cinza claro, com margem de 20 px, com texto de 16 px, sem o selo de exemplo fictício e sem as instruções; `$socialImage` removido; Preços com imagem própria; sitemap, corpo da home, arquivo novo em `assets/` e `index.php` fora do bloco alterados): **todas detectadas**, e 44 de 44 de novo depois de restaurar. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29**, 952 **22 de 22**, 953 **37 de 37**, 954 **42 de 42**, 955 **33 de 33**, 957 **74 de 74**, 958 **81 de 81**; 956 **41 de 42** (o item reprovado, "header.php sem alteração", compara com o `HEAD` e a alteração do `header.php` é desta task; os demais 41, inclusive o das dimensões de `app-home.png`, passam) e 959 **34 de 39** (os 5 reprovados comparam com o commit anterior ou fixam a imagem antiga, ver §17). Navegador interno em `http://127.0.0.1:8090/`: tags lidas do DOM; o PNG foi decodificado em canvas (1200 × 630, menor alfa 255, cores amostradas iguais às da paleta). `php -l` em `index.php` e `header.php`: sem erros; `git diff --check`: limpo; varredura de credenciais no diff: vazia. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §17. **`site/public/assets/og-home.png`**, nova, 1200 × 630, PNG RGB de 8 bits sem alfa, 81.036 bytes: marca, o lema da home e o exemplo `#exemplo` (Ana pagou o supermercado, R$ 300, dividido igualmente entre Ana, Bruno e Carla, R$ 100 por participante, a parte da Ana entra sozinha em Meus gastos), com o selo "Exemplo fictício", sem Pix, QR Code nem dado real. **`site/tools/og-home.html`**, nova, é a fonte da imagem (fora da raiz pública, que é o que o deploy FTP publica): a imagem é gerada dela, com as instruções no cabeçalho. `header.php` ganhou uma variável opcional `$socialImage` (arquivo, largura, altura, alt): sem ela, as 8 páginas internas saem **byte a byte iguais** ao `HEAD` (captura do app, 1349 × 592, descrição original); com ela, a home emite `og:image`, `og:image:width`, `og:image:height`, `og:image:alt`, `twitter:image` e a única tag nova, `twitter:image:alt`. `index.php` declara `$socialImage`. `config.php`, sitemap, robots, título e descrição (TASK-959) e o corpo da home sem alteração. **Não verificado:** a prévia em plataformas reais (Facebook, LinkedIn, X, WhatsApp), porque a URL de produção da imagem só existe depois do deploy. |
| TASK-961 | Concluída | 20261222 | Claude Sonnet 5.5 | `php -S 127.0.0.1:8090 -t site/public`, o `HEAD` exportado (`git archive`, `e4e96e6696`) na 8091 e três cópias da árvore na 8092, 8097 e 8098: marca e `site_url` trocadas (`Marca Teste`, `teste.exemplo.org`), marca com aspas, `&`, `<b>`, `</script><script>window.pwn=1</script>` e barra invertida, e marca com o byte `\xff` (UTF-8 inválido). `python -I -X utf8 check_home961.py` (HTML renderizado da home e das 8 páginas internas, o código-fonte, e `json_ld()` chamado direto pelo `php` CLI com texto perigoso; fora do repositório): **46 de 46 OK** na árvore nova e **14 de 46 OK** contra o `HEAD` (32 reprovados, sem quebrar). Cinquenta e quatro mutações, uma por vez, em cópia isolada (nó `WebSite` ou `WebApplication` trocado de tipo; `@id` repetido, relativo ou com a URL de produção escrita à mão; `url` relativa ou apontando para `/app/`; marca escrita à mão ou diferente; idioma `pt` ou `en`; categoria trocada ou removida; descrição vinda da configuração; recurso inventado, de transferência, repetido, com ponto final ou fora da lista; `aggregateRating`, `review`, `FAQPage`, `offers` e `publisher` acrescentados; `@context` com `http`; `about` apontando para `@id` inexistente; `operatingSystem` removido ou dizendo Android e iOS; cada uma das sete flags do `json_encode` tirada; JSON passando por `e()`; exceção sem `catch`; falha sem `error_log` ou com o valor no registro; `type` diferente; bloco duplicado, no `<body>`, em todas as páginas ou em Preços; URL da home escrita à mão; corpo da home, `<head>` e `assets/` alterados): **todas detectadas**, cada uma por 1 a 33 itens, e a base com 46 de 46. Dois controles positivos (mudanças válidas: título de item e descrição de busca com `&`, `'`, `<`, `>` e aspas): o JSON-LD e a `meta` os escapam e só reprovam os 2 itens que comparam com o commit anterior, como deve ser. Regressão: verificadores das TASKs 949 e 950 **OK**, 951 **29 de 29**, 952 **22 de 22**, 953 **37 de 37**, 954 **42 de 42**, 955 **33 de 33**, 957 **74 de 74**, 958 **81 de 81**; 956 **41 de 42** ("header.php sem alteração", que compara com o `HEAD`), 959 **34 de 39** (os mesmos 5 itens que já reprovaram na TASK-960, todos de comparação com o commit anterior à 959) e 960 **41 de 44** (3 itens que comparam com o commit anterior à 960; ver §18). Navegador interno: o bloco lido do DOM da home (1 bloco, no `<head>`, 2 nós, 11 recursos, todos no texto da página) e da cópia com marca perigosa (nome decodificado igual ao texto hostil, `window.pwn` indefinido). Vocabulário conferido em `schema.org` (V30.1) no Chrome, só leitura. `php -l` nos 3 arquivos: sem erros; `git diff --check`: limpo; varredura de credenciais no diff: vazia. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §18. **`site/src/helpers.php`**: `json_ld(array $data): string`, que serializa com `json_encode` (`JSON_THROW_ON_ERROR`, `JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS`, `JSON_HEX_QUOT`, `JSON_UNESCAPED_UNICODE`, `JSON_UNESCAPED_SLASHES`, `JSON_PRETTY_PRINT`) e, se a serialização falhar, devolve `''` e registra o motivo em `error_log` (a página sai sem o bloco, sem erro 500). **`site/src/templates/header.php`**: variável opcional `$structuredData`; imprime o bloco no `<head>` só se a página a declarou (as outras páginas saem **byte a byte iguais**). **`site/public/index.php`**: `$structuredData` com um `WebSite` e um `WebApplication` (`@id` `…/#website` e `…/#webapp`, `inLanguage` `pt-BR`, categoria `FinanceApplication`, 11 recursos tirados dos títulos que a própria página mostra). Sem `offers`, avaliações, `FAQPage`, `Organization`, `publisher` nem `screenshot`. `config.php`, sitemap, robots, título, descrição, imagem social e o corpo da home sem alteração. **Não verificado:** o Rich Results Test e o Schema Markup Validator do Google (a URL de produção só existe depois do deploy) e como cada buscador usa o bloco. |
| TASK-962 | Concluída | 20261222 | Claude Sonnet 5.5 | O verificador sobe o site com o comando do próprio README (`php -S 127.0.0.1:<porta> -t site/public`, na raiz de uma cópia da árvore) e roda o comando de regeneração da imagem social que o README traz, numa cópia em caminho com espaço e sem o PNG. `python -I -X utf8 check_readme962.py` (fora do repositório; 37 itens: o README traz o que a task exige, e cada caminho, `#id`, `faq-*`, chave do config, variável, função e metatag que ele cita existe e se comporta como o texto diz, contra o código-fonte e as 9 páginas renderizadas): **37 de 37 OK** na árvore nova; no `HEAD` (sem README) falha já no primeiro item (**0 de 1**). As páginas renderizadas são idênticas às do `HEAD` (o README não mexe no site). O comando de regeneração gerou um PNG de 1200 × 630 **idêntico byte a byte** ao `og-home.png` publicado (sha256 `a114009c…`, 81.036 bytes), com o Chrome 159.0.8154.110 no Windows. Cento e oito execuções em cópia isolada, quatro em paralelo (`mutate962.py`): **64 mutações do texto do README** (seção, linha de tabela ou item do checklist removido; `#id`, caminho, arquivo, chave do config, variável, função ou metatag inexistente; dimensões, destino do deploy, branch e frase do navegador alterados; o comando de regeneração alterado de sete formas; tabela com célula a menos; cerca de código sem fechamento; `TASK-nnn`, caminho de `docs/feature`, decimal com ponto, ID do Analytics e palavra de credencial no texto; tab e espaço no fim da linha; arquivo apagado), **35 mutações do código que o README descreve** (id de pergunta, variável e chave do config renomeadas; `og-home.html` e `og-home.png` apagados; fonte da imagem alterada sem regenerar o PNG; workflow disparando na `dev` ou publicando `site/tools`; página nova sem README nem sitemap; `asset()` versionando; flag do `json_ld()` tirada; `offers` no JSON-LD; descrição com mais de 160 caracteres; `<details>` aberto; "Guias" no menu sem destino; âncora quebrada; segundo `h1`; `$socialImage` em Preços; sitemap e robots alterados; `analytics_id()` devolvendo sempre o ID; `$nbsp` desligado; cópia do README em `site/public`; `featureList` estática; Pro sem o selo; regra do `src/legal/README.md` removida) e **9 controles positivos** (mudanças válidas no README e no código, que têm de passar): **108 de 108 como esperado**. Cada uma das 99 mutações foi detectada **no item previsto** (por 1 a 12 itens; 70 delas por um único item); os 9 controles passaram sem nenhuma falha. Uma das mutações (tirar o `%20` do comando) **sobreviveu** e provou que uma frase do meu README era falsa; corrigi o texto e a reclassifiquei como controle positivo (ver §19). Regressão: nenhum arquivo do site mudou (`git status`: só `site/README.md` e esta documentação), e as 9 páginas renderizadas são byte a byte as do `HEAD`; por isso não reexecutei os verificadores das TASKs 949 a 961. `git diff --check` e varredura de credenciais no que entra no commit: feitos no commit (limpos). Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §19. **`site/README.md`** (novo, 173 linhas, fora de `site/public`, então não vai ao ar: o `deploy-site.yml` publica só `site/public/` e `site/src/`, e o servidor responde 404 a `/README.md`): como ver e publicar o site; mapa dos arquivos; "uma fonte só" (cada dado e quem o lê); **critério editorial** em seis perguntas, na ordem, para decidir entre Hero, demonstração, FAQ, Recursos, Ajuda, Preços e texto legal; o que a página não promete; "mudou isto, revise aquilo" (exemplo, descrição, títulos dos recursos, capturas, ids, política de privacidade, página nova); checklist de telas, links, limites, FAQ, metadados e layout; como regenerar a imagem social (com a regra "mudou o `#exemplo`, regenere a imagem e reescreva o `alt`"); dados estruturados. **Não verificado:** como o GitHub desenha o arquivo (não há renderizador de Markdown local e nada foi empurrado; o verificador só confere larguras de tabela, cercas e links); o comando de regeneração em macOS e Linux (só testei Windows com Chrome); as afirmações editoriais do checklist (dados 100% fictícios nas capturas, descrição só com o que o texto visível diz, nada a menos de 50 px das bordas da imagem), que são regras para quem edita, não fatos que um verificador confira. |
| TASK-963 | Concluída | 20261222 | Claude Sonnet 5.5 | Seis eventos no `consent.js` (`signup_click`, `example_click`, `example_view`, `personal_spending_view`, `feature_preview_select`, `faq_open`), numa lista fechada `MEASURED` (nome, parâmetro e valores aceitos), marcados no HTML com `data-track`, `data-track-value` e `data-track-view`. **Teste isolado sem tráfego externo:** o Chrome resolve `expense.novemax.com.br` para `127.0.0.1` e todo outro nome para `NOTFOUND` (`--host-resolver-rules`), então o `analytics_id()` do `helpers.php` entrega o ID real pelo caminho de produção, o `gtag.js` é pedido e não chega, e um espião em `dataLayer.push` registra o que o `gtag` receberia. `node events963.mjs` (fora do repositório; Chrome por CDP, 20 cenários, 36 itens): **36/36** (72 eventos vistos, todos com os parâmetros e valores enumerados), incluindo: sem ID, antes do aceite, após recusa e após revogação (inclusive revogação em outra aba): nenhum evento e nenhuma requisição externa; aceite na home: `consent default`, `update granted`, `js` e `config` com o ID, e uma única tentativa de carregar o `gtag.js`; cada uma das 5 posições de cadastro da home, as 3 telas e as 10 perguntas medem o valor certo, uma vez; as 9 páginas medem o CTA do menu; novo aceite não duplica ouvinte nem reenvia clique; cada título conta uma vez por carga; `page_view` (a sequência do `gtag`), o cookie e a requisição externa idênticos ao `HEAD`. `python -I -X utf8 check_static963.py` (12 itens): **12/12**. `node --check consent.js` e `php -l` nos 4 PHP alterados: sem erro. Bateria de mutações: **50 execuções, 50 como esperado** (45 mutantes detectados nos itens previstos; 5 controles passaram, 4 deles mutantes equivalentes que sobrevivem de propósito). **Não verificado:** o `gtag.js` real, o `page_view` real e a chegada dos eventos ao GA4 (DebugView); se o `signup_click`, que sai da página, chega ao GA4; as dimensões personalizadas dos quatro parâmetros (não registradas); Firefox, Safari e telas estreitas. |
| TASK-964 | Concluída | 20261222 | Claude Sonnet 5.5 | O aviso de cookies é `position: fixed` e não ocupava lugar na página. Agora o `consent.js` publica a altura dele em `--consent-space` (no `<html>`) enquanto ele está visível e retira a propriedade ao ocultá-lo; o `style.css` a usa em `body { padding-bottom }` e `html { scroll-padding-bottom }`, os dois com fallback `0px`. A altura é remedida ao abrir, ao fechar e ao redimensionar (`ResizeObserver`; sem ele, o evento `resize`), e reabrir pelo botão do rodapé rola o botão para cima do aviso. **Antes do conserto:** `node consent964.mjs` (fora do repositório; Chrome por CDP; 704 itens: 9 páginas × 5 larguras, Tab e Shift+Tab, âncoras, CTAs, ciclo fechar e reabrir, redimensionar, sem JavaScript) no `HEAD` exportado deu **497/704**; as 207 reprovações estão só nos itens do defeito (fim da página sob o aviso em 45 de 45 combinações; Tab e Shift+Tab deixando controle sob o aviso em 20 de 20; CTAs alinhados ao fim sob o aviso; botão de preferências sob o aviso ao reabrir; âncora para o fim da página em 9 de 18). **Depois:** **704/704**; com o aviso fechado o layout é idêntico ao do `HEAD` nas 45 combinações (e nas 4 sem JavaScript); teclado, fechar e reabrir: 15/15. `check_static964.py`: **17/17**. Mutações: 26 execuções, **26 como esperado** (23 detectadas; 3 controles que sobrevivem: sem mutação nos dois modos e `offsetHeight`, equivalente). Regressão da 963: `events963.mjs` **36/36**. `check_readme962.py`: **36/36**. `node --check consent.js`: sem erro. **Não verificado:** Firefox, Safari, toque e barra dinâmica do iOS, impressão com o aviso aberto; ao fechar o aviso pelo teclado o foco cai no `body`. |
| TASK-965 | Concluída | 20261222 | Claude Sonnet 5.5 | `php site/tools/check-landing.php` (novo, fora de `site/public/`, não vai ao ar): renderiza cada página em um processo PHP próprio, sem servidor, e confere o HTML pelo `DOMDocument`. Nas páginas reais (home, Recursos, Preços e Ajuda, mais Contato como página de controle): **158 de 158 itens OK, saída 0, 1,7 s**. Antes disso, a primeira rodada deu 154 de 158: três falsos L1 (defeito meu: `strtok` transformava `#exemplo` em `exemplo`), o `README.md` ainda sem o comando (esperado) e **uma falha real, a descrição de Recursos com 177 caracteres, contra os 160 do README**. `python -I -X utf8 mutate965.py` (fora do repositório, em cópia isolada com um mini-repositório ao lado): **113 mutações e 9 controles, 122 de 122 como esperado**. Cada mutação foi reprovada no item previsto, com saída 1 (aviso e erro de sintaxe do PHP, `lang`, título, `h1`, descrição, canonical, imagem social, ids, âncoras, links, imagens, JSON-LD, medição, menu, aviso de cookies, vazamento da home, limite de grupos, exemplos, FAQ, sitemap e README), três chamadas erradas deram saída 2 e a página inexistente deu R0. Os nove controles (comentário novo, texto livre, CSS, limite de grupos de 3 para 4, marca trocada, README com texto novo, só a home, só o manual) deram saída 0. A receita do README rodada ao pé da letra (`cp -r`, `sed`, `--root`): `FALHA manual.php H1`, saída 1. `php -l` em `check-landing.php` e `recursos.php`: sem erros; `node --check consent.js`: sem erro; `git diff --check`: limpo; varredura de credenciais no diff: só a variável `$token`. Nenhum teste automatizado se aplica (o site não tem suíte; sem pint, phpunit nem tsc). | Mudanças e medições na §22. Mudou uma linha de página: a meta description de Recursos, de 177 para 157 caracteres (tirei "de contas" e troquei "cobrança via Pix" por "acerto via Pix", que a página diz num título; "cobrança" não aparece no texto visível). **Decisão dele:** manter ou reescrever essa descrição. Fora do escopo das quatro páginas, a verificação reprova o título de Privacidade e o de Termos ("Controle de Despesas Compartilhadas", não a marca). **Não verificado:** o app em `/app/`, o navegador, o GA4 e as plataformas de compartilhamento. |
| TASK-966 | Concluída | 20261223 | Claude Sonnet 5.5 e 5.6 | `php -S` na 8096 (tip `e78fd987d5`) e na 8098 (base `59f7e862df`, exportada com `git archive`); Chrome 159 headless por CDP, sem acesso a host externo. `node matrix966.mjs` (fora do repo; 11 grupos, 4 páginas × 5 larguras = 20 combinações, aviso aberto e fechado, com e sem JavaScript): **1061 de 1131**; as 70 reprovações são de 7 verificações, todas já presentes na base (botão verde 3,12:1, `.accent` 2,97:1, texto do hero sobre o degradê, transições de `.feature-card`/`.icon-box` fora de `prefers-reduced-motion`, CLS do menu na carga no celular, logo da Novemax achatada a 768 px, anel de foco 2,86:1 no bloco escuro). Regressão: `consent964.mjs` 723/723, `events963.mjs` 36/36, `php site/tools/check-landing.php` 158/158. `mutate966.py` (46 mutações e 3 controles): 49/49. `php -l` nos 9 PHP alterados, `node --check` em `consent.js` e `nav.js`, `git diff --check 59f7e862df HEAD`: sem erro. Nenhum arquivo de `site/` mudou. | Resultado na §23. Em aberto, gate humano: contraste da marca; backlog dos defeitos anteriores à feature; home com +23,0% de peso e 2,6 a 2,7 vezes mais alta; botões do hero sob o aviso a 320 × 568; versionar a matriz. Limites: só Chrome headless no Windows, sem dado de campo, `/app/` não é servido pelo `php -S`, sem leitor de tela. |
| TASK-1025 | Concluída | 20261223 | Claude Sonnet 5.6 | `node site/tools/check-browser.mjs --base http://127.0.0.1:8096` (versão final, matriz completa): **1062 de 1131**, só o `W1` difere item a item da §23. `mutate966.py` apontado para o arquivo do repositório: **49/49**. Recusas (endereço externo, sem servidor, filtro vazio, grupo desconhecido, Chrome inexistente): saída 2. Perfis temporários sobrando: 0. `node --check`, `git diff --check`, `php site/tools/check-landing.php` 158/158: sem erro. | Resultado na §24. Issues BL-212, BL-213 e BL-214 criadas (#551 a #553). Dois defeitos meus corrigidos: limpeza de perfis no Windows e `B5` medindo durante a animação. |

## 3. Mapa da jornada mensurável (TASK-946)

Base para a TASK-964 e para o indicador do plan §6.1. Registra o que o código **já mede**, o que o plan **propõe medir** e o que **não dá para saber**. Referências de linha de 22/12/2026, na `origin/dev` `59f7e862df`. Fonte de verdade do que existe: o código; o `docs/analytics/README.md` descreve, mas o registro de execução do GA4 (§7 dele) está vazio.

### 3.1 Como a medição chega ao GA4 (existente)

| Peça | Onde | O que faz |
|---|---|---|
| Propriedade e origem | `docs/analytics/README.md` §1 | Uma propriedade GA4 para o site (raiz do domínio) e para o app (`/app`), mesma origem: o cookie `scd_consent` e os `_ga*` valem para os dois. |
| Estado padrão do site | `site/src/templates/header.php:50-54` | Consent Mode v2 nasce **negado**; `window.SCD_GA_ID` sai por `json_encode` (`header.php:56`). |
| ID só em produção | `site/src/helpers.php:23-35` (`analytics_id`) | Fora do host de `site_url` (e do `www.`) o ID é `null`: localhost não mede nada. |
| Carga do gtag no site | `site/public/assets/consent.js:49-67`, `95-118` | Só carrega depois de "aceitar" (`scd_consent=granted`); `gtag('config', id)` em `consent.js:66` dispara o `page_view` **automático**, com a query (UTM) no `page_location`. |
| Cookie compartilhado | `consent.js:37` e `frontend/src/analytics/consent.ts:23,53-55` | O app lê o mesmo `scd_consent`; quem aceitou no site já chega ao app aceito. |
| `page_view` do app | `frontend/src/analytics/RouteTracker.tsx:21-29` → `pageView.ts:26-37` | Um por rota, com caminho sanitizado (`/app` + `sanitizePath`); `config` com `send_page_view: false` (`consent.ts:85`). |
| Eventos de ação do app | `frontend/src/analytics/trackEvent.ts:12-16,35-53` | Lista **fechada**: `sign_up{method}`, `group_created`, `expense_created`. Só envia com gtag carregado e consentimento atual `granted` (`consent.ts:95-97`); **não enfileira**. |

### 3.2 Etapa a etapa: o que existe, o que é proposto, o que falta

| Etapa | Sinal que **existe** | O que prova e o que não prova | Proposto (task) / lacuna |
|---|---|---|---|
| **Entrada** (home e páginas públicas) | `page_view` automático do site (`consent.js:66`). A home é `pagePath = '/'` (`site/public/index.php:10`). | Prova uma visita **consentida**. Não prova visitas de quem recusou ou ainda não decidiu. | Consultas orgânicas dependem do **Search Console**: nenhuma referência no repositório (sem verificação de propriedade em `site/`, nem menção em `docs/analytics` ou `docs/sdd`), então **não afirmo que esteja configurado**. **Guias não existem**: o único "guia" é o manual (`manual.php:9`, "Ajuda"); não há tráfego atribuível a guias. |
| **Clique no CTA de cadastro** | **Nenhum.** Os CTAs são links simples para `app_signup_url` (`site/src/config.php:38`): `index.php:51,97,162`, `precos.php:57`, `recursos.php:106`, `nav.php:52`. | Nada: o clique não é medido. A medição aprimorada do GA4 cobre cliques de saída só para **outros domínios**; `/app/cadastro` é a mesma origem (comportamento do GA4, **não conferido no console**). | `signup_click` por posição do CTA (**TASK-964**). Sem ele, a perda entre o clique e a chegada ao cadastro é invisível. |
| **Chegada ao cadastro** | `page_view` do app em `/app/cadastro` (rota em `frontend/src/App.tsx:48`; `BASENAME = '/app'` em `pageView.ts:11`). | Prova que a pessoa **chegou** à tela. **Não** prova preenchimento nem conclusão. | Atribuição só dentro da sessão e com consentimento; troca de dispositivo aparece como direto (`docs/analytics/README.md` §6.2). |
| **Conclusão do cadastro** | `sign_up` com `method`: `email` (`RegisterPage.tsx:182`, só depois do código confirmado), `google` (`LoginPage.tsx:36`, só se `data.new_user === true`; o backend devolve em `GoogleAuthController.php:164`), `invite` (`AcceptInvitePage.tsx:82`, só na ativação, não na redefinição). | Prova **conclusão**, depois do sucesso da API. É o que separa "chegou" de "cadastrou". | Quem recusa o banner não aparece (`docs/analytics/README.md` §6.1): o GA4 **subconta**. A linha de referência é o `SELECT` em `ex_users.email_verified_at` (§5 dele). |
| **Primeiro grupo** | `group_created` (`GroupForm.tsx:76`), só na criação (edição não conta), **sem parâmetros**. | Prova que **um** grupo foi criado, não que foi o **primeiro** da pessoa. Aceitar um convite **não** gera evento (`docs/analytics/README.md` §2, item 135). | Não inferir "primeiro grupo": exigiria evento ou parâmetro novo, fora do escopo (Specify §3, item #066). |
| **Primeira despesa** | `expense_created` (`ExpenseForm.tsx:201`), **sem parâmetros**, só despesa **de grupo**. | Prova uma despesa de grupo, não a primeira. | **Lançamento privado em Meus gastos não gera evento**: nenhum outro chamador de `trackEvent` existe, e `MySpending.analytics.test.tsx:87` fixa que a tela mede **só o `page_view`** (`/app/meus-gastos`, `App.tsx:67`). |
| **Ativação** | Definição de leitura, não evento (`docs/analytics/README.md` §4): `expense_created` em até 7 dias após o `sign_up`. | O funil `sign_up` → `expense_created` existe só como exploração do GA4. | **A ativação não enxerga o uso individual**, justamente o caminho que a nova home vai promover ("acompanhar gastos sem criar grupo"). Registrado como limite; alterar os eventos de ativação está fora do escopo. |
| **Exemplo, Meus gastos, demonstração e FAQ da home** | **Nenhum.** | Nada hoje. | `example_click`, `example_view`, `personal_spending_view`, `feature_preview_select` e `faq_open` (**TASK-964**). Os cinco, mais o `signup_click`, são os seis eventos do plan §6.1; **nenhum existe no código**. |

### 3.3 Lacunas de fonte e de configuração

- **GA4:** nenhum acesso nesta sessão e **nenhum dado de campo** neste documento. O checklist do GA4 (`docs/analytics/README.md` §7: `sign_up` e `expense_created` como eventos-chave, `method` como dimensão personalizada, filtro de tráfego interno, medição aprimorada, redação de dados, funil) tem o **registro de execução vazio** (linhas 112-114 dele): não é possível afirmar que esteja feito.
- **Search Console:** sem acesso e sem referência no repositório, como na tabela acima.
- **Guias:** não publicados; o plan manda omitir "Guias" na navegação enquanto não houver destino.
- **A validar (herdado):** se o GA4 deriva a campanha da sessão a partir do `page_location` (`docs/analytics/README.md` §3, "A validar"). Sem isso, a atribuição por UTM da home pode exigir os parâmetros `campaign_*`.
- **Convidados** entram como tráfego direto: o link do convite não leva UTM (`docs/analytics/README.md` §6.3).

### 3.4 Indicador de conversão e denominador (definição para a medição futura)

- **Indicador primário (plan §6.1):** visitantes distintos elegíveis da home que concluem o cadastro na mesma sessão ÷ visitantes distintos elegíveis da home no período.
- **Denominador:** usuários distintos do GA4 com ao menos um `page_view` cujo `page_location` seja a **home** do host de produção (caminho `/`, ignorando query e UTM), **com consentimento concedido** (sem consentimento não há evento), dentro do período e **sem tráfego interno** (filtro ainda não registrado, §7 do `docs/analytics/README.md`). Cada usuário conta **uma vez por período**.
- **Numerador:** desses usuários, os que têm `sign_up` com `method` `email` ou `google` **na mesma sessão** da visita à home. `invite` fica de fora do numerador e é reportado à parte, porque a entrada é o e-mail do convite.
- **O que ele não é:** não é a taxa de todos os visitantes, só dos que aceitaram o banner, então carrega esse viés de seleção, de tamanho desconhecido. Não mede quem cadastrou em outro dispositivo ou em outra sessão. **Não há valor de base nem meta**: a feature não presume ganho de conversão (Specify §2.6). Reportar sempre ao lado das contas reais do banco (`docs/analytics/README.md` §5).
- **Separações obrigatórias no relatório:** clique no CTA × chegada ao cadastro × conclusão (`sign_up`); e `group_created` × `expense_created` (existentes, de grupo) × lançamento privado (**não medido**).

## 4. Capturas da interface (TASK-947)

Origem: interface real do app, código da `origin/dev` `59f7e862df`, em stack local isolada (MySQL 8.0.17 em container próprio, backend `php artisan serve --env=testing`, Vite). Dados 100% fictícios, em dezembro de 2026, criados pelas rotas reais da API (não por `INSERT`), com usuários `@example.test`. Os scripts de carga e de captura ficaram fora do repositório (scratchpad da sessão). Chrome 159 headless por CDP, com o cookie `scd_consent=denied` para o aviso não aparecer.

| Arquivo em `site/public/assets/` | Dimensões | Tamanho | O que mostra |
|---|---|---|---|
| `app-home.png` (**substitui** a de 29/08) | 1349 × 592 px | 66.345 bytes | Tela **Despesas** do grupo Casa (a Home do grupo hoje): total R$ 300,00, a pagar R$ 300,00, a despesa Supermercado e o saldo, com Ana R$ 200,00 a receber e Bruno R$ 100,00 a pagar. |
| `app-meus-gastos-por-dia.png` (nova) | 1069 × 930 px | 45.325 bytes | Meus gastos de Ana em dezembro de 2026, visão "Por dia": total R$ 270,00, as cinco linhas com Supermercado (Casa · À Vista · Alimentação) de R$ 100,00. |
| `app-meus-gastos-por-categoria.png` (nova) | 1069 × 790 px | 41.068 bytes | Mesma tela, visão "Por categoria": Alimentação R$ 125,00 aberta (Padaria 25 e Supermercado 100), Transporte 60, Saúde 45 e Lazer 40. |

Total das três: 152.738 bytes (cerca de 149 KiB). A `app-home.png` antiga tinha 86.999 bytes e a nova tem 66.345.

**Coerência com o exemplo da home (Specify §2.2).** Ana pagou R$ 300 e divide igual com Bruno e Carla: o grupo mostra R$ 200,00 a receber para ela e R$ 100,00 a pagar para cada um; em Meus gastos a cota dela é R$ 100,00 em Alimentação. O grupo só tem essa despesa no ciclo, de propósito, para o saldo não divergir do exemplo.

**Decisões de composição.**
- `app-home.png` mantém **nome e 1349 × 592 px** porque `site/src/templates/header.php:71-72` declara essas dimensões na imagem social padrão das demais páginas e `site/public/index.php:141-143` fixa `width` e `height`. Para caber os cartões, a despesa e os saldos nesses 592 px a tela foi renderizada em viewport de 1587 × 697 px com escala 0,85, o que dá uma imagem de 1349 × 592 px com texto ainda legível.
- As duas telas de Meus gastos foram recortadas só na área de conteúdo (sem o menu lateral), em escala 1:1, e a visão "Por dia" inclui as cinco linhas para quem somar os valores chegar aos R$ 270,00.

**Limites.**
- O card de saldo da **Carla** fica abaixo do recorte de `app-home.png` (ela está no grupo; só Ana e Bruno aparecem). Mostrá-la exigiria outra proporção, o que mudaria as dimensões declaradas no `header.php`.
- O texto alternativo de `index.php:146` ("Painel do Shared Expense com totais do ciclo, lista de despesas e saldos por pessoa.") continua descrevendo a imagem nova e **não foi alterado**. Os dois arquivos novos ainda **não são referenciados** por nenhuma página: isso é a TASK-956, com legendas e textos alternativos próprios.
- Não renderizei a home do site com as imagens novas num navegador (só conferi que são servidas e o fonte da página); a conferência visual fica para a TASK-956 e a TASK-966.
- Evidência local: nada aqui mede carregamento de campo nem estabilidade (CLS) das figuras (TASK-966).

## 5. Acesso ao cadastro e cabeçalho compartilhado (TASK-948)

**Onde estão os CTAs de cadastro hoje.** Todos usam `app_signup_url` (`/app/cadastro`) e todos passam por `e()`: o botão do cabeçalho (`nav.php`, em 9 páginas), o botão do hero e o link "Criar conta grátis →" da home, a chamada final da home, a chamada final de Recursos e os dois cartões de Preços. "Entrar" (`app_login_url`, `/app/`) está só no cabeçalho e não foi tocado. Nas 9 páginas renderizadas há **0** ocorrências de "Cadastre-se" e **0** de "Criar minha conta".

| Onde | Antes | Depois |
|---|---|---|
| `site/src/templates/nav.php:52` (cabeçalho, 9 páginas) | Cadastre-se | Criar conta grátis |
| `site/public/index.php:163` (chamada final da home) | Criar minha conta grátis | Criar conta grátis |
| `site/public/recursos.php:107` (chamada final) | Criar minha conta grátis | Criar conta grátis |
| `site/src/config.php:123` (cartão Gratuito em Preços) | Criar minha conta grátis | Criar conta grátis |
| `site/src/config.php:137` (cartão Pro em Preços) | Começar pelo Gratuito | **mantido** (explica por que o Pro leva ao cadastro do plano gratuito) |

**O rótulo maior piora o cabeçalho entre 641 e 983 px.** O botão passou de 119 para 154 px de largura. Com a folga antiga de 2 rem, o menu e as ações deixam de caber lado a lado de 960 a 983 px (antes cabiam a partir de 960 px) e, abaixo disso, o menu que já quebrava em várias linhas ganha mais uma. Medido em Preços (o cabeçalho é o mesmo em todas as páginas):

| Largura | `HEAD` (Cadastre-se) | Só o rótulo novo | Rótulo novo + folga contínua |
|---|---|---|---|
| 641 px | 231 px | 289 px | 195 px |
| 700 px | 174 px | 231 px | 104 px |
| 768 px | 116 px | 116 px | 104 px |
| 900 px | 116 px | 116 px | 104 px |
| 960 px | 76 px | 116 px | 76 px |
| 976 px | 76 px | 116 px | 76 px |
| 984 px | 76 px | 76 px | 76 px |
| 1024 px | 76 px | 76 px | 76 px |
| 1440 px | 76 px | 76 px | 76 px |

Correção em `style.css`: `gap: 2rem` virou `gap: clamp(1.25rem, 2.2vw, 2rem)` em `.site-header-inner` e em `.main-nav ul`. A 1455 px ou mais o valor continua sendo 2 rem, e a 1440 px é 31,7 px contra 32 px. Abaixo de 641 px as regras do celular (`gap: 0.6rem` e `gap: 0`) continuam valendo, porque vêm depois no arquivo. Sem novo ponto de quebra. Na varredura das 18 larguras **nenhuma** ficou mais alta que no `HEAD`, e de 641 a 940 px o cabeçalho ficou mais baixo que antes.

**A 320 px (critério da task).** Cabeçalho de 120 px nas 8 páginas internas e de 68 px na home, idêntico ao de antes. Em 8 páginas internas o botão mede 154 × 43 px, em uma linha, ao lado de "Entrar", ambos visíveis. Com o menu aberto o cabeçalho mede 390 px e sem JavaScript também 390 px, os mesmos valores de antes. Nas larguras medidas (320, 360, 390 e de 641 a 1600 px) não há rolagem horizontal; as larguras entre 391 e 640 px não foram medidas.

**Limites e pontos para as próximas tasks.**
- A home continua escondendo o botão do cabeçalho no celular (regra antiga de `style.css`: "A home já tem um botão de cadastro na primeira dobra"). A 320 × 700 px o botão do hero fica em y = 405 a 457 px, dentro da primeira dobra. A TASK-949 vai acrescentar texto antes da demonstração e a TASK-964 trata o aviso de cookies: reconferir essa regra nas duas.
- Entre 641 e 900 px o menu ainda ocupa mais de uma linha (195 px a 641 px e 104 px entre 700 e 900 px). Isso já era assim antes, só ficou menor. Recolher o menu até 960 px resolveria de vez, mas é decisão de design fora desta task.
- O destino `/app/cadastro` não é servido pelo `php -S` (a SPA só existe sob `/app/` em produção). Conferi que o `href` é o configurado e que a rota `/cadastro` existe no app (`frontend/src/App.tsx:48`), sem abrir a página nem criar conta.
- Medido num único Chrome (159) e uma fonte do sistema. Em outras fontes, as larguras em que o menu quebra podem variar alguns pixels, por isso a folga foi feita contínua e não por um novo ponto de quebra.

## 6. Abertura da home (TASK-949)

**O que mudou em `site/public/index.php`.**

| Trecho | Antes | Depois |
|---|---|---|
| H1 | Divida despesas em grupo **e saiba quem deve a quem** | Divida as despesas. **Controle seus gastos.** |
| Texto logo abaixo | Registre quem pagou cada conta, escolha quem entra na divisão e veja quanto cada pessoa precisa pagar ou receber. Para viagens, contas da casa e repúblicas. Sozinho ou em grupo. | Registre quem pagou, escolha quem divide cada despesa e veja quem deve a quem. A parte de cada participante aparece automaticamente em Meus gastos, sem novo lançamento. |
| 2º botão | Ver um exemplo → `#exemplo` | Ver como funciona → `#como-funciona` |
| Condições | Crie até N grupos grátis, sem cartão. Participe de quantos grupos for convidado. | Igual, com "sem custo" no fim da 2ª linha e um link **"Ver um exemplo de divisão" → `#exemplo`** na 3ª |
| Chamada final | Pronto para simplificar suas contas? / Comece agora mesmo e tenha controle total das despesas do seu grupo. | Pronto para dividir as despesas e controlar seus gastos? / Divida as contas com o seu grupo, acompanhe o seu mês em Meus gastos ou faça as duas coisas com a mesma conta. |

Em `style.css` entrou só `.home-page .hero-plan a` (verde escuro, negrito, sublinhado, `inline-block` com `padding-block: 0.3rem`). O link mede 33 px de altura clicável; sem o respiro eram 20 px. A assinatura institucional ("Controle e divisão de despesas", `config['tagline']`) continua acima do H1. O limite sai de `(int) $config['free_groups_limit']`; "Participe de quantos grupos for convidado, sem custo" repete o que `precos.php` já diz ("Você participa de quantos grupos for convidado, sem custo").

**Verificação do HTML renderizado** (`check_home949.py`, 16 itens): um único H1 com o texto exato; o texto da integração vem depois do H1 e antes de `#exemplo` e contém "Meus gastos", "automaticamente" e "sem novo lançamento"; limite igual ao da configuração (3); "sem cartão"; convite distinguido da criação; "Ver como funciona" em `#como-funciona`; link para `#exemplo`; os dois destinos existem e não há `id` duplicado; os quatro CTAs de cadastro dizem "Criar conta grátis" e vão a `/app/cadastro`; a chamada final fala de dividir, de controlar gastos e das duas coisas juntas e mantém "Ver os planos" → `/precos.php`; o texto antigo sumiu. Contra o `HEAD` o mesmo script reprova 6 itens (H1, texto da integração, "Ver como funciona", dois da chamada final e "texto antigo removido"): ele não é um verificador que sempre passa.

**Posição do botão principal do hero** (topo e fim, em px a partir do topo da página; o texto novo é mais curto e o H1 quebra menos):

| Largura | `HEAD` | Depois |
|---|---|---|
| 320 px | 405 a 457 px | 344 a 396 px |
| 360 px | 374 a 426 px | 344 a 396 px |
| 390 px | 320 a 372 px | 320 a 372 px |
| 768 px | 424 a 479 px | 424 a 479 px |
| 1024 px | 511 a 566 px | 396 a 451 px |
| 1440 px | 396 a 451 px | 396 a 451 px |

A 320 × 700 px a ordem é texto → botões → condições → exemplo (`#exemplo` em y = 589 px), então a mensagem sobre Meus gastos precede a demonstração no celular. A 1024 e 1440 px o exemplo fica na segunda coluna, ao lado do texto. Sem JavaScript a 320 px o botão fica em y = 614 a 666 px, porque o menu aparece empilhado no cabeçalho (era 675 a 727 px).

**Limites e pontos para as próximas tasks.**
- Saiu do texto de abertura "Para viagens, contas da casa e repúblicas. Sozinho ou em grupo." Esses contextos voltam na TASK-957 (casais, casa, viagens e uso individual) e na descrição de busca (TASK-959); até lá a abertura não cita viagens nem república.
- O cartão `#exemplo` continua com a viagem de R$ 900. A TASK-950 troca o título e o conteúdo; o rótulo do link ("Ver um exemplo de divisão") ainda serve, mas deve ser relido lá.
- Não conferi o botão principal com o aviso de cookies aberto: é a TASK-964. A 320 × 700 px o fim do botão está a 304 px do limite inferior da primeira dobra.
- A faixa "Cadastro por e-mail" da chamada final já existia e não foi alterada; o cadastro também aceita Google. Fica como observação, fora do escopo desta task.
- O verificador desta task vive fora do repositório. A TASK-965 cria `site/tools/check-landing.php` com esses contratos.

## 7. Exemplo integrado do supermercado (TASK-950)

**O cartão `#exemplo`** (único no documento, dentro do hero, na 2ª coluna a partir de 961 px e logo depois do texto e dos botões abaixo disso):

| Linha | Conteúdo |
|---|---|
| Rótulo | Exemplo fictício, na visão da Ana |
| Título (H2, `aria-labelledby`) | Você lança uma vez e acompanha tudo. |
| Lista de termos (`dl`) | Ana pagou o supermercado: **R$ 300** · Parte de cada um dos três participantes: **R$ 100** |
| Bloco de saldo | **Saldo no grupo: Ana tem R$ 200 a receber.** Bruno e Carla devem R$ 100 cada. O acerto pode ser feito via Pix, pelo aplicativo do banco. |
| Bloco do gasto pessoal | **Gasto pessoal, em Meus gastos: R$ 100.** É a parte da Ana na compra. Entra sozinha, sem novo lançamento, e não muda com o acerto. |

**Conferência contra as fontes.** `docs/sdd/01-specify.md` §3.8: a cota é `round(valor ÷ participantes, 2)` só para quem participa, "a conta não desconta adiantamento nem pagamento: o item é o gasto, não o saldo", e Meus gastos "não cria dívida, não entra em acerto e não muda nenhum grupo". Daí 300 ÷ 3 = 100 de cota, 300 − 100 = 200 de saldo da Ana e 100 no gasto dela, e o texto "não muda com o acerto". Contra as capturas da TASK-947: `app-home.png` mostra Ana com R$ 200,00 a receber e Bruno com R$ 100,00 a pagar; `app-meus-gastos-por-dia.png` mostra o Supermercado de R$ 100,00 (Casa · À Vista · Alimentação). O verificador também refaz a conta com os números impressos (`300 ÷ 3 = 100`, `300 − 100 = 200`, gasto = parte).

**Valor pago, saldo e gasto pessoal** são três linhas distintas com rótulos próprios, como pede o Specify §2.2. O destaque do gasto pessoal vem de borda de 2 px, texto de 1,1 rem e negrito, não de cor: na captura em tons de cinza o bloco continua inconfundível (o de saldo é um fundo cinza, o do gasto pessoal é uma caixa de borda escura). Sem animação. Os valores usam `font-variant-numeric: tabular-nums` (já existia em `.example-expenses dd`; medido `true` em todos).

**A viagem de R$ 900 foi preservada**, não descartada. Ela passou a ser a seção `#viagem` ("Uma viagem em grupo, na prática"), colocada depois da demonstração do produto e antes da chamada final, que é onde a TASK-957 pede os cenários. Mantive os três lançamentos (Ana R$ 600, Bruno R$ 300, Carla R$ 0), "R$ 900 no total · R$ 300 por pessoa" e "Carla transfere R$ 300 para Ana. Bruno já pagou a parte dele.". Única alteração de texto: "O acerto pode ser feito via Pix" passou a "via Pix, pelo aplicativo do banco" (Specify §2.2: não prometer transferência executada pelo Expense). A TASK-957 incorpora esse bloco aos cenários e separa dele o rateio parcial.

**CSS novo** em `style.css`: `.settlement-example h3` junto do `h2`; `.home-page .example-personal` (borda, respiro e tamanho do 1º parágrafo); `.home-page .scenario-example` (`max-width: 36rem`, centralizado). Nada fora de `.home-page`, exceto o seletor de `h3`.

**Medição** (cartão `#exemplo`, altura em px por largura): 320 → 663, 360 → 612, 390 → 612, 768 → 408, 1024 → 527, 1440 → 500. Em nenhuma largura há rolagem horizontal nem `dd` fora do cartão; sem JavaScript o resultado é o mesmo (o cartão não depende de script).

**Limites.**
- A FAQ que explica que o gasto vem da participação e independe da quitação é da TASK-958; aqui só aparece a frase curta "não muda com o acerto".
- O exemplo é editorial e estático: não chama a API nem reproduz o rateio. Se a regra de §3.8 mudar, o cartão e o verificador precisam mudar juntos.
- Não verifiquei com leitor de tela nem com o aviso de cookies aberto (TASK-964). O foco ao ir para `#exemplo` continua o de antes (`tabindex="-1"`, `scroll-margin-top`).
- O link "Ver um exemplo de divisão" do hero continua válido com o texto novo; vale reler o rótulo na TASK-958.

## 8. Recursos pelo fluxo de divisão (TASK-951)

**Critério** (tasks.md): conferir em `recursos.php` pagador, "Escolha quem divide cada despesa", saldos e acerto pelo banco; confirmar âncoras para grupos e visão pessoal; explicar a cota de quem participa. Plan §4: reordenar os blocos existentes, separar pagador de participante, incluir a visão pessoal e expor âncoras estáveis para a home.

**A conferência achou o que reordenar.** Antes, o fluxo estava espalhado: a divisão era um cartão ("Divisão entre os pagadores") dentro de "Despesas do jeito que elas acontecem", o Pix e o comprovante ficavam em "Cobrar sem constrangimento", longe dos saldos, e a visão pessoal vinha depois de tudo sem ligação com o exemplo da home. Também chamava de "pagadores" quem participa da divisão, palavra que no produto significa o outro papel.

**Estrutura nova** (cada bloco é uma `section` com `id` e `aria-labelledby`; antes era um `div` sem âncora):

| Âncora | Título do bloco | Cartões |
|---|---|---|
| `#grupos` | Grupos e pessoas | Grupos para cada contexto · Convite por e-mail · Dia de fechamento por grupo · Sair ou remover alguém (sem mudança) |
| `#divisao` | Quem pagou e quem divide | **Registre quem pagou** (novo) · **Escolha quem divide cada despesa** (substitui "Divisão entre os pagadores") · **A parte de cada participante** (novo) · Fixa, parcelada ou à vista · Parcelas com cronograma |
| `#saldos-e-acerto` | Conferir os saldos e acertar | Saldo por pessoa · **Acerto pelo banco, via Pix** (absorve "Pix com QR Code") · Comprovante com histórico (veio de "Cobrar sem constrangimento") · Fechamento de ciclo · Adiantar uma parcela · Histórico e relatórios |
| `#meus-gastos` | Seus gastos, só seus | **Abertura ligada ao exemplo, com o link /#exemplo** · Total e categorias · Gastos só seus · As suas cotas entram sozinhas (reescrito) |
| `#contato-e-avisos` | Pagar por outra pessoa, contato e avisos | Quem paga por você · Contato sob o seu controle · Avisos de pagamento (sem mudança) |

São 21 cartões, contra 19 antes: 17 vêm dos antigos (16 sem mexer no texto e 1 reescrito), 2 são novos de verdade ("Registre quem pagou" e "A parte de cada participante") e 2 substituem cartões antigos ("Divisão entre os pagadores" e "Pix com QR Code"). O verificador compara os títulos do `HEAD` e reprova se algum sumir sem estar na lista dos dois reescritos de propósito. Também mudaram o texto de abertura da página (acrescenta que os blocos seguem a ordem do uso) e a meta description ("divisão entre os participantes", no lugar de "divisão entre pagadores").

**Pagador x participante.** "Registre quem pagou" diz que o **Pagador** é quem adiantou o valor e vira o credor, e "Escolha quem divide cada despesa" diz que a divisão é entre quem participa, "e não entre o grupo inteiro", e que **quem pagou pode ou não estar na divisão**. Conferi no código que as duas escolhas são independentes: `ExpenseController::store` valida `user_payer_id` e `payers.*` cada um contra os membros do grupo, sem exigir que o primeiro esteja no segundo, e o formulário (`ExpenseForm.tsx`) só exige um participante ou mais. Os rótulos batem com a interface: "Pagador", "Quem participa desta despesa?" e "Credor" nas listas.

**A cota de quem participa** ("A parte de cada participante"): valor da despesa, ou de cada parcela, dividido pelo número de participantes, sem peso por pessoa (`01-specify.md` §3.4); entra no saldo do grupo e, para quem participa, em Meus gastos (§3.8). "As suas cotas entram sozinhas" ganhou a regra que o §3.8 dá: depende de participar da divisão (quem só adiantou o valor e ficou de fora não ganha item) e o acerto não reduz o gasto. Evitei dizer "pagar por outra pessoa" nessa frase porque o termo nomeia o recurso "Quem paga por você".

**Acerto pelo banco.** O cartão diz que o sistema gera o QR Code e o copia-e-cola com o valor certo e que a pessoa paga **no aplicativo do banco**, "direto entre as pessoas, pelos bancos delas" (Specify §2.2: não prometer transferência executada pelo Expense). Mantive tudo o que o cartão antigo do Pix dizia (tipos de chave, máscara, aviso de chave inválida).

**Ligação com a home.** A abertura de "Seus gastos, só seus" repete o exemplo com os mesmos números do `#exemplo` (Ana paga R$ 300, tem R$ 200 a receber e R$ 100 em Meus gastos), com espaço não separável depois de "R$", e termina em "Ver o exemplo" (`/#exemplo`). O verificador confirma que o destino existe na home e refaz a conta (300 ÷ 3 = 100; 300 − 100 = 200).

**CSS novo** (`style.css`): `.resource-block-intro` (largura de 46 rem, cor de texto secundária) e `.resource-block-intro a` (verde escuro, negrito, sublinhado, `white-space: nowrap`). O seletor `.resource-block + .resource-block` continua valendo, porque os blocos seguem irmãos.

**Medição** (altura em px de cada bloco, na ordem grupos, divisão, saldos, meus gastos, contato): a 320 px, grupos 857, divisao 943, saldos-e-acerto 1334, meus-gastos 827, contato-e-avisos 734; a 1440 px, grupos 444, divisao 379, saldos-e-acerto 444, meus-gastos 356, contato-e-avisos 249. Sem rolagem horizontal em nenhuma largura nem sem JavaScript.

**Limites e observações para as próximas tasks.**
- O link "Ver o exemplo" tem 21 px de altura. Ele está dentro de uma frase, o que o isenta do alvo mínimo de 24 px do WCAG 2.5.8; por isso não o aumentei como fiz com o link do hero na TASK-949, que ficava em linha própria.
- A palavra "pagadores" para quem participa continua em `manual.php` (linhas 134, 147 e 253), que é da TASK-953, e em `config.php:116` ("Divisão automática entre os pagadores escolhidos"), um item da lista de recursos dos planos. A TASK-952 manda não alterar os dados dos planos, então deixei esse item como está e deixo a decisão para lá.
- O plano pede "âncoras estáveis para a home": elas existem, mas a home ainda aponta só para `/recursos.php` (`index.php:118`). Quem passar a linkar `#divisao` ou `#meus-gastos` (provavelmente as TASKs 954 e 955) já encontra o destino.
- Não verifiquei com leitor de tela nem com o aviso de cookies aberto (TASK-964).

## 9. Condições gratuitas antes da comparação (TASK-952)

**Critério** (tasks.md): em `precos.php`, conferir o limite de criação vindo da configuração antes da comparação, a participação por convite e os planos inalterados. Specify §2.4: "antes da comparação, destacar o limite dinâmico de grupos grátis e a participação por convite". Plan §4: antecipar as condições gratuitas sem alterar os dados dos planos e conferir a concordância com a home e o destino de cadastro.

**O que a conferência achou.** O limite e a participação por convite já estavam na página, mas como uma frase do parágrafo de abertura, sem destaque, e a regra de que participar de grupos de outras pessoas não conta para o limite só aparecia na pergunta lá embaixo, depois da comparação. O limite já vinha de `config.php` (`free_groups_limit`), nenhuma página escrevia o número à mão.

**Origem do número, conferida.** `config.php:85` (`'free_groups_limit' => 3`) diz espelhar `GroupController::MAX_GROUPS_CREATED_PER_USER`, que vale 3 (`GroupController.php:47`). O verificador lê os dois arquivos e exige que sejam iguais. A regra de contagem, no `store()` do mesmo controller: conta os grupos com `deleted = 0`, `created_by` igual ao usuário **e dos quais ele ainda é membro**, e responde `422` ao atingir o limite. Daí duas frases da página: "cada grupo que você cria conta nesse limite" e "sair de um grupo que você criou libera a vaga" (também no `01-specify.md` §3.3). Grupos criados por outras pessoas não entram na conta.

**Mudanças em `precos.php`:**

| Onde | Antes | Depois |
|---|---|---|
| Abertura (`section-lede`) | "…é o produto inteiro, com um limite de N grupos criados por pessoa. Você participa de quantos grupos for convidado, sem custo." | "…é o produto inteiro. Veja abaixo como ele conta os grupos e, depois, o que está previsto no Pro." |
| Antes de `.plan-grid` | (nada) | Seção `free-terms` com `aria-labelledby`, H2 "Grupos no plano Gratuito" e dois termos: **Grupos que você cria**, "Até N", "Cada grupo que você cria conta nesse limite. Sair de um grupo que você criou libera a vaga."; **Grupos em que você é convidado**, "Quantos você for convidado", "Participar de grupos criados por outras pessoas é grátis e não conta para o limite de grupos que você cria." |
| Planos, perguntas, meta description, H1 | | **Sem alteração** |

O número do primeiro termo sai de `(int) $config['free_groups_limit']`, como o do restante da página. Escolhi dizer "Quantos você for convidado" no segundo termo, e não "Sem limite", para repetir a frase que o produto já usa (`config.php`, plano Gratuito) e não prometer mais do que ela: o Painel pessoal mostra no máximo 50 grupos (`PersonalOverviewService::MAX_GROUPS`, com a marca `truncated` na resposta, que no frontend só aparece nos tipos), o que não limita a participação, mas é um número que "sem limite" contradiria na leitura.

**"Vindo da configuração", provado e não só lido.** Com uma cópia do `site` em que só `free_groups_limit` vale 7: o destaque diz "Até 7", o plano Gratuito diz "Até 7 grupos criados por você", o Pro diz "sem o teto de 7", a pergunta diz "chegar em 7 grupos", a meta description diz 7 e a home diz "Crie até 7 grupos grátis". O verificador também reprova se o código-fonte de `precos.php` tiver um número escrito antes de "grupos".

**Planos inalterados.** O verificador compara, contra o `HEAD` servido em outra porta, nome, selo, preço, período, resumo, lista de recursos, rótulo e destino do CTA e destaque de cada plano, e o texto de todas as perguntas: tudo idêntico. `git diff HEAD -- site/src/config.php` está vazio. Por isso o item "Divisão automática entre os pagadores escolhidos" (`config.php:116`), que a TASK-951 deixou para esta decisão, **continua como está**: é dado do plano e o critério manda não alterá-lo.

**Destino de cadastro e concordância com a home.** Os dois CTAs dos planos e o do cabeçalho levam a `/app/cadastro` (`app_signup_url`). A home (TASK-949) diz "Crie até N grupos grátis, sem cartão. Participe de quantos grupos for convidado, sem custo.", e o verificador confirma que o N e a ideia de convite são os mesmos.

**Visual.** Cartões com fundo `--green-soft` e borda `--green`, mesma largura do `.plan-grid` (860 px) e mesmo ponto de quebra (640 px). Contraste sobre o fundo do cartão: texto 13.7:1, valor em verde 4.7:1 e título 13.6:1, todos acima de 4,5:1. A informação está no texto, não na cor.

**Medição** (início do `.plan-grid`, em px do topo da página, novo contra `HEAD`): a 320 px, 1018 contra 528 (+490); a 768 px, 566 contra 317 (+249); a 1440 px, 538 contra 289 (+249). Sem rolagem horizontal em nenhuma largura nem sem JavaScript. Colunas do bloco novo: 1 até 640 px e 2 de 641 px em diante, iguais às dos planos.

**Limites e observações.**
- **Custo de espaço, assumido.** O bloco empurra a comparação para baixo; a 1440 × 900 o botão do plano Gratuito, que antes estava na borda da primeira tela, agora fica abaixo dela. O botão "Criar conta grátis" do cabeçalho segue visível em todas as larguras desta página. Se a leitura mostrar que os planos precisam voltar para perto do topo, o caminho é compactar o bloco (dois termos em uma linha só), sem tirar a informação.
- A pergunta "Preciso de cartão de crédito para começar?" diz que "o cadastro é por e-mail". A TASK-949 já anotou que o cadastro hoje também aceita Google; não reconferi aqui nem alterei, porque as perguntas dos planos ficam fora do critério.
- A meta description de Preços continua a de antes (a metadata de busca é da TASK-959).
- Não verifiquei com leitor de tela nem com o aviso de cookies aberto (TASK-964).

## 10. Manual: atalhos, Contato e Sugestões, rótulos legais (TASK-953)

**Critério** (tasks.md): em `manual.php`, testar o índice preservado, os destinos de rateio parcial, parcelas, saldos e `#acompanhar-gastos`, Contato e Sugestões, e conferir os rótulos legais com `config.php` e `footer.php`. Specify §2.4 (Ajuda): manter o índice, acrescentar atalhos para rateio parcial, parcelas e saldos, facilitar o acesso a Contato e Sugestões e uniformizar os nomes dos links legais. Plan §4: preservar índice e ids, atalhos com alvos específicos nos trechos pertinentes, aproveitar `#acompanhar-gastos`, destacar Contato e Sugestões.

**O que a conferência achou.**
- Não havia destino específico para rateio parcial, parcelas nem saldos: o assunto estava diluído em dois parágrafos de "Entender a divisão" e na FAQ.
- Contato e Sugestões só apareciam na última pergunta da FAQ, no fim da página.
- O manual chamava de "pagadores" quem participa da divisão (linhas 134, 147 e 253), palavra que no produto nomeia o outro papel. Os rótulos reais da tela são "Pagador" e "Quem participa desta despesa?" (`ExpenseForm.tsx`).
- O exemplo "quatro pessoas numa despesa de R$ 200, cada uma deve R$ 50 a quem pagou" não vale para quem pagou (ele não deve a si mesmo; `01-specify.md` §3.5 exclui o pagador da lista de devedores dele).
- **Rótulos legais: o site já é uniforme.** `footer_nav` diz "Política de Privacidade" e "Termos de Serviço"; título e H1 de `privacidade.php` e `termos.php` dizem o mesmo, e os 32 links para essas páginas (contagem por `href`) em 9 páginas públicas (incluindo o aviso de cookies e os textos legais) usam exatamente esses rótulos. Nada a uniformizar dentro do site.

**Mudanças** (índice, ids e seções originais intactos; o primeiro `<section>` segue sendo `#criar-conta`, de que o CSS depende):

| Onde | O que mudou |
|---|---|
| Logo abaixo do índice | `nav.shortcuts` "Atalhos" com **Rateio parcial**, **Parcelas**, **Saldos** e **Meus gastos** (`#acompanhar-gastos`, já existente), e `aside.support-box` "Não achou o que procurava?" com **Contato** e **Sugestões** e uma legenda de uma frase. Em botões em linha, sem descrição ao lado. |
| §5 Lançar uma despesa | "quem são os pagadores" virou "escolha em **Pagador** quem adiantou o valor e marque, em **Quem participa desta despesa?**, as pessoas que vão dividir", com link para `#rateio-parcial`. |
| §6 Entender a divisão | "pagadores escolhidos" virou "participantes escolhidos"; exemplo corrigido (parte de R$ 50, quem não pagou deve a quem pagou). Três parágrafos novos e ancorados: **`#rateio-parcial`** (só entre quem participa, quem ficou de fora não deve nada e não o vê em Meus gastos, o pagador pode ou não participar; exemplo de R$ 240 entre três = R$ 80), **`#parcelas`** (a regra vale por parcela; geladeira de R$ 1.200 em 10x = parcelas de R$ 120 e R$ 30 para cada um de quatro; link para `#adiantar-parcela`) e **`#saldos`** (o texto que já existia sobre o resumo do grupo, mais "o saldo não é o seu gasto: a sua parte aparece em Meus gastos, e o acerto não a reduz", com link para `#acompanhar-gastos`). |
| §7 Pagar e comprovar | `id="adiantar-parcela"` no parágrafo de "Adiantar minha parte". Texto sem mudança. |
| FAQ | "pagadores escolhidos" virou "participantes escolhidos" e ganhou o link "rateio parcial". |

**Conferência contra as fontes.** Divisão por parcela e igualitária, sem peso: `01-specify.md` §3.4. Cota só para quem participa; quem apenas pagou não ganha item; o acerto não reduz o gasto: §3.8. Pagador e participantes independentes: `ExpenseController::store` valida `user_payer_id` e `payers.*` cada um contra os membros do grupo. O verificador refaz as contas (200 ÷ 4 = 50, 240 ÷ 3 = 80, 1.200 ÷ 10 = 120, 120 ÷ 4 = 30).

**Primeira versão descartada.** Os atalhos tinham uma descrição ao lado de cada link ("Rateio parcial dividir só entre algumas pessoas"), que lia como uma frase só, e o bloco empurrava o conteúdo 537 px a 320 px. Troquei por botões em linha com a legenda só no suporte: o custo caiu para o valor abaixo.

**Custo de espaço** (posição da primeira seção, `#criar-conta`, em px do topo da página, novo contra `HEAD`): a 320, 360 e 390 px, +367 (blocos empilhados, 351 px de altura); de 640 a 1440 px, +203 (dois blocos lado a lado, 186 px). Os dois blocos usam uma grade que vira coluna única abaixo de cerca de 540 px de largura de tela (duas colunas de 15 rem pedem 496 px de área útil); medido: 1 coluna a 390 px e 2 a 640 px.

**Navegação pelos atalhos, medida.** Abrindo `/manual.php#…` num Chrome real, os cinco destinos (`#rateio-parcial`, `#parcelas`, `#saldos`, `#acompanhar-gastos`, `#adiantar-parcela`) caem dentro da tela a 390 × 844 e a 1440 × 900. Os parágrafos novos ficam 16 px abaixo do topo (`scroll-margin-top: 1rem`), em vez de encostar na borda; `#acompanhar-gastos` é uma seção com título e fica a 0 px, como as demais. O cabeçalho do site não é fixo, então nenhuma âncora fica escondida atrás dele. O menor alvo de toque dos atalhos tem 36 px (WCAG 2.5.8 pede 24).

**Contraste.** Título (azul-marinho), legenda (texto) e links (verde escuro) sobre branco e sobre o verde claro do suporte, todos acima de 4,5:1 (o menor é o verde escuro sobre o verde claro, 4,74:1).

**Navegação e rodapé intactos.** `config.php`, `nav.php` e `footer.php` não mudaram. O verificador confirma, nas 9 páginas, que o rodapé e o menu principal são idênticos à configuração, e que o rodapé mantém Ajuda, Contato, Sugestões e as Preferências de cookies. **Não há link "Guias"**: o Plan manda omiti-lo enquanto não houver guia publicado, e não há.

**Achados fora do critério, não alterados.**
- **App React:** o rodapé da tela de login (`frontend/src/pages/login/LoginPageFooter.tsx:35` e `:38`) chama as mesmas páginas de "Termos de uso" e "Política de privacidade" (com "p" minúsculo), enquanto o site diz "Termos de Serviço" e "Política de Privacidade". O teste `RegisterPage.test.tsx:80` fixa o texto "Termos de uso". É código do app (outro deploy, outra suíte); não mexi. Fica para decisão sua se vira item de backlog; criar a issue escreve em repositório público.
- `termos.php:9` tem a meta description "Termos de uso do …" (descrição de busca, da TASK-959), e `termos.php` e `src/legal/termos.php:13` usam links relativos (`index.php`, `privacidade.php`) que funcionam por estarem na mesma pasta.
- A meta description do manual segue a de antes (TASK-959).
- Não verifiquei com leitor de tela nem com o aviso de cookies aberto (TASK-964).

## 11. Dois pilares na home (TASK-954)

**Critério** (tasks.md): conferir grupos e `#meus-gastos` em colunas que se empilham no celular, links válidos para Recursos e Ajuda, total, origem, categorias e privacidade, e consolidar fixas, parcelas, histórico e Pix sem repetir a lista principal. Plan §3, item 1: "Dois pilares em colunas que se empilham. Preservar `#meus-gastos`, explicar total, categorias, origem e lançamentos privados. Ligar os pilares aos respectivos trechos de Recursos e Ajuda."

**O que a conferência achou.** Depois da abertura e do exemplo (TASKs 949 e 950), a home tinha duas seções separadas e desiguais: `#meus-gastos` ("Não tem grupo? Controle o seu mês."), com três cartões, e `#beneficios` ("Tudo o que você precisa para organizar as despesas"), com seis cartões só do lado do grupo. O grupo e o Meus gastos nunca apareciam lado a lado, e os seis cartões repetiam o que o exemplo recém-escrito já mostra (divisão, saldos, Pix). Um deles ("Até N grupos, de graça") repetia o limite que o hero e Preços já dão, a partir da configuração.

**Mudanças em `index.php` e `style.css`:**

| Onde | Antes | Depois |
|---|---|---|
| Dados PHP | `$featureCards` (6 cartões) e `$spendingCards` (3 cartões) | `$pillars` (2 pilares, cada um com lede, 4 itens e 2 links) e `$moreResources` (3 cartões) |
| Seção `#meus-gastos` | Seção própria, H2 "Não tem grupo? Controle o seu mês.", três cartões | Seção `#pilares`, H2 "Dois jeitos de usar, uma só conta", com dois `article.pillar`: `#grupos` ("Divida as despesas em grupo") e `#meus-gastos` ("Controle os seus gastos"). **O id `#meus-gastos` foi preservado** e continua único na página |
| Seção `#beneficios` | H2 "Tudo o que você precisa para organizar as despesas", seis cartões | H2 "Mais recursos para o dia a dia", três cartões: "Fixas, parceladas e à vista", "Histórico e relatórios", "Pix com QR Code". Mantém `#recursos` e o link "Ver todos os recursos em detalhe" |
| CSS | | `.pillars` em 2 colunas, 1 coluna a partir de 960 px (o mesmo ponto do hero); cartão `.pillar` com links na base; `scroll-margin-top` de 1rem; marcadores verdes na lista; `.feature-grid-trio` (o terceiro cartão ocupa a linha inteira quando a grade tem 2 colunas) |
| Hero, exemplo, Como funciona, demonstração, viagem, CTA final, `config.php`, `nav.php`, `footer.php` | | **Sem alteração** |

**Os pilares dizem o que o produto faz, e só isso.**
- **Grupo:** registrar quem pagou, escolher quem participa (a divisão é igual entre essas pessoas, "e não entre o grupo inteiro"), ver o saldo de cada um e acertar pelo aplicativo do banco. É o que o Specify §2.3 pede e o que `recursos.php` e o manual já dizem.
- **Meus gastos:** total do mês, as seis categorias do app, filtros por origem e por categoria, lançamentos à vista, parcelados e fixos, cotas de grupo que entram sozinhas e privacidade ("Só você vê"; lançamentos e categorias privados que não mudam nenhum grupo), conforme `01-specify.md` §3.8. O verificador reprova se aparecer orçamento, meta ou integração bancária.
- **Origem, conferida no código:** `SpendingFilters.tsx` lista como opções de "Origem" o nome de cada grupo e "Pessoal" (`MySpending.tsx:45` guarda `origem` e `categoria` na URL). Por isso o texto diz "cada grupo ou os seus lançamentos".
- **Pix com o valor, conferido no código:** `PixPayload.php:95` grava o campo 54 (valor) no payload quando há valor. O texto repete o de `recursos.php:47`, conferido na TASK-951.
- **Os três tipos nos lançamentos pessoais:** `01-specify.md` §3.8 (item 183) dá ao lançamento privado os tipos do grupo (à vista, parcelado, fixo).

**Duas correções minhas no meio da task.** (1) Escrevi no pilar do grupo que o saldo era "refeito a cada mudança", sem ter conferido nada que sustentasse isso. Troquei por "Veja quem deve, quanto e para quem, sem fazer conta.", que é a descrição do que a tela mostra. (2) O link do pilar do grupo se chamava "Recursos do grupo", mas leva a `#divisao`, cujo título é "Quem pagou e quem divide" (a seção de grupos e convites é `#grupos`). Passou a se chamar "Recursos da divisão". Os outros três rótulos batem com o destino: "Recursos do Meus gastos" (`#meus-gastos`, "Seus gastos, só seus"), "Como a divisão funciona" (manual §6, "Entender a divisão") e "Como acompanhar os gastos" (manual §10).

**Links.** Cada pilar tem um link para Recursos e um para o manual (menu "Ajuda"): `/recursos.php#divisao`, `/manual.php#entender-divisao`, `/recursos.php#meus-gastos` e `/manual.php#acompanhar-gastos`. O verificador abre as duas páginas de destino e exige que a âncora exista, e exige também que todo `href="#…"` da própria home aponte para um id existente (a seção foi renomeada, então isso importava).

**Sem repetir a lista principal.** A faixa tem três cartões que consolidam o que não é de um pilar só: tipos de lançamento (fixa, parcelada, à vista), histórico e relatórios, e Pix. O verificador reprova se o título de um cartão for igual a um item dos pilares ou se uma frase se repetir. Saíram cinco dos seis títulos antigos ("Divisão automática", "Saldos e pagamentos", "Despesas fixas e variáveis", "Acerto via Pix" e "Até N grupos, de graça"); "Histórico e relatórios" foi mantido, com o mesmo texto. O limite de grupos continua no hero e em Preços, vindo de `free_groups_limit`, e `index.php` não escreve número de grupos à mão (também verificado).

**O verificador discrimina.** Contra o `HEAD` (sem pilares) ele reprova 21 de 38 itens, entre eles a existência de `#pilares`, os dois pilares, as categorias, a privacidade, os links e a ordem das seções. Nas seis mutações, na cópia da home nova, cada uma derrubou os itens esperados e nenhum outro: âncora `#entender-divisoes` (o link e o destino), remover a regra de empilhar (o item de CSS), dar a um cartão o título de um item de pilar (o item de repetição e o de consolidação, porque o cartão trocado era o do histórico), trocar a frase de privacidade, trocar o título "Só você vê." por "Defina metas de orçamento." (a promessa e a privacidade) e escrever "Crie 3 grupos." (o número à mão e o item do pilar). Depois de restaurar a cópia, 42 de 42.

**Medição** (Chrome 159 headless, em px):

| Largura | Colunas dos pilares | Pilares (largura × altura) | Faixa de recursos |
|---|---|---|---|
| 320 | 1 | 272 × 734 e 272 × 954 | 1 coluna |
| 390 | 1 | 342 × 654 e 342 × 775 | 1 coluna |
| 640 / 641 | 1 | 592 × 492 e 592 × 516 | 1 coluna / 2 colunas (terceiro cartão com 593 px, linha inteira) |
| 768 | 1 | 720 × 393 e 720 × 492 | 2 colunas (terceiro cartão com 720 px) |
| 960 / 961 | 1 / 2 | 912 × 369 e 912 × 393 / 445 × 628 e 445 × 628 | 2 colunas (terceiro com 912 px) / 3 colunas |
| 1440 | 2 | 554 × 516 e 554 × 516 | 3 colunas |

Sem rolagem horizontal em nenhuma largura nem sem JavaScript. Com 2 colunas, os dois cartões têm a mesma altura e os links ficam na mesma linha (base em 785 e 785 a 961 px; 674 e 674 a 1440 px). O menor alvo de toque dos links dos pilares tem 35 px de altura. Contraste sobre o fundo do cartão (`#ffffff`): texto 15,52:1, link e marcador 5,37:1, título 15,39:1; o lede da seção (cinza sobre `--bg-soft`) é o de antes, 4,53:1.

**Custo de espaço, assumido.** As duas seções (`#meus-gastos` mais `#beneficios` antes, `#pilares` mais `#beneficios` agora) ocupavam 2224 px a 320 px, 2001 a 390, 1281 a 768 e 977 a 1440. Hoje ocupam 2923, 2642, 1783 e 1239: **+699, +641, +502 e +262 px**. A página passa de 5911 para 6551 px a 390 px (+11%). O ganho é que a explicação de total, origem, categorias e privacidade, que o Specify pede e o hero não comporta, passa a existir, e que os dois usos ficam lado a lado no desktop. Se a leitura mostrar que pesou, o caminho é encurtar os textos dos itens (o pilar do grupo repete parte do exemplo logo acima), sem tirar total, origem, categorias nem privacidade, que o critério exige.

**Limites e observações.**
- **Posição da faixa de recursos.** Ela ficou onde `#beneficios` já estava, logo depois dos pilares. O Plan §3, item 5, quer os recursos complementares perto de privacidade e perguntas frequentes, antes da chamada final: essa reorganização é da TASK-958 ("Responder às dúvidas antes do cadastro"), e a ordem atual (exemplo, pilares, recursos, Como funciona, demonstração, viagem, CTA) é intermediária de propósito.
- `#como-funciona` ainda tem os três passos antigos; os dois percursos são da TASK-955.
- O lede da seção diz "ou faça as duas coisas", o que repete a frase do CTA final; deixei, porque é a mensagem dos dois pilares juntos.
- O título da seção usa `text-wrap: balance` só em `#pilares`, para não deixar "conta" sozinha numa linha no celular. Em navegador sem suporte, a quebra volta ao normal e nada se perde.
- A meta description da home segue a de antes (a metadata de busca é da TASK-959).
- Não verifiquei com leitor de tela nem com o aviso de cookies aberto (TASK-964).

## 12. Dois percursos em Como funciona (TASK-955)

**Critério** (tasks.md): com JavaScript desativado, acessar `#como-funciona` e ler as duas listas de três passos; o percurso individual dispensa grupo; conferir os atalhos por teclado. Plan §3, item 2: "Em `#como-funciona`, 'Comece do seu jeito' com duas listas ordenadas de três passos. Exibir ambas desde a carga, sem exigir grupo no percurso individual. Links internos identificam cada percurso."

**O que a conferência achou.** `#como-funciona` tinha "Como funciona em 3 passos simples", com três passos que só serviam ao grupo ("Crie seu grupo", "Adicione despesas", "Acerte as contas"), cada um com uma caixa tracejada com um ícone. Quem queria só controlar os gastos não tinha percurso nenhum nessa seção, embora o Specify §2.3 peça "passos para dividir despesas e para acompanhar gastos sem criar grupo". Só a home usava os estilos `.steps`, `.step`, `.step-number` e `.step-illustration` (conferido em todo o `site/`).

**Mudanças em `index.php` e `style.css`:**

| Onde | Antes | Depois |
|---|---|---|
| Dados PHP | `$steps`: 3 passos do grupo | `$journeys`: 2 percursos (`caminho-grupo`, `caminho-individual`) de 3 passos cada |
| Título da seção | H2 "Como funciona em 3 passos simples" | H2 "Comece do seu jeito" (com `aria-labelledby`). O texto de abertura começa por "Como funciona:", para o botão "Ver como funciona" do hero continuar levando a algo com esse nome. **O id `#como-funciona` foi preservado** |
| Atalhos | | `nav.journey-links` (com `aria-label`) e dois links, `#caminho-grupo` e `#caminho-individual`, com o mesmo texto do título de cada percurso |
| Percursos | Três `div.step` em colunas, com número, título, texto e caixa com ícone | Dois `article.journey` (cada um com H3 e `tabindex="-1"`) com uma `ol` de três `li` cada. O número vem de um contador CSS, então a lista continua ordenada no HTML |
| Chamada | | "Criar conta grátis" para `/app/cadastro` abaixo dos dois percursos |
| CSS | `.steps`, `.step*`, `.step-illustration` | `.journey-links`, `.journeys` (2 colunas; 1 coluna a partir de 960 px, o mesmo ponto do hero e dos pilares), `.journey`, `.journey-steps`, `.journey-step-body` |
| Hero, exemplo, pilares, recursos, demonstração, viagem, CTA final, `config.php`, `nav.php`, `footer.php` | | **Sem alteração** |

**Os passos.** O percurso do grupo mantém os três títulos de antes; só o segundo ganhou uma frase ("A sua parte aparece em Meus gastos, sem novo lançamento."), a mesma ligação que o hero e o exemplo já fazem. O individual é novo: **Crie sua conta** ("É grátis, não pede cartão e você não precisa criar nem entrar em um grupo."), **Lance o que você pagou** ("Em Meus gastos, adicione despesas à vista, parceladas ou fixas, como o aluguel que se repete todo mês.") e **Acompanhe o mês** ("Veja o total do mês e quanto foi para cada categoria, e filtre por origem. Só você vê.").

**Lastro das afirmações do percurso individual.**
- "Não precisa criar nem entrar em um grupo": `01-specify.md` §3.8 ("mês vazio com **Adicionar despesa** (também para quem não tem grupos)"), e o teste `MySpending.test.tsx:545` ("offers \"Adicionar despesa\" in an empty month, also for a user with no groups"), que li antes de escrever a frase.
- À vista, parcelada ou fixa: §3.8, item 183 (o lançamento privado tem os tipos do grupo).
- "Não pede cartão": Specify §2.1 ("informar que o cadastro dispensa cartão") e o texto do hero.
- "Filtre por origem": o filtro "Origem" de `SpendingFilters.tsx` (cada grupo e "Pessoal"). **Escrevi "filtre por origem" e não "veja a origem de cada gasto" de propósito**: não confirmei que a linha do extrato mostre a origem.

**Decisões de desenho.**
- **Sem abas, acordeão nem carrossel**, como o Plan manda: os dois percursos são texto estático, sem `hidden`, sem `role="tab"` e sem script dentro da seção. O verificador reprova se qualquer um aparecer.
- **As caixas tracejadas com ícone saíram.** Eram três caixas decorativas de 90 px; com seis passos, o espaço pesaria mais ainda. O número no círculo e o texto carregam o conteúdo.
- **O círculo do número passou de `--green` para `--green-dark`.** O branco sobre `--green` (`#16a673`) tem 3,12:1; sobre `--green-dark` (`#0a7a4f`), 5,37:1. O verificador calcula esse contraste a partir do `style.css`.
- **Nenhum atributo de medição.** O Plan §6.1 enumera os eventos (`signup_click`, `example_click`, `example_view`, `personal_spending_view`, `feature_preview_select`, `faq_open`) e a escolha de percurso não está entre eles; "Criar conta grátis" desta seção é uma posição de CTA para a TASK-963 decidir.

**O verificador discrimina.** Contra o `HEAD` (três passos antigos) ele reprova 19 de 33 itens. Nas nove mutações, na cópia da home nova, cada uma derrubou os itens esperados e nenhum outro: trocar o id do percurso individual (a ordem dos ids e os atalhos), fazer o individual mandar "Crie seu grupo e convide as pessoas." (a frase de dispensa, a ausência de "grupo" nos passos e o conteúdo esperado), dar um 4º passo ao grupo (a contagem e a ordem dos títulos), trocar `<ol>` por `<ul>` (a contagem de listas ordenadas), tirar a regra que empilha (o item de CSS), esconder o 2º percurso por CSS (o item de `display:none`), tirar o `tabindex` (o item do alvo de foco), voltar o círculo para `--green` (o contraste) e pôr `hidden` nos percursos (o item de elementos ocultos). Depois de restaurar a cópia, 33 de 33.

**Dois erros meus no verificador, achados na própria execução.** (1) A primeira versão marcou como falha a classe `journey-step-body`, porque `\bstep` casa depois do hífen; passei a comparar a classe inteira, e a falha era do verificador, não da página. (2) Dois itens do percurso individual ("nenhum passo manda criar grupo" e "não promete orçamento") passavam por vazio contra o `HEAD`, onde a lista nem existe; agora exigem os três passos antes de aceitar a ausência.

**Medição** (Chrome 159 headless, em px; a altura é a do cartão):

| Largura | Colunas | Cartões (largura × altura) | Atalhos | Seção |
|---|---|---|---|---|
| 320 | 1 | 272 × 593 e 272 × 595 | em 2 linhas | 1733 |
| 390 | 1 | 342 × 467 e 342 × 475 | em 2 linhas | 1436 |
| 640 / 641 | 1 | 592 × 373 / 593 × 373 | lado a lado | 1164 |
| 768 | 1 | 720 × 326 | lado a lado | 1070 |
| 960 / 961 | 1 / 2 | 912 × 326 e 912 × 302 / 445 × 396 e 445 × 396 | lado a lado | 1047 / 791 |
| 1440 | 2 | 554 × 373 e 554 × 373 | lado a lado | 768 |

Sem rolagem horizontal em nenhuma largura, nenhum texto vazando dos cartões, os seis passos visíveis em todas as larguras e a 320 e 1440 px **sem JavaScript**. Os atalhos têm 40 px de altura. Chegando por `/#caminho-individual`, o cartão cai a 16 px do topo a 390 e 1440 px; por `/#como-funciona`, a seção começa no topo, como antes. Contraste (sobre `#ffffff`): texto 15,52:1, título 15,39:1, atalhos 5,37:1, número no círculo 5,37:1.

**Teclado, com eventos reais** (`Input.dispatchKeyEvent`, a 1440 e 390 px, com e sem JavaScript; as quatro execuções deram o mesmo resultado):

| Tecla | Onde o foco foi parar |
|---|---|
| (início) | O link "Ver como funciona" do hero |
| Enter | A página vai para `#como-funciona`. O elemento ativo continua sendo o `<body>` (a seção não é focável), mas o Tab seguinte parte do alvo da âncora |
| Tab | Atalho "Dividir despesas em grupo", com anel de foco de 2 px visível e dentro da tela |
| Tab | Atalho "Acompanhar os seus gastos, sem grupo", idem |
| Enter | URL `#caminho-individual`; o foco vai para o próprio `article#caminho-individual`, com anel visível, a 16 px do topo |
| Tab | "Criar conta grátis" (`/app/cadastro`), a primeira coisa focável depois do percurso |
| Shift+Tab | Volta ao atalho "Acompanhar os seus gastos, sem grupo" |

**Custo de espaço, assumido.** `#como-funciona` media 1036, 1013, 902 e 443 px a 320, 390, 768 e 1440 px; agora mede 1733, 1436, 1070 e 768: **+697, +423, +168 e +325 px**. A página inteira passa de 7245 para 7943 px a 320 px (+9,6%) e de 3921 para 4245 px a 1440 px (+8,3%). Seis passos em dois cartões ocupam mais que três passos com caixas decorativas, mas o ganho é o objetivo da task: quem não quer grupo passa a ter um caminho próprio, sempre visível. Se pesar, o caminho é tirar a segunda frase do lede ou encurtar os textos dos passos.

**Limites e observações.**
- **Só testei no Chrome.** O comportamento de "o Tab seguinte parte do alvo da âncora", depois do Enter em "Ver como funciona", é o do Chrome; não verifiquei Firefox nem Safari. O `#como-funciona` não é focável (`tabindex`) e continua como estava; o `#exemplo` já era (PR #279). Tornar a seção focável emolduraria a página inteira com o anel de foco, e mudar isso não era desta task.
- Não verifiquei com leitor de tela nem com o aviso de cookies aberto (TASK-964).
- O 2º atalho quebra em duas linhas a 320 px (o título é longo). Segue legível, sem estourar.
- `#beneficios` e a demonstração seguem onde estavam; a posição final dos recursos é da TASK-958, e a captura e as figuras, da TASK-956.
- A meta description da home segue a de antes (a metadata de busca é da TASK-959).

## 13. Demonstração do produto (TASK-956)

**Critério** (tasks.md): conferir `app-home.png` (recapturada) e as duas capturas pessoais com legendas, textos alternativos, dimensões, carregamento tardio e acesso ampliado por teclado sem JavaScript. Plan §3, item 3: usar a `app-home.png` recapturada e acrescentar "Por dia" e "Por categoria", em figuras com legendas, seleção por links de âncora e acesso à imagem ampliada, "todas as telas continuam acessíveis por teclado e sem script, sem carrossel automático".

**O que a conferência achou.** Os três arquivos já existiam desde a TASK-947 (§4), mas só `app-home.png` estava na página, numa seção sem id ("Veja como o grupo acompanha as despesas") com o texto alternativo antigo ("Painel do Shared Expense com totais do ciclo, lista de despesas e saldos por pessoa."), que não diz o que a imagem nova mostra. As duas telas de Meus gastos não eram usadas em página nenhuma. **Não refiz capturas:** reabri os três PNG nesta sessão e o conteúdo é o que a §4 descreve, sem e-mail, token, chave Pix nem QR Code (só os nomes fictícios Ana, Bruno e Carla).

**O que li nas imagens** (a base dos textos; o verificador só confere se alt, legenda e exemplo da home concordam entre si, **não** compara com os pixels):
- `app-home.png`: tela "Despesas" do grupo Casa, 01 de dez. a 31 de dez., ciclo em andamento; total R$ 300,00, pago R$ 0,00, a pagar R$ 300,00; uma despesa, Supermercado, 18 de dez., credor Ana, "Pendente"; saldo com Ana R$ 200,00 a receber e Bruno R$ 100,00 a pagar (o cartão da Carla fica abaixo do recorte).
- `app-meus-gastos-por-dia.png`: Meus gastos da Ana em dezembro de 2026, "Por dia", total R$ 270,00, cinco linhas (Farmácia 45, Padaria 25, Ônibus 60, Supermercado 100, Cinema 40 = 270), o Supermercado marcado como "Casa".
- `app-meus-gastos-por-categoria.png`: "Por categoria", Alimentação R$ 125,00 aberta (Padaria 25 + Supermercado 100), Transporte 60, Saúde 45 e Lazer 40 (= 270).

**Mudanças em `index.php` e `style.css`:**

| Onde | Antes | Depois |
|---|---|---|
| Dados PHP | | `$screens`: 3 telas (id, arquivo, `width`/`height` do PNG, rótulo do atalho, texto do link ampliado, alt, legenda) e `$nbsp`, que troca "R$ " por "R$" + espaço não separável nos alts e legendas (para o valor não se partir entre o símbolo e o número; é prevenção, não vi a quebra acontecer) |
| Seção | sem id, H2 "Veja como o grupo acompanha as despesas", uma `figure.product-preview` | `section#demonstracao` (`aria-labelledby`), H2 "Veja as telas do aplicativo", lede dizendo que são telas reais com dados fictícios do mesmo mês e que cada imagem abre ampliada em outra aba |
| Atalhos | | `nav.preview-links` (`aria-label` "Escolha uma tela") com 3 links de âncora: "Despesas do grupo", "Meus gastos por dia", "Meus gastos por categoria" |
| Figuras | uma imagem | três `figure.screen` (`id` + `tabindex="-1"`, para o foco ir para a figura ao seguir o atalho), cada uma com `img`, `figcaption` e o link "Ver ... ampliad(a/o)" para o PNG, com `target="_blank"` e `rel="noopener"`. Todas aparecem desde a carga: **sem abas, sem carrossel e sem script** |
| CSS | `.product-preview` | `.screens` (2 colunas; 1 coluna até 960 px), `.screen` (`scroll-margin-top: 1rem`), `.screen-wide` (a do grupo ocupa a linha inteira, no máximo 56rem), `.screen img` (mesma borda e sombra de antes), `.screen figcaption`, `.screen-zoom a` (`--green-dark`, sublinhado, 600). Os atalhos reaproveitam o visual de `.journey-links`. Até 960 px as telas altas ficam em no máximo 40rem |
| `header.php` e os PNG | | **Sem alteração.** `app-home.png` continua com 1349 × 592 px, o mesmo que o `header.php` declara na imagem social (o verificador lê o PNG e o `header.php` e exige que batam); o `og:image:alt` ("Tela inicial do Shared Expense com o resumo de despesas do grupo.") segue verdadeiro |

**Decisões de desenho.**
- **Todas as telas à vista, sem aba nem seletor.** "Seleção por links de âncora" ficou como atalhos que levam a cada figura; nada some, e sem JavaScript funciona igual.
- **Imagem ampliada = link para o próprio PNG, em outra aba.** Sem lightbox nem diálogo (exigiriam script). O link tem texto próprio por tela, para não haver três "ampliar" iguais. O navegador dá o zoom nativo e, no celular, o pinça.
- **Legenda diz o que o recorte não mostra.** A do grupo informa que a Carla "fica abaixo do recorte"; sem isso, quem soma R$ 200,00 + R$ 100,00 estranha o terceiro devedor do exemplo.
- **Legenda e alt não se repetem.** O alt descreve a tela; a legenda dá o sentido (de onde vêm os valores, ligação com o exemplo do supermercado). O verificador exige alt único, de 40 a 260 caracteres, sem "Imagem de", e legenda diferente do alt.
- **Nenhum atributo de medição.** O Plan §6.1 prevê `feature_preview_select`; os atalhos desta seção são os controles que a TASK-963 vai instrumentar, e a decisão é dela.

**O verificador discrimina.** Contra o `HEAD` (uma figura só) ele reprova 22 de 42 itens. Nas catorze mutações, na cópia da home nova, cada uma derrubou os itens esperados e nenhum outro: M7 (âncora quebrada), M11 (arquivo trocado) e M12 (alt duplicado) derrubaram dois, as outras onze derrubaram um. Uma versão anterior do verificador **quebrava** com `IndexError` contra o `HEAD` em vez de reprovar (acessava o alt de figuras que não existiam); corrigi para completar a lista, e foi essa a execução que deu 20 de 42.

**Medição** (Chrome 159 headless, em px; larguras da caixa da imagem, com a borda de 1 px; a seção inteira na última coluna):

| Largura | Colunas | Grupo | Por dia | Por categoria | Seção |
|---|---|---|---|---|---|
| 320 | 1 | 272 × 120 | 272 × 237 | 272 × 202 | 1728 |
| 360 | 1 | 312 × 138 | 312 × 272 | 312 × 231 | 1786 |
| 390 | 1 | 342 × 151 | 342 × 298 | 342 × 253 | 1730 |
| 640 | 1 | 592 × 261 | 592 × 515 | 592 × 438 | 2073 |
| 641 | 1 | 593 × 261 | 593 × 516 | 593 × 439 | 2075 |
| 768 | 1 | 720 × 317 | 640 × 557 | 640 × 473 | 2084 |
| 960 | 1 | 896 × 394 | 640 × 557 | 640 × 473 | 2162 |
| 961 | 2 | 896 × 394 | 445 × 387 | 445 × 329 | 1403 |
| 1024 | 2 | 896 × 394 | 476 × 414 | 476 × 352 | 1407 |
| 1280 | 2 | 896 × 394 | 554 × 482 | 554 × 410 | 1475 |
| 1440 | 2 | 896 × 394 | 554 × 482 | 554 × 410 | 1475 |

Sem rolagem horizontal em nenhuma largura nem sem JavaScript (320 e 1440 px), nenhuma legenda vazando da figura, os atalhos com 40 px de altura (3 numa linha a partir de 768 px; a 640 e 641 dois e um, e a 320 a 390 um por linha). **A proporção renderizada bate com a declarada** (`width`/`height`) dentro de 1 px de altura nas 13 medições (a primeira rodada marcou "falso" a 320, 360 e 390 px porque eu comparava a caixa com a borda de 1 px e arredondava; a conta correta é na área interna). **Nenhuma imagem passa do tamanho natural.**

**Carregamento tardio.** Na carga a 390 e 1440 px (viewport de 900 px, com a seção em y = 5203 e 2695), **nenhum dos três PNG foi pedido**; as imagens estavam com `naturalWidth` 0. Ao rolar até a seção os três chegaram e as dimensões naturais saíram como o arquivo (1349 × 592, 1069 × 930 e 1069 × 790). **CLS = 0** rolando a página inteira a 390 px (8298 px de altura) e a 1440 px (5114 px), com as três imagens carregando no caminho: o `width`/`height` reserva o espaço. Os três `<img>` têm `loading="lazy"` e `decoding="async"`; a seção fica abaixo da dobra em todas as larguras medidas, por isso as três usam `lazy`. Chegando por `/#tela-por-dia` a figura cai a 16 px do topo a 390 e 1440 px.

**Teclado, com eventos reais** (`Input.dispatchKeyEvent`, a 1440 e 390 px, com e sem JavaScript; as quatro execuções deram o mesmo resultado):

| Tecla | Onde o foco foi parar |
|---|---|
| (início) | O atalho "Meus gastos por dia" |
| Enter | URL `#tela-por-dia`; o foco vai para a própria `figure#tela-por-dia`, com anel de 2 px visível, a 16 px do topo |
| Tab | O link "Ver Meus gastos por dia ampliado", dentro da tela, com anel de foco |
| Enter | Abre **uma aba nova** com `/assets/app-meus-gastos-por-dia.png` (conferido por `Target.getTargets`); o foco continua no link |
| Tab | O link "Ver Meus gastos por categoria ampliado" |
| Shift+Tab (2x) | Volta ao link do "por dia" e depois ao "Ver a tela do grupo ampliada" |

**Custo de espaço, assumido e maior que o das tasks anteriores.** A seção media 419, 406, 529 e 606 px a 320, 390, 768 e 1440 px; agora mede 1728, 1730, 2084 e 1475: **+1309, +1324, +1555 e +869 px**. A página inteira passa de 7943 para 9251 px a 320 px (+16.5%), de 6974 para 8298 a 390 (+19.0%), de 5548 para 7104 a 768 (+28.0%) e de 4245 para 5114 a 1440 (+20.5%). É o preço de manter as três telas visíveis sem aba nem carrossel. **Decisão sua**, se achar caro: dá para reduzir deixando só a tela do grupo à vista e as duas de Meus gastos em `details`, ou limitando a altura das telas altas; nenhuma das duas foi feita porque o Plan pede as três à vista.

**Limites e observações.**
- **No celular as telas são miniaturas.** A 320 px a tela do grupo ocupa 20% do tamanho do arquivo e as de Meus gastos 25%; a 390 px, 25% e 32%; a 1440 px, 66% e 52%. O texto dentro das imagens não se lê nas larguras pequenas; quem lê é o alt, a legenda e o link ampliado.
- O link ampliado abre em outra aba; **o texto de cada link não diz isso** (o lede diz uma vez). Acrescentar "(abre em outra aba)" a cada um é uma escolha de redação que não fiz.
- **Só testei no Chrome.** Não verifiquei Firefox nem Safari, nem leitor de tela, nem com o aviso de cookies aberto (TASK-964).
- O limiar de carregamento tardio é do navegador (no Chrome, distância à janela); com uma janela bem mais alta que 900 px, ou rolando rápido, as imagens chegam antes. Não medi isso nem o carregamento em campo.
- Os textos descrevem as imagens da §4; se alguém recapturar, é preciso refazer alt e legenda (um comentário no `$screens` avisa).
- `#beneficios` e `#viagem` seguem onde estavam; a posição final dos recursos é da TASK-958.
- A meta description da home segue a de antes (a metadata de busca é da TASK-959).

## 14. Cenários de uso (TASK-957)

**Critério** (tasks.md): após as figuras, verificar casais, casa com conta fixa e compra parcelada, uso individual e viagens; separar o rateio parcial da viagem de R$ 900 com R$ 300 por pessoa e Pix de Carla para Ana pelo banco; omitir guias sem destino. Plan §3, item 4, e Specify §2.3: manter a viagem de R$ 900, separar visualmente outro passeio em que só parte do grupo divide um gasto e, na casa, exemplificar aluguel fixo e compra parcelada.

**De onde vêm as regras dos exemplos** (li antes de escrever números): `manual.php` §5 e §6 (tipos fixa, parcelada e à vista; "Quem participa desta despesa?"; rateio parcial; parcelas; saldos), `docs/sdd/01-specify.md` §3.4 e §3.8 (divisão sempre igual entre os participantes escolhidos; Meus gastos só para quem participa; lançamentos privados) e §5 (pesos por membro estão **fora do escopo**). Por isso nenhum cartão promete divisão por renda ou por peso, e o texto da seção diz que o valor é dividido **igualmente** entre quem participa. O rótulo "Quem participa desta despesa?" confere com `ExpenseForm.tsx:317`.

**O que a página tinha.** Uma seção `#viagem` (H2 "Uma viagem em grupo, na prática") com o exemplo de R$ 900 num cartão de 36rem, deixada pela TASK-950 como semente. Os verificadores das TASKs 950, 954, 955 e 956 exigem que `#viagem` exista, preserve o texto original, venha depois da demonstração e antes da chamada final.

**Mudanças em `index.php` e `style.css`:**

| Onde | Antes | Depois |
|---|---|---|
| Dados PHP | | `$scenarios` (3 cartões) e `$trips` (2 exemplos de viagem), cada um com id, título, abertura, rótulo, linhas de valores, resultado e link opcional. `$scenarioCard` imprime todos com a mesma marcação (H3 nos cenários, H4 dentro de "Viagens"); os valores passam por `$nbsp`. Um comentário amarra os números ao manual e ao Specify e avisa que não há guia publicado |
| Seção | `section#viagem`, H2 "Uma viagem em grupo, na prática" | `section#cenarios` (`aria-labelledby`), H2 "Casais, casas, viagens e uso individual", com abertura dizendo que os exemplos são fictícios e que o valor é dividido igualmente entre quem participa |
| Cartões | | `article.scenario` por cenário: título, abertura, rótulo "Exemplo fictício: ...", lista de termo e valor, resultado em duas linhas e, na base, um link para o manual |
| Viagens | o exemplo de R$ 900 | `section#viagem` (H3 "Viagens") **dentro** de `#cenarios`, com `.trip-examples` e dois cartões irmãos (H4): "Fim de semana com amigos" (o original, texto intacto) e "Passeio de barco só de quem foi" (rótulo "Outro exemplo fictício: só parte do grupo divide") |
| CSS | `.home-page .scenario-example` | `.scenarios` (3 colunas; 1 até 960 px, cartões de até 36rem centralizados), `.scenario`, `.scenario-trips` (linha inteira), `.trip-examples` (2 colunas; 1 até 960 px), `.scenario-link a` (verde escuro, sublinhado); no celular o cartão usa `padding: 1.15rem` e o espaço entre cartões cai para 1rem; o título da seção usa `text-wrap: balance`, como o dos pilares. O `.scenario-example` antigo foi removido |

**Os cinco exemplos** (todos fictícios; a conta de cada um fecha e o verificador a refaz):

| Cartão | Dados | Resultado |
|---|---|---|
| Casais (Lia e Davi) | Lia pagou o mercado, R$ 180, dividido entre os dois: R$ 90 cada | Davi deve R$ 90 à Lia; acerto via Pix pelo aplicativo do banco. A abertura diz que cada um anota em Meus gastos o que é só seu |
| Casa ou república (quatro moradores) | Aluguel fixo de R$ 2.000 por mês; geladeira de R$ 1.200 em 10x, parcela de R$ 120 | R$ 500 do aluguel (2.000 ÷ 4) e R$ 30 por parcela (120 ÷ 4) para cada um; a fixa se repete sozinha, as parcelas já ficam distribuídas nos meses seguintes e a parte de cada um aparece em Meus gastos |
| Uso individual | Aluguel fixo R$ 1.200; curso de R$ 900 em 6x (parcela de R$ 150); mercado à vista R$ 340 | Meus gastos soma R$ 1.690 (1.200 + 150 + 340) no mês em que as três contas caem; só a pessoa vê |
| Viagem original (Ana, Bruno e Carla) | Ana R$ 600, Bruno R$ 300, Carla R$ 0: R$ 900 no total, R$ 300 por pessoa | Carla transfere R$ 300 para Ana; Bruno já pagou a parte dele; Pix pelo aplicativo do banco |
| Passeio parcial (Elisa, Fábio, Gil e Helena) | Fábio pagou R$ 240 do passeio de barco; foram três: R$ 80 cada; Helena não foi: R$ 0 | Elisa e Gil devem R$ 80 cada ao Fábio, que tem R$ 160 a receber (240 − 80); Helena não deve nada e o gasto não entra em Meus gastos dela |

**Decisões de desenho.**
- **`#viagem` ficou aninhado em `#cenarios`.** Assim o id e o texto originais seguem onde os verificadores anteriores os esperam, e a seção ganha um assunto único com quatro cartões. Os oito verificadores anteriores (949 a 956) passaram sem alteração.
- **Ordem dos cartões: casais, casa, uso individual, viagens.** É a ordem do critério da task, e deixa a viagem, que tem dois exemplos, na linha de baixo.
- **Os dois exemplos de viagem não compartilham nome.** O original usa Ana, Bruno e Carla; o parcial usa Elisa, Fábio, Gil e Helena, e o texto de "Viagens" diz que são grupos diferentes e que **não se somam**. Sem isso, "Carla deve R$ 300 à Ana" e "Carla deve R$ 80 ao Bruno" pareceriam o mesmo acerto. O verificador exige que nenhum nome de um apareça no outro.
- **O Pix só aparece como "via Pix, pelo aplicativo do banco".** Nenhum cartão diz que o app transfere ou processa pagamento; o verificador exige essa frase em toda sentença com Pix.
- **Sem guias.** Não há guia publicado (o rascunho de viagem em grupo segue fora do ar). Nenhum link da página aponta para guia, e os quatro links da seção vão para âncoras do manual que o verificador confere no `manual.php` renderizado: `#saldos`, `#parcelas`, `#acompanhar-gastos` e `#rateio-parcial`.
- **Tudo à vista, sem script, imagem, `details`, ícone nem atributo de medição.** Os cartões não têm transição nem animação, então não há nada a reduzir em `prefers-reduced-motion`. Os links não são controles do Plan §6.1; a TASK-963 decide o que instrumentar.

**Compactação.** A primeira versão media 3306 px de seção a 390 px. Tirei as três notas soltas (a dos casais virou parte da abertura; as outras duas viraram a última frase do resultado), reduzi o respiro dos cartões no celular: **3018 px**. Os cartões continuam altos no celular porque cada um tem rótulo, lista, resultado e link.

**O verificador discrimina.** Contra o `HEAD` ele reprova 58 de 74 itens (os 16 que passam são, por exemplo, o H1 e o texto original da viagem, que já existiam). Nas trinta e cinco mutações da cópia, cada uma derrubou pelo menos o item esperado (M13, cartões fora de ordem, derrubou nove; M21, seção renomeada, derrubou vinte e seis). **Dois defeitos do próprio verificador, achados e corrigidos nesta rodada:** (1) contra o `HEAD` ele **quebrava** com `TypeError` (acessava o valor de linhas que não existiam) em vez de reprovar, e o primeiro resumo marcou "0 reprovados"; passei a completar as listas com pares vazios; (2) a mutação M21 apareceu como "não detectada" só porque o verificador quebrou com a seção ausente (`html.index` sem tratamento), e o driver contava quebra como "sem detecção"; o verificador agora não quebra e o driver separa "quebrou" de "não detectada" e aborta se o `HEAD` quebrar. A M32 falhou na preparação porque o comentário quebra de linha no arquivo.

**Medição** (Chrome 159 headless, em px; "colunas" é a grade dos três primeiros cartões e a das viagens; a altura é a da seção inteira):

| Largura | Colunas | Seção |
|---|---|---|
| 320 | 1 e 1 | 3534 |
| 360 | 1 e 1 | 3234 |
| 390 | 1 e 1 | 3018 |
| 640 | 1 e 1 | 2457 |
| 641 | 1 e 1 | 2617 |
| 768 | 1 e 1 | 2617 |
| 960 | 1 e 1 | 2617 |
| 961 | 3 e 2 | 1495 |
| 1024 | 3 e 2 | 1472 |
| 1280 | 3 e 2 | 1424 |
| 1440 | 3 e 2 | 1424 |

Sem rolagem horizontal em nenhuma largura nem sem JavaScript (320 e 1440 px), nenhum cartão com rolagem interna, **todo valor (`dd`) em uma linha só**; o termo (`dt`) quebra em até duas linhas nas larguras estreitas (a 961 px, com cartões de 288 px, a casa quebra os dois). Os links têm 35 px de altura (24 px é o mínimo do WCAG 2.2); o mais longo, "Como funciona o rateio parcial", cabe em uma linha a 320 px (224 px de largura). A primeira rodada marcou esse link com 61 px a 320 px (duas linhas) e o respiro do cartão no celular foi reduzido depois disso. No desktop o cartão dos casais fica com espaço vazio entre o resultado e o link (o link fica na base para alinhar os três); é o preço do alinhamento. Contraste: rótulo `--green-dark` sobre branco 5,37:1; texto do resultado (`--text`) sobre `--green-soft` 13,7:1; abertura de "Viagens" (`--text-muted` sobre `--bg-soft`) 4,53:1, acima de 4,5:1 por pouco (é a mesma combinação do `.section-lede` das outras seções).

**Teclado, com eventos reais** (`Input.dispatchKeyEvent`, a 1440 e 390 px, com e sem JavaScript; as oito execuções deram o mesmo resultado):

| Tecla | Onde o foco foi parar |
|---|---|
| (início) | O link "Ver Meus gastos por categoria ampliado", da demonstração |
| Tab (1 a 4) | "Como ler os saldos", "Como funcionam as parcelas", "Como acompanhar os gastos" e "Como funciona o rateio parcial", cada um com anel de foco de 2 px à vista |
| Tab (5) | "Criar conta grátis", da chamada final (nada mais é focável na seção: os cartões não são alvo de foco) |
| Shift+Tab (do primeiro link) | Volta ao "Ver Meus gastos por categoria ampliado" |
| Enter (no do rateio parcial) | Abre `manual.php#rateio-parcial` na **mesma aba** (nenhuma aba nova), com o parágrafo-alvo a 16 px do topo |

**Custo de espaço, assumido e o maior da feature até aqui.** A seção `#viagem` media 804, 680, 629 e 649 px a 320, 390, 768 e 1440 px; `#cenarios` mede 3534, 3018, 2617 e 1424: **+2730, +2338, +1988 e +775 px**. A página inteira passa de 9251 para 11981 px a 320 px (+29,5%), de 8298 para 10636 a 390 (+28,2%), de 7104 para 9092 a 768 (+28,0%) e de 5114 para 5890 a 1440 (+15,2%). **Somado à TASK-956**, a home cresceu de 7943 para 11981 px a 320 px (+50,8%), de 6974 para 10636 a 390 (+52,5%), de 5548 para 9092 a 768 (+63,9%) e de 4245 para 5890 a 1440 (+38,8%), antes de a TASK-958 acrescentar privacidade e dez perguntas. **Decisão sua**, se achar caro: (a) manter como está, o que o Plan pede; (b) deixar à vista só a viagem e os casais e pôr casa e uso individual em `details`; (c) cortar a abertura de cada cartão (cerca de 60 px por cartão no celular); (d) 2 colunas entre 641 e 960 px para os três primeiros cartões, que economizaria algumas centenas de pixels em tablet e nada no celular. Nenhuma foi feita; a (d) exigiria um terceiro ponto de quebra (hoje só há 960 e 640 px).

**Limites e observações.**
- **Os números vêm do manual e do Specify, não de uma execução do app.** Não criei no app um grupo de quatro com aluguel fixo e geladeira em 10x para ver as parcelas de R$ 30; a regra está escrita no manual (`#parcelas`, com o mesmo exemplo) e no Specify §3.4/§3.8. Também não conferi no app em que mês cai a primeira parcela de um lançamento pessoal: o texto diz "no mês em que as três contas caem" justamente para não afirmar isso, e o Specify §3.8 só diz que a 1ª ocorrência é a data do lançamento.
- O verificador confere a aritmética, a consistência entre os textos, a ordem, os links, as promessas proibidas e o CSS. **Não confere se a regra descrita é a do produto.**
- **Só testei no Chrome.** Não verifiquei Firefox nem Safari, nem leitor de tela, nem com o aviso de cookies aberto (TASK-964).
- Os nomes (Lia, Davi, Elisa, Fábio, Gil, Helena) são fictícios; não conferi se coincidem com algum usuário de teste.
- A posição final de `#beneficios` (recursos) continua sendo da TASK-958; a meta description da home segue a de antes (TASK-959); nenhum dos novos elementos foi instrumentado (TASK-963).
- Ids novos: `cenarios`, `cenario-casais`, `cenario-casa`, `cenario-individual`, `viagem-todos` e `viagem-parcial`, mais os `-titulo` de cada um. `trip-example-title` deixou de existir (ninguém o referenciava).

## 15. Privacidade e perguntas frequentes (TASK-958)

**Critério** (tasks.md): conferir a privacidade e o link à política antes das dez perguntas do Specify §2.3; abrir e fechar cada resposta com teclado e sem script; verificar o limite configurado e a diferença entre participação, pagamento e quitação. Plan §3, item 5: resumir recursos complementares, distinguir informações de grupo de lançamentos privados, ligar à política de privacidade e renderizar as dez perguntas com `details` e `summary` nativos antes do CTA final, sem prometer metas de orçamento nem processamento de pagamentos.

**De onde vêm as respostas** (li antes de escrever): `site/src/legal/privacidade.php` (§2 dados coletados, §4 compartilhamento, §6 direitos e consentimento), `manual.php` (convidar, chave Pix, lançar despesa, entender a divisão, pagar, acompanhar os gastos e as perguntas do manual) e `docs/sdd/01-specify.md` §3.8 e regra 10 da seção 4. As duas frases mais sensíveis são as da política: mesmo com a exibição desligada, quem divide um grupo com você ainda consegue gerar um código de pagamento Pix que contém a sua chave; e, enquanto você não aceitar a medição, nenhum cookie de medição é criado e nenhum dado é enviado ao Google.

**O que a página tinha.** A faixa `#beneficios` ("Mais recursos para o dia a dia") logo depois dos pilares, deixada ali pelas TASKs 954 a 957 até a TASK-958 decidir a posição final. Nenhuma seção de privacidade nem de perguntas na home (as perguntas existiam só em `manual.php`, como `.faq` e `.faq-item`).

**Mudanças em `index.php` e `style.css`:**

| Onde | Antes | Depois |
|---|---|---|
| Ordem das seções | exemplo, pilares, recursos, Como funciona, demonstração, cenários, chamada final | exemplo, pilares, Como funciona, demonstração, cenários, **recursos, privacidade, perguntas**, chamada final. `#beneficios` mantém o conteúdo, o id e o contêiner `#recursos` |
| Fundos | `#pilares` com `section-soft` | `#pilares` liso. Sem a faixa de recursos no meio, `#como-funciona` ficaria colado a outra seção `soft`. Agora alternam: pilares liso, Como funciona `soft`, demonstração lisa, cenários `soft`, recursos lisa, privacidade `soft`, perguntas lisa |
| Dados PHP | | `$limit` (inteiro do `config.php`), `$policy` (rótulo e destino lidos do `footer_nav`), `$privacy` (2 cartões de 3 itens) e `$faq` (10 entradas: id, pergunta, 1 a 2 parágrafos e 1 link). Um comentário amarra as respostas à política, ao manual e ao Specify |
| `#privacidade` | | H2 "Privacidade: quem vê o quê"; cartões "O que o seu grupo vê" e "O que só você vê"; nota de medição (Google Analytics só com aceite); frase final com o link da política |
| `#duvidas` | | H2 "Perguntas frequentes"; um `<details class="faq-entry" id="faq-…">` por pergunta, com `<summary>` (só o texto) e `.faq-answer`; fecho "Outra dúvida?" com o manual e o Contato |
| CSS | | Bloco "Privacidade e perguntas frequentes (TASK-958)": `.privacy-grid`, `.privacy-card`, `.privacy-list`, `.privacy-note`, `.faq-list`, `.faq-entry`, `.faq-answer`, `.faq-more`; seta em `::after`; `text-wrap: balance` nos dois títulos; regras a 960 e 640 px. `.faq` e `.faq-item` (manual) ficaram idênticos |

**As dez perguntas** (ordem do Specify §2.3; os exemplos com nome dizem "Exemplo fictício"):

| Id | Pergunta | O que responde | Fonte |
|---|---|---|---|
| `faq-produto` | O que é o Shared Expense? | Dividir despesas e controlar os próprios gastos na mesma conta; funciona no navegador do computador e do celular | manual (celular), Specify §3.8 |
| `faq-sem-grupo` | Preciso criar um grupo para usar? | Não: o Meus gastos funciona sem grupo, com gastos à vista, parcelados ou fixos | manual (perguntas), Specify §3.8 |
| `faq-divisao` | Como o valor é dividido? | Igualmente entre quem você marca, sem peso por pessoa, e o pagador pode ou não participar. Exemplo: R$ 300 entre Ana, Bruno e Carla, R$ 100 cada | manual §6, Specify §4 regra 3 |
| `faq-lancamento-duplicado` | Preciso lançar a mesma compra no grupo e no Meus gastos? | Não: a parte entra sozinha, no mês da despesa; lançar de novo ali conta duas vezes no total | Specify §3.8 |
| `faq-pagamento-integral` | Paguei a compra inteira. O gasto é todo meu? | Não. Participar define a parte, pagar é adiantar, acertar é devolver. Ana pagou R$ 300: R$ 100 em Meus gastos, R$ 200 a receber, e o acerto não muda o gasto | Specify §2.2 e §3.8 |
| `faq-visibilidade` | Quem vê o que eu lanço? | O grupo só para os membros; Meus gastos privado (nem membros nem administradores); Pix e WhatsApp visíveis e a chave dentro do código Pix | política §4, manual §4 |
| `faq-categorias` | Posso escolher a categoria de cada gasto? | A despesa de grupo sugere, cada participante troca só para si; as seis categorias | Specify §3.8, manual §5 |
| `faq-parcelas` | Como funcionam as despesas parceladas e fixas? | Parcelas distribuídas nos meses seguintes e divididas igualmente; fixa se repete. Geladeira de R$ 1.200 em 10x: R$ 120, e R$ 30 por parcela entre quatro | manual §6 |
| `faq-pix` | O aplicativo faz o Pix por mim? | Não: gera QR Code e Pix Copia e Cola, quem deve paga pelo aplicativo do próprio banco; não recebe, não guarda e não repassa dinheiro; o comprovante pode ser anexado | manual §4 e §7 |
| `faq-gratuidade` | É grátis? | Sem custo e sem cartão; cria até o limite do `config.php` (hoje 3) e participa de quantos for convidado, sem contar no limite; o plano Pro está "em breve" e não pode ser contratado | `config.php`, manual §2 |

**Decisões de desenho.**
- **Participação, pagamento e quitação.** A resposta de `faq-pagamento-integral` define as três coisas em frases curtas: "Participar define a sua parte do gasto. Pagar é adiantar o dinheiro da conta. Acertar é devolver o valor a quem adiantou." O site usa "acerto" para a quitação. O verificador exige as três frases, os valores R$ 300, R$ 100 e R$ 200 e que o gasto continue em R$ 100 depois do acerto.
- **"Lançamento duplicado" é uma interpretação minha.** O Specify §2.3 só lista o assunto. Li como o risco que a própria abertura da página cria ("sem novo lançamento"): lançar de novo, em Meus gastos, uma compra que já está no grupo. O aviso de contar em dobro vem de o total de Meus gastos somar as cotas de grupo e os lançamentos privados (Specify §3.8). **Não** cobri "duas pessoas lançam a mesma despesa no grupo": o site não diz nada sobre isso e eu não verifiquei como o app trata.
- **`details` e `summary` nativos, nenhum aberto, sem script.** Abrem e fecham com Enter ou Espaço, e o navegador já anuncia o estado. O `summary` leva só o texto da pergunta: um título dentro dele perderia a semântica de título, então o H2 é o único título da seção. As perguntas não são independentes entre si (podem ficar várias abertas).
- **Seta em `::after`, foco por dentro.** O contorno do foco usa `outline-offset: -3px` para não ser cortado nem encostar no cartão vizinho; a pergunta aberta muda de fundo e de borda, então o estado não depende só da seta. A transição da seta só existe em `prefers-reduced-motion: no-preference`. Alvo de toque de 52 px (o mínimo do WCAG 2.2 é 24 px).
- **Ids estáveis `faq-*`.** Servem a links diretos (`/#faq-gratuidade`) e à TASK-963 (`faq_open`). Nenhum atributo de medição foi acrescentado.
- **A política vem do `footer_nav`.** O texto do link é exatamente o rótulo da configuração, como a TASK-953 exige, e o link vem **antes** da primeira pergunta.
- **A nota de medição só repete a política.** Google Analytics só com aceite, sem cookie nem dado enviado antes, e a escolha pode ser revista em "Preferências de cookies", no rodapé.
- **Sem marcação de FAQ em JSON-LD** (o Plan §5 não quer); a TASK-961 não a inclui.

**Defeitos achados e corrigidos nesta rodada.**
1. **Rótulo do link da política.** A primeira versão dizia "Ler a Política de Privacidade". O verificador da TASK-953 reprovou (`/` com um rótulo diferente do da configuração, 34 de 35). O texto do link passou a ser exatamente "Política de Privacidade", dentro de uma frase.
2. **"quê" sozinho numa linha a 390 px** no título de privacidade, achado na captura. Os dois títulos novos ganharam `text-wrap: balance`, e medi a última linha do título nas 11 larguras: a 320, 360 e 390 px quebra em "Privacidade:" e "quem vê o quê"; de 414 px em diante cabe em uma linha. O de perguntas só quebra a 320 px ("Perguntas" e "frequentes", uma palavra por linha).
3. **Do próprio verificador.** Quatro itens estavam errados e foram corrigidos (a ordem esperada de dois ids, uma pergunta contada como afirmação sobre o Pix, um limite de contagem de `R$` e uma comparação com `\r\n` num arquivo lido em modo texto). Sete itens passavam por vacuidade quando a seção não existia e foram endurecidos: contra o `HEAD` o verificador caiu de 26 para 19 itens aprovados, todos invariantes reais (H1, `#beneficios` intacto, contraste, chaves, `php -l`). A primeira execução contra o `HEAD` usou um servidor que não tinha subido (caminho com espaço) e marcou 18 de 80; foi descartada e refeita. Uma mutação (C16) falhou na preparação porque o trecho casava duas vezes, e foi refeita com contexto.

**Medição** (Chrome 159 headless, em px; sem rolagem horizontal em nenhuma largura, nenhuma pergunta com rolagem interna e nenhum texto sobre a seta):

| Largura | Colunas (privacidade) | Privacidade | Perguntas fechadas | Pergunta (`summary`) | Página |
|---|---|---|---|---|---|
| 320 | 1 | 1570 | 1201 | 52 a 87 px, até 3 linhas | 14752 |
| 360 | 1 | 1422 | 1109 | 52 a 66 px, até 2 linhas | 13609 |
| 390 | 1 | 1349 | 1109 | 52 a 66 px, até 2 linhas | 13093 |
| 414 | 1 | 1256 | 1082 | 52 a 66 px, até 2 linhas | 12449 |
| 600 | 1 | 1035 | 992 | 52 a 52 px, até 1 linha | 11310 |
| 768 | 1 | 968 | 966 | 52 a 52 px, até 1 linha | 11026 |
| 900 | 1 | 968 | 966 | 52 a 52 px, até 1 linha | 10830 |
| 960 | 1 | 968 | 966 | 52 a 52 px, até 1 linha | 10801 |
| 961 | 2 | 743 | 966 | 52 a 52 px, até 1 linha | 7816 |
| 1100 | 2 | 743 | 966 | 52 a 52 px, até 1 linha | 7726 |
| 1440 | 2 | 718 | 966 | 52 a 52 px, até 1 linha | 7573 |

**Teclado, com eventos reais** (`Input.dispatchKeyEvent`, a 1440 e 390 px, com e sem JavaScript; as quatro execuções deram o mesmo resultado, com anel de foco de 2 px à vista em todas as paradas; nas execuções sem JavaScript o `nav.js` não rodou, conferido pela ausência do atributo `data-nav` no `<html>`):

| Tecla | Onde o foco foi parar e o que mudou |
|---|---|
| (início) | O link "Política de Privacidade" de `#privacidade` |
| Tab | O `summary` de "O que é o Shared Expense?", fechado |
| Enter | A resposta abre (1 aberta) |
| Tab | O link "Ver os recursos", dentro da resposta aberta |
| Tab | O `summary` de "Preciso criar um grupo para usar?", fechado |
| Shift+Tab (duas vezes) | Volta ao link "Ver os recursos" e depois ao primeiro `summary` |
| Espaço | A resposta fecha (0 abertas) |
| Espaço | A resposta abre |
| Enter | A resposta fecha |

**Âncoras** (390 e 1440 px, sem rolagem horizontal): `/#privacidade`, `/#duvidas`, `/#beneficios` e `/#recursos` chegam com a seção colada ao topo; `/#faq-gratuidade` chega com a pergunta a 16 px do topo a 390 px (a 1440 px o fim da página limita a rolagem e ela fica a 319 px) e **fechada**: o destino é a própria pergunta, que não se abre sozinha.

**Contraste:** pergunta (`--navy`) sobre branco 15,39:1 e sobre `--bg-soft` 14,65:1; resposta (`--text`) sobre `--bg-soft` 14,78:1; links e seta (`--green-dark`) sobre branco 5,37:1 e sobre `--bg-soft` 5,11:1 (a borda e a seta precisam de 3:1).

**Custo de espaço, assumido e a decidir** (altura da página inteira, em px; a feature inteira é medida contra a home de antes dela, `59f7e862df`, servida e medida do mesmo jeito):

| Largura | Antes da feature | Fim da TASK-957 | Agora | Esta task | Feature inteira | Perguntas com as dez abertas |
|---|---|---|---|---|---|---|
| 320 | 5529 | 11981 | 14752 | +2771 px (+23,1%) | +9223 px (+166,8%) | 4798 (página 18348) |
| 390 | 4956 | 10636 | 13093 | +2457 px (+23,1%) | +8137 px (+164,2%) | 4035 (página 16020) |
| 768 | 4158 | 9092 | 11026 | +1934 px (+21,3%) | +6868 px (+165,2%) | 2767 (página 12827) |
| 1440 | 2890 | 5890 | 7573 | +1683 px (+28,6%) | +4683 px (+162,0%) | 2667 (página 9275) |

Os "acumulados" da §14 (+50,8% a +38,8%) cobriam só as TASKs 956 e 957, partindo da home anterior à 956; este é o total da feature. A seção de perguntas fechada pesa 966 px no desktop e 1109 a 1201 px no celular; aberta, até 4798 px a 320 px. Quase todo o crescimento vem das tasks anteriores (demonstração, cenários e percursos): esta task soma +1683 a +2771 px. **Decisão sua**, se achar caro: (a) manter como está, o que o Plan pede, e medir de novo na TASK-966, quando a página estiver completa; (b) enxugar os dois cartões de privacidade para uma lista curta (estimativa minha, não medida: algumas centenas de px no celular); (c) tirar a faixa `#beneficios` da home, já que Recursos a repete (415 px no desktop e 805 px a 320 px); (d) reduzir as respostas mais longas. Nenhuma foi feita.

**Limites e observações.**
- **O texto vem da política, do manual e do Specify, não de uma execução do app.** O verificador confere frases-chave, aritmética, ordem, links, promessas proibidas e CSS; **não confere se a regra descrita é a do produto**.
- **A resposta do plano Pro ("em breve", não pode ser contratado) é texto fixo**, e o `config.php` o tem como "em breve" hoje. Se o Pro passar a ser vendido, a pergunta `faq-gratuidade` precisa mudar junto com Preços (entra no checklist de manutenção da TASK-962).
- **Só testei no Chrome.** Medi com o consentimento já decidido (negado), então o aviso de cookies não cobriu a página; com ele aberto, o rodapé fixo cobre a faixa inferior da janela, e é a TASK-964 que trata do acesso. Não verifiquei Firefox, Safari nem leitor de tela.
- O limite de grupos (3) é o do `config.php`; o verificador o lê de lá e a mutação com o número escrito à mão foi detectada. Não mudei o limite para testar um valor diferente nesta task (a TASK-952 já fez isso para Preços e a home).
- Nada foi instrumentado (TASK-963), e o título e a descrição de busca seguem os de antes (TASK-959).
- **Verificadores antigos atualizados.** Os de 954, 955, 956 e 957 tinham a ordem das seções escrita à mão com `#beneficios` antes de Como funciona; passei a esperar a ordem nova (a mudança é desta task, prevista no Plan §3, item 5). No de 957 o trecho de CSS dos cenários agora termina no bloco novo, para não incluir a transição da seta.
- Ids novos: `privacidade`, `privacidade-grupo`, `privacidade-pessoal`, `duvidas` e os dez `faq-*`, mais `privacy-title`, `faq-title` e os `-titulo` dos dois cartões.

## 16. Metadados de busca da home (TASK-959)

**Critério** (tasks.md): conferir o título aprovado e a descrição integrada em `index.php`, a canonical absoluta preservada e a ausência de alterações indevidas nas páginas internas. Plan §5, primeiro item, e Specify §2.5: usar o título "Dividir despesas e controlar gastos | Shared Expense" com a marca configurada; resumir divisão, acerto e integração na descrição; preservar `site_url` e `pagePath` para a canonical e a URL social; não criar rotas nem alterar sitemap ou robots. A parte do primeiro item que fala de metadados sociais próprios da home (`header.php`) e a imagem de 1200 × 630 são da TASK-960.

**O que a página tinha.** Título "Dividir despesas em grupo | Shared Expense" e descrição de 127 caracteres, "Divida despesas de viagens, da casa ou da república e controle os seus próprios gastos. Veja quem deve a quem e acerte via Pix." O título falava só de dividir em grupo, e a descrição não dizia que a parte do grupo entra sozinha no Meus gastos, que é a integração que a home passou a vender (TASK-949). O `header.php` já escreve `<title>`, `og:title` e `twitter:title` a partir de `$pageTitle`, as três descrições a partir de `$pageDescription` e a canonical a partir de `$config['site_url'] . $pagePath`: por isso **só `index.php` mudou em `site/`**.

**Mudanças em `index.php`:**

| Onde | Antes | Depois |
|---|---|---|
| `$pageTitle` | `'Dividir despesas em grupo | ' . $config['brand_name']` | `'Dividir despesas e controlar gastos | ' . $config['brand_name']`: "Dividir despesas e controlar gastos | Shared Expense", 52 caracteres |
| `$pageDescription` | 127 caracteres, viagens, casa e república | "Divida despesas entre quem participa, veja o saldo e acerte via Pix pelo banco. Sua parte entra sozinha no Meus gastos, que funciona sem grupo.": 143 caracteres |
| Comentário | | Três linhas amarrando a descrição ao texto visível da página (se uma afirmação deixar de valer, mudar junto) e ao limite de 160 caracteres e cerca de 900 px |
| `$pagePath` | `'/'` | `'/'` (intacto) |

**Decisões.**
- **Título.** É o texto aprovado no Specify §2.5, sem número nem promessa, com o separador " | " e a marca por último. Repete a proposta do H1 ("Divida as despesas. Controle seus gastos."): o verificador exige que cada palavra do título (fora a marca) tenha o mesmo radical no H1.
- **Descrição: quatro ideias, nesta ordem.** Divisão entre quem participa (Specify §3.4, divisão sempre igual entre os escolhidos), saldo, acerto via Pix pelo banco (o Pix sai do aplicativo do banco: a página já diz isso no pilar do grupo, no exemplo e na pergunta sobre o Pix) e a ligação com o Meus gastos, que também funciona sem grupo (pilares, percursos e FAQ). Nada de gratuidade, de limite de grupos, de valor em reais nem de orçamento ou metas.
- **Cada palavra de conteúdo da descrição existe no texto visível da página.** O verificador compara os radicais (5 letras) com o texto do `<body>`; uma descrição que acrescente um recurso que a página não tem (testei "PDF") reprova.
- **O tamanho foi medido, não só contado.** A primeira versão ("A sua parte entra sozinha no Meus gastos, que também funciona sem grupo") tinha 152 caracteres e **975 px** a 14 px em Arial (canvas do Chrome), acima da regra prática de cerca de 920 px; as últimas palavras, "sem grupo", são justamente a ideia que mais difere dos concorrentes e seriam as cortadas. Tirei "A" e "também": 143 caracteres e **910 px**. O título mede **475 px** a 20 px em Arial (a regra prática é cerca de 600 px). **São regras práticas que circulam, não números do Google**, e as fontes e larguras reais dos resultados de busca variam.
- **Duas alternativas descartadas por mudarem o sentido:** "...entra no Meus gastos sozinha, mesmo sem grupo" (sem grupo não há cota de grupo para entrar) e "...que serve sem grupo" (vago).
- **O que a descrição antiga dizia e a nova não diz:** "viagens, da casa ou da república". Os três usos seguem na página (a seção de cenários), mas deixaram de estar no trecho que aparece na busca. Acrescentar "viagens e casa" custaria cerca de 20 caracteres e passaria dos 160. **Decisão sua**, se preferir citar os usos em vez do "sem grupo".
- **`config.php` não mudou.** A descrição padrão da configuração ("Controle os seus gastos e divida despesas em grupo...") só vale para uma página que não defina a sua, e as nove definem (conferido por `grep` em `site/public/*.php`): ela não aparece em nenhuma. Mexer nela não é desta task e o verificador reprova a mudança.
- **Sem JSON-LD, sem imagem social nova, sem `README`.** São as TASKs 961, 960 e 962.

**Defeitos do próprio verificador, achados e corrigidos na primeira rodada.** (1) O item "resume a divisão entre os participantes" procurava "divida" em minúsculas e não achava "Divida" no início da frase (`re.I` faltando). (2) O item "o título não repete o texto antigo" procurava "Dividir despesas em grupo" no arquivo inteiro e reprovava porque esse é o título do primeiro pilar da home; passou a olhar só a linha de `$pageTitle`. Os dois reprovavam a página nova, ou seja, erravam para o lado seguro, e foram achados por isso.

**O verificador discrimina.** Na árvore nova passam 39 de 39; contra o `HEAD` (título e descrição antigos) passam 26 de 39, e os 13 reprovados são os que dependem do texto novo (título, os quatro itens de conteúdo da descrição, o H1 contra o título, a diferença do `<head>`, a mudança de título e descrição, a árvore, o recorte de `index.php`, e os três da fonte PHP). Os 26 que passam são invariantes (H1, canonical, imagem social, páginas internas, sitemap). Nas 41 mutações cada uma derrubou entre 1 e 11 itens (o máximo foi o segundo `<title>`). Três só foram pegas pela comparação da árvore `site/` com o `HEAD`: a descrição padrão da configuração, o arquivo novo em `site/` e (junto com a cópia de outra marca) o `og:site_name` escrito à mão; sem essa comparação a mudança em `config.php` passaria despercebida, porque nenhuma página usa o texto padrão.

**Medição no navegador interno** (`http://127.0.0.1:8090/`, lida do DOM):

| O que | Valor |
|---|---|
| `document.title` | "Dividir despesas e controlar gastos | Shared Expense" (igual a `og:title` e a `twitter:title`) |
| Descrição | 143 caracteres, igual em `description`, `og:description` e `twitter:description` |
| Canonical e `og:url` | `https://expense.novemax.com.br/` (a mesma do sitemap) |
| Tags | 1 `<title>`, 1 `description`, 1 canonical; `lang="pt-BR"` |
| Largura | título 475 px (20 px, Arial); descrição 910 px (14 px, Arial); antes: 401 px e 810 px |
| Páginas internas (amostra por `fetch`) | Recursos, Preços e Manual com os mesmos títulos e canonicals de antes |

O verificador compara as 8 páginas internas, o sitemap e o robots **byte a byte** com o `HEAD`: iguais.

**Limites e observações.**
- **Isto não garante posição, cliques nem prévia.** O Google pode reescrever título e descrição, e a mudança do título só vale depois que o site for reindexado. Não tenho acesso ao Search Console nem ao GA4 (sem registro em `docs/analytics/README.md` §7); não medi nada de busca.
- **As larguras são do canvas do Chrome com Arial**, uma aproximação da fonte dos resultados, não uma simulação deles.
- **A prévia social ainda mostra a imagem antiga** (a captura de 1349 × 592): é a TASK-960. As plataformas guardam a prévia em cache; depois do deploy pode ser preciso pedir nova leitura.
- O verificador confere o que está no HTML renderizado e no código; **não confere se "Pix pelo banco" é a forma como o produto descreve o acerto fora da home** (a conferência é contra o texto da própria home, que veio do manual).
- Só rodei no Chrome do navegador interno; os metadados não dependem do navegador.

## 17. Prévia de compartilhamento social (TASK-960)

**Critério** (tasks.md): conferir a imagem social de 1200 × 630 com marca e os valores R$ 300 e R$ 100, a URL absoluta, a descrição e as dimensões coerentes no `header.php`; verificar Open Graph e Twitter Card; manter a imagem padrão nas demais páginas. Plan §5, segundo item (e a parte do primeiro que manda permitir metadados sociais próprios da home no `header.php`): "Gerar uma imagem social local de 1200 × 630 px com marca e exemplo de R$ 300/R$ 100. Usar URL absoluta, dimensões reais e descrição nas tags Open Graph e Twitter Card. Preservar dimensões e descrição originais nas páginas que mantêm a imagem anterior."

**O que o `header.php` tinha.** Uma imagem só para todas as páginas, escrita à mão: `app-home.png`, `og:image:width` 1349, `og:image:height` 592 e a descrição "Tela inicial do Shared Expense com o resumo de despesas do grupo.", com um comentário dizendo que o asset de 1200 × 630 estava "registrado no backlog". Não havia `twitter:image:alt`. A captura do app tem proporção 2,28:1, e o formato que as plataformas costumam exibir é 1,91:1 (1200 × 630); nas que recortam ou redimensionam a imagem, a prévia perdia as bordas. Isso é o comportamento geral das plataformas, não conferido em cada uma.

**Mudanças:**

| Onde | Antes | Depois |
|---|---|---|
| `site/public/assets/og-home.png` | não existia | PNG RGB de 8 bits, sem alfa, 1200 × 630, **81.036 bytes**, gerado da fonte abaixo |
| `site/tools/og-home.html` | não existia | Fonte da imagem: HTML de 1200 × 630 com as cores, a fonte e o logotipo do site; o cabeçalho traz o comando do Chrome headless que gera o PNG e as regras de conteúdo. Fica fora de `site/public`, que é o que o deploy FTP publica (`deploy-site.yml`, `local-dir: site/public/`) |
| `header.php` | `app-home.png`, 1349, 592 e descrição fixos | `$ogImage`, `$ogImageWidth`, `$ogImageHeight` e `$ogImageAlt` saem de `$socialImage`, uma variável **opcional** da página (`file`, `width`, `height`, `alt`); sem ela valem os mesmos quatro valores de antes. `twitter:image:alt` só é emitida quando a página declara `$socialImage`. Comentário atualizado |
| `index.php` | | `$socialImage` com `og-home.png`, 1200, 630 e o alt, que leva `$config['brand_name']` |

**A imagem** (cada fato vem do `#exemplo` visível da home, que por sua vez vem do Specify §3.8):

| Elemento | Texto | Observação |
|---|---|---|
| Marca | logotipo + "Shared Expense" | o mesmo logotipo (`logo-expense.png`) e as mesmas cores da marca no site |
| Lema | "Divida as despesas. Controle seus gastos." | o H1 da home |
| Linha de apoio | "Controle e divisão de despesas" | `tagline` do `config.php` |
| Selo | "Exemplo fictício" | os exemplos com nome são declarados fictícios em toda a home |
| Cartão | "Ana pagou o supermercado", **R$ 300**, "Dividido igualmente entre Ana, Bruno e Carla", **R$ 100** "por participante" | divisão sempre igual (Specify §3.4); 300 ÷ 3 = 100 |
| Faixa do cartão | "A parte da Ana entra sozinha em Meus gastos." | a integração que a home vende (TASK-949 e TASK-950) |

Fora da imagem, de propósito: Pix, QR Code, e-mail e qualquer dado real. O Pix sai do aplicativo do banco e a imagem não deve sugerir que o app move dinheiro; a página já explica o acerto.

**Medidas do layout** (Chrome 159 headless, em px; o verificador as refaz a cada rodada):

| Item | Valor |
|---|---|
| Documento | 1200 × 630, sem rolagem; o logotipo carregou (591 × 546 de origem) |
| Contraste dos 12 textos | 15,39; 3,12; 15,39; 5,37; 4,76; 4,74; 14,78; 14,65; 4,53; 5,11; 14,78; 13,7 |
| Exigência | 4,5:1 para texto normal e 3:1 para texto grande (24 px ou mais, ou 18,66 px em negrito); todos passam, 11 deles são "grandes" |
| O menor contraste | 3,12:1, "Expense" em `--green` sobre branco, em negrito de 44 px (texto grande; é a mesma cor do logotipo do site, que o WCAG isenta de contraste) |
| Margens | todo texto fica entre x 72 e 1069 e y 59 e 576; o cartão, entre x 708 e 1128 e y 60 e 570: a mais de 50 px de cada borda |
| Recorte 2:1 | algumas plataformas tiram cerca de 15 px do alto e de baixo; nada fica nessa faixa |
| Menor texto | 20 px ("Exemplo fictício", em negrito); a 600 px de largura (metade) cai para 10 px |

**Duas correções de desenho, vistas na imagem antes de fechar.** A primeira versão tinha o lema em 68 px e quebrava em 4 linhas ("Divida as / despesas. / Controle seus / gastos."), e o cartão encostava nas bordas (41 e 589 px). Passei o lema para 56 px (duas linhas inteiras), o cartão para 420 px de largura e reduzi os espaços internos: cartão de 60 a 570 px.

**Gerar de novo dá o mesmo arquivo.** Três renderizações consecutivas de `og-home.html` produziram PNG idênticos byte a byte, e iguais ao publicado (sha256 `a114009cf254…`). O verificador regenera o PNG a cada rodada e exige bytes iguais, então a imagem não pode divergir da fonte sem ser vista (a mutação de um byte do PNG foi pega só por isso, e a de R$ 350 na fonte e as três de layout, também por isso).

**Descrição (alt).** "Exemplo fictício do Shared Expense: Ana pagou R$ 300 no supermercado e a compra foi dividida igualmente entre Ana, Bruno e Carla, R$ 100 por participante. A parte da Ana entra sozinha em Meus gastos. Divida as despesas. Controle seus gastos." (241 caracteres; usei como teto os 420 do Twitter Card.) É a mesma em `og:image:alt` e `twitter:image:alt`, descreve o que a imagem mostra, não começa por "Imagem de" e usa espaço comum no "R$ n" (uma `meta` não quebra linha, e um espaço não separável atrapalharia quem lê o código-fonte). O verificador exige que os valores do alt sejam exatamente os da fonte da imagem (R$ 300 e R$ 100) e que o alt não diga nada que a imagem não mostre (Pix, QR Code, transferência, orçamento, metas).

**Decisões.**
- **Variável opcional em vez de `if` por página.** Uma página que quiser imagem própria declara `$socialImage`, e só ela. O padrão não mudou nem na forma (os três números e o texto continuam no `header.php`), e a saída das 8 páginas internas é idêntica byte a byte.
- **`twitter:image:alt` só na home.** Acrescentá-la nas outras mudaria páginas que o Plan manda preservar; a lacuna das outras páginas (têm `og:image:alt`, não têm `twitter:image:alt`) já existia.
- **Sem `og:image:type`.** É opcional (o Plan pede URL, dimensões e descrição) e acrescentá-la mudaria as outras páginas.
- **As dimensões são declaradas, não lidas do arquivo em cada requisição.** É o mesmo critério das figuras da TASK-956 (largura e altura escritas, conferidas contra o arquivo pelo verificador); o `getimagesize` a cada visita custaria uma leitura de disco por requisição.
- **A fonte da imagem fica no repositório.** O Plan só pede a imagem, mas um PNG desenhado sem fonte não pode ser atualizado quando o exemplo da home mudar (o alt e o exemplo precisam mudar juntos). O comentário de `index.php` e o cabeçalho de `og-home.html` dizem isso; a TASK-962 (`site/README.md`) deve citar o arquivo.
- **O `app-home.png` continua sendo a imagem das demais páginas**, com 1349 × 592 e a descrição de antes, como o Plan manda. Ele é recortado em 1,91:1 por parte das plataformas; trocar as demais páginas pela imagem nova seria uma decisão de produto fora desta task (a imagem tem o exemplo e o lema da home, que não cabem em Recursos, Preços ou nas páginas legais).

**Defeitos do próprio verificador e do driver, achados e corrigidos.** (1) A comparação do `<head>` com o `HEAD` falhava por causa das quebras de linha CRLF (o `\n?` do padrão deixava um `\r` a cada tag removida); passou a normalizar CRLF antes. (2) O recorte do bloco `$socialImage` de `index.php` falhava pelo mesmo motivo e por deixar uma linha em branco a mais. (3) O driver de mutações caiu na mutação do alt vazio (a primeira versão quebrava a sintaxe do PHP e o driver tratou a resposta 500 como "servidor não subiu"): o driver passou a aceitar a resposta de erro como servidor no ar, e a mutação passou a esvaziar o alt sem quebrar o arquivo. (4) O verificador da TASK-956 lia `og:image:width` do código-fonte do `header.php` com um padrão que deixou de existir e **quebrou com `AttributeError`** em vez de reprovar; passou a ler o valor padrão de `$ogImageWidth` e `$ogImageHeight` e a não quebrar (devolve `0` se não achar).

**O verificador discrimina.** Na árvore nova passam 44 de 44; contra o `HEAD` passam 17 de 44 (27 reprovados, os que dependem da imagem nova: as tags, o PNG, a fonte, o alt, a árvore, o bloco de `index.php` e o layout). Os 17 que passam são invariantes (o `twitter:card`, as páginas internas, o sitemap e o robots, o corpo da home, o arquivo `app-home.png`). Nas 42 mutações cada uma derrubou de 1 a 11 itens (o máximo foi remover `$socialImage` da home).

**Regressão e o que mudou nos verificadores antigos.**
- 949, 950, 951, 952, 953, 954, 955, 957 e 958 passam sem alteração.
- **956:** o item "app-home.png tem as dimensões que o header.php declara" lia `og:image:width` do código; passei a ler o padrão de `$ogImageWidth`/`$ogImageHeight` (1349 e 592). Fica 41 de 42: o item reprovado, "header.php sem alteração", compara o arquivo com o `HEAD`, e a alteração do `header.php` é desta task (ele passa depois do commit, mas aí compara consigo mesmo e não prova nada).
- **959:** 34 de 39. Os cinco reprovados são os que comparam com o commit anterior (`<head>` só difere em título e descrição, árvore só difere em `index.php`, recorte de `index.php`, "título e descrição mudaram") e o que fixava a imagem social antiga ("intacta nesta task"). Os de conteúdo do título, da descrição, da canonical e do `og:url` passam todos.

**Navegador interno** (`http://127.0.0.1:8090/`): as 6 tags de imagem lidas do DOM batem com o esperado; a imagem foi baixada, decodificada em canvas e mede 1200 × 630 com o menor valor de alfa em 255 (opaca); amostras de cor: fundo (255, 255, 255), cartão (247, 250, 249) e faixa (227, 245, 236), as cores `--bg`, `--bg-soft` e `--green-soft`.

**Limites e observações.**
- **Não vi a prévia em nenhuma plataforma.** Facebook, LinkedIn, X e WhatsApp só leem a URL pública (`https://expense.novemax.com.br/assets/og-home.png`), que só existe depois do deploy, e as ferramentas de teste delas (Sharing Debugger, Post Inspector) são serviços externos que eu não usei. Verifiquei as tags, o arquivo, as proporções e as margens; **a aparência final em cada app é uma suposição baseada nas regras de 1,91:1 e de recorte 2:1.** Depois do deploy vale abrir a home por esses testadores, que também guardam cache e pedem nova leitura.
- A imagem foi renderizada com a fonte do Windows (Segoe UI) deste computador; como o PNG é fixo, a produção não depende de fonte. Quem regenerar em outra máquina pode obter pixels diferentes, e o verificador, que compara byte a byte, vai acusar: nesse caso, publicar o novo PNG junto.
- O alt descreve a imagem, mas **não confere se uma pessoa com leitor de tela entende a prévia**; não testei nenhum leitor.
- Em miniaturas pequenas (cerca de 300 px de largura), o texto de 20 px a 26 px vira cerca de 5 a 7 px e só o lema, os valores e a marca continuam legíveis; é o limite de qualquer imagem com texto.
- Não conferi, na documentação de cada plataforma, os limites de peso e de proporção; usei como critério a regra prática de ficar abaixo de 300 KB e em 1,91:1.

## 18. Dados estruturados da home (TASK-961)

**Critério** (tasks.md): decodificar a saída da home e verificar `WebSite` e `WebApplication` com IDs canônicos, idioma, marca e funcionalidades visíveis; testar o escape de caracteres e a ausência do bloco nas páginas internas. Plan §5, terceiro item: "Emitir apenas na home JSON-LD de `WebSite` e `WebApplication` com identificadores canônicos, nome, idioma, categoria financeira e recursos visíveis. Serializar com `json_encode`, escape de caracteres HTML e detecção de erro. Sem concatenação de conteúdo no script, avaliações fictícias ou marcação redundante de FAQ." Specify §2.5: dados estruturados "coerentes com o texto visível, sem avaliações inventadas".

**O que o site tinha.** Nenhum JSON-LD. O único `json_encode` do `header.php` serializa o ID do Google Analytics para um `<script>` de JavaScript, outro contexto de escape.

**Mudanças:**

| Onde | Antes | Depois |
|---|---|---|
| `site/src/helpers.php` | | `json_ld(array $data): string`: serializa o array e devolve o `<script type="application/ld+json">` pronto, ou `''` se a serialização falhar |
| `site/src/templates/header.php` | | Variável **opcional** `$structuredData` (como a `$socialImage` da TASK-960): se a página a declarou, imprime `json_ld($structuredData)` no `<head>`, depois das metas sociais; sem ela não sai nada |
| `site/public/index.php` | | `$homeUrl`, `$featureList` e `$structuredData`, definidos antes do include do header, com o comentário que diz de onde vem cada valor |

**O que sai** (a home, decodificada; os valores vêm da página e da configuração, nada é escrito duas vezes):

| Nó | Propriedade | Valor | De onde vem |
|---|---|---|---|
| (grafo) | `@context` | `https://schema.org` | |
| `WebSite` | `@id` | `https://expense.novemax.com.br/#website` | `site_url` + `$pagePath` (o canonical do header) + `#website` |
| | `url` | `https://expense.novemax.com.br/` | o mesmo canonical |
| | `name` | `Shared Expense` | `brand_name` (a mesma do `og:site_name`) |
| | `inLanguage` | `pt-BR` | o `<html lang>` e o `og:locale` |
| | `about` | `{"@id": "…/#webapp"}` | liga o site ao aplicativo |
| `WebApplication` | `@id` | `https://expense.novemax.com.br/#webapp` | canonical + `#webapp` |
| | `url` | `https://expense.novemax.com.br/` | a home, e não `/app/` (o robots bloqueia `/app/`) |
| | `name`, `inLanguage` | `Shared Expense`, `pt-BR` | como acima |
| | `description` | a descrição de busca da home | `$pageDescription` (TASK-959): a mesma da `meta description` e do `og:description` |
| | `applicationCategory` | `FinanceApplication` | "categoria financeira" do Plan |
| | `operatingSystem` | `Qualquer sistema com navegador` | a pergunta da home: "Funciona no navegador, no computador e no celular." |
| | `featureList` | 11 recursos, na ordem da página | os títulos dos itens dos dois pilares (8) e dos três cartões de "Mais recursos" (3), sem o ponto final |

Os 11 recursos: Registre quem pagou; Escolha quem participa; Veja o saldo de cada um; Acerte pelo banco; Total, categorias e origem; Gastos só seus; As suas cotas entram sozinhas; Só você vê; Fixas, parceladas e à vista; Histórico e relatórios; Pix com QR Code.

**Decisões.**
- **Serialização e escape.** O conteúdo é sempre um array PHP, e o `json_encode` faz o escape: nunca se monta JSON por concatenação de texto. `e()` **não** serve dentro de `<script>`: o conteúdo de um `<script>` não é decodificado como HTML, então `&quot;` chegaria literal e quebraria o JSON. O que fecha um `<script>` é `</script`, e as flags `JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS` e `JSON_HEX_QUOT` trocam `<`, `>`, `&`, `'` e `"` por `\uXXXX`, que o JSON decodifica de volta ao mesmo texto. Nenhum valor, nem um nome de marca com `</script>`, consegue fechar o bloco ou abrir outro. `JSON_UNESCAPED_UNICODE` e `JSON_UNESCAPED_SLASHES` só mantêm acentos e URLs legíveis no código-fonte; `JSON_PRETTY_PRINT` deixa o bloco legível para quem revisa a página e custa cerca de 0,5 KB (1.442 bytes contra 947 compacto, numa home de 44 KB).
- **Detecção de erro sem derrubar a página.** `JSON_THROW_ON_ERROR` faz a falha (UTF-8 inválido, estrutura funda demais) virar `JsonException`; o helper a captura, registra o motivo em `error_log` (a mensagem da exceção não repete o valor) e devolve `''`. A alternativa, deixar a exceção subir, derrubaria a home inteira (500) por causa de um bloco auxiliar. O custo é que a falha é silenciosa para quem visita: quem percebe é o verificador (a home sem bloco reprova) e, na hospedagem, o log de erros do PHP, que não sei onde fica.
- **Padrão da `$socialImage`.** A página declara o array e o header só imprime; o helper é genérico, mas só a home o usa (Plan: "apenas na home"). O verificador exige que nenhuma outra página declare `$structuredData` e que o único lugar do site com `application/ld+json` seja o helper (nada escrito à mão).
- **IDs canônicos.** `@id` = URL do canonical + `#website` e `#webapp`. `$homeUrl` repete a expressão `site_url` + `$pagePath` do `header.php` (o header só a calcula depois do include, e a página precisa dela antes); o verificador compara os `@id` com o `<link rel="canonical">` renderizado, e na cópia com outra marca e outra `site_url` os `@id` seguem a configuração.
- **`url` do aplicativo é a home**, que o robots deixa indexar. `/app/` exige login e o `robots.txt` o bloqueia ("sem conteúdo indexável").
- **Recursos tirados da página, não digitados de novo.** `featureList` vem dos títulos que a própria página exibe, então o JSON-LD não pode afirmar o que o texto visível não diz; o verificador confere os 11 contra o HTML renderizado, na ordem. Consequência: a redação é a da página, e alguns títulos ("Só você vê", "As suas cotas entram sozinhas") dizem pouco fora do contexto. Melhorar isso é mudar o texto visível, uma decisão editorial sua; não toquei no texto.
- **`operatingSystem`.** A página só diz "Funciona no navegador, no computador e no celular"; por isso o valor é `Qualquer sistema com navegador`, sem citar sistema nenhum (o verificador reprova Android, iOS, Windows, macOS, Linux, Play Store e App Store no bloco). É texto livre, que o schema.org aceita ("OperatingSystem or Text"), mas não é o uso mais comum da propriedade (nomes de sistemas).
- **O que ficou de fora, de propósito:**
  - `offers` e `isAccessibleForFree`: o preço mora em Preços, o Pro ainda não é vendável, e um `Offer` de R$ 0 criaria uma segunda fonte para o preço da home.
  - `aggregateRating`, `review` e afins: não existem nota nem depoimento reais.
  - `FAQPage`: o Plan não quer marcação de FAQ; as perguntas já estão no HTML.
  - `Organization`, `publisher`, `alternateName` (o `legal_name` do rodapé) e `screenshot` (as três telas da home): o Plan pede só nome, idioma, categoria e recursos, e os três primeiros afirmariam sobre a identidade da empresa o que o produto não decidiu. Cada um é fácil de acrescentar depois; o verificador usa uma lista fechada de propriedades e vai acusar até lá.
- **`about` liga os dois nós** (o site é sobre o aplicativo); sem a ligação, os `@id` seriam só rótulos soltos. O verificador exige que toda referência `{"@id": …}` aponte para um nó do grafo.

**Vocabulário conferido no schema.org** (V30.1, 16/09/2026, em leitura no Chrome): `applicationCategory`, `featureList` e `operatingSystem` são propriedades de `SoftwareApplication`, da qual `WebApplication` herda; `about` e `inLanguage` são de `CreativeWork`, da qual `WebSite` e `WebApplication` herdam; `inLanguage` pede código BCP 47 (`pt-BR`). Isto confirma que as propriedades existem nesses tipos, e não que o Google as use.

**Verificação.**
- **Verificador** (`check_home961.py`, 46 itens): o bloco decodifica, está no `<head>` e é único; tipos, `@id`, `url`, marca, idioma, categoria, descrição e `operatingSystem` batem com a página renderizada; os recursos são exatamente os títulos visíveis; lista fechada de propriedades; sem avaliação, oferta nem FAQ; sem promessa que o produto não cumpre; o `<head>` do commit anterior só ganhou o bloco, o corpo da home, as 8 páginas internas, o sitemap e o robots saem iguais e nenhuma página interna cita `schema.org`; o código (flags, `catch`, `error_log`, `isset` no header, nada escrito à mão); `php -l`; e as três cópias da árvore. Contra o commit anterior passam 14 de 46.
- **Escape, de três formas:** (1) `json_ld()` chamada direto pelo `php` CLI com `</script><script>alert(1)</script>`, `<!-- -->`, `]]>`, `&amp;`, aspas, `\u003C`, U+2028/2029, emoji, chave de objeto perigosa, UTF-8 inválido e estrutura com 600 níveis: um único `</script>`, nenhum `<`, `>`, `&` ou `'` solto, nenhuma entidade HTML, e `json_decode` devolve o array original; (2) a home de uma cópia com marca `Marca "Teste" & <b>Co</b> 'x' </script><script>window.pwn=1</script> \ fim`: um bloco só, o nome decodifica igual ao texto hostil e a quantidade de `<script>` da página não muda; (3) o navegador interno abriu essa cópia: o bloco foi lido como dados, `window.pwn` ficou indefinido e a página teve 4 scripts (GA, `nav.js`, `consent.js`, JSON-LD).
- **Controles positivos** (mudanças válidas no texto da página, com `&`, `'`, `<`, `>` e aspas): o verificador os aceita e só reprovam os 2 itens que comparam com o commit anterior.

**Defeitos do próprio verificador e do driver, achados e corrigidos.** (1) Meu item de "acentos legíveis" reprovava `\u00` em qualquer lugar, o que também pegava os escapes legítimos do `JSON_HEX_*` (`\u0026`, `\u003C`): o controle positivo o acusou, e o padrão passou a só reprovar `\u00c0` a `\u00ff`. (2) O item do `header.php` contava `json_ld(` e contava também a menção no comentário de documentação. (3) Duas mutações (M19, M22) erraram a indentação do trecho a trocar, o driver as marcou "ERRO de preparação" em vez de "não detectada", e foram corrigidas. (4) Como o padrão (1) mudou depois de uma rodada completa de mutações, **refiz a rodada inteira** com a versão final do verificador: é a dos números acima.

**Regressão.** 949, 950, 951, 952, 953, 954, 955, 957 e 958 passam sem alteração. **956: 41 de 42**, só o item "header.php sem alteração", que compara com o `HEAD` (como na TASK-960). **959: 34 de 39**, os mesmos cinco itens que já comparavam com o commit anterior (a imagem social "intacta nesta task", o `<head>` só com título e descrição, "título e descrição mudaram", a árvore e o recorte de `index.php`). **960: 41 de 44**: os 3 itens reprovados comparam com o commit anterior à 960 (o `<head>` "só difere nas 6 tags da imagem", a árvore "só em 4 arquivos" e `index.php` "só pelo bloco `$socialImage`"); o que ela afirma sobre a imagem, as tags e o PNG (`--render` incluído) continua passando.

**Limites e observações.**
- **Não rodei o Rich Results Test nem o Schema Markup Validator**: eles leem uma URL pública, que só existe depois do deploy, e são serviços externos. O que foi verificado é a estrutura, o escape e a coerência com a página, não o que o Google ou outro buscador fará com o bloco.
- O bloco **não pede** rich result de aplicativo: sem `offers` nem avaliação, não há o que o Google exibiria como estrela ou preço (pelo que sei da documentação dele, e eu não a li nesta sessão). O ganho é de legibilidade por máquina e de nome do site, não de aparência na busca.
- `JSON_THROW_ON_ERROR` exige PHP 7.3 ou mais; o site já usa função de seta (`static fn`, PHP 7.4) em `index.php`, então a exigência de versão não muda. A versão do PHP em produção não está no repositório, e eu não a consultei.
- O caminho de falha (home sem bloco, erro no log) foi exercitado com UTF-8 inválido na marca, num servidor local; na hospedagem real não sei para onde vai o `error_log`.
- A verificação de "funcionalidades visíveis" olha o texto da página (fora de scripts e do `<head>`), e não se o elemento está de fato à vista de uma pessoa (por exemplo, dentro de um `<details>` fechado): os 11 títulos estão em seções abertas, mas o verificador não mede isso.

## 19. Manutenção editorial do site (TASK-962)

**Critério** (tasks.md): conferir em `site/README.md` critérios para escolher Hero, demonstração, Recursos ou Ajuda e checklist de telas, links, limites, FAQ e metadados. Plan §5, quarto item: registrar o critério editorial, de modo que "Hero e exemplo" mudem quando a proposta central mudar, que novos fluxos recorrentes sejam demonstrados e que os detalhes vão para Recursos ou Ajuda; Specify §2.5: "evitar repetir listas extensas na home" e manter exemplos e respostas compreensíveis isoladamente.

**O que o site tinha.** Nenhum README em `site/`. A única explicação de manutenção era a de `site/src/legal/README.md` (só os documentos legais). O que um editor precisa saber estava espalhado em comentários de `index.php`, `header.php`, `config.php` e `og-home.html`, e nas pendências das TASKs 960 e 961.

**O que entrou.** Um arquivo, `site/README.md`, com nove seções:

| Seção | Para que serve |
|---|---|
| Ver e publicar | O comando para rodar o site local, e o que o deploy publica (`site/public/` em `/www/`, `site/src/` em `/src/`, só na `main`; `site/tools/` e o README ficam de fora) |
| Mapa | Cada página, template, helper, ferramenta, sitemap e robots, em uma linha |
| Uma fonte só | Cada dado do `config.php` (marca, endereço, cadastro, limite de grupos, planos, menu, Analytics) e quem o lê. O limite espelha `MAX_GROUPS_CREATED_PER_USER` no backend: mudou lá, muda aqui |
| **Onde entra uma novidade** | **O critério pedido.** Seis perguntas, na ordem: (1) muda quem usa ou a promessa de uma frase? Hero e `#exemplo`; (2) é um fluxo repetido que cabe numa tela ou num caso? Demonstração; (3) é dúvida de quem ainda não tem conta? FAQ ou privacidade; (4) é detalhe, variação ou exceção? Recursos ("o produto faz isso?") ou Ajuda ("como eu faço?"); (5) é preço, plano ou limite? config e Preços; (6) é texto jurídico? `site/src/legal/`. Mais quatro regras gerais: não repetir listas, cada trecho se entende sozinho, exemplos com nome são fictícios, toda afirmação tem lastro |
| O que a página não promete | Divisão sempre igual, Pix que sai do banco, Meus gastos privado e que não é saldo, nada de orçamento/metas/integração bancária/avaliação inventada, Pro "em breve", nada de dado real nem QR Code utilizável |
| Mudou isto, revise aquilo | As dependências entre trechos: `#exemplo` com a imagem social e o `alt`; `$pageDescription` com o texto visível; títulos de `$pillars` e `$moreResources` com o JSON-LD; a frase "Funciona no navegador…" com `operatingSystem`; capturas com `$screens`; ids de Recursos e Ajuda com os links da home; política de privacidade com o bloco e a pergunta de visibilidade; página nova com sitemap e menu |
| Checklist antes de publicar | Telas, links, limites, FAQ, metadados e layout e acesso, em caixas de seleção |
| Imagem social | A regra "mudou o `#exemplo`, regenere a imagem e reescreva o `alt`", o conteúdo permitido e o comando para regenerar |
| Dados estruturados (JSON-LD) | De onde vêm os valores, o que ficou de fora de propósito e como o `json_ld()` se comporta |

**Decisões.**
- **O critério virou seis perguntas, em ordem, que param na primeira resposta "sim".** O Plan o dá em uma frase; uma sequência de perguntas fechadas é o que permite a alguém decidir sem reler a feature. A ordem vai do mais raro e caro (mudar a proposta) ao mais comum (detalhe para Recursos ou Ajuda).
- **"Hero" está definido no texto** (o `h1`, o texto de abertura, os botões e o `#exemplo`), porque o termo vem do Plan e não do código.
- **Recursos x Ajuda se separam pela pergunta que respondem** ("o produto faz isso?" x "como eu faço?"), não por tamanho: é o que a divisão atual das duas páginas já faz.
- **Sem números que envelhecem.** O README não diz quantas perguntas tem o FAQ, quantos cartões tem "Mais recursos" nem quantos itens tem cada pilar; diz a regra ("lista que cresce manda o detalhe para Recursos ou Ajuda"). Os limites de arquivo e de dimensão que ele cita (1200 × 630, 1349 × 592, 160 caracteres) são conferidos pelo verificador.
- **Sem `TASK-nnn` nem caminho de `docs/feature/`.** Quando a feature for arquivada a pasta muda de lugar, e o número da task não diz nada a quem mantém o site; o verificador reprova os dois. O README aponta para `docs/sdd/01-specify.md` (§3.4, §3.8 e a regra 10 da seção 4), que não muda de lugar.
- **O README não promete o que ainda não existe.** Não cita os eventos de medição (TASK-963) nem um `check-landing.php` (TASK-965); o verificador reprova qualquer caminho citado que não exista. Quando essas tasks entrarem, elas acrescentam a sua linha ao README.
- **Caminhos a partir da raiz do repositório**, exceto as páginas de `site/public/`, que o README cita só pelo nome e diz isso antes da primeira tabela.
- **O comando de regeneração é PowerShell, com `Start-Process -Wait`.** Chamar o `chrome.exe` direto (`&`) devolve o controle antes de a imagem existir. Os caminhos vão entre aspas, porque o do repositório pode ter espaço (o meu tem, "Controle de Despesas", e sem aspas o Chrome saiu com código 13 e não gerou a imagem). O perfil é temporário (`--user-data-dir`) para não depender do Chrome do uso diário estar fechado.

**Defeitos meus, achados pelas mutações e corrigidos.**
1. **Uma frase falsa no README.** Eu escrevera que as aspas **e o `%20`** eram necessários quando o caminho tem espaço. A mutação "tirar o `%20`" **sobreviveu**: o Chrome aceita a URL `file:///` com espaço, e o PNG saiu idêntico. As aspas, sim, são necessárias (tirar as aspas do `--screenshot` ou do `--user-data-dir` foi detectado). O texto passou a dizer só isso, que o `%20` "deixa a URL válida", e a mutação virou o controle positivo P08 (mutante equivalente: o comando continua funcionando). Foi a única afirmação do README que a bateria derrubou.
2. **Verificador, B15:** o link "ampliar" das telas usa `href` relativo (`assets/…`) e eu o concatenava à base sem resolver, o que gerou uma exceção. Passou a resolver contra a página de origem (`urljoin`), e o item agora também confere que esses links de imagem respondem 200.
3. Na leitura do verificador, antes da primeira execução: a regra "sem decimal com ponto" reprovaria "§3.4" (referência de seção do `01-specify.md`), e a comparação das palavras do checklist diferenciava maiúsculas ("Contraste" x "contraste"). Os dois foram corrigidos antes de rodar.
4. Para a bateria, quatro itens a mais passaram a conferir o que o texto afirma: o selo "em breve" do Pro no config, a frase do `src/legal/README.md` sobre redatar o documento, o `gerar-datas-legais.sh` no workflow e o número de leituras de `app_signup_url` e `free_groups_limit` em `index.php`.

**Verificação.**
- **Verificador** (`check_readme962.py`, 37 itens). **Família A, o que a task exige:** o arquivo (UTF-8, sem BOM, sem tab nem espaço no fim, fim de linha uniforme), os títulos, a tabela de critérios (as seis linhas, com Hero, demonstração, FAQ, Recursos x Ajuda, Preços e legal), as quatro regras gerais, "o que a página não promete", o checklist (seis blocos, no mínimo dois itens cada, com os assuntos pedidos) e os assuntos das pendências das TASKs 960 e 961. **Família B, o que o texto afirma:** markdown íntegro (cercas, tabelas, links); sem `TODO`, `TASK-nnn`, `docs/feature`, decimal com ponto, credencial, ID do GA ou e-mail; o `php -S` do README sobe o site na raiz; as 9 páginas respondem 200 e `/README.md` responde 404; o comando de regeneração gera o PNG idêntico ao publicado; todo caminho, arquivo, `#id`, `faq-*`, chave do config, variável, função e metatag citado existe; o limite espelha o backend; o deploy faz o que o texto diz; `asset()` não versiona; as dimensões batem; um `h1` por página, título e descrição abaixo de 160 caracteres da home, imagem social da home e das internas; links internos (200 e âncora existente), sem "Guias"; âncoras da home preservadas; FAQ em `<details>` fechados e sem script; sitemap e robots; o Mapa cita todas as páginas, templates e ferramentas; JSON-LD (um bloco, tipos, ids, sem `offers`/avaliação/`FAQPage`, `featureList` igual aos títulos, `description` igual à meta); `json_ld()` e `analytics_id()` chamados pelo `php` CLI; "R$ 300" sem quebra; limite do config no Hero; Pro "em breve"; páginas idênticas às do `HEAD`.
- **Mutações:** 108 execuções, **108 como esperado** (64 do README, 35 do código, 9 positivos). Os 99 mutantes foram detectados no item previsto; os 9 controles positivos passaram: a base sem mutação, parágrafo extra, README com fim de linha LF, linha nova válida em tabela, referência nova válida, frase reescrita, texto de uma resposta do FAQ alterado, `<title>` da fonte da imagem alterado (não aparece no PNG) e o comando sem o `%20`.
- **Imagem:** o comando do README, rodado pelo verificador numa cópia com caminho com espaço e sem o PNG, gera 1200 × 630 idêntico ao publicado. Alterar `R$ 300` para `R$ 301` na fonte `og-home.html`, ou 1 byte do PNG, é detectado (a imagem publicada deixou de ser a da fonte).

**Regressão.** Nenhum arquivo do site mudou. O verificador compara as 9 páginas renderizadas com as do `HEAD` exportado e as encontra idênticas; por isso não reexecutei os verificadores das TASKs 949 a 961.

**Limites e observações.**
- **O verificador confere estrutura e referências, não redação.** As regras do checklist ("as capturas têm dados 100% fictícios", "a descrição só diz o que o texto visível diz", "nada a menos de 50 px das bordas da imagem") são instruções para quem edita; nenhum verificador as comprova, e um README pode ficar desatualizado em qualquer frase que não seja referência a código.
- **Não vi o arquivo desenhado pelo GitHub.** Não há renderizador de Markdown local, e nada foi empurrado. O verificador garante larguras de tabela, cercas e links, não a aparência.
- **O comando de regeneração só foi testado no Windows**, com o Chrome 159.0.8154.110 em `C:\Program Files\Google\Chrome\Application\chrome.exe`. O README diz que as fontes do sistema mudam o desenho e que se deve conferir a imagem à vista; em macOS e Linux o comando precisa de adaptação.
- **O README não é lido por ninguém sozinho.** Nada no repositório aponta para ele (nem o `CLAUDE.md`, nem o `docs/sdd/README.md`): quem não abrir a pasta `site/` não o encontra. Ligá-lo a um índice é uma decisão que não tomei.
- **Um comentário do `config.php` está desatualizado** (cita `GroupController.php:39`, e a constante está hoje na linha 47). O README cita a constante pelo nome, não pela linha, justamente para não repetir o problema; não alterei o comentário (fora do escopo da task).
- **TASK-963 e TASK-965 precisam atualizar este README:** os eventos de medição (nomes, ganchos `.faq-entry` e `.preview-links`) e o comando do verificador do HTML público. O verificador da 962 reprova citação de arquivo inexistente, o que protege contra citar o `check-landing.php` antes de ele existir.

## 20. Medição de interações públicas (TASK-963)

**Critério** (tasks.md): em teste isolado sem tráfego externo, validar os seis eventos do plano, parâmetros enumerados e uma exposição por título por carga. Conferir silêncio sem ID, antes do aceite, após recusa e revogação. Novo aceite não duplica ouvintes nem reenvia cliques. Preservar `page_view` e navegação. Plan §6.1 e §6.2, item 4.

**O que entrou.**

| Arquivo | Mudança |
|---|---|
| `site/public/assets/consent.js` | `MEASURED` (a lista fechada), `canMeasure()`, `send()`, ouvintes de clique e de `toggle`, um `IntersectionObserver` por aceite, `startMeasuring()` e `stopMeasuring()` ligados ao aceite, à recusa e à carga com cookie `granted`. O arquivo foi de 3,8 para 10,1 KB (1,7 para 3,8 KB comprimido). |
| `site/src/templates/nav.php` | CTA do menu: `data-track="signup_click"` e `data-track-value="menu"` (todas as páginas). |
| `site/public/index.php` | CTAs `hero`, `pilares`, `como-funciona` e `final`; link do hero para `#exemplo`; título do exemplo (`data-track-view`); título do pilar Meus gastos (por uma chave `'view'` em `$pillars`); os 3 atalhos das telas (o valor é o próprio id); as 10 perguntas (o valor é o `id`). |
| `site/public/precos.php`, `site/public/recursos.php` | CTA dos 2 planos (`precos`), CTA de Recursos (`recursos`) e o link "Ver o exemplo" (`example_click` com `recursos`). |
| `docs/analytics/README.md` | Seção 2.1 (a tabela dos seis eventos e as regras), dois limites, dois itens do checklist do GA4 e a receita de teste sem tráfego externo (seção 8). |
| `site/README.md` | Seção "Medição de interações", um item no checklist de Links e duas linhas em "Mudou isto, revise aquilo". |

A home ficou 1,2 KB maior (44,1 para 45,2 KB; 9,1 para 9,3 KB comprimida). Nenhuma página ganhou ou perdeu `<script src>`.

**Decisões.**
- **A lista fechada mora no JavaScript, não no HTML.** O HTML só diz "este ponto é o evento X com o valor Y"; quem decide o que sai é `MEASURED`. Um atributo desconhecido, ou com valor fora da lista, é ignorado em silêncio. Assim nenhum texto, endereço, valor ou identificador chega ao Analytics por engano de marcação. O Plan pede "parâmetros enumerados"; isto o torna uma propriedade do código, não uma convenção.
- **Parâmetros:** `cta_position`, `link_position`, `preview_screen` e `faq_question`; os dois eventos de exposição não levam parâmetro (o nome do evento já diz qual título). O valor de `preview_screen` é o id da tela e o de `faq_question` é o `id` da pergunta, para não existir uma segunda lista de nomes a manter em sincronia.
- **O envio confere tudo a cada vez**, como o Plan pede: o cookie `scd_consent` relido (então a revogação em outra aba vale na hora), `SCD_GA_ID`, `SCD_GA_LOADED` e `window.gtag`. Os ouvintes só existem entre o aceite e a revogação; nada é guardado para enviar depois.
- **Clique só em `<a>`, abertura só em `<details>`.** Eu havia escrito `closest('[data-track]')`; o teste com marcação forjada mostrou que um `data-track` de clique posto num contêiner (um `<details>`) fazia qualquer clique dentro dele virar evento. Passou a ser `closest('a[data-track]')`, e o verificador estático exige que clique esteja em `<a>` e abertura em `<details>`.
- **Medir não toca a navegação:** sem `preventDefault`, sem atraso, sem `transport_type`, e o `gtag` roda dentro de `try/catch`, então um erro no envio não chega à página. Não usei `transport_type: 'beacon'` porque o critério pede parâmetros enumerados e eu não pude conferir o efeito no GA4; ver Limites.
- **Exposição:** limiar de 50% do título, uma vez por título por carga, com a memória (`seen`) preservada entre revogar e aceitar de novo. Sem `IntersectionObserver` não há exposição (contar o título só por existir seria inventar o dado). **Quem aceita com o título já à vista conta como exposição:** é o mesmo caso de quem volta com o cookie `granted` numa URL com `#exemplo`; sem isso a visita que volta perderia o título que ela está olhando.
- **Defeito que já existia, corrigido porque a task o exige:** em `loadAnalytics()`, o `if (!id || window.SCD_GA_LOADED) return` fazia com que, depois de revogar e aceitar de novo **na mesma carga**, o `analytics_storage` continuasse `denied` (a revogação o nega e o `gtag.js` já carregado não o concede de volta sozinho). Agora o `consent update granted` sai em todo aceite, e só o carregamento do script é feito uma vez. Isso muda o comportamento de uma situação rara (aceitar, revogar e aceitar na mesma página), e é a única mudança da task fora da medição.
- **Os scripts de teste ficam fora do repositório**, como nas tasks anteriores. A receita para repetir o teste sem tráfego externo ficou em `docs/analytics/README.md`, seção 8.

**Defeitos meus, achados e corrigidos.**
1. **No código:** o clique em contêiner, descrito acima.
2. **No harness (corrigidos antes da primeira leitura útil):** o `noJs` desligava os scripts depois da carga; `reopen()` rolava a página até o rodapé e tirava o título da tela antes do aceite; navegar para `/#exemplo` partindo de `/` não recarrega a página; as exposições entravam nos deltas de clique quando o título já estava à vista; contei 6 links de cadastro na home e são 5; o `E14` forjava os títulos depois de o observador existir; o `click()` lançava exceção num elemento ausente (agora o cenário falha na comparação) e cada cenário passou a ter `try/catch`.
3. **No verificador estático:** a regex de `preventDefault` reprovava um comentário meu que dizia que ele não é usado; passou a olhar só código.
4. **Bateria de mutações:** a máquina estava com 17 MB de memória livre e a CPU a 91% por outras sessões. Isso fez o Chrome não subir em 17 dos 50 mutantes e atrasou o evento de `toggle` além dos 250 ms fixos (os mutantes equivalentes P01 e P02 "falharam" o `E04c`; passaram 35/35 quando rodados de novo). O `delta` passou a esperar o evento previsto (até 8 s) e só depois a janela de silêncio; o harness sobe o Chrome até 4 vezes, com perfil novo a cada tentativa; e o driver deixou de tratar "harness sem resultado" como "sobreviveu" (foi o que fez o P04 aparecer como OK sem ter rodado). **Como as três rodadas se somam:** a rodada 2 (harness completo, 4 em paralelo) deu 30 dos 50; P01, P02, P04 e C05b foram refeitos com o harness completo (35 itens cada); os 16 restantes foram refeitos em modo focado (só os cenários do item esperado, mais o estático), porque a máquina não comportava o harness completo. Uma detecção em modo focado prova o mesmo que em modo completo (o item esperado falha); o que ela não mostra são falhas extras fora do esperado.

**Verificação.**
- **Harness de navegador** (`events963.mjs`): **36/36** na base. Cenários: E01 sem ID; E02 antes da escolha (e, ao aceitar, só saem os títulos que estão na tela); E03 recusa; E04 aceite (sequência do `gtag`, uma tentativa de `gtag.js`, 5 posições de cadastro, exemplo, 3 telas, 10 perguntas, uma exposição por título, reabrir pergunta mede, fechar não); E05 menu nas 9 páginas, 2 planos em Preços, CTA e exemplo em Recursos; E06 revogação (e em outra aba); E07 novo aceite (cliques da recusa não reenviados, sem ouvinte duplicado, consentimento `granted, denied, granted`, sem segundo `js`/`config` nem segunda requisição ao `gtag.js`, aceitar duas vezes seguidas); E08 exposição (título à vista antes do aceite, revogado, novo aceite); E09 visita que volta com o cookie `granted`; E10 navegação (o clique leva a `/app/cadastro` com o evento registrado antes; âncoras e pergunta aberta como sem medição; também com a medição desligada); E11 sem JavaScript (o `consent.js` não roda, o aviso fica oculto, a pergunta abre sozinha, o CTA navega); E12 sem `IntersectionObserver`; E13 `gtag` que lança erro e `gtag` removido; E14 marcação forjada (evento inventado, valor fora da lista, `constructor`, `__proto__`, `hasOwnProperty`, valor de 5 mil caracteres, `<details>` e títulos forjados): nada sai; E15 invariante global sobre os 72 eventos; E16 igualdade com o `HEAD` (sequência do `gtag` com o `config` do `page_view`, cookie e requisição externa); E17 console limpo; E18 o envio confere `SCD_GA_LOADED` e `SCD_GA_ID` a cada vez; E19 limiar de 50% (com ~20% do título à vista não conta); E20 clique no ícone dentro do CTA.
- **Verificador estático** (`check_static963.py`): **12/12**. A marcação de cada uma das 9 páginas (posição de cada CTA, exemplo, telas, perguntas, títulos; todo link para `/app/cadastro` é medido; clique em `<a>`, abertura em `<details>`), `MEASURED` igual ao Plan, só os atributos fixos lidos, a única URL externa do `consent.js` é a do `gtag.js`, as 9 páginas **idênticas às do `HEAD` depois de retirar os `data-track*`**, só 6 arquivos de `site/` alterados, `analytics_id()` ainda nulo em `127.0.0.1` e `localhost` (o `helpers.php` não foi tocado).
- **Mutações** (`mutate963.py`): 50 execuções, **50 como esperado**. 28 mutantes do `consent.js` (cada guarda de `canMeasure`, a lista de valores, o tipo de gatilho, o `toggle` sem captura, o `closest`, o `seen`, o limiar, o `stopMeasuring`, os ouvintes anônimos sem guarda, o retorno antecipado de `loadAnalytics`, `preventDefault`, o envio sem `try/catch`, parâmetro renomeado ou extra, evento renomeado, aceite sem ligar a medição, carga com cookie sem ligar, sem a checagem de `IntersectionObserver`, exposição sem estar visível) e 17 da marcação (CTA sem marcar, valor fora da lista, marca no contêiner, atalhos e perguntas com valor genérico, títulos sem marcar): **os 45 foram detectados**, cada um no item previsto. **5 controles passaram:** a base e 4 mutantes equivalentes (sem `typeof gtag`, sem `hasOwnProperty`, `startMeasuring` sem `canMeasure`, sem `unobserve`), que sobrevivem porque outra guarda cobre o mesmo caso.
- **README:** `check_readme962.py` dá **36/37**. O item que falha é o B24 ("as páginas são idênticas às do `HEAD`"), que era específico da 962 e agora diverge de propósito (os `data-track`); a igualdade a menos dos atributos é o S08 acima.
- `git diff --check` limpo; nenhuma credencial no diff (as ocorrências de "token" são texto sobre o app).

**Regressão.** As páginas mudam só por atributos `data-track*`, que nenhum CSS ou script usa para layout; por isso não reexecutei os verificadores das TASKs 949 a 961, e o S08 prova a igualdade do resto.

**Limites e observações.**
- **Nada foi visto no GA4.** O `gtag.js` real nunca carrega no teste (de propósito), então o `page_view` e os eventos foram conferidos até o `dataLayer`, que é o que o `gtag` receberia. A sequência do `config` é idêntica à do `HEAD`, mas não vi o `page_view` chegar. A conferência em produção, pelo DebugView, está no checklist do GA4 (`docs/analytics/README.md`, seção 7), ainda sem marca.
- **O `signup_click` sai da página.** O teste mostra o evento registrado antes de a navegação começar, mas a entrega ao GA4 numa saída de página não é garantida. A saída seria `transport_type: 'beacon'`, que não usei por não poder conferir o efeito; fica para a conferência em produção. Isto afeta justamente o evento mais importante, e é a minha principal dúvida desta task.
- **Os quatro parâmetros ainda não são dimensões do GA4.** Sem o registro, os eventos chegam mas `cta_position`, `link_position`, `preview_screen` e `faq_question` não aparecem como coluna em relatório.
- **Não testado:** Firefox e Safari; telas estreitas (a exposição em 320 px é da TASK-966); clique com Ctrl ou botão do meio (o do meio dispara `auxclick`, que não é medido; o com Ctrl dispara `click` e é medido); abertura de uma resposta por busca na página ou por fragmento de URL (o navegador dispara `toggle`, então conta como `faq_open`: é o que eu esperaria, mas não vi).
- **O aviso de cookies cobre a parte de baixo da tela** e pode tapar um CTA antes de a pessoa escolher; é a TASK-964. Nos testes os CTAs do topo e do meio da página foram clicáveis com o aviso aberto (E02); o que o aviso cobre em telas estreitas não foi medido.
- **A receita de teste só foi rodada no Windows**, com o Chrome 159.0.8154.110.
- **TASK-965 deve acrescentar ao `check-landing.php`** a conferência de que todo valor de `data-track*` está em `MEASURED` (hoje isso é o S07 do meu verificador, fora do repositório) e que o README cita o comando novo.

## 21. Aviso de cookies: acesso aos controles (TASK-964)

**Critério** (tasks.md): conferir em `style.css` e `consent.js` que foco, âncoras e CTAs ficam acessíveis com o aviso aberto, inclusive após redimensionar; fechar e reabrir pelas preferências sem espaço residual nem bloqueio de rolagem.

**O defeito, medido antes de mexer** (código do `HEAD`, mesmo verificador do depois). O aviso é `position: fixed`, então não ocupa lugar na página: o que ele cobre no fim da rolagem é inalcançável, e o navegador, ao rolar um controle para a borda da janela, não sabe que há um aviso ali.
- **Fim da página:** o rodapé inteiro ficava sob o aviso em 45 de 45 combinações (9 páginas × 5 larguras): links legais, "Preferências de cookies" e o logotipo da Novemax.
- **Teclado:** Tab e Shift+Tab deixavam o foco sob o aviso em 20 de 20 combinações (home, Preços, Recursos, Manual e Privacidade, em 320, 390, 768 e 1440 px). O foco ficava visível para o navegador e invisível para a pessoa.
- **CTAs e botões:** em 9 de 9 combinações, os que são alinhados ao fim da janela (`scrollIntoView({block:'end'})`) ficavam sob o aviso.
- **Reabrir pelo rodapé:** o botão "Preferências de cookies" ficava sob o aviso que ele mesmo acabava de abrir (C6 em 9 de 9; também pelo teclado, C11 em 2 de 2).
- **Redimensionar com o aviso aberto:** não havia nada a acompanhar (D1 e D2 em 14 de 14).
- **Âncora cujo destino é o fim da página** (o rodapé): o destino ficava sob o aviso em 9 de 18. As âncoras que saem do topo (101 casos em 6 páginas: 63 por carga com `#id` e 38 por clique) **já funcionavam** no `HEAD`: elas não eram o defeito, e seguem como proteção contra regressão.
- O que já estava certo e continua certo: sem rolagem horizontal, sem bloqueio de rolagem (roda do mouse com o aviso aberto e fechado), o aviso nasce oculto sem JavaScript.

**O que entrou.**

| Arquivo | Mudança |
|---|---|
| `site/public/assets/consent.js` | `reserveSpace()` publica a altura do aviso (`getBoundingClientRect().height`, arredondada para cima) em `--consent-space` no `<html>` enquanto ele está visível e **retira** a propriedade quando está oculto. `show()` e `hide()` a chamam; `watchSpace()` a liga a um `ResizeObserver` (sem ele, ao `resize` da janela); `reopen()` (ouvinte do botão do rodapé) mostra o aviso e rola o botão com `scrollIntoView({block:'nearest'})`. +52 linhas, 1 removida (o ouvinte `show` do rodapé virou `reopen`). O bloco "Interações medidas" da 963 ficou intacto. |
| `site/public/assets/style.css` | Duas regras novas: `html { scroll-padding-bottom: var(--consent-space, 0px) }` e `body { padding-bottom: var(--consent-space, 0px) }`. Só acréscimo (+18 linhas, com o comentário). |
| `site/README.md` | Seção "Aviso de cookies fixo", um item no checklist de Layout e acesso e uma linha em "Mudou isto, revise aquilo". |

Nenhum PHP, template ou página mudou: o aviso continua o mesmo markup.

**Decisões.**
- **A altura é medida, não fixada em CSS.** O aviso tem 81,6 px em 1440, 130,3 em 768, 173,8 em 360 e 390 e 196,1 em 320 px, e isso depende do texto, da fonte e do zoom. Um número no CSS envelheceria na primeira mudança de texto.
- **Uma propriedade, dois efeitos.** O `padding-bottom` do `body` deixa o fim da página rolar até ficar acima do aviso; o `scroll-padding-bottom` do `html` faz Tab, `#` e `scrollIntoView` pararem acima dele. Sem o segundo, o fim da página fica alcançável mas o foco continua indo para debaixo do aviso (os mutantes M13, M19 e M21 mostram isso).
- **Sem a propriedade, nada muda.** O fallback `0px` e a retirada da propriedade ao ocultar fazem a página fechada ser **idêntica** à de antes: o verificador compara a posição e o tamanho de todos os elementos do `body` com o `HEAD` (45 combinações, mais 4 sem JavaScript) e os dois mutantes com fallback diferente de zero (M15 e M16) são pegos.
- **`Math.ceil`.** A altura é fracionária (173,75); arredondar para baixo deixaria uma fresta de até 1 px sob o aviso (M01 detectado).
- **`ResizeObserver` e, sem ele, `resize`.** O observador cobre redimensionar, girar o aparelho e aumentar o texto (testado com o texto do aviso aumentado sem evento de `resize`: D4). O `resize` sozinho não cobre o aumento só do texto; é o caminho de reserva e isso fica dito aqui.
- **`reserveSpace()` também de forma síncrona em `show()` e `hide()`**, além do observador. O `show()` síncrono é necessário: o `reopen()` rola o botão logo depois, e se o espaço ainda não existisse o botão seguiria sob o aviso (M03, M12 e M22 detectados pelo C6 e pelo C11 mesmo com o observador). O `hide()` síncrono é, com o observador, redundante: a mutação sem ele só é pega no modo sem `ResizeObserver` (M04). Mantive porque o caminho sem observador existe.
- **Não movi o foco para o aviso ao abrir.** O aviso é não modal de propósito (`consent.php`); a ordem de Tab já o alcança no fim do documento (último da página: "Excluir conta", "Preferências de cookies", Novemax, "Política de Privacidade", "Recusar", "Aceitar").
- **Os scripts de teste ficam fora do repositório**, como nas tasks anteriores. O passo a passo manual ficou no `site/README.md`.
- **Peso:** `consent.js` de 10,1 para 11,9 KB (3,8 para 4,5 KB comprimido) e `style.css` de 33,5 para 34,3 KB (7,6 para 7,9 KB comprimido). Nenhuma página ganhou ou perdeu arquivo.

**Defeitos meus, achados e corrigidos (no verificador, não no site).**
1. A assinatura de layout era lida com a página rolada; posições a meio pixel arredondavam diferente e davam falso "resíduo" após o ciclo (C10). Passou a ser lida com a página no topo, restaurando a rolagem depois.
2. A referência de `precos@320` foi gravada com a máquina saturada (altura 5727, quando o normal é 3915) e deu falso resíduo em C2 e C8. A referência agora exige duas visitas seguidas iguais, e um desvio só vale se se repetir numa visita nova.
3. O H1 (sem JavaScript) comparava com a referência com JavaScript. Sem JavaScript o menu aparece aberto (239 px a mais), é projeto: ganhou referência própria.
4. O `settle()` que sobe a página para ler a assinatura desfazia a rolagem da âncora e deu 19 falsos F1. Passou a restaurar a posição, e os testes de âncora usam uma espera de rolagem estável.
5. O `goto` podia voltar antes da página real: o `load` do `about:blank` chegava atrasado e liberava a espera (1 falso A0/A1/A2 em `sugestoes@320`; repetido 3 vezes, 25/25). Agora confere `readyState` e a URL.
6. O verificador estático S06 aceitava até 12 linhas removidas; passou a exigir exatamente a linha do ouvinte do rodapé.
7. Um erro de ordem de declaração (`pname`) e um `heredoc` sem aspas que o bash expandiu: corrigidos antes de qualquer rodada útil.

**Verificação.**
- **`consent964.mjs`** (Chrome 159.0.8154.110 por CDP, janela emulada de 320 × 568, 360 × 640, 390 × 844, 768 × 1024 e 1440 × 900): no `HEAD` exportado **497/704**; com o conserto **704/704**. Grupos: B fechado (135, inclui layout idêntico ao de antes), A aberto (225), C ciclo recusar, reabrir pelo rodapé e aceitar, na home, em Preços e em Privacidade, em 320, 390 e 1440 (92), D redimensionar com o aviso aberto, 7 tamanhos em sequência e fechar depois (31), E Tab e Shift+Tab (81), F âncoras (107), G CTAs e botões (9), H sem JavaScript (4), J movimento reduzido e console (2), K âncora para o fim da página (18). Itens que passavam no `HEAD` e seguem passando: B1 a B3, A0, A3, A4, C1 a C4, C7, C8, C10, D3, E2, E4, F, H1, J2.
- **Teclado** (grupo L, 15/15): Tab até "Recusar" e Enter fecha sem resíduo; reabrir com Enter no rodapé mantém o botão acima do aviso; Tab passa pelos controles do aviso sem cobrir nada.
- **`check_static964.py`: 17/17.** `consent.js` só escreve estilo pela propriedade, sem acesso novo a cookie, rede, texto, URL ou armazenamento; o bloco de medição é idêntico ao do `HEAD`; a única linha removida é o ouvinte do rodapé; `style.css` só ganha as duas regras, sempre com fallback `0px`; sob `site/` mudaram `consent.js`, `style.css` e o README; nenhum PHP; `consent.js` abaixo de 12 KB (o limite é meu, da 963; sobraram 0,1 KB de folga).
- **Mutações** (`mutate964.py`): 26 execuções, **26 como esperado**. 23 detectadas, cada uma nos itens previstos (espaço sem `ceil`, sem a reserva em `show()`, sem a retirada ao ocultar, sem acompanhar o redimensionar nos dois modos, sem `scrollIntoView`, `scrollIntoView` antes do `show()`, sem cada uma das duas regras, propriedade errada, `scroll-padding` no `body`, fallback diferente de zero, medida a mais ou a menos, medir antes de mostrar). 3 controles sobreviveram como previsto: sem mutação (nos dois modos) e `offsetHeight` no lugar de `getBoundingClientRect().height`, **equivalente** dentro da tolerância de meio pixel.
- **Regressão da medição da 963:** `events963.mjs` **36/36**. Viu 73 eventos; a 963 tinha visto 72. Rodei o mesmo harness no `HEAD` exportado nas condições de agora e ele também deu 73, então a diferença é variação de tempo do verificador, não efeito desta task. O invariante dos eventos (E15) passou.
- **README:** `check_readme962.py` **36/36** (o B24, que divergia na 963, voltou a passar porque o `HEAD` já tem os `data-track`).
- `php -l` não se aplica (nenhum PHP mudou); `git diff --check` limpo; nenhuma credencial no diff.

**Regressão.** Páginas e templates PHP idênticos ao `HEAD` (S15 e S16), e com o aviso fechado o layout é idêntico (B2 e H1); por isso não reexecutei os verificadores das TASKs 949 a 961.

**Limites e observações.**
- **Só Chrome 159 no Windows, headless, com janela emulada** (`mobile: false`). Não testei Firefox nem Safari, toque, a barra de endereço dinâmica do iOS, a área segura do iPhone nem a impressão com o aviso aberto. O `scroll-padding` e o `ResizeObserver` são APIs amplamente suportadas, mas não conferi a versão mínima de cada navegador.
- **Ao fechar o aviso com o teclado o foco cai no `body`**, porque o botão focado deixa de existir. O Tab seguinte recomeça do topo da página (390 px) ou sai dela (320 e 1440 px). O critério da task não pede devolver o foco; **decisão dele:** devolver o foco ao botão do rodapé quando foi ele que abriu o aviso (cerca de 10 linhas e seus testes).
- **O aviso cobre 35% de uma tela de 320 × 568** (196 px de 568) e 21% de uma de 390 × 844, enquanto aparece. O que ele esconde de cada seção nessas telas é da TASK-966.
- **Sem `ResizeObserver` só o `resize` da janela atualiza o espaço**; aumentar apenas o texto do aviso não é acompanhado nesse caminho (D4 roda só com o observador).
- **Verificado em 9 páginas** para espaço, fim da página e fechado; Tab em 5 páginas × 4 larguras; âncoras em 6 páginas; CTAs e botões na home, em Preços e em Recursos.
- **A contagem de 73 eventos contra 72** é só variação do harness da 963, descrita acima.


## 22. Verificação automática do HTML público (TASK-965)

**Critério** (tasks.md): executar `php site/tools/check-landing.php` nas quatro páginas e validar os contratos do plano §6.2; demonstrar falha com saída não zero em amostra inválida isolada e sucesso nas páginas reais.

**O que entrou.**

| Arquivo | Mudança |
|---|---|
| `site/tools/check-landing.php` | Novo, 1.272 linhas, PHP 8 sem dependência, fora de `site/public/` (o deploy não o publica). |
| `site/README.md` | Seção "Verificação automática" (comando, o que confere, a receita da amostra inválida, o que ela não vê e quando atualizá-la), o arquivo no mapa de `site/tools/` e o comando no "Para conferir" do checklist. |
| `site/public/recursos.php` | Uma linha: a meta description, de 177 para 157 caracteres (ver "Achado real"). |

**Como funciona.** `php site/tools/check-landing.php` na raiz do repositório, sem servidor e sem rede. Cada página roda em um processo PHP filho (`--render`), de modo que nada vaza de uma para outra, com `E_ALL` na saída de erro: qualquer aviso do PHP reprova a página (R1). O HTML sai pelo `DOMDocument`/`DOMXPath`. Uma linha `OK` ou `FALHA` por item, com página, código do item e, na falha, o detalhe; o fim traz o total. Saída **0** se tudo passa, **1** se algum item falha, **2** se a chamada ou o ambiente estão errados. Opções: `--page` (repetível), `--root DIR` (outra cópia do site, o que permite a amostra inválida) e `--quiet`. Os itens são os do plano §6.2 (títulos, `h1`, links, ids únicos, destinos das âncoras, limite configurado, conteúdo dos exemplos, canonical, JSON-LD decodificável, imagens existentes e uma página fora da home para vazamento) mais os contratos que as tasks 948 a 964 deixaram: a medição (`data-track*` contra o `MEASURED` lido de `consent.js`), o aviso de cookies, o menu, as dez perguntas, os planos de Preços, o sitemap e as referências do `site/README.md`. A lista item a item está no README.

**Decisões.**
- **Processo filho por página, sem `php -S`.** Não ocupa porta, não depende de outra sessão e dá o erro do PHP de graça (saída de erro e código de saída). Um servidor só serviria para o que a verificação não faz: ver o navegador.
- **Contato roda sempre.** O plano pede uma página fora da home para detectar vazamento. Mesmo com `--page index.php`, `contato.php` é renderizada como controle (a mutação "contato com JSON-LD, só a home pedida" é detectada no item J0 de Contato).
- **`MEASURED` é lido de `consent.js`, não copiado.** O literal do objeto é convertido em JSON (aspas, chaves, vírgula final) sem executar o script. Se o formato mudar a ponto de não ler, o item M0 reprova em vez de passar em branco.
- **O que é valor de exemplo fica fixo na ferramenta** (R$ 300, R$ 100, R$ 200, R$ 900, R$ 240, os títulos, os dez ids de FAQ). Mudar o exemplo de propósito exige atualizar a ferramenta, e isso está dito no README: ela reprova a mudança até alguém decidir que é intencional. Já o que vem do `config.php` (limite, marca, planos, menu, endereços) é lido de lá, e por isso o limite de 3 para 4 passa (C4).
- **Sem nível "aviso".** Cheguei a ter um (a descrição longa de Recursos aparecia como AVISO sem mudar a saída) e tirei: o README já diz que a descrição cabe em 160 caracteres, então é contrato, e um verificador que mostra o que não reprova esconde falha.
- **Os links para `/app/` só são conferidos contra o `config.php`.** O servidor isolado não serve o app, e fingir que o destino foi verificado seria pior que dizê-lo.

**Achado real: a descrição de Recursos tinha 177 caracteres.** O README manda `$pageDescription` caber em 160 (checklist de Metadados) e a TASK-959 só mediu a da home. A frase já passava de 160 antes desta feature (170 caracteres na `main`, com "pagadores"); a TASK-951 trocou "entre pagadores" por "entre os participantes" (+7, 177) e ninguém mediu, porque a TASK-959 só olhou a da home. Troquei "acerto de contas, cobrança via Pix" por "acerto via Pix", que está num título da página ("Acerto pelo banco, via Pix"); "cobrança" não aparece no texto visível de Recursos, então o original também desobedecia a regra de só afirmar o que a página diz. Nova descrição, 157 caracteres: "Grupos, despesas fixas e parceladas, divisão entre os participantes, fechamento de ciclo, adiantamento de parcela, acerto via Pix e controle dos seus gastos." É uma linha de texto de página dentro de uma task de ferramenta; está separada nesta seção para ele aceitar ou reescrever.

**Defeitos meus, achados e corrigidos.**
1. `strtok($href, '?#')` pula um delimitador no começo: `#exemplo` virava `exemplo`, e o item L1 reprovava 3 páginas por "arquivos inexistentes" que eram âncoras. Troquei por um corte explícito (`semConsulta`); a mesma troca valeu para o sitemap e para o README.
2. O primeiro contador de grupos era sensível a maiúsculas e perdia "Até 3 Grupos que você cria" de Preços. Passou a `/i`; a mutação "Até 4 Grupos" o prova.
3. No README, "todo `#id` citado" e "`#fragmento`" eram âncoras entre crases que não existem: o item W2 reprovou o meu próprio texto. Reescrevi o texto, e a ferramenta ficou como estava.
4. No `mutate965.py`: a mutação de descrição curta de Ajuda era sobrescrita pela atribuição seguinte do próprio `manual.php` (não era detectada: a mutação é que estava no lugar errado), e a de Recursos procurava `id="divisao"` onde o id vem de um array (`'id' => 'divisao'`), o que derrubou a rodada inteira por `AssertionError`. Corrigi os dois pontos e passei a registrar "mutação não aplicada" como ERRADO, sem abortar.
5. O `Write` do arquivo gravou LF e o resto de `site/` está em CRLF no working tree: converti para CRLF e rodei tudo de novo depois (a rodada final de 122 de 122 é a do arquivo em CRLF, com o limite de 30 s por página).

**Verificação.**
- **Páginas reais:** 158 de 158 (home 41 itens, Recursos 27, Preços 28, Ajuda 29, Contato 25, README 6, conjunto 2), saída 0, 1,7 s. Só a home mais Contato: 74 de 74. Só o manual mais Contato: 62 de 62.
- **Mutações (`mutate965.py`):** 113 mutações, cada uma em cópia nova de um mini-repositório (`site/` mais os quatro arquivos de fora que o README cita), e 9 controles. **122 de 122.** O que cada uma exige: saída exatamente 1 (ou 2 nas chamadas erradas), a linha de resumo presente e **todas** as falhas esperadas (página e código) na saída; um defeito que só quebra a ferramenta por exceção não conta como detectado. Aparecem falhas além das esperadas quando o defeito é de verdade maior (um template quebrado reprova as cinco páginas; um erro de sintaxe derruba também as âncoras que apontam para a página).
- **Controles que têm de passar** (saída 0, 158 de 158): comentário novo no PHP, texto livre do hero, CSS, `free_groups_limit` 3 para 4, `brand_name` trocado, README com texto novo sem referência, só a home pedida (74 de 74) e só o manual (62 de 62).
- **Receita do README ao pé da letra:** `cp -r site /tmp/site-teste`, `sed -i 's|<h1>|<h2>|'` em `manual.php`, `php site/tools/check-landing.php --root /tmp/site-teste --page manual.php`: `FALHA manual.php H1 ... h1=0`, `60/61 itens OK`, saída 1.
- **Fora do escopo das quatro páginas** (informativo): `--page sugestoes.php --page privacidade.php --page termos.php --page excluir-conta.php` deu 135 de 137, e as duas reprovações são T1 em Privacidade e em Termos: o título leva "Controle de Despesas Compartilhadas" (nome do projeto, em `site/src/legal/`), e não a marca `brand_name`. Não mexi: os documentos legais têm README e data de atualização próprios (um commit em `site/src/legal/` muda a data publicada).
- `php -l` em `check-landing.php` e em `recursos.php`: sem erros. `node --check site/public/assets/consent.js`: sem erro. `git diff --check`: limpo. Varredura de credenciais no diff: só a variável `$token`. Os três arquivos em CRLF puro.

**Limites e observações.**
- **Ela confere estrutura, não sentido.** Que a descrição "só afirma o que o texto visível diz", que o texto não promete orçamento, meta nem integração com banco, e que o exemplo faz sentido para uma pessoa leiga continuam sendo leitura humana (seção "O que a página não promete" do README). O JSON-LD é decodificado e comparado com o contrato, mas não passa por um validador do schema.org nem pelo teste de resultados enriquecidos.
- **Não vê o navegador** (layout, contraste, foco, rolagem, o aviso na tela), **nem o app** em `/app/`, **nem o GA4**: é o que a TASK-966 cobre no navegador, e o que continua no checklist do README.
- **Contratos fixos na ferramenta** envelhecem junto com o produto: a primeira mudança proposital do `#exemplo`, das perguntas ou do título da home vai reprovar até a ferramenta ser atualizada. É o comportamento pedido, e está no README.
- **`--root` com um site copiado** pula só o que depende do repositório inteiro (a tabela de `docs/analytics/README.md` e os caminhos `docs/` do README); com `docs/` ao lado, eles voltam a ser conferidos (mutação W6 detecta).
- **Usa `match`, `str_contains` e propriedades promovidas no construtor** (PHP 8.0 ou mais novo). Rodei no PHP 8.1.9 desta máquina; não confirmei a versão do servidor de produção (o deploy é por FTP e o workflow não a fixa), mas a ferramenta não vai ao ar.

## 23. Validação integrada no navegador (TASK-966)

**Critério** (tasks.md): registrar aqui os resultados das 20 combinações de página e largura (320, 360, 390, 768 e 1440 px), de teclado, contraste, movimento reduzido, aviso de cookies, navegação com e sem JavaScript, estabilidade e peso das imagens; rodar o lint do PHP, o `node --check`, o verificador da home e o `git diff --check`; explicitar as limitações de campo e do destino `/app/`.

**O que entrou.** Nenhum arquivo de `site/` mudou: esta task mede o que as 20 anteriores montaram e registra o que achou. Mudam só esta seção, a linha da task no §2 e o status em `tasks.md`. Os dois executores ficam fora do repositório, como os das tasks 949 a 964: `matrix966.mjs` (a matriz, Node e Chrome por CDP) e `mutate966.py` (prova que a matriz reprova defeito de verdade).

**Como foi medido.**
- **Servidores:** `php -S 127.0.0.1:8096 -t site/public` com o tip integrado (`e78fd987d5`) e, para dizer o que já existia, o commit anterior à feature (`59f7e862df`, exportado com `git archive`) na 8098.
- **Navegador:** Chrome 159 headless por CDP, no Windows 11, um por vez, cache desligado. `--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1`: o navegador não alcança nenhum host externo, então a medição não gera tráfego (o item L9 confere).
- **Combinações:** home, Recursos, Preços e Ajuda × 320 × 568, 360 × 640, 390 × 844, 768 × 1024 e 1440 × 900 (`Emulation.setDeviceMetricsOverride`, escala 1) = **20**. Aviso fechado (cookie `denied`) nas medições de página; aberto e fechado nos grupos de teclado e de aviso. Sem JavaScript: `Emulation.setScriptExecutionDisabled`. Movimento reduzido: `Emulation.setEmulatedMedia`. Teclado e cliques: eventos reais do `Input.dispatch*`.
- **Cada item é um teste com OK ou FALHA**, por página e largura. O que depende de comparar (contraste, movimento, peso, estabilidade, o que já existia) foi medido nas duas árvores.

**Resultado da matriz (tip integrado): 1061 de 1131 itens.** As 70 reprovações são de 7 verificações, todas anteriores à feature (tabela adiante).

| Grupo | O que confere | Itens | OK |
|---|---|---|---|
| L | rolagem horizontal, blocos vazando, H1, valores do contrato, "R$ n" em uma linha, imagens (tamanho, proporção, alt), alvos de toque, console, requisições externas, canonical | 200 | 196 |
| H | cabeçalho: "Entrar", botão de cadastro, menu do celular (abrir, fechar, Escape, foco), página corrente | 119 | 119 |
| J | sem JavaScript: menu, "Entrar", cadastro, aviso oculto, imagens, as 10 perguntas | 125 | 125 |
| K | teclado, aviso fechado e aberto, e sem JavaScript: ordem, foco visível, contorno, saída da página, nada sob o aviso | 328 | 308 |
| C | contraste do texto (199 textos e 6 pseudoelementos por página) e dos controles em repouso, hover, foco e clique | 28 | 0 |
| R | movimento reduzido: transições, animações, rolagem suave | 16 | 12 |
| F | 10 perguntas da home: clique, Enter, Espaço, 44 px, chegada por âncora | 20 | 20 |
| N | navegação por clique, com e sem JavaScript: menu, logo, "Entrar", 7 âncoras | 38 | 38 |
| W | CLS, estabilidade na rolagem, altura antes e depois de rolar, imagens carregadas, bytes por imagem, `loading="lazy"`, tamanho declarado | 125 | 111 |
| B | aviso de cookies: nome, espaço reservado, cobertura, fim da página, Recusar, reabrir | 120 | 120 |
| X | links e âncoras buscados pelo navegador, destinos do app | 12 | 12 |

Os grupos limpos dizem o que a feature entrega: **valores do contrato visíveis nas 20 combinações** (R$ 300, R$ 100, R$ 200, R$ 900, R$ 240, o limite de 3 grupos lido da configuração) e **todo valor "R$ n" em uma linha só** (38 na home); **nenhuma rolagem horizontal** em nenhuma combinação, com o menu aberto nem sem JavaScript; um H1 visível em todas; nenhum erro no console e **nenhum pedido externo antes da escolha**; canonical e `og:url` absolutos, em https e iguais; menu do celular que abre, fecha por clique e por Escape e devolve o foco; **Tab e Shift+Tab percorrem todos os controles na ordem do documento, todos visíveis e com `:focus-visible`**, com o aviso aberto nenhum controle fica sob ele, e sem JavaScript o caminho é o mesmo; **as 10 perguntas abrem por clique, Enter e Espaço**; 7 âncoras da home levam o destino para dentro da janela; os links do menu, o logo e "Entrar" vão para onde dizem; **a altura do documento é a mesma antes e depois de rolar** e todas as imagens carregam; as três telas da home só são pedidas ao rolar (`loading="lazy"`).

**O que reprovou, comparado com a base (`59f7e862df`).** Os 70 itens que reprovam são de 7 verificações, e **todas já reprovavam no commit anterior à feature**, com valores iguais ou muito próximos (a base foi medida com o mesmo executor, nos grupos L, H, J, C, R e W, mais K a 1440 px na home e em Recursos):

| # | Achado | Agora | Base | Observação |
|---|---|---|---|---|
| 1 | **Botão "Criar conta grátis"**: texto branco sobre `--green` (#16a673), 14 a 16 px, peso 600 (pede 4,5:1) | **3,12:1** nas 20 combinações; o mesmo no botão do cabeçalho em repouso, foco e clique, e no texto verde do link do menu em hover (C2) | 3,12:1 ("Criar minha conta grátis" e "Cadastre-se") | Cor da marca. A feature só trocou o texto do botão. |
| 2 | **Títulos com `span.accent`** (27 px, negrito, verde sobre `--bg-soft`; pede 3:1) | **2,97:1** em "do seu jeito", "e uso individual" e "quem vê o quê" | 2,97:1 em "Controle o seu mês." e "3 passos simples" | Mesmo token e mesmo valor, repetido em títulos novos (TASKs 955 e 958). Sobre fundo branco o mesmo verde dá 3,12:1 e passa. |
| 3 | **Texto do hero sobre o degradê**: `p.hero-lede` e `p.hero-plan` | `hero-lede` 4,27 a 4,30:1 (4,38 a 390 px com 17 px) e `hero-plan` 4,43 a 4,47:1, a 320, 360, 390 e 768 px. A 1440 px o pior ponto do degradê reprova, mas a medição por pixel dá 4,65 e 4,70 e passa | `hero-lede` 4,31 a 4,33 (4,41) e `hero-plan` 4,48 a 4,49 | Estilo e degradê são do original; o texto é novo (TASK-949), e a quebra de linha diferente deixa os números 0,03 a 0,05 abaixo dos da base. |
| 4 | **Transições fora de `prefers-reduced-motion`**: `.feature-card` (`transform`, `box-shadow`, 0,18 s) e `.icon-box` (`box-shadow`) | R1 reprova em home e Recursos, a 390 e 1440 px (Preços e Ajuda passam) | idem | Vêm do commit `6094106f05`. Tudo o que a feature criou (hero, barras do menu, seta da pergunta) está protegido. |
| 5 | **Deslocamento de layout na carga, no celular**: o menu fica empilhado até o `nav.js` (com `defer`) marcar `data-nav="collapsed"`, e o `main` sobe cerca de 240 px | CLS 0,27 a 0,42 a 320, 360 e 390 px; fonte do deslocamento: `main`. Em 10 das 12 combinações do celular na rodada final (8 em outras) | 0,27 a 0,42, os **mesmos valores**, em 10 de 12 | Depende de a primeira pintura vir antes do script, por isso oscila: em Ajuda a 390 px o item passou **1 de 8 vezes na árvore nova e 2 de 8 na base**. Diagnóstico: uma cópia com `<script>document.documentElement.setAttribute("data-nav", "collapsed")</script>` antes do `nav.js` zera o CLS (12 de 12, grupo W 75 de 75), o que confirma a causa; **não é correção pronta**, porque colapsar sem o `nav.js` carregado deixaria o menu sem como abrir, e o menu empilhado sem JavaScript (J2) tem de continuar valendo. **O que a feature acrescentou não desloca nada:** depois que a rolagem começa o CLS é 0 em 20 de 20 (W1b) e a altura do documento não muda (W2). |
| 6 | **Logo da Novemax achatada a 768 px**: renderizada com 18,3 × 22 px (proporção 0,83) contra 130 × 142 px do arquivo (0,92), com `object-fit: fill` por `flex-shrink` no rodapé | as 4 páginas a 768 px | idem | Cosmético; o rodapé não foi tocado. |
| 7 | **Anel de foco sobre fundo escuro**: `--focus-ring` (#0a7a4f) contra o bloco final azul-marinho | **2,86:1** em "Criar conta grátis" e "Ver os planos" (`.btn-on-dark`), home e Recursos (pede 3:1) | 2,86:1 | O anel passa em todo o resto (contorno de 2 px). |

Nenhum item reprova só na árvore nova: a diferença que aparece entre rodadas é a oscilação do CLS do achado 5, que existe nas duas.

**Aviso de cookies aberto (B).** Altura do aviso e quanto da janela ele cobre: 196 px, **34,5%** a 320 × 568; 174 px, 27,1% a 360 × 640; 174 px, 20,6% a 390 × 844; 130 px, 12,7% a 768; 82 px, 9,1% a 1440. Em nenhuma combinação passa de metade da janela (B3), o espaço reservado é a altura exata do aviso (B2), o fim da página fica acima dele (B4), "Recusar" fecha sem deixar espaço residual (B5) e reabrir pelo rodapé deixa o botão acima do aviso (B6): 120 de 120. **Um ponto a decidir:** só a 320 × 568 na home os dois botões do hero ("Criar conta grátis" e "Ver como funciona") ficam **na primeira tela, mas sob o aviso**, porque o botão do cabeçalho está oculto no celular de propósito (TASK-948). Em 360 × 640 ou mais, o botão do hero fica acima do aviso (topo do aviso a 466 px). Na base o botão do cabeçalho ficava visível no celular; ocultá-lo na home foi decisão da TASK-948, e esta é a consequência. Com o aviso aberto o botão se alcança rolando um pouco ou respondendo ao aviso; não há bloqueio.

**Peso e estabilidade das imagens.** Bytes transferidos pelo `php -S`, **sem compressão**, a 1440 px, depois de rolar a página inteira:

| Página | HTML | CSS | JS | Imagens | Ícone | Total | Base | Variação |
|---|---|---|---|---|---|---|---|---|
| Home | 45,4 KB | 36,3 KB | 14,2 KB | 371,6 KB | 148,1 KB | 615,7 KB | 500,4 KB | **+115,2 KB (+23,0%)** |
| Recursos | 24,5 KB | 36,3 KB | 14,2 KB | 218,5 KB | 148,1 KB | 441,6 KB | 415,9 KB | +25,8 KB (+6,2%) |
| Preços | 16,0 KB | 36,3 KB | 14,2 KB | 160,4 KB | 148,1 KB | 375,1 KB | 351,0 KB | +24,1 KB (+6,9%) |
| Ajuda | 20,7 KB | 36,3 KB | 14,2 KB | 160,4 KB | 148,1 KB | 379,7 KB | 354,4 KB | +25,4 KB (+7,2%) |

O ícone é o `favicon.png` (147.967 bytes), **byte a byte igual ao `logo-expense.png`** (mesmo MD5): cada página baixa o mesmo arquivo duas vezes, por dois endereços. Já era assim na base e a feature não o tocou.

Na home as imagens passam de 305,6 para 371,6 KB (as três telas: `app-home.png` caiu de 87,1 para 66,5 KB e entraram `app-meus-gastos-por-dia.png`, 45,5 KB, e `app-meus-gastos-por-categoria.png`, 41,2 KB). **No carregamento, antes de rolar, a home pede 462,5 KB (base 413,3 KB, +11,9%):** as imagens pedidas são as mesmas três logos (218,5 KB) nas duas árvores, e os +49,2 KB são HTML (+26,1), CSS (+14,7) e JavaScript (+8,4); as telas só chegam ao rolar, porque todas têm `loading="lazy"` (W5). O CSS (21,6 para 36,3 KB) e o JavaScript (5,9 para 14,2 KB) cresceram para todas as páginas. Os bytes de cada imagem batem com o arquivo em disco (W4) e a largura e a altura declaradas são as do arquivo (W6), exceto o item 6. O LCP local variou de 0,2 a 1,7 s conforme a carga da máquina (outras sessões rodavam testes ao mesmo tempo) e o elemento é sempre texto (título, parágrafo ou o logotipo), nunca imagem: serve para dizer isso, **não como número; é medida de laboratório, não de campo**.

**Altura da home, a decidir (já registrada nas TASKs 957 e 958).** Fim da rolagem, base para agora: 5529 para 14752 px a 320 (×2,67), 4956 para 13093 a 390 (×2,64), 4158 para 11026 a 768 (×2,65) e 2890 para 7573 a 1440 (×2,62). As outras páginas crescem de ×1,07 a ×1,15.

**Defeitos meus no executor, achados e corrigidos antes da rodada final.**
1. O primeiro H1 comparava o texto com a quebra de linha do `innerText`; passou a normalizar o espaço.
2. O item de imagens reprovava as logos decorativas (sem `width`/`height`, `alt=""`, `aria-hidden`): a regra de dimensões só vale quando há dimensões declaradas.
3. O item de alvo de toque não tinha a exceção de espaçamento da WCAG 2.5.8 (alvo menor que 24 px passa se um círculo de 24 px em volta dele não toca outro alvo).
4. Eu esperava o botão de cadastro do cabeçalho na home do celular, mas o `style.css` o oculta de propósito (TASK-948): o contrato passou a ser "presente, com o destino certo e oculto" mais o botão do hero na primeira tela.
5. A página Ajuda não tem botão de cadastro no conteúdo; o item de J exigia.
6. Depois de clicar em "Recusar", o ponteiro ficava sobre um `.feature-card` (`translateY` no hover) e o item de espaço residual lia 3 px a mais: o ponteiro vai para o canto e o executor espera 450 ms.
7. O contraste lia o pior ponto do degradê (sobrestimava a reprovação) e media durante a animação de entrada do hero: passou a esperar o fim das animações e a conferir **os pixels reais** quando o pior caso reprova.
8. O logotipo ("Expense") entrava na conta; é isento (WCAG 1.4.3) e saiu.
9. Os testes de Escape e de figuras não detectavam o defeito que dizem detectar: com a linha `toggle.focus()` removida o item continuava passando, porque o foco já estava no alternador (agora o foco vai antes para um link do menu e o Escape o devolve); e o "CLS das figuras" olhava os nós deslocados, que são os de baixo, não a imagem (agora mede qualquer deslocamento depois que a rolagem começa). O de foco fora da janela só olhava a vertical.
10. O teste de teclado sem JavaScript reprovou duas vezes (as duas em Recursos a 390 px): o Chrome sem janela em primeiro plano às vezes **volta ao primeiro controle em vez de sair da página** depois do último. Isso não é armadilha de foco; o item passou a exigir "sai da página ou volta ao primeiro" depois de uma primeira volta completa. E o K8 reprovou duas vezes (Preços a 1440 px, aviso aberto) porque o aviso ainda não tinha aberto quando a visita começava, com a máquina carregada por outras sessões: o executor passou a esperar o aviso aparecer. A rodada final é a de depois dessas correções.
11. `/app/` e `/app/cadastro` **respondem 200 no `php -S`** (o servidor devolve o `index.php` a caminhos sem extensão que não existem), então um 200 ali não prova nada: o executor só confere o `href` e a **URL pedida pelo clique** (X3, N3).

**Prova de que a matriz reprova defeito de verdade (`mutate966.py`).** 46 mutações, uma por vez, numa cópia isolada do site, cada uma com o recorte do verificador (item, página e largura) onde o defeito tem de aparecer, e 3 controles. O controle do recorte roda antes, sem mutação; a mutação conta como detectada **só se o item previsto passa na cópia original e reprova na mutada** (ou, para os contrastes que já reprovam por outro motivo, se aparece um elemento novo ou uma razão menor). **49 de 49 como esperado.** Entre as mutações: rolagem horizontal a 320 px, "R$" separado do número, limite de grupos na configuração, imagem com largura declarada errada, figuras sem `width` e `height`, menu sem `aria-expanded`, Escape que não devolve o foco, menu escondido no celular, alternador visível no desktop, menu aberto com rolagem horizontal, destino do cadastro e de "Entrar" trocados, foco sem contorno e com contorno claro, link que o Tab não alcança (`inert`), `tabindex` positivo, controle fora da janela, texto claro sobre o degradê, hover claro, transição e rolagem suave fora de `prefers-reduced-motion`, pergunta que não abre, resumos de 12 px colados, aviso que cobre 70% da janela, sem espaço reservado, com espaço residual depois de Recusar e sem rolar o botão ao reabrir, aviso visível sem JavaScript e sem nome acessível, pedido externo antes da escolha, console com erro, canonical em `http://localhost`, âncora e página inexistentes, imagem inexistente, `loading="lazy"` removido, conteúdo que empurra a página ao rolar. Os 3 controles (sem mutação, comentário novo no PHP e no CSS, texto do aviso mais curto) não acrescentam nenhuma falha. Na primeira rodada, 9 das 48 execuções saíram ERRADO, todas por culpa do **meu** teste: 3 do executor (Escape, deslocamento na rolagem e foco fora da janela na horizontal, item 9), 3 de mutação mal desenhada ("R$" num `dd` com `white-space: nowrap`, que não quebra; `tabindex="-1"`, que sai da ordem de propósito; resumos pequenos mas com folga, que a exceção da WCAG 2.5.8 aceita) e 3 de contraste que já reprovava por outro motivo (a prova passou a ser um elemento novo ou uma razão menor). Corrigi e rodei tudo de novo; entrou mais uma mutação, a do conteúdo que empurra a página ao rolar.

**Verificação.**
- **Lint e estilo:** `php -l` nos 9 PHP alterados pela feature (`index.php`, `manual.php`, `precos.php`, `recursos.php`, `config.php`, `helpers.php`, `header.php`, `nav.php`, `check-landing.php`): "No syntax errors detected" em todos. `node --check` em `consent.js` e `nav.js`: sem erro. `git diff --check 59f7e862df HEAD`: limpo. Varredura de credenciais nas linhas acrescentadas (sem os PNG): **0 ocorrências** de chave de nuvem, de token do GitHub, de chave privada e de sequência base64 de 48 caracteres ou mais; a palavra "token" aparece só em texto de documentação.
- **Verificador da home:** `php site/tools/check-landing.php`: **158 de 158**, saída 0.
- **Regressão:** `consent964.mjs` (aviso de cookies) **723 de 723**, com o layout fechado igual à referência da TASK-964 (o §21 registra 704; o script de hoje tem mais itens e todos passam); `events963.mjs` (medição) **36 de 36**: 35 na rodada normal e o E16, que compara a sequência do `gtag`, o cookie e a requisição externa do aceite com a base e roda à parte (`--head`), também OK.
- **Escopo do diff da feature contra `59f7e862df`:** só `site/` (PHP, `style.css`, `consent.js`, 4 PNG), `site/tools/`, `site/README.md`, `docs/analytics/README.md` e `docs/feature/…`; **0 arquivos** em `backend/`, `frontend/`, `app/` e `.github/`, **0 migrations**. `origin/dev` avançou 64 commits desde a base e nenhum toca `site/` nem `docs/analytics/`: o merge do PR não deve ter conflito.

**Limites (o que esta task não prova).**
- **Sem dado de campo.** Nada de CrUX, GA4, Search Console ou usuário real: LCP, CLS e bytes são de laboratório, num servidor local sem HTTPS, HTTP/2 nem compressão. O peso em produção depende da compressão do servidor FTP, que não verifiquei.
- **O destino `/app/` e `/app/cadastro` não foi exercitado.** O `php -S` não serve o app; só conferi o `href` (X3, H1, H2, J3, J5) e a URL que o clique pede (N3). Que a página de cadastro do app abre, e que o `signup_click` (que sai da página) chega ao GA4, **não está verificado**.
- **Só Chrome 159, headless, no Windows 11**, com janela emulada em escala 1 e cliques de mouse. Nada de Firefox, Safari, iOS, Android, toque, barra dinâmica do celular, modo escuro, contraste forçado, zoom de texto, orientação deitada nem impressão.
- **Sem leitor de tela.** Conferi nome, papel e estado por atributo e a ordem de foco; ouvir o que NVDA ou VoiceOver anunciam continua sendo teste humano.
- **O contraste é cálculo, não ferramenta externa:** fórmula da WCAG sobre as cores computadas, com medição por pixel onde há degradê. Texto dentro de imagem (as capturas e a imagem social) não entra.
- **A prévia social e o JSON-LD** seguem como nas TASKs 960 e 961: não vistos em validador nem em plataforma real.
- **Os executores ficam fora do repositório**, como os das tasks anteriores; para repetir a medição é preciso o `matrix966.mjs` desta sessão.

**Decisões em aberto (gate humano).**
1. **Contraste da marca (achados 1, 2 e 3).** O verde `--green` dá 3,12:1 com texto branco e 2,97:1 sobre `--bg-soft`. Resolver mexe na identidade visual (o specify manda preservá-la); o precedente existente é `--green-dark` (#0a7a4f), usado nos números do percurso e no anel de foco. Não mudei nada.
2. **Abrir backlog** para os achados 1 a 7 e para o ícone baixado em duplicidade (todos já existiam), em uma ou mais issues: escreve em repositório público, só com aprovação.
3. **Custo de peso e altura da home** (+23,0% de bytes, ×2,6 a 2,7 de altura, +11,9% no carregamento), já avisado nas TASKs 957 e 958.
4. **Botões do hero sob o aviso a 320 × 568** (ponto acima): manter, ou deixar uma saída de cadastro visível acima do aviso nessa largura.
5. **Versionar o `matrix966.mjs`** (por exemplo em `site/tools/`, com uma linha no README do site): hoje a matriz só existe nesta sessão, e sem ela esta medição não se repete. Recomendo sim para a matriz e não para o `mutate966.py`.

## 24. Matriz de navegador versionada (TASK-1025)

**Critério** (tasks.md): `node site/tools/check-browser.mjs` roda a partir do repositório, sem arquivo de fora dele, só alcança 127.0.0.1, não apaga perfil que não criou, reproduz o resultado da TASK-966, continua reprovando os defeitos plantados e está descrito em `site/README.md` com as reprovações conhecidas ligadas às issues.

**O que entrou.** `site/tools/check-browser.mjs` (o `matrix966.mjs` da §23), a seção "Verificação no navegador" no `site/README.md` e as issues BL-212 (#551, prioridade P1), BL-213 (#552, P2) e BL-214 (#553, P2), no projeto "Expense" em Backlog. `site/public/` e `site/src/` não mudaram.

**O que mudou em relação ao executor da §23.** As verificações são as mesmas, com uma exceção (o `B5`, abaixo). Mudou o que o prendia à sessão ou era arriscado para rodar na máquina de outra pessoa:
- argumentos com padrão (`--base`, `--root`, `--chrome` ou `CHROME_PATH`) e `--out` opcional; o limite de grupos vem do `config.php`;
- `--base` só aceita `http://127.0.0.1:PORTA`;
- `--profile` saiu: o executor apagava a pasta que recebesse; agora cria e apaga só perfis temporários próprios;
- `--cdp` saiu: o Chrome escolhe a porta, então não há como se ligar a um navegador que já estava aberto nela;
- saída 2 quando não dá para rodar (sem servidor, sem Chrome, filtro que não seleciona nada); antes, zero itens contava como sucesso.

**Dois defeitos meus, achados e corrigidos nesta task.**
1. **A limpeza não funcionava:** a primeira rodada de defeitos plantados deixou 80 perfis em `%TEMP%`. No Windows o diretório continua preso por um instante depois do `taskkill` (`EPERM`); agora o executor espera e tenta de novo. Apaguei os que sobraram.
2. **`B5` oscilava:** a foto de referência do layout saía uns 0,65 s depois da carga, e a animação de entrada do topo da home (`hero-rise`) dura até 0,78 s. O controle "texto do aviso mais curto" reprovou uma vez por isso. O grupo B passou a esperar o fim das animações, como o C já fazia.

**Verificação** (versão final do arquivo):
- matriz completa contra o `php -S` desta branch: **1062 de 1131**, com as mesmas verificações reprovando (`L6`, `K4`, `C1`, `C2`, `R1`, `W1`, `W6`); item a item contra a rodada da §23 (1061), só o `W1` difere, porque o salto de layout na carga oscila;
- `mutate966.py` apontado para o arquivo do repositório: **49 de 49 como esperado** (46 defeitos e 3 controles);
- recusas: `--base` externo, servidor ausente, filtro vazio, grupo desconhecido e Chrome inexistente saem com 2 e mensagem;
- perfis temporários depois de tudo: nenhum sobrando;
- `node --check`, `git diff --check` e `php site/tools/check-landing.php` (158/158, que confere os caminhos citados no README): sem erro.

**Limites.** Só rodada no Windows 11 com Chrome 159 e Node 25; os caminhos padrão do Chrome para macOS e Linux e o mínimo "Node 22" não foram testados. O `mutate966.py` continua fora do repositório.

## 25. Checklist de integração na branch da feature

Rodado em 20261223 no tip `f012f95656`, antes do PR único para a `dev` (`04-implementation.md` §1, item 5):

- `php -l` nos 9 PHP alterados e `node --check` em `consent.js` e `check-browser.mjs`: sem erro; `git diff --check 59f7e862df HEAD`: limpo;
- `php site/tools/check-landing.php`: 158/158;
- matriz de navegador e defeitos plantados: os da §24 (mesmo conteúdo de `site/`);
- escopo do diff: só `site/`, `docs/analytics/README.md` e `docs/feature/`; 0 arquivos em `backend/`, `frontend/`, `app/` e `.github/`; 0 migrations, então `pint`, `phpunit` e `tsc` não se aplicam;
- varredura do diff: 0 chaves, caminhos locais ou e-mails pessoais; nenhum arquivo sensível;
- merge simulado com a `origin/dev` (`a49e9e1f5a`): sem conflito, e a `dev` não mudou `site/` desde a base.
