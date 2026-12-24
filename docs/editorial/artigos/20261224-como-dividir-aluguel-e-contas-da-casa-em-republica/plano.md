# Plano do artigo: Como dividir aluguel e contas da casa em uma república

Pacote: `docs/editorial/artigos/20261224-como-dividir-aluguel-e-contas-da-casa-em-republica/` · Autor: `editor-chefe` · Status: aguardando PORTÃO 1

**Decisão:** CRIAR. Item 2 da ordem editorial do BL-062; nenhum guia ou página cobre a conta recorrente de uma casa.

**Valor exclusivo:** o site não mostra o fechamento de um mês de casa compartilhada: contas de tipos diferentes (fixas, à vista, parcelada), a parcela entrando mês a mês com a parte de cada morador, e o que vem depois (ciclo, acerto, histórico). A home tem só o cartão "Casa ou república" (sem saldo nem acerto); o manual explica regras soltas.

**Vizinhos considerados:** guia de viagem (gasto pontual e rateio parcial; aqui a fronteira é a recorrência mensal, todos participam de tudo; o método de saldo fica numa tabela e num parágrafo, com link ao guia de viagem, porque o guia 3 da pauta é o dono da fórmula); home `#cenario-casa` (não reusar R$ 2.000, R$ 1.200, 10x, R$ 120, R$ 500, R$ 30, "geladeira" nem os nomes Lia, Davi, Ana, Bruno, Carla, Diego, Elisa, Fábio, Gil, Helena); `manual.php` (`#parcelas`, `#fechar-ciclo`, `#historico`: linka, não copia); `recursos.php` e `precos.php` (sem lista de funções, sem preço); guias 3 e 4 (não aprofundar saldo nem Pix).

**Estrutura** (h1 "Como dividir aluguel e contas da casa em uma república"; 800 a 1.000 palavras; 4 tabelas): abertura com a resposta curta; 1. o que entra no mês e de que tipo (fixa, à vista, parcelada); 2. como a parcela do fogão entra em cada mês ("Parcelada 3/6"); 3. o saldo do mês; 4. o acerto do mês; 5. fechar o mês e consultar o histórico; 6. como fica no Expense (Fixa, Parcelada, À vista, **Pagador**, **Quem participa desta despesa?**, Meus gastos); fechamento com rotina do mês em 4 itens e `guia-cta.php`.

**Como o app trata (conferido no código):** parcelada = N parcelas mensais com resto de centavos na última (`InstallmentSchedule.php`), cada parcela entra no ciclo que contém seu `date_expected` e é dividida entre os participantes (`CycleSummaryService`); fixa é projetada mês a mês; `closing_day` é opcional e nulo vale o mês do calendário (`BillingCycle.php`); o Histórico lista só ciclos quitados (`ExpenseController::cycleHistory`), ciclo encerrado e pendente fica em Acompanhamento. Divergência: o `manual.php` (224 a 227) diz que o ciclo "passa a ser histórico" no fechamento; o guia segue o código. Fora do texto: carência de 5 dias, compra retroativa, parcelas nascidas quitadas.

**Decisão aberta (PORTÃO 1): acerto final.** O app liquida par a par.
- Opção A (recomendada, mesmo critério da viagem): lista do app, 6 transferências: Nando→Marina 570, Olívia→Marina 470, Pedro→Marina 540, Nando→Olívia 100, Nando→Pedro 30, Pedro→Olívia 70. `conferir-rateio.php`: `OK exemplo fecha`, sem NOTA.
- Opção B: 3 transferências: Nando→Marina 700, Olívia→Marina 300, Pedro→Marina 580. Mais didática, mas diverge do app; o conferidor emite NOTA e o texto precisa avisar que o app pode listar mais.

**Exemplo numérico** (dezembro/2026, mês do calendário; Marina, Nando, Olívia, Pedro; todos participam de tudo):

| Conta | Tipo | Pagou | Valor no mês | Parte de cada um |
|---|---|---|---:|---:|
| Aluguel | Fixa | Marina | 2.400,00 | 600,00 |
| Internet | Fixa | Nando | 120,00 | 30,00 |
| Mercado do mês | À vista | Olívia | 520,00 | 130,00 |
| Fogão, parcela 3/6 | Parcelada | Pedro | 240,00 | 60,00 |

Total do mês R$ 3.280,00; R$ 820,00 por morador. Fogão: R$ 1.440,00 em 6x de R$ 240,00 (out 1/6, nov 2/6, **dez 3/6**, jan 4/6, fev 5/6, mar 6/6). Saldos: Marina recebe 1.580,00; Nando deve 700,00; Olívia deve 300,00; Pedro deve 580,00 (somam zero). `exemplo.json`: a parcela do mês (240) entra como despesa de Pedro.

**Fatos do produto a conferir:** tipos Fixa/Parcelada/À vista, Pagador, "Quem participa desta despesa?", divisão igual (`manual.php` 146 a 193); rótulo "Parcelada 3/6" (`ExpenseManager.tsx` 96); "Dia de fechamento (opcional)"; abas Histórico e Acompanhamento (`GroupReports.tsx`); resumo com saldos; QR Code e Pix Copia e Cola, o Expense não move dinheiro; Meus gastos só do próprio usuário. Sem promessa de lembrete nem cobrança automática; sem preço.

**Ligação com home e cadastro:** só o CTA `guia-cta.php` (`data-track="signup_click"`, `data-track-value="final"`); links no corpo: `/manual.php#parcelas`, `/manual.php#fechar-ciclo` e o guia de viagem. Home fora deste PR.

**Integração (depois do PORTÃO 2; segundo guia, sem menu nem `guias.php` no sitemap):** `site/public/guia-como-dividir-aluguel-e-contas-da-casa-em-republica.php`; entrada em `site/src/guias.php` depois da viagem; URL no `sitemap.xml`; em `check-browser.mjs` a página em `PAGES_ALL`, sua entrada em `VALORES` (h1, `R$ 3.280,00`, `R$ 1.580,00`, 4 tabelas, 1 CTA) e a contagem de cartões do índice de 1 para 2.

**Slug e metadados:** `como-dividir-aluguel-e-contas-da-casa-em-republica`; título "Como dividir aluguel e contas da casa em uma república"; descrição "Aluguel, internet, mercado e uma compra parcelada: veja o fechamento de um mês de república, com a parte de cada morador e quem paga quem."; publicado e atualizado 2026-12-24; autoria "Equipe Expense", sem citar IA.
