# Revisão — Como acertar despesas em grupo pelo Pix

Revisor: agente `revisor` (independente do `redator`). Gravado pelo orquestrador.

## Rodada 1 do texto, passada 1 (itens 1–4 e 7) — 2026-12-24

**Veredito: FAIL (1 achado).** Itens 2, 3 e 4 PASS; itens 1 e 7 FAIL só pela linha 75; 5 e 6 ficam para a revisão da página.

Verificações: `php site/tools/conferir-rateio.php exemplo.json` → `OK exemplo fecha`, saída 0, sem NOTA; tabelas do artigo = `exemplo.json` (2.040; 6 transferências 180, 180, 300, 120, 120, 120); nomes Renata, Sérgio, Tânia e Ulisses não aparecem em outro lugar do site; corpo com 1.018 palavras com tabelas e 813 sem elas.

### Achado que reprova

- **L.75 (itens 1 e 7):** "Confira nome e valor da linha no aplicativo do banco antes de confirmar." O código gera o Pix com `setMerchantName('Novemax')`, `setMerchantCity('SAO PAULO')` e txid `NOVEMAX…` (`PixController.php:43-49`). Se o banco mostrar um nome, será "Novemax", não o do credor; mandar conferir o "nome" induz erro ou desconfiança e é o ponto "nome do beneficiário" que o PORTÃO 1 vetou. Correção: conferir só o valor da linha, ou cortar a seção 7.

### Ajustes pedidos sem reprovar

- Caminho de `ProofStorage` na lista de fontes: é `backend/app/Support/ProofStorage.php:34`, não `Services`.
- L.64: o rótulo "Pagou a você" só vale com `confirmed && !awaiting` (`PayableSettlementList.tsx:237`); para o comprovante de quem paga por outra pessoa, que fica aguardando aceite, o credor ainda vê "Deve pagar a você". Precisar o texto ("depois que o comprovante do devedor é enviado").
- Linkar o guia 2 (o plano previa os guias 1, 2 e 3).

### O que confere (resumo)

Pix e comprovante só com o ciclo fechado e não encerrado (`Payments.tsx:606-609`, `PayableSettlementList.tsx:157, 353-357`); chave do credor e valor da linha (`PixController.php:16-27, 48`); "Prévia"/"Definitivo" e saldo que não muda com os Pix (`FinancialSummaryCard.tsx:162, 198`; `CycleSummaryService.php:267-312`); "Pago pelo grupo" só com a confirmação do credor (`ExpenseController.php:1473-1475`); comprovante JPG/PNG/GIF/WEBP até 5 MB e 500 caracteres; privacidade (`PixController.php:21-23`, `manual.php:134-138`); sem preço, plano, Pro, IA, `novemax.expense` ou "combinar menos Pix"; âncoras `#chave-pix`, `#pagar` e `#fechar-ciclo` existem no `manual.php`.

## Rodada 1 do texto, passada 2 (itens 1–4 e 7) — 2026-12-24

**Veredito: PASS** nos itens 1, 2, 3, 4 e 7; 5 e 6 ficam para a revisão da página. Outro revisor, que revalidou todos os fatos no código.

- Os três achados da passada 1 estão corrigidos: a seção 7 só manda conferir o valor da linha (sem nome do beneficiário nem o que o banco exibe, `grep` de `benefici|segur|golpe|garant|novemax` limpo); caminho `backend/app/Support/ProofStorage.php:34`; "Pagou a você" precisado (`PayableSettlementList.tsx:237`); link ao guia 2 existe.
- `php site/tools/conferir-rateio.php exemplo.json` → `OK exemplo fecha`; tabelas do artigo = `exemplo.json`; Ulisses 300 + 120 + 120 = 540.
- Itens 1 e 7: fatos de Pix, comprovante (JPG, PNG, GIF, WEBP, 5 MB, 500 caracteres), Prévia/Definitivo, "Pago pelo grupo", encerramento e privacidade conferem; sem preço, plano, Pro, IA, `novemax.expense` nem "combinar menos Pix"; o Expense "não recebe, não guarda nem repassa dinheiro" e não confirma o Pix; a única menção ao aceite do credor é a frase com link ao manual.
- Item 4: nenhuma página do site tem "Disponível após", "Prévia", "Pago pelo grupo", "Pagou a você" nem "Copiar código". Canibalização de baixo risco: seção 6 (privacidade) parecida com `manual.php:134-138` e `recursos.php:71`, curta e com link; primeira frase da seção 4 próxima de "Ver comprovante abre num modal" do manual.
- Observações sem reprovar: corpo de 969 palavras nas linhas 7–79 (1.017 com tabelas); frase da l.34 um pouco truncada (estilo).

## Revisão da página integrada (itens 5 e 6) — 2026-12-24

**Veredito: PASS** nos itens 5 e 6 e na conferência texto×página. Revisor independente, sobre `site/public/guia-como-acertar-despesas-em-grupo-pelo-pix.php`.

- **Texto×página:** diff palavra a palavra do corpo do `artigo.md` contra o `<article>` da página sem divergência de conteúdo (só pontuação do normalizador). Valores (R$ 1.200,00, 480,00, 360,00, 300,00, 120,00, 2.040,00, 180,00, 540,00 e 5 MB), as 3 tabelas e os links (`/manual.php#fechar-ciclo`, `#chave-pix`, `#pagar` e os guias 1, 2 e 3) batem; as âncoras existem no `manual.php` (125, 195 e 221).
- **Item 5:** `<title>` com 58 caracteres e a marca (limite 70); canonical `https://expense.novemax.com.br/guia-como-acertar-despesas-em-grupo-pelo-pix.php`; descrição igual à do artigo; URL no `sitemap.xml`; entrada em `guias.php` (índice com 4 cartões); "Guias" no menu; CTA padrão com `data-track="signup_click"` (`menu` e `final`).
- **Item 6:** `node site/tools/check-browser.mjs --pages guias,guia-pix --only L,K,J,R,X,W` → 390/398 (L 98/100, J 60/60, K 164/164, R 8/8, W 54/60, X 6/6). As 8 falhas são as já conhecidas do site inteiro, também presentes em `guias` e no `manual.php`: L6/W6@768 `logo-novemax.png` (dw=0, #553) e W1 CLS de `MAIN` em 320 e 390 (#551). Sem overflow de tabela em 320, 360 ou 390, sem falha de foco nem de alinhamento. O grupo C (contraste do botão, #552) não estava no escopo desta rodada.
- Checks do orquestrador: `conferir-rateio` OK; `check-editorial` tudo OK; `check-landing --quiet` 184/184 e por página 85/85; `guias-test` 25/25, `conferir-rateio-test` 24/24, `check-editorial-test` 8/8; `php -l` OK; `node --check check-browser.mjs` OK.
- `pr-readiness-checker`: sem pendência no diff (varredura de segredos limpa, sem backend/frontend); as únicas ressalvas eram esta revisão e os 4 arquivos não rastreados de `.agents/` e `.codex/`, que não são deste guia e ficam fora do commit.
