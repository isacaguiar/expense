# Specify — Slogan e Meus gastos no site

> Feature: trocar o slogan do produto (site e login do app) por um que cubra divisão em grupo e controle pessoal, e fazer o site apresentar o **Meus gastos** como motivo para criar conta, mesmo sem grupo. Pedido novo do usuário (2026-12-14), a partir de uma comparação entre as versões v1.7.0 a v1.16.0 do app e o texto do site.

Versão: 1.1 · Criado em: 20261214 · Status: aprovado pelo usuário em 2026-12-14 · v1.1 em 20261214 (correção ao escrever o plan: a data legal não é regenerada à mão, o deploy a recalcula a partir do commit; ver 2.5)

---

## 1. Problema

O site público foi alterado pela última vez em 2026-11-13 (`6b022bf9c9`) e descreve o produto como ele era na v1.4. Desde então o app ganhou o **Meus gastos** (v1.13.0 a v1.16.0), a única parte do produto que funciona **sem grupo**: reúne as cotas do usuário nos grupos e os lançamentos pessoais (À Vista, Parcelada ou Fixa), com categorias, a categoria sugerida pela despesa e as visões "Por dia" e "Por categoria". Nenhuma página do site cita isso (home, Recursos, Manual, Preços).

O slogan e o título da home só falam de grupo. Hoje:

| Onde | Texto | Arquivo |
|---|---|---|
| `tagline` do site | "Despesas compartilhadas, contas em dia." (nenhuma página lê o campo) | `site/src/config.php:12` |
| Painel de marca do login | "Despesas compartilhadas," + "contas em dia." | `frontend/src/pages/login/LoginBrandingPanel.tsx:44-45` |
| Título da home | "Divida despesas em grupo e saiba quem deve a quem" | `site/public/index.php:38` |
| Descrição (meta e login) | "Controle de despesas mensais fixas e variáveis entre grupos de usuários…" | `site/src/config.php:13`, `LoginBrandingPanel.tsx:46` |

Quem não tem grupo não encontra no site um motivo para se cadastrar. A Política de Privacidade também não menciona os lançamentos pessoais privados (só "despesas, parcelas, categorias e participantes" de grupos).

## 2. Requisitos

Esta feature é a **fase 1**. As demais lacunas do site ficam na fase 2, registrada no backlog (§3).

### 2.1 Slogan novo, uma fonte só

- O slogan passa a ser **"Controle e divisão de despesas"** (decisão do usuário, 2026-12-14).
- Vive em um único lugar no site: `tagline` de `site/src/config.php`. As páginas que mostram o slogan leem de lá.
- O painel de marca do login (`LoginBrandingPanel`) usa o mesmo texto, dividido nas duas linhas que o componente já tem ("Controle e divisão" / "de despesas."). O teste `LoginPage.test.tsx:179-180` acompanha a troca. A tela de cadastro reaproveita o painel com textos próprios e fica como está.
- O login é outro domínio no SDD (React): entra como **tasks separadas** desta mesma feature, com a skill `expense-frontend`.

### 2.2 Home do site

- O título da home continua falando de divisão em grupo (decisão do usuário: o slogan novo abrange as duas promessas, e a busca por "dividir despesas" continua servida).
- Um **subtítulo curto** "sozinho ou em grupo" deixa claro que o produto serve a quem não tem grupo. A redação exata fica para o plan.
- Uma **seção nova logo depois do hero**: "Não tem grupo? Controle o seu mês." Explica o Meus gastos em poucas linhas e leva ao cadastro (`app_signup_url`). Só afirma o que o app já faz (ver 2.3).
- O texto da seção Recursos da home e a `pageDescription` passam a citar o controle pessoal. O `<title>` mantém "Dividir despesas" para busca.

### 2.3 O que o site pode afirmar sobre o Meus gastos

Cada afirmação tem lastro nos documentos arquivados em `docs/feature/concluidas/202612/` (specifies de 20261206, 20261211 e 20261213):

- Total do mês e divisão por categoria (Alimentação, Moradia, Transporte, Saúde, Lazer, Outros e "Categoria não informada").
- Lançamentos pessoais À Vista, Parcelados ou Fixos.
- As cotas que você tem nos grupos entram sozinhas, sem digitar de novo.
- É privado: só o titular vê os lançamentos e as categorias dele, nem o administrador do grupo vê.
- Duas visões: "Por dia" e "Por categoria".
- Funciona na web responsiva; **nada sobre o app de celular**, que não está publicado.

Fica de fora do texto qualquer promessa não entregue (metas, orçamento, exportação, gráficos além dos existentes).

### 2.4 Recursos e Manual

- `recursos.php`: bloco novo **"Seus gastos, só seus"** com 3 cartões (total e categorias; lançamentos pessoais; cotas dos grupos entram sozinhas).
- `manual.php`: passo novo **"Acompanhar os seus gastos"** (âncora e item de índice na mesma lista `$steps`), e uma pergunta no FAQ ("Preciso de um grupo para usar?"). A fonte `MANUAL.md` / `docs/manual/` do app só é tocada se o plan constatar divergência.
- `precos.php` e `config.php` (`plans`): linha "Meus gastos, controle pessoal" na lista do plano Gratuito.

### 2.5 Política de Privacidade

- O item 2 de `site/src/legal/privacidade.php` passa a citar **lançamentos pessoais privados e categorias pessoais**, visíveis só ao titular.
- A data de "Última atualização" não é editada à mão: o deploy a recalcula pela data do commit que tocou `site/src/legal/privacidade.php` (`site/src/legal/README.md`). Só o texto muda aqui; o commit do arquivo legal deve ser o da mudança de conteúdo, sem reformatar nada além.
- **Gate humano:** o texto legal é aprovado pelo usuário antes do merge. A opção de ocultar Pix e WhatsApp dos membros (v1.15.0) entra na fase 2, não aqui.

### 2.6 Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| CA-01 | Abrir o login do app | O painel mostra "Controle e divisão" e "de despesas."; teste atualizado e verde. |
| CA-02 | Trocar o `tagline` em `config.php` | Toda página do site que exibe o slogan reflete a troca, sem texto duplicado. |
| CA-03 | Visitante abre a home | Vê o título de grupo, o subtítulo "sozinho ou em grupo" e a seção do Meus gastos logo após o hero, com o botão de cadastro. |
| CA-04 | Ler Recursos, Manual e Preços | Meus gastos aparece em cada um, e nenhuma frase afirma algo que o app não faz. |
| CA-05 | Ler a Política de Privacidade | Cita os lançamentos pessoais privados; `bash site/tools/gerar-datas-legais.sh` datou o documento no dia do commit do texto. |
| CA-06 | Navegar no celular (375px) | A seção nova e o bloco de Recursos não geram rolagem horizontal. |

## 3. Fora de escopo desta feature

- **Fase 2** (item novo em `docs/backlog/`, registrado junto do PR desta feature): adiantamento de parcela, histórico de comprovantes com recusa e complemento, "quem paga por você", saída e remoção de membro, aviso de ciclo fechado, chave Pix tipada e opção de ocultar Pix e WhatsApp.
- A jornada do visitante e o conteúdo orgânico (backlog 153 e 062): esta feature não reorganiza a home além da seção nova.
- Mudar o nome da marca "Shared Expense", o logo ou a página 404.
- Imagem nova do Meus gastos: se o plan julgar necessária uma captura da tela, ela vira task própria; sem ela a seção usa só texto.
- Alterar o comportamento do app. Só o texto do painel de marca do login muda.

## 4. Decisões

Decididas pelo usuário em 2026-12-14:

| # | Decisão | Escolha |
|---|---|---|
| D1 | Slogan | "Controle e divisão de despesas" |
| D2 | Onde vale | Site e login do app |
| D3 | Entrega | Fase 1 nesta feature (slogan, Meus gastos, Privacidade); fase 2 no backlog |
| D4 | Título da home | Mantém o foco em grupo; o slogan e o subtítulo cobrem o controle pessoal |

Abertas, a resolver no plan com recomendação:

| # | Pergunta | Recomendação | Por quê |
|---|---|---|---|
| A1 | A seção do Meus gastos leva uma captura de tela? | Não na fase 1 | Dispensa uma imagem versionada de dados de teste e mantém o PR enxuto |
| A2 | O subtítulo "sozinho ou em grupo" vai no hero ou no `<title>`? | No hero, sem mexer no `<title>` | Preserva a busca por "dividir despesas" |
| A3 | A `description` do `config.php` e do login muda junto? | Sim, uma frase só para os dois | Evita duas promessas diferentes, que é o motivo da troca |
