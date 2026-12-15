# Plan — Slogan e Meus gastos no site

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261214 · Status: aprovado pelo usuário em 2026-12-14

---

## 0. Fatos do código que moldam o plan

- O site é PHP puro, sem framework, sem build, sem `style`/`script` inline, textos dinâmicos por `e()`, dados centrais em `site/src/config.php` (`docs/backlog/contexto-sdd-para-o-site-php.md`). **Não há suíte de testes do site**: a verificação é `php -l`, o servidor embutido (`php -S`) e a conferência visual a 375px e 1280px.
- `$config['tagline']` existe e **nenhuma página o lê** hoje. O slogan, portanto, ainda não aparece em tela no site; esta feature passa a exibi-lo (§1).
- `$config['description']` é a `<meta description>` padrão (`header.php:14`) e a home define a própria `$pageDescription`.
- O painel de marca do login tem três textos com default (`headline`, `highlight`, `description`) e é reusado por 3 telas: login (usa os defaults), cadastro e recuperação de senha (sobrescrevem os três). Trocar os defaults muda **só** o login.
- A data de cada documento legal é recalculada no deploy pelo commit que tocou `site/src/legal/<doc>.php`. Nada a regenerar à mão.
- O frontend tem teste que lê o slogan velho: `frontend/src/pages/LoginPage.test.tsx:179-180`.

## 1. Slogan (specify §2.1)

- `site/src/config.php`: `tagline` = `Controle e divisão de despesas` (sem ponto final; o texto antigo tinha, mas o novo vai também em título de bloco e em linha curta).
- `description` (usada na meta padrão e, por cópia, no login) passa a **uma frase só** (decisão A3):
  `Controle os seus gastos e divida despesas em grupo: veja o que cada pessoa deve e acerte via Pix, sozinho ou com quem divide as contas.`
  Conferir cada afirmação: controle pessoal (Meus gastos), divisão em grupo, quem deve, Pix. Sem promessa nova.
- **Onde o slogan aparece no site** (hoje em lugar nenhum): como `eyebrow` acima do `<h1>` da home, em `<p class="hero-eyebrow">`. Nas outras páginas ele não aparece; não se cria slogan em todo cabeçalho. CSS novo mínimo em `style.css` (`.hero-eyebrow`: cor da marca, caixa normal, peso médio, margem inferior pequena), reaproveitando as variáveis já existentes.
- Login: `LoginBrandingPanel.tsx` — defaults `headline = 'Controle e divisão'`, `highlight = 'de despesas.'`, `description` = o mesmo texto da frase acima. Cadastro e recuperação de senha não mudam (seus textos têm propósito próprio). O ponto final em "de despesas." continua porque o destaque do login é uma frase com ponto, como era "contas em dia.".
- Atualizar `LoginPage.test.tsx:179-180` para `Controle e divisão` / `de despesas.`.
- Alternativa descartada: ler o slogan do site no frontend. Os dois são projetos distintos (deploys separados, ver `deploy-site.yml` e `deploy-frontend.yml`), então o texto é copiado e a igualdade é conferida na task de fechamento, não por código.

## 2. Home (specify §2.2)

Em `site/public/index.php`:

- `<h1>` não muda (D4). Acima dele entra o eyebrow (§1). A `hero-lede` ganha, ao final, `Sozinho ou em grupo.` como frase própria (decisão A2: no hero; `<title>` e `$pageTitle` ficam).
- **Seção nova `#meus-gastos`**, entre o fim do hero e `#beneficios`, com `class="section section-soft"` e `aria-labelledby`. Estrutura reaproveitada, sem classe nova além do CSS do eyebrow:
  - `h2.section-title`: `Não tem grupo? <span class="accent">Controle o seu mês.</span>`
  - `p.section-lede`: `O Meus gastos mostra quanto você gastou no mês e em quê. Só você vê.`
  - `.feature-grid` com 3 `.feature-card`, vindos de `$spendingCards` (array no topo do arquivo, como `$featureCards`):
    1. ícone `pie-chart`, `Total e categorias`: `Veja o total do mês e quanto foi para Alimentação, Moradia, Transporte, Saúde, Lazer e Outros.`
    2. ícone `layers`, `Gastos só seus`: `Lance o que você pagou sozinho: à vista, parcelado ou fixo, como o aluguel que se repete todo mês.`
    3. ícone `users`, `As suas cotas entram sozinhas`: `Se você divide despesas em grupos, a sua parte aparece aqui sem digitar de novo.`
  - `p.section-more` com o link de cadastro (`$config['app_signup_url']`) e rótulo `Criar conta grátis`, no mesmo padrão do link "Ver todos os recursos".
- Os ícones já existem em `helpers.php` (`pie-chart`, `layers`, `users`); a task confere antes de usar, e usa só os existentes.
- Os 6 cartões de `#beneficios` não mudam. O cartão "Relatórios inteligentes" fica como está (mexer nele é a fase 2: o texto "inteligentes" é antigo, fora do pedido).
- `$pageDescription` da home: `Divida despesas de viagens, da casa ou da república e controle os seus próprios gastos. Veja quem deve a quem e acerte via Pix.`
- Sem captura de tela (A1): a seção é só texto e ícones.

## 3. Recursos, Manual e Preços (specify §2.4)

- `recursos.php`: novo bloco no array `$blocks`, **depois de "Fechar o mês e acertar as contas" e antes de "Cobrar sem constrangimento"**, título `Seus gastos, só seus`, com os 3 cartões do §2 (mesmo texto, para não haver duas redações) e ícones iguais. O comentário de regra do arquivo ("nada aspiracional") permanece. `pageDescription` ganha "controle dos seus gastos".
- `manual.php`: acrescentar `'acompanhar-gastos' => 'Acompanhar os seus gastos'` em `$steps` **depois de `historico`**, e a seção `10. Acompanhar os seus gastos` com: onde fica (menu **Meus gastos**, fora de qualquer grupo); mês, total e categorias; **Adicionar despesa** com tipo À Vista, Parcelada ou Fixa; a cota dos grupos entra sozinha e a categoria dela é escolhida por você; é privado. No FAQ entra `Preciso de um grupo para usar?` → `Não. O Meus gastos funciona sem grupo, e você pode criar um grupo quando precisar dividir uma despesa.`
- `precos.php` não muda; a linha vai em `config.php`, lista do plano Gratuito: `Meus gastos: controle pessoal do mês, com categorias` (depois de "Relatórios e histórico completo dos ciclos"). O plano Pro não muda.
- `MANUAL.md` e `docs/manual/` (manual do app) **não são tocados**: o specify pede isso só se houver divergência, e o plan não a encontrou (o manual do app já fala do app; é o do site que estava defasado). Registrar no log se a conferência na task achar algo diferente.

## 4. Política de Privacidade (specify §2.5)

Em `site/src/legal/privacidade.php`, item 2, novo `<li>` depois de "Dados de grupos e despesas":

> `<strong>Gastos pessoais:</strong> lançamentos que você registra no Meus gastos fora de qualquer grupo (descrição, data, valor e categoria) e as categorias que você escolhe para as suas cotas nos grupos. Só você tem acesso a esses dados; os demais membros e os administradores dos grupos não os veem.`

- O item 4 já diz que dados de grupo só são visíveis aos membros; não se mexe nele.
- Commit exclusivo desse arquivo (regra do README do diretório): nada de reformatar, e nenhum outro texto no mesmo commit que o toque. É o gate humano da feature: o usuário lê o texto antes do merge.
- Termos de Uso: nenhuma alteração; o plan não encontrou cláusula que o Meus gastos contradiga. Se a leitura na task achar uma, vira item de backlog, não escopo.

## 5. Fase 2 no backlog (specify §3)

Um arquivo novo em `docs/backlog/` (ID = o próximo livre no momento da criação, conferindo `docs/backlog/README.md` e as branches abertas, porque há numeração reservada em outra frente) com a lista das lacunas, cada uma com a fonte (feature arquivada) e a página do site que deve citá-la. Linha no índice `docs/backlog/README.md`. Prioridade BAIXA, origem esta feature.

## 6. Verificação

- Site: `php -l` em cada arquivo alterado; `php -S 127.0.0.1:8080 -t site/public`; `curl` de `/`, `/recursos.php`, `/manual.php`, `/precos.php`, `/privacidade.php` esperando 200 e o texto novo; conferência visual a 375px e 1280px (sem rolagem horizontal, CA-06) no navegador do painel. Parar o servidor embutido ao fim.
- Frontend: `npx vitest run src/pages/LoginPage.test.tsx` e `npx tsc --noEmit`; suíte completa só antes do PR, sem outra sessão rodando vitest.
- Fechamento: o slogan do `config.php` e o do login são **idênticos** (conferido por `grep` e registrado no `implementation.md`); `pr-readiness-checker` antes do PR.

## 7. Ordem de execução

Sem dependência técnica entre site e login; a única amarra é o texto do slogan, fixado no §1. Ordem em `tasks.md`, do que mais motiva o cadastro ao que carrega gate:

1. Slogan e descrição no site (config, eyebrow, CSS).
2. Home: subtítulo e seção do Meus gastos.
3. Recursos, Manual e plano Gratuito.
4. Login: defaults do painel e teste (domínio frontend).
5. Backlog da fase 2.
6. Política de Privacidade — **por último e em commit próprio**, com gate humano antes do merge.
7. Fechamento: validações, `pr-readiness-checker`, PR único contra `dev`.
