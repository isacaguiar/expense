# Plan — Meus gastos: extrato por dia e visão por categoria

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261211 · Status: em revisão

---

Premissas conferidas no código (2026-12-11):
- A API não muda de forma. O único ponto do backend é o texto do rótulo (`SpendingCategory::label()`, `backend/app/Support/SpendingCategory.php:69`).
- `useMySpending` (`frontend/src/hooks/useMySpending.ts`) já aceita `month`, `origin` e `category` e pagina por `loadMore`; `hasMore` é `items.length < total_items`. Os itens chegam por data decrescente.
- Hoje a página não tem largura máxima: `SimpleShellLayout` só entrega o `<Outlet />`, e o tema do Despesas entra por `DespesasThemeScope` no retorno da página.
- O limitador `spending` é de 30 pedidos por minuto por usuário e vale para a consulta, a classificação e os lançamentos.

## 1. Alternar entre as duas visões (specify 2.1)

- Novo helper `viewOrDefault(value: string | null): 'dia' | 'categoria'` em `frontend/src/utils/spendingMonth.ts`, ao lado de `monthOrCurrent` e `categoryOrUndefined` (mesmo padrão: valor inválido cai no padrão). `MySpending.tsx` lê `visao` de `useSearchParams` e usa o `update()` que já existe; escolher "Por dia" **tira** o parâmetro da URL, escolher "Por categoria" grava `visao=categoria`.
- O controle é um `ToggleButtonGroup` exclusivo do MUI com `aria-label="Visão dos gastos"` e dois `ToggleButton`. Por que o do MUI e não abas: não troca de página nem de rota, só de apresentação do mesmo dado, e `ToggleButton` já expõe `aria-pressed`.
- Mês e filtros não são tocados ao alternar (`update({ visao })`), e o que se perde ao trocar de mês ou de filtro é só o estado local das seções abertas (item 4).

## 2. Topo, nos dois modos (specify 2.2)

- Novo componente `frontend/src/components/SpendingSummary.tsx`: total (`data-testid="spending-total"`, mesmo texto `R$ …`), barra empilhada e legenda lida por leitor de tela. A barra é um `<Box role="img" aria-label="Totais por categoria: Alimentação R$ 160,00, …">` com um filho por item de `by_category`, `flex: total` e cor da tabela do item 6. Ela usa o `by_category` como a API manda (mês inteiro e filtros ativos), sem recalcular. Segmento de total zero ou negativo não é desenhado.
- Novo `frontend/src/components/SpendingFilters.tsx`: dois `Chip` clicáveis ("Origem", "Categoria") que abrem um `Menu` com as opções; com filtro ativo o chip mostra o nome da escolha e ganha `onDelete`. Mantém "Limpar filtros" (`Button`) e a frase "Filtro ativo: …". As opções de origem continuam sendo as de `data.origins` mais a selecionada (regra que já existe em `MySpending.tsx:213-216`). Por que chips e não os `TextField select`: ocupam uma linha e deixam o filtro ativo à vista; a lógica de `update()` não muda.
- O seletor de categoria do filtro ganha "Categoria não informada" (valor `none`) no lugar de "Sem categoria".
- "Adicionar despesa" sobe para o cabeçalho da lista, como hoje, e continua à vista nos dois modos.

## 3. Visão "Por dia" (specify 2.3)

- Novo helper puro `frontend/src/utils/spendingGroups.ts`: `groupByDay(items, hasMore)` devolve `[{ date, items, subtotal: number | null }]`. Soma em **centavos inteiros** (`Math.round(amount * 100)`), como o backend, para não acumular erro de ponto flutuante. Regra da completude: um dia é completo quando existe, depois dele na lista, um item de data **mais antiga**, ou quando `hasMore` é falso; senão `subtotal` é `null` e a tela mostra um traço. Testado isoladamente (dia completo, dia cortado, lista de um dia só, lista vazia).
- Reescrita de `SpendingRow` em `frontend/src/components/SpendingRow.tsx`: linha de cerca de 52px sem `Card`, só `ListItem` com `divider`; ícone da categoria à esquerda dentro de um `IconButton`, depois descrição (`noWrap`) e linha de apoio com origem e parcela, e o valor à direita. Por que um componente novo e não editar o de `MySpending.tsx`: a mesma linha serve às duas visões, e a página já tem quase 400 linhas.
  - Cota de grupo (`kind === 'shared'`, `expense_id` não nulo): o ícone abre um `Menu` com as 6 categorias e "Categoria não informada" (valor vazio, que continua mandando `null`); a escolha chama o `onClassify` atual, então `classifyingKey` e a mensagem de erro seguem iguais. `aria-label`: "Alterar categoria de {descrição}" (com categoria) ou "Definir categoria de {descrição}" (sem categoria).
  - Lançamento privado: o ícone abre o diálogo de edição (`onEdit`) com `aria-label` "Editar {descrição}"; o lápis separado some, o ícone faz esse papel.
  - Sem categoria: o ícone vira o círculo tracejado com "?" e o texto "Categoria não informada" na linha de apoio.
- Nova lista `frontend/src/components/SpendingDayList.tsx`: cabeçalho por dia (`formatShortDate` de `utils/dates`) com o subtotal ou o traço, seguido das linhas. `MySpending.tsx` continua com o "Carregar mais" e os alertas atuais.

## 4. Visão "Por categoria" (specify 2.4)

- Novo `frontend/src/components/SpendingCategoryView.tsx` com a lista de seções e `SpendingCategorySection.tsx` para cada uma. As seções vêm de `data.by_category`: ordenadas por `total` decrescente, com "Categoria não informada" (`none`) por último mesmo quando maior (é o que o desenho mostrou, e a triagem fica ao final). Cada cabeçalho é um `<button>` com `aria-expanded` e `aria-controls`, mostra ícone, nome, subtotal e uma barra de proporção `total / data.total` (0 quando o total do mês é 0).
- **Itens da seção, no momento de abrir (D3):** a seção só monta o seu conteúdo depois da primeira abertura e mantém montado depois disso (`Collapse` sem `unmountOnExit`), então abrir e fechar de novo não refaz a busca. O conteúdo chama `useMySpending({ month, origin, category: key })`, o mesmo hook, uma instância por seção aberta, com "Carregar mais" próprio. Por que o mesmo hook e não um novo: já trata 401, paginação sem duplicar e cancelamento de resposta antiga. O filtro de origem da tela vale para as seções; o filtro de categoria da tela, quando ativo, deixa só a seção correspondente.
- **Reload coordenado:** depois de classificar, salvar ou excluir, o total do topo e **cada seção aberta** têm de refletir. `useMySpending` ganha um segundo argumento opcional `reloadSignal?: number`, que entra nas dependências do efeito de busca (mesmo mecanismo do `version` interno, sem trocar a consulta e, portanto, sem limpar a tela). `MySpending` guarda um contador que incrementa a cada ação e o repassa às seções. Seções fechadas que nunca abriram não fazem nada.
- **Quais abrem sozinhas:** ao chegar o primeiro `data` de uma consulta (mês, origem, categoria) a seção de maior valor fica aberta; o estado de aberto/fechado é local e é refeito quando a consulta muda. Com o filtro de categoria `none` só existe uma seção e ela abre.
- **Triagem:** `SpendingTriageNotice` (no próprio `SpendingCategoryView`): se `by_category` tem `none` com `total > 0` e o filtro de categoria não é `none`, mostra "R$ X sem categoria" e o botão **Classificar**, que chama `update({ categoria: 'none' })`. Mostra valor e não quantidade (decisão D5).
- Limite de pedidos: abrir uma seção é uma consulta; reload com N seções abertas são N+1. Ficam dentro do teto de 30/min do `spending` no uso normal. Em 429 a seção mostra a mensagem de erro do hook com "Tentar novamente", e o aviso entra em `implementation.md`.

## 5. Rótulo "Categoria não informada" (specify 2.5)

- Backend: `SpendingCategory::label()` passa a devolver `'Categoria não informada'` no `??` (`SpendingCategory.php:69`), e os comentários que citam "Sem categoria" (`SpendingCategory.php:8`, `PersonalSpendingService.php:136` e `:288`) acompanham. Isso muda `category_label` (item sem categoria, resposta da classificação) e o `label` de `none` em `by_category`, sem tocar em chave, tipo ou campo. Sem migration.
- Frontend: os textos fixos (`MySpending.tsx:87` e o filtro, `SpendingExpenseDialog.tsx:174`) e o comentário de `types/spending.ts` mudam; fixtures e testes que citam o texto antigo (11 ocorrências em 6 arquivos do backend e 19 em 7 do frontend, contagem de 2026-12-11) são ajustados na mesma task. Uma busca final por "Sem categoria" em `backend` e `frontend/src` tem de voltar vazia (CA-11).
- Esta é a primeira task: troca de texto isolada, mergeável e verificável antes do layout, e o app Flutter (que ainda não existe) leria o rótulo novo do mesmo campo.

## 6. Cor e ícone por categoria (specify 2.6)

- Novo `frontend/src/utils/spendingCategories.tsx` com uma tabela única `CATEGORY_STYLE: Record<SpendingCategoryFilter, { Icon; tone }>`: food (`RestaurantOutlined`, `warning`), housing (`HomeOutlined`, `primary`), transport (`DirectionsCarOutlined`, `secondary`), health (`LocalHospitalOutlined`, `error`), leisure (`CelebrationOutlined`, `success`), other (`MoreHorizOutlined`, `info`) e `none` (`HelpOutline`, neutro tracejado). Os `tone` são chaves da paleta MUI, não hexadecimais, para o tema claro e escuro funcionarem por conta própria; o fundo do ícone usa `alpha(theme.palette[tone].main, 0.16)` e a cor do ícone, o `main`/`dark` conforme o modo. Por que a paleta do tema e não cores fixas: o `DespesasThemeScope` já define o tema do módulo e o dark mode.
- Um `CategoryIcon` pequeno (ícone dentro de um círculo de 30px) é reaproveitado pela linha, pela seção e pela barra. O nome da categoria sempre está no DOM (texto ou `aria-label`), nunca só a cor.

## 7. Tamanho de tela (specify 2.7)

- `MySpending.tsx` envolve o conteúdo em um `Box` com `maxWidth: 720`, `mx: 'auto'` e `width: '100%'` dentro do `DespesasThemeScope`. No celular o `Box` ocupa a largura toda, sem padding extra. A descrição usa `noWrap`/`text-overflow` e o valor fica fixo à direita. A tela de 375px é validada no navegador na task de validação (a emulação de celular é desligada ao fim do turno e a página precisa recarregar depois de religar).

## 8. O que não pode piorar (specify 2.8)

- **Totais:** nenhum valor novo é calculado fora o subtotal do dia (item 3); total, barra e seções vêm de `data`. Teste com fixture em que a soma das seções difere do `total` em centavos, para provar que o topo usa o `total` da API.
- **Analytics:** `MySpending.analytics.test.tsx` ganha o caso da visão por categoria (abrir seção, trocar visão, aviso de triagem): só o `page_view` de `/app/meus-gastos` sem query, sem `visao`, sem descrição nem valor. O trecho do arquivo que hoje clica na opção de filtro por texto muda para o novo chip.
- **Acessibilidade:** `aria-label` dos ícones, `aria-expanded` nas seções e `aria-pressed` no controle de visão são afirmados nos testes por `getByRole`.
- **Desempenho:** nenhuma consulta nova na visão por dia; a visão por categoria faz uma por seção aberta.
- **Testes existentes:** `MySpending.test.tsx` (31 testes) consulta o seletor da linha por `combobox` `Categoria de X` e as opções de filtro por `option`; esses trechos migram para o botão do ícone e para o menu dos chips, mantendo a intenção de cada teste (filtros na URL, carregar mais sem repetir, criar limpa filtros, editar mantém). Isso é parte da task de integração, não uma task à parte.

## 9. Documentação

- `docs/sdd/01-specify.md` §3.8 ganha, em nova versão, as duas visões, `?visao=`, o rótulo novo e a nota de que o subtotal do dia só aparece em dia completo; a pasta da feature e o backlog 172 são citados no arquivamento (ADR-009), como na feature 170.
- `implementation.md` registra a validação no navegador (desktop e 375px, claro e escuro) e as medições.

## 10. Ordem de execução

Há dependência técnica, nesta ordem:

1. **Rótulo (item 5)**, isolado, antes de tudo: todo teste novo já nasce com o texto certo.
2. **Utilitários puros (itens 1, 3 e 6)**: `viewOrDefault`, `groupByDay` e `CATEGORY_STYLE`/`CategoryIcon`, testáveis sem tela.
3. **Hook (`reloadSignal`, item 4)** e **`SpendingRow` + `SpendingDayList` (item 3)**.
4. **Topo (item 2)** e **visão por categoria (item 4)**, que dependem dos itens 2 e 3.
5. **Integração em `MySpending.tsx` (itens 1, 2, 7)** com a migração dos testes existentes.
6. **Analytics, acessibilidade e validação em navegador (item 8)** e **documentação (item 9)**.

Sem mudança de API além do texto do rótulo nem migration; a ordem protege a feature de uma tela meio refeita: cada task deixa a tela atual funcionando até a de integração.
