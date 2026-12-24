# Revisão — rodada 1 (texto), 2026-12-24

Revisor: agente `revisor`. Itens 1 a 4 e 7: PASS. Itens 5 e 6: N/A (a página ainda não existe; rodada 2, antes do PORTÃO 3).

| # | Item | Resultado | Evidência principal |
|---|---|---|---|
| 1 | Fatos do produto | PASS | Histórico só com ciclo quitado: `ExpenseController::cycleHistory` 1414-1439 (`whereNotNull('settled_at')`) e abas em `GroupReports.tsx` 86-87, 137-138; "Parcelada 3/6": `ExpenseManager.tsx` 91-95; "Dia de fechamento (opcional)": `GroupForm.tsx:125`, `BillingCycle.php`; "Quantidade de parcelas": `ExpenseForm.tsx:288`; cada parcela no ciclo do vencimento: `CycleSummaryService` 79-82; tipos e rótulos: `manual.php` 146-193. |
| 2 | Exemplos numéricos | PASS | `php site/tools/conferir-rateio.php <pacote>/exemplo.json` → `OK exemplo fecha`, exit 0, sem NOTA; tabelas iguais ao JSON; total 3.280, parte 820; saldos +1.580, −700, −300, −580 somam zero; 6 transferências conferidas à mão. |
| 3 | Coerência com o produto | PASS | Lista par a par do app (Opção A), sem NOTA; par Nando e Olívia (130 − 30 = 100) correto; sem prometer que o app minimize Pix. |
| 4 | Valor incremental | PASS | Plano responde o que falta no site; método de saldo só por link ao guia de viagem; manual só linkado; colisão numérica "R$ 120"/"R$ 30" com o cartão `cenario-casa` da home avaliada como não relevante (papéis diferentes); 954 palavras no corpo. |
| 5 | SEO e página | N/A | Rodada 2. |
| 6 | Leitura no celular | N/A | Rodada 2. |
| 7 | Promessas | PASS | Sem link de cadastro, home, preço, plano, IA ou domínio errado; links existentes; sem lembrete nem cobrança automática. |

Observações para o PORTÃO 2: (a) "Pix Copia e Cola" no texto; o manual escreve "copia-e-cola" (igual ao guia de viagem aprovado); (b) o `manual.php` 224-227 diverge do código sobre o Histórico, e o texto segue o código; (c) o cronograma out 1/6 a mar 6/6 pressupõe a compra lançada com início em outubro.

## Rodada 2 — página integrada (2026-12-24)

Revisor independente, sobre `site/public/guia-como-dividir-aluguel-e-contas-da-casa-em-republica.php`. Itens 5 e 6 e conferência texto × página.

### Passada 1

- Item 5: PASS (`check-landing --quiet` 184/184; `--page guias.php --page guia-…republica.php` 85/85; `check-editorial` tudo OK; `conferir-rateio` OK exemplo fecha; âncoras `#parcelas` e `#fechar-ciclo` existem em `manual.php`).
- Texto × página: sem divergência de texto ou valor; uma de formatação (coluna Saldo à direita no `artigo.md`, à esquerda na página).
- Item 6: FAIL. Achados exclusivos desta página: **K1@320** (a tabela de 5 colunas passava 17 px da coluna, virava rolável e ganhava foco do Tab) e o alinhamento do Saldo.

### Correções da integração

- `style.css`: `.guide-article th.num` quebra linha; `@media (max-width: 360px)` com fonte 0,74rem e padding 0,4rem 0,15rem; `.guide-article .r` alinha à direita (sem `nowrap`).
- Página: coluna Saldo com `class="r"`. A primeira tentativa (`class="num"`) estourou a tabela do Saldo em 320 px (278 > 272) e foi trocada.
- `<title>` da aba com 62 caracteres ("Dividir aluguel e contas da casa em república — Shared Expense"), porque o título aprovado + marca dava 71 (limite T1 = 70). H1, título em `guias.php` e descrição seguem o texto aprovado.

### Passada 2 (reverificação do zero)

- Item 5: PASS (`check-landing` das três páginas 111/111; `conferir-rateio` OK).
- Texto × página: PASS, palavra por palavra, 4 tabelas célula a célula, links conferidos.
- Item 6: `check-browser --pages guia-republica --sizes 320,360,390,768,1440` → 311/323. K 82/82 (K1@320 sumiu), L 49/50, J, R, F, N, B, H, X sem falha. As 12 falhas restantes são **todas preexistentes do site**, idênticas no guia de viagem e/ou no `manual.php`, nenhuma exclusiva desta página:
  - C1/C2: contraste 3,12 do botão "Criar conta grátis" (`a.btn.btn-primary`);
  - W1: CLS do `MAIN.page` em 320 (0,446), 360 (0,4077) e 390 (0,3264; no 390 igual ao guia de viagem);
  - L6/W6 @768: `logo-novemax.png` (dw=0).
- O CSS novo não mudou o guia de viagem: com o `style.css` anterior (`git show HEAD:`), `--pages guia --sizes 390,768,1440 --only L,K,W` deu 95/98 com as mesmas 3 falhas; com o CSS novo, também 95/98.
- Veredito do revisor: o item 6 mantém FAIL só pela regra de a matriz não zerar; todas as falhas são do site. Cabe ao usuário aceitá-las como fora do escopo (como no guia 1) ou abrir backlog.

### Observações

- `th.num` e `.r` valem para todos os `.guide-article`; efeito medido no guia de viagem: nulo.
