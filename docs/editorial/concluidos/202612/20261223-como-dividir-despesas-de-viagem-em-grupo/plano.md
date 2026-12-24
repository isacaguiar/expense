# Plano do artigo: Como dividir despesas de viagem em grupo

Pacote: `docs/editorial/artigos/20261223-como-dividir-despesas-de-viagem-em-grupo/` · Autor: `editor-chefe` · Status: aguardando PORTÃO 1

**Decisão:** CRIAR. Não há guia publicado (`site/src/guias.php` retorna `[]`); é o item 1 da ordem editorial do BL-062. O rascunho de `docs/backlog/anexos/` é só entrada (domínio errado, CTA fora do padrão, promessa "compartilhe o resumo" sem lastro, exemplo que não mostra gasto de parte do grupo).

**Valor exclusivo:** nenhum lugar do site mostra a conta inteira de uma viagem: despesas pagas por pessoas diferentes, um gasto que só parte do grupo divide, saldo por pessoa e lista final de quem paga quem. A home tem dois cartões curtos (`viagem-todos`, `viagem-parcial`) com um gasto cada; o manual explica regras soltas.

**Vizinhos considerados:** home (não reusar R$ 900/600/300 nem Elisa, Fábio, Gil, Helena), `manual.php` (`#entender-divisao`, `#rateio-parcial`, `#saldos`, `#pagar`: o guia linka, não repete), `recursos.php`, `precos.php` (sem preço no guia), guias 2 a 4 do BL-062 (não existem; sem aprofundar saldo geral nem Pix), `guias.php` (só recebe a entrada).

**Estrutura:** h1 "Como dividir despesas de viagem em grupo". Abertura situacional com resposta curta antes das tabelas; 1. o que entra na conta e quem participa; 2. a parte de cada pessoa (valor ÷ participantes); 3. saldo de cada pessoa (somam zero); 4. o acerto final (depende da decisão abaixo); 5. como fica no Expense (Pagador, "Quem participa desta despesa?", resumo com saldos, QR Code e Pix Copia e Cola); fechamento com `site/src/templates/guia-cta.php`. 700 a 900 palavras.

**Decisão aberta (PORTÃO 1): acerto final.** O app liquida par a par (`CycleSummaryService.php` 323 a 355), sem minimizar o total.

- Opção A (recomendada): mostrar a lista do app, 6 transferências: Bruno→Ana 110, Carla→Ana 80, Diego→Ana 140, Carla→Bruno 90, Diego→Bruno 30, Diego→Carla 60. Bate com o que o leitor vê; conferidor sem NOTA.
- Opção B: 3 transferências simplificadas: Carla→Ana 110, Diego→Ana 220, Diego→Bruno 10. Mais curta, mas diverge do app; o texto precisa dizer que o app pode listar mais (checklist item 3); conferidor emite NOTA.

**Exemplo numérico (divisão exata):** Ana, Bruno, Carla, Diego.

| Despesa | Pagou | Valor | Participantes | Parte |
|---|---|---:|---|---:|
| Hospedagem | Ana | 800,00 | os 4 | 200,00 |
| Combustível | Bruno | 360,00 | os 4 | 90,00 |
| Passeio de barco | Carla | 360,00 | Ana, Carla, Diego | 120,00 |
| Compras do mercado | Diego | 240,00 | os 4 | 60,00 |

Saldos: Ana recebe 330,00; Bruno recebe 10,00; Carla deve 110,00; Diego deve 230,00 (somam zero).

**Fatos do produto a conferir:** Pagador e "Quem participa desta despesa?" (`manual.php` 146 a 179); divisão igual, sem peso; saldos no resumo; liquidação par a par; QR Code e copia-e-cola, o Pix sai do banco de quem paga e o Expense não move dinheiro; `site_url` = `https://expense.novemax.com.br`, `app_signup_url` = `/app/cadastro`; rótulos de tela só como estão no manual.

**Ligação com home e cadastro:** CTA único no fim por `guia-cta.php` (`data-track="signup_click"`, `data-track-value="final"`); sem outro link de cadastro no texto. Home fora deste PR.

**Integração (depois do PORTÃO 2):** `site/public/guia-como-dividir-despesas-de-viagem-em-grupo.php`; entrada em `site/src/guias.php`; sitemap (guia e `guias.php`); primeiro guia: "Guias" em `nav` e `footer_nav`. Item 6 do checklist exige incluir `guias` e a página do guia na matriz `PAGES_ALL` de `site/tools/check-browser.mjs` neste PR.

**Slug e metadados:** slug `como-dividir-despesas-de-viagem-em-grupo`; título "Como dividir despesas de viagem em grupo"; descrição "Hospedagem para todos, passeio só para parte do grupo e acerto final: veja a conta completa de uma viagem e quem paga quem."; publicado e atualizado 2026-12-23; autoria "Equipe Expense", sem citar IA.
