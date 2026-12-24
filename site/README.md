# Site público

Site de apresentação do Shared Expense: a home, Recursos, Preços, o manual de uso, Contato, Sugestões, Excluir conta e os documentos legais. É PHP puro, sem build nem dependências, separado do app web (`frontend/`, servido em `/app/`) e do backend.

Este arquivo guarda o que o código não deixa evidente: **onde entra cada novidade**, **o que revisar junto** e **o que conferir antes de publicar**. Os documentos legais têm README próprio: `site/src/legal/README.md`.

## Ver e publicar

Na raiz do repositório:

```bash
php -S 127.0.0.1:8090 -t site/public
```

Abra `http://127.0.0.1:8090/`. Fora do domínio de produção o Google Analytics não é carregado (`analytics_id()`, em `site/src/helpers.php`), então o servidor local não conta visita.

O deploy (`.github/workflows/deploy-site.yml`) roda a cada push na `main`: publica `site/public/` em `/www/` e `site/src/` em `/src/`. `site/tools/` e este arquivo não vão ao ar. Uma mudança só aparece em produção depois que a `main` a recebe.

## Mapa

As páginas citadas sem pasta ficam em `site/public/`.

| Onde | O que é |
|---|---|
| `index.php` | Home. Os textos ficam em arrays no topo do arquivo (`$pillars`, `$moreResources`, `$journeys`, `$screens`, `$scenarios`, `$trips`, `$privacy`, `$faq`) e o HTML os percorre. |
| `recursos.php` | O que o produto faz, por tema: `#grupos`, `#divisao`, `#saldos-e-acerto`, `#meus-gastos` e `#contato-e-avisos`. |
| `precos.php` | Planos (vêm de `site/src/config.php`) e condições gratuitas. |
| `manual.php` | Passo a passo (“como eu faço?”), com ids como `#criar-conta`, `#entender-divisao`, `#rateio-parcial`, `#parcelas`, `#saldos`, `#pagar` e `#acompanhar-gastos`. |
| `contato.php`, `sugestoes.php`, `excluir-conta.php` | Suporte. |
| `guias.php` e `guia-<slug>.php` | Guias educativos para quem ainda não conhece o produto (item BL-062). `guias.php` é o índice; cada guia é um arquivo `guia-<slug>.php` mais uma entrada em `site/src/guias.php`. Quem produz é o `/novo-artigo` (`docs/editorial/README.md`). Enquanto `site/src/guias.php` está vazio, o índice sai com `noindex` e fora do menu e do sitemap. |
| `privacidade.php`, `termos.php` | Cabeçalho e navegação. O texto jurídico fica em `site/src/legal/`. |
| `site/src/config.php` | Fonte única de marca, endereços, menu, planos e limite de grupos. |
| `site/src/helpers.php` | `e()`, `asset()`, `json_ld()`, `analytics_id()` e `icon()`. |
| `site/src/templates/` | `header.php` (metadados), `nav.php`, `footer.php`, `consent.php` e `logo.php`. |
| `site/public/assets/` | Estilos, scripts, capturas do app e imagem social. |
| `site/tools/` | `og-home.html` (fonte da imagem social), `gerar-datas-legais.sh` (roda no deploy), `check-landing.php` (verificação do HTML, seção “Verificação automática”) e `check-browser.mjs` (seção “Verificação no navegador”). Para os guias: `conferir-rateio.php` (recalcula os exemplos numéricos de um guia), `check-editorial.php` (contratos dos agentes e da skill `/novo-artigo`) e `tests/` (testes de `conferir-rateio.php`, da área de guias e do `check-editorial.php`, por exemplo `php site/tools/tests/guias-test.php`). |
| `site/public/sitemap.xml` e `site/public/robots.txt` | Indexação. O `robots.txt` bloqueia `/app/`. |

## Uma fonte só

Cada dado mora num lugar. As páginas leem de lá e não repetem o valor no meio do texto.

| Dado | Chave em `site/src/config.php` | Quem lê |
|---|---|---|
| Marca | `brand_name` | Títulos, `og:site_name` e nome no JSON-LD. |
| Slogan e descrição padrão | `tagline` e `description` | O slogan abre o Hero. A descrição vale só para a página que não declara a sua. |
| Endereço do site | `site_url` | Canonical, `og:url`, URL da imagem social e `@id` do JSON-LD. |
| Cadastro e entrada | `app_signup_url` e `app_login_url` | Botões do menu, do Hero e da chamada final. |
| Limite de grupos grátis | `free_groups_limit` | Hero e FAQ da home, Recursos, Preços e manual. Espelha `MAX_GROUPS_CREATED_PER_USER`, em `backend/app/Http/Controllers/GroupController.php`: o site não lê o backend, então mudou lá, mude aqui. |
| Planos | `plans` | Preços. O Pro aparece como “em breve” e o produto não cobra nada: não o apresente como contratável. |
| Menu e rodapé | `nav` e `footer_nav` | Navegação. A home toma do `footer_nav` o rótulo do link da política de privacidade. |
| Google Analytics | `ga_measurement_id` | Só no domínio de produção e só depois do aceite (`site/public/assets/consent.js`). O app usa a mesma propriedade: trocar exige mudar nos dois. |

## Onde entra uma novidade

**Hero** é a primeira dobra da home: o `h1`, o texto de abertura, os botões e o exemplo `#exemplo`. Responda na ordem e pare na primeira resposta “sim”.

| # | Pergunta | Onde entra |
|---|---|---|
| 1 | Muda quem usa o produto ou a promessa que cabe em uma frase? | **Hero** e o exemplo `#exemplo`. Junto vão o título e a descrição da home, a imagem social e o JSON-LD (veja “Mudou isto, revise aquilo”). É decisão de produto, não ajuste de texto. |
| 2 | É um fluxo que a pessoa repete (todo mês, a cada compra) e dá para mostrar numa tela ou num caso curto? | **Demonstração**: uma tela real em `#demonstracao` (`$screens`) ou um caso em `#cenarios` (`$scenarios` e `$trips`). Só vira item de `#pilares` se mudar o que um dos dois pilares promete. |
| 3 | É uma dúvida de quem ainda não tem conta (preço, cartão, privacidade, “preciso de grupo?”)? | **FAQ** da home (`$faq`). Se for sobre quem vê o quê, o bloco de privacidade (`$privacy`). |
| 4 | É detalhe, variação ou exceção de um fluxo que já existe (um campo, uma opção, um formato)? | Fora da home. **Recursos** (`recursos.php`) se responde “o produto faz isso?”. **Ajuda** (`manual.php`) se responde “como eu faço?”. A home recebe, no máximo, um link para o id certo. |
| 5 | É preço, plano ou limite? | `site/src/config.php` e **Preços**. A home lê o config. |
| 6 | É texto jurídico? | `site/src/legal/`, com as regras do README dessa pasta. |
| 7 | É um tema que atrai quem ainda procura como dividir despesas (viagem, república, Pix)? | Um **guia**: `/novo-artigo <slug>` (`docs/editorial/README.md`), que acrescenta `guia-<slug>.php` e a entrada em `site/src/guias.php`. Não vira bloco da home. |

Valem em qualquer lugar:

- **Não repita listas.** O que cabe numa frase de um pilar não vira cartão de “Mais recursos” (`$moreResources`). Lista que cresce manda o detalhe para Recursos ou Ajuda.
- **Cada trecho se entende sozinho.** Quem chega por uma âncora (`#exemplo`, `#faq-pix`) lê só aquele trecho: nomeie as pessoas e repita os valores em vez de escrever “como acima”.
- **Exemplos com nome são fictícios, e dizem isso.**
- **Toda afirmação tem lastro** no manual, no backend ou em `docs/sdd/01-specify.md` (§3.4 Despesas, §3.8 Meus gastos e a regra 10 da seção 4). Funcionalidade que ainda não existe não entra.

## O que a página não promete

- A divisão é sempre **igual** entre as pessoas marcadas na despesa. Não há peso nem percentual por pessoa, e quem pagou pode ou não participar.
- O Expense gera o QR Code e o Pix Copia e Cola, mas **não move dinheiro**: o Pix sai do aplicativo do banco, direto para a pessoa.
- Meus gastos é **privado** e não é saldo. A parte de cada participante entra sozinha, e acertar a conta não a reduz.
- Nada de orçamento, metas ou integração bancária, nem avaliações, depoimentos ou números de uso inventados.
- O plano Pro fica “em breve” enquanto o produto não cobrar.
- Capturas e exemplos não trazem dado real nem QR Code utilizável.

## Mudou isto, revise aquilo

| Mudou | Revise junto |
|---|---|
| Valores ou nomes do `#exemplo` | `site/tools/og-home.html`, a imagem `site/public/assets/og-home.png` regenerada e o `alt` em `$socialImage` (seção “Imagem social”). |
| `$pageDescription` | Ela só afirma o que o texto visível diz e fica abaixo de 160 caracteres. `og:description`, `twitter:description` e o `description` do JSON-LD usam a mesma. |
| Título de um item de `$pillars` ou de `$moreResources` | O JSON-LD: `$featureList` é montada desses títulos. |
| A resposta de `faq-produto`, em especial “Funciona no navegador, no computador e no celular.” | `operatingSystem` do JSON-LD, que se apoia nessa frase. |
| Uma captura em `site/public/assets/` | `$screens`: `width`, `height`, `alt` e `caption` conforme a imagem nova. A `app-home.png` também é a imagem social padrão das páginas internas, e o `header.php` assume 1349 × 592. |
| `site_url` ou `$pagePath` | Nada à mão: canonical, `og:url`, imagem social e `@id` do JSON-LD saem da mesma URL. |
| Um id em `recursos.php` ou `manual.php` | Os links da home que apontam para ele (`$pillars`, `$scenarios`, `$faq`). O link quebra sem aviso do PHP. |
| `site/src/legal/privacidade.php` | O bloco `$privacy` e a resposta `faq-visibilidade`. Qualquer commit em `site/src/legal/` muda a data de atualização do documento. |
| O `id` de uma pergunta de `$faq` | Evite: o id vira âncora, e links salvos ou compartilhados dependem dele. Ele também é o valor medido em `faq_open`, e um id novo precisa entrar em `MEASURED`. |
| Um link novo para `app_signup_url`, `#exemplo` ou uma tela da prévia | O `data-track` dele e, se for uma posição nova, o valor em `MEASURED`. Sem isso o clique não aparece no relatório. |
| O texto, os botões ou o CSS do aviso de cookies (`consent.php`, `.consent-banner*`) | Nada de espaço à mão: o `consent.js` mede a altura do aviso. Um elemento novo fixo na base da tela tem de somar a própria altura a `--consent-space` (seção “Aviso de cookies fixo”). |
| Uma página nova | `site/public/sitemap.xml`, `nav` ou `footer_nav` se entrar no menu, e `$pageTitle`, `$pageDescription` e `$pagePath` próprios. |

## Checklist antes de publicar

Revise o que a mudança toca, não tudo.

### Telas

- [ ] As três capturas (`app-home.png`, `app-meus-gastos-por-dia.png` e `app-meus-gastos-por-categoria.png`, em `site/public/assets/`) mostram o app de hoje, com dados 100% fictícios do mesmo mês e totais que fecham entre as telas e com o `#exemplo`.
- [ ] Nenhum dado real, e-mail real ou QR Code utilizável aparece nelas.
- [ ] `width`, `height`, `alt` e `caption` de `$screens` correspondem ao arquivo atual. Releia a imagem, não a legenda antiga.
- [ ] Trocou o arquivo mantendo o nome? O endereço não muda e `asset()` não acrescenta versão, então navegadores e plataformas que guardaram a imagem podem mostrar a antiga por um tempo.

### Links

- [ ] “Criar conta grátis” aponta para `app_signup_url` e “Entrar” para `app_login_url`.
- [ ] Todo link para `app_signup_url` leva `data-track="signup_click"` e uma posição que está em `MEASURED` (seção “Medição de interações”).
- [ ] As âncoras `#exemplo`, `#meus-gastos` e `#como-funciona` continuam existindo na home: o menu e links externos dependem delas.
- [ ] Todo link para `recursos.php` ou `manual.php` com âncora aponta para um id que existe.
- [ ] Só existe link para destino publicado. Sem guia publicado, não há “Guias”.
- [ ] Os nomes dos documentos legais são os de `footer_nav`.

### Limites

- [ ] O limite de grupos vem só de `free_groups_limit`, e nenhum texto escreve o número.
- [ ] O limite é de grupos **criados**. Participar por convite não conta, e o texto deixa essa diferença clara.
- [ ] Cadastro “sem cartão”, “grátis” e o Pro “em breve” só continuam no ar enquanto forem verdade.

### FAQ

- [ ] Cada pergunta é um `<details>` nativo, fechado e sem script, com um `id` que começa por `faq-`.
- [ ] Cada resposta se entende sozinha, tem lastro e não promete o que a seção “O que a página não promete” proíbe.
- [ ] Antes de acrescentar uma pergunta, veja se alguma existente já a cobre.
- [ ] `faq-gratuidade` e `faq-visibilidade` seguem o config e a política de privacidade.

### Metadados

- [ ] O título da home segue “Dividir despesas e controlar gastos | marca” (a marca vem de `brand_name`), e cada página tem um único `h1`.
- [ ] A descrição só diz o que o texto visível diz e cabe em 160 caracteres.
- [ ] Canonical, `og:url` e `@id` do JSON-LD saem de `site_url` mais `$pagePath`.
- [ ] Páginas internas declaram `$pageTitle`, `$pageDescription` e `$pagePath`. Só a home declara `$socialImage` e `$structuredData`.
- [ ] `og:image` e `twitter:image` apontam para um arquivo que existe, com as dimensões reais.

### Layout e acesso

- [ ] Larguras de 320, 360, 390, 768 e 1440 px: sem rolagem horizontal e com os valores (“R$ 300”) inteiros, sem quebra entre o símbolo e o número.
- [ ] Teclado: ordem de foco coerente, foco visível e botões de cadastro alcançáveis com o aviso de cookies aberto e fechado.
- [ ] Aviso de cookies aberto: no fim da página o rodapé e o botão “Preferências de cookies” ficam acima do aviso, e o foco por Tab e os atalhos `#` não terminam debaixo dele. Fechado, não sobra espaço.
- [ ] Contraste de pelo menos 4,5:1 no texto comum e 3:1 no texto grande, e nada essencial depende de animação.

Para conferir: `php -l` em cada arquivo PHP alterado, `node --check site/public/assets/consent.js` se o script mudou, `php site/tools/check-landing.php` (seção “Verificação automática”), `node site/tools/check-browser.mjs` (seção “Verificação no navegador”) e o site local no navegador, nas larguras acima.

## Verificação automática

```bash
php site/tools/check-landing.php
```

Na raiz do repositório e sem servidor: cada página (home, Recursos, Preços e manual, mais Contato como página de controle) é renderizada em um processo PHP próprio, e o HTML sai pelo `DOMDocument`. A saída tem uma linha `OK` ou `FALHA` por item e termina com o total. O código de saída é **0** se tudo passa, **1** se algum item falha e **2** se a chamada está errada (por exemplo, `--root` sem `public/` e `src/`). Opções: `--page precos.php` (repetível), `--root DIR` e `--quiet` (só as falhas).

| Confere | Itens |
|---|---|
| Cada página | Renderiza sem aviso nem erro do PHP; `<html lang="pt-BR">` e um só `<main>`; um `<title>` com a marca e um só `h1`; descrição de até 160 caracteres, igual em `og:` e `twitter:`; canonical e `og:url` iguais a `site_url` mais o caminho; imagem social existente, com as dimensões declaradas iguais às do arquivo; ids únicos; `aria-labelledby`, `aria-controls` e `for` apontando para ids que existem; todo link com âncora chegando a um id que existe (inclusive nas outras páginas); links, scripts, folhas de estilo e imagens locais apontando para arquivos que existem; `alt` em toda imagem, e `width` e `height` reais nas capturas; menu, rodapé e botões do cabeçalho; aviso de cookies e `consent.js`; todo `data-track*` com evento, elemento e valor de `MEASURED`, e todo link de cadastro medido. |
| Só a home | Título e `h1` aprovados; imagem social própria de 1200 × 630 px; JSON-LD único, decodificável, com `WebSite` e `WebApplication` e os `@id` de `site_url`; o `#exemplo` (R$ 300, parte de R$ 100, R$ 200 a receber), a viagem de R$ 900 e o passeio de R$ 240; as dez perguntas do FAQ com o próprio id como valor medido; as três telas; os dois caminhos. |
| Fora da home | Nenhum JSON-LD e nenhum metadado da home (título, descrição, canonical, imagem social e `og-home.png`). Por isso a verificação inclui `contato.php`, mesmo quando se pede só uma página. |
| Limite de grupos | Todo número ligado a “grupos” ou a “limite de” no texto visível é o de `free_groups_limit`. |
| Preços | As condições gratuitas vêm antes dos planos, e cada plano de `plans` vira um cartão com nome, preço, selo e botão para o cadastro. |
| O site | Títulos diferentes entre si, e todo endereço do `sitemap.xml` é uma página que existe. |
| Este arquivo | Todo caminho e arquivo citado entre crases existe, toda âncora citada entre crases (como `#exemplo`) existe nas quatro páginas, todo link relativo resolve, toda chave citada em “Uma fonte só” existe no `config.php`, e todo evento e valor de `MEASURED` consta, entre crases, em `docs/analytics/README.md`. |

**Para provar que ela reprova**, copie o `site/` para fora do repositório, estrague uma coisa e aponte `--root` para a cópia. Sem `docs/` ao lado, a cópia pula só o que depende do repositório inteiro (a tabela de eventos em `docs/analytics/README.md` e os caminhos `docs/` deste arquivo):

```bash
cp -r site /tmp/site-teste
sed -i 's|<h1>|<h2>|' /tmp/site-teste/public/manual.php
php site/tools/check-landing.php --root /tmp/site-teste --page manual.php
echo $?
```

Esperado: uma linha `FALHA manual.php H1` e saída `1`. Na máquina Windows, use uma pasta temporária sua no lugar de `/tmp`.

**O que ela não vê.** O app em `/app/` (só se confere que os links de cadastro e de entrada usam os endereços do `config.php`), o navegador (layout, contraste, foco, rolagem, o aviso de cookies na tela), o Google Analytics e as plataformas de compartilhamento. A parte de navegador está na seção “Verificação no navegador”; o resto continua no checklist acima. **Quando mudar de propósito** um valor que ela fixa (o número do `#exemplo`, as dez perguntas, o título da home, os ids do manual), atualize o item no fim de `check-landing.php`: ela reprova a mudança até alguém decidir que é intencional.

## Verificação no navegador

O `check-landing.php` lê o HTML. O que só existe na tela (largura, foco, contraste, movimento, o aviso de cookies aberto, o menu sem JavaScript, o peso transferido) é conferido por `site/tools/check-browser.mjs`. Precisa de Node 22 ou mais novo e do Google Chrome. Na raiz do repositório, com o site no ar em um terminal:

```bash
php -S 127.0.0.1:8090 -t site/public
```

e, em outro:

```bash
node site/tools/check-browser.mjs
```

Ela abre home, Recursos, Preços e manual em 320, 360, 390, 768 e 1440 px num Chrome sem janela, com perfil temporário, que **não alcança nenhum host externo**. A saída é **0** se tudo passa, **1** se algum item reprova e **2** se não deu para rodar. A rodada completa leva alguns minutos.

Opções: `--only` (grupos, como `K,C`), `--pages`, `--sizes`, `--out` (grava o detalhe de cada item; deixe o arquivo fora do repositório), `--base` (outra porta em `127.0.0.1`), `--chrome` (ou a variável `CHROME_PATH`) e `--root` (ao medir uma cópia do site, a pasta `public` que está sendo servida).

| Grupo | Confere |
|---|---|
| L | Rolagem horizontal, blocos vazando, um `h1`, valores e “R$ n” numa linha só, imagens, tamanho dos alvos, console, pedidos de rede e canonical. |
| H | Cabeçalho e menu do celular. |
| J | A página sem JavaScript. |
| K | Teclado: ordem, foco visível e nada sob o aviso de cookies. |
| C | Contraste de texto e de controles em cada estado. |
| R | Movimento reduzido. |
| F | Perguntas frequentes da home. |
| N | Navegação por clique. |
| W | Estabilidade do layout (CLS), altura, imagens e bytes transferidos. |
| B | Aviso de cookies. |
| X | Links e âncoras. |

**Reprovações conhecidas** (medidas em 2026-12-23), por isso a saída hoje é 1:

| Itens | Defeito | Issue |
|---|---|---|
| `W1` | No celular o menu aparece aberto e a página salta quando ele fecha. Oscila entre execuções. | [BL-212](https://github.com/isacaguiar/expense/issues/551) |
| `C1`, `C2`, `K4` | Contraste abaixo do mínimo no botão verde, nos destaques dos títulos, no texto do topo da home e no anel de foco sobre fundo escuro. | [BL-213](https://github.com/isacaguiar/expense/issues/552) |
| `R1`, `L6`, `W6` | Transições que ignoram movimento reduzido e logo da Novemax achatada a 768 px. | [BL-214](https://github.com/isacaguiar/expense/issues/553) |

Uma reprovação fora dessa lista é novidade: investigue antes de publicar. Ao corrigir um item, apague a linha.

**O que ela não vê.** O app em `/app/` (só o endereço que o clique pede), Firefox, Safari, celular de verdade, toque, leitor de tela e dados de usuários reais. Os valores que ela fixa (os números dos exemplos, a quantidade de perguntas) ficam na constante `VALORES` do próprio arquivo: mude junto com a página.

## Imagem social

A imagem da home é `site/public/assets/og-home.png`, de 1200 × 630 px. Ela é gerada de `site/tools/og-home.html`, não desenhada à mão. A regra é: **mudou o `#exemplo`, regenere a imagem e reescreva o `alt`**. O texto da imagem e o `alt` (`$socialImage`, em `index.php`) precisam dizer o mesmo.

O conteúdo da imagem segue as regras da página: exemplo fictício, divisão igual, nenhum QR Code nem promessa de transferência e nada a menos de 50 px das bordas (algumas plataformas recortam em 2:1).

Para regenerar, no Windows, a partir da raiz do repositório:

```powershell
$repo   = (Resolve-Path .).Path
$chrome = "C:\Program Files\Google\Chrome\Application\chrome.exe"
$perfil = Join-Path $env:TEMP "og-home-chrome"
$fonte  = "file:///" + (($repo -replace '\\', '/') -replace ' ', '%20') + "/site/tools/og-home.html"
$saida  = Join-Path $repo "site\public\assets\og-home.png"
Start-Process $chrome -Wait -ArgumentList "--headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 --window-size=1200,630 `"--user-data-dir=$perfil`" `"--screenshot=$saida`" `"$fonte`""
```

- O perfil temporário (`--user-data-dir`) evita mexer no perfil do seu Chrome.
- As aspas em volta dos caminhos são necessárias quando o caminho tem espaço: sem elas o Chrome não gera a imagem. O `%20` deixa a URL `file:///` válida.
- O desenho usa as fontes do sistema (Segoe UI no Windows). Ao escrever este guia, o comando reproduziu o PNG publicado byte a byte, mas outra máquina ou outra versão do Chrome pode diferir. Confira a imagem à vista, não pelo hash.
- A prévia só pode ser vista numa plataforma depois do deploy. Elas guardam a imagem em cache: use o depurador de links da plataforma (o do Facebook e o do LinkedIn, por exemplo) para pedir uma nova leitura.

## Dados estruturados (JSON-LD)

- Só a home emite: `WebSite` e `WebApplication`, declarados em `$structuredData` (`index.php`) e impressos pelo `header.php` por `json_ld()`.
- Tudo deriva de dados da própria página (marca, descrição, títulos dos recursos), para não afirmar o que o texto visível não diz.
- Ficaram de fora de propósito: `offers` (o preço mora em Preços e o Pro não é vendável), avaliações e `FAQPage`. Para entrarem, o texto visível precisa dar lastro primeiro.
- `json_ld()` escapa `<`, `>`, `&` e aspas. Se a codificação falhar, a página sai sem o bloco e o motivo vai para o `error_log`, sem erro 500. Nunca monte o `<script>` por concatenação.
- Depois do deploy, valide a home no Rich Results Test e no Schema Markup Validator.

## Medição de interações

- Seis interações são medidas no Google Analytics, só depois do aceite do aviso de cookies e só no domínio de produção. Sem aceite, depois de revogar ou sem ID (servidor local), nada sai e a página funciona igual. O detalhe de cada evento está em `docs/analytics/README.md`, seção 2.1.
- A lista é fechada e mora em `MEASURED`, no `site/public/assets/consent.js`: nomes de evento, o parâmetro de cada um e os valores aceitos. Um valor que não está lá é ignorado em silêncio.
- No HTML, o ponto medido leva `data-track` (o evento) e `data-track-value` (a posição, a tela ou a pergunta), ou `data-track-view` nos dois títulos. Os valores são fixos: nunca texto da página, endereço ou dado de pessoa.
- Clique só é medido em `<a>`, e a abertura de pergunta só em `<details>`. O `id` de cada pergunta do FAQ é o valor medido.
- Para medir um ponto novo: marque o HTML, inclua o evento e o valor em `MEASURED` e na tabela do `docs/analytics/README.md`, e confira no navegador que nada sai antes do aceite.

## Aviso de cookies fixo

- O aviso é `position: fixed` e não ocupa lugar na página. Enquanto ele está visível, o `consent.js` publica a altura dele na propriedade `--consent-space` do `<html>`, e o `style.css` a usa em dois lugares: `padding-bottom` do `body` (o fim da página rola até ficar acima do aviso) e `scroll-padding-bottom` do `html` (Tab, `#` e `scrollIntoView` param acima do aviso, não debaixo dele).
- Ao fechar o aviso a propriedade é retirada e os dois valores caem em 0: a página fica exatamente como antes, sem espaço sobrando. Redimensionar a janela, girar o aparelho ou aumentar o texto atualizam o valor (`ResizeObserver`; sem ele, o evento `resize`).
- Reabrir pelo botão “Preferências de cookies” do rodapé rola o botão para cima do aviso se ele tiver ficado debaixo.
- Não ponha `padding-bottom` nem `scroll-padding-bottom` próprios em `html` ou `body` sem somar `var(--consent-space, 0px)`, nem outro elemento fixo na base da tela sem contar com o aviso.
- Para conferir: abra a página sem o cookie `scd_consent`, vá ao fim e percorra a página com Tab; nenhum link deve ficar sob o aviso. Recuse, reabra pelo rodapé e confira que o espaço some e volta.
