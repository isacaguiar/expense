# Plan — Evolução da landing page do Shared Expense

> [Specify aprovado](specify.md) · [Backlog #153](https://github.com/isacaguiar/expense/issues/472). Os caminhos abaixo são relativos à raiz do repositório.

Versão: 1.1 · Criado em: 20261218 · Plano técnico aprovado pelo usuário em conversa · v1.1 (20261222): recaptura de `assets/app-home.png` (§3); aprovado em conversa

---

## 1. Abertura e cadastro — Specify §2.1

- Manter o site institucional em PHP, com HTML completo na resposta inicial, CSS existente e JavaScript apenas como melhoria progressiva. O deploy atual publica `site/public/` e `site/src/`. Nenhuma alteração em infraestrutura, React, Flutter, API, banco ou autenticação. Sem dependências novas ou ADR.
- Em `site/public/index.php`, usar um único H1 “Divida as despesas. Controle seus gastos.”. Logo abaixo, explicar que a parte de cada participante aparece em Meus gastos sem novo lançamento. Preservar a assinatura institucional e ligar “Ver como funciona” a `#como-funciona`. Manter também acesso direto ao exemplo por `#exemplo`. Encerrar com a chamada para os dois usos e acesso a Preços.
- Em `site/src/templates/nav.php` e nos CTAs públicos, padronizar “Criar conta grátis” e preservar “Entrar”. Usar `app_signup_url`, `app_login_url`, `brand_name` e `free_groups_limit` de `site/src/config.php`. Repetir o mesmo limite configurado na abertura, FAQ e Preços, distinguindo criação de participação por convite. Escapar texto e atributos via `e()` e converter limites em inteiros. Não alterar o destino nem interceptar a navegação.
- Em `site/public/assets/style.css`, reutilizar cores, botões, contêineres e pontos de quebra de 960 e 640 px. Restringir os estilos da home a `.home-page`. Verificar o rótulo maior no cabeçalho compartilhado, inclusive com menu recolhido. Permitir quebra e empilhamento sem ocultar ações.

## 2. Exemplo integrado — Specify §2.2

- Reaproveitar o cartão `#exemplo` com título associado e “Você lança uma vez e acompanha tudo.”. Em telas largas, ocupar a segunda coluna do Hero. Em telas estreitas, seguir o texto e os CTAs na ordem do documento. Não duplicar o cartão para cada largura.
- Usar uma lista de termos e valores em HTML com números tabulares. Identificar a simulação na perspectiva de Ana. Compra de R$ 300 entre três participantes, R$ 100 devidos por Bruno e por Carla, R$ 200 a receber por Ana e R$ 100 em Meus gastos. Destacar este último valor por texto e peso visual, sem depender de cor ou movimento.
- Manter os valores como exemplo editorial estático verificável, sem chamar a API nem reproduzir a lógica de rateio. A FAQ explica que o gasto decorre da participação e independe da quitação. Conferir valores e legendas contra `docs/sdd/01-specify.md` §3.8 e a captura pessoal.

## 3. Jornada e demonstração — Specify §2.3

- Reorganizar os dados e blocos de `site/public/index.php` na ordem definida abaixo. Manter títulos H2 por seção e H3 por assunto. Usar listas de dados PHP para conteúdo repetido, sem introduzir um CMS.
  1. Dois pilares em colunas que se empilham. Preservar `#meus-gastos`, explicar total, categorias, origem e lançamentos privados. Ligar os pilares aos respectivos trechos de Recursos e Ajuda.
  2. Em `#como-funciona`, “Comece do seu jeito” com duas listas ordenadas de três passos. Exibir ambas desde a carga, sem exigir grupo no percurso individual. Links internos identificam cada percurso.
  3. Logo após os passos, usar `assets/app-home.png` recapturada com a Home atual do app e acrescentar “Por dia” e “Por categoria”. Usar figuras com legendas, seleção por links de âncora e acesso à imagem ampliada. Todas as telas continuam acessíveis por teclado e sem script, sem carrossel automático.
  4. Casais, moradia, viagens e uso individual. Manter a viagem de R$ 900 com R$ 300 por pessoa e Pix de Carla para Ana pelo banco. Separar visualmente outro passeio fictício em que só parte do grupo divide um gasto. Na casa, exemplificar aluguel fixo e compra parcelada.
  5. Resumir recursos complementares, distinguir informações de grupo de lançamentos privados e ligar à política de privacidade. Renderizar as dez perguntas do Specify com `details` e `summary` nativos antes do CTA final. Não prometer metas de orçamento ou processamento de pagamentos.
- Produzir as três capturas da interface real em ambiente local: a Home do grupo (recaptura de `assets/app-home.png`) e Meus gastos por dia e por categoria, usando dados fictícios consistentes no mesmo mês. O grupo da Home deve ser coerente com a compra de supermercado do exemplo (Ana, Bruno e Carla). A recaptura mantém o nome e as dimensões de 1349 × 592 px: o arquivo também é a imagem social padrão das demais páginas (`site/src/templates/header.php:25`) e tem `width` e `height` fixos em `site/public/index.php:141-143`. Se a nova composição exigir outra proporção, ajustar esses atributos, o comentário do `header.php` e o texto alternativo na mesma task. Preferir os dados de teste de `frontend/src/types/spending.fixtures.ts` como referência de formato para respostas locais simuladas, sem alterar o app. Conferir a linha de R$ 100 e a categoria correspondente, remover da composição qualquer identificador real, credencial ou QR Code utilizável. Se o ambiente impedir capturas reais, registrar o bloqueio e manter esse aceite pendente.
- Salvar imagens otimizadas sob `site/public/assets/`, com largura e altura intrínsecas, tamanho fluido, texto alternativo específico e carregamento tardio abaixo da dobra. Manter o exemplo inicial legível antes das imagens.

## 4. Continuidade da jornada — Specify §2.4

| Arquivo | Decisão e verificação |
|---|---|
| `site/public/recursos.php` | Reordenar blocos existentes em registro do pagador, “Escolha quem divide cada despesa”, saldos e acerto. Incluir a visão pessoal, separar pagador de participante e expor âncoras estáveis para a home. |
| `site/public/precos.php` | Antecipar condições gratuitas antes da comparação, sem alterar dados dos planos. Conferir concordância com a home e o destino de cadastro. |
| `site/public/manual.php` | Preservar índice e IDs atuais. Adicionar atalhos para rateio parcial, parcelas e saldos com alvos específicos nos trechos pertinentes. Aproveitar `#acompanhar-gastos`. Destacar Contato e Sugestões. |
| `site/src/config.php`, `site/src/templates/nav.php` e `footer.php` | Usar a navegação configurada como referência para rótulos legais e destinos. Preservar links de suporte e preferências de cookies. Sem guia publicado, omitir “Guias” e usar apenas destinos existentes. |

## 5. Busca, compartilhamento e manutenção — Specify §2.5

- Definir na home o título “Dividir despesas e controlar gastos | Shared Expense” usando a marca configurada. Resumir divisão, acerto e integração na descrição. Em `site/src/templates/header.php`, permitir metadados sociais próprios da home, mantendo os padrões para as demais páginas. Preservar `site_url` e `pagePath` para canonical e URL social. Não criar rotas nem alterar sitemap ou robots.
- Gerar uma imagem social local de 1200 × 630 px com marca e exemplo de R$ 300/R$ 100. Usar URL absoluta, dimensões reais e descrição nas tags Open Graph e Twitter Card. Preservar dimensões e descrição originais nas páginas que mantêm a imagem anterior.
- Emitir apenas na home JSON-LD de `WebSite` e `WebApplication` com identificadores canônicos, nome, idioma, categoria financeira e recursos visíveis. Serializar com `json_encode`, escape de caracteres HTML e detecção de erro. Sem concatenação de conteúdo no script, avaliações fictícias ou marcação redundante de FAQ.
- Registrar em `site/README.md` o critério editorial de atualização. Alterar Hero e exemplo quando mudar a proposta central, demonstrar novos fluxos recorrentes e direcionar detalhes a Recursos ou Ajuda. Revisar telas, limites, FAQ, metadados e links a cada mudança pertinente.

## 6. Medição e aceite — Specify §2.6

### 6.1 Jornada observável

Preservar a medição da TASK-383. O site configura a visualização inicial em `site/public/assets/consent.js`. O app registra páginas em `frontend/src/analytics/RouteTracker.tsx` e eventos em `trackEvent.ts`. Não criar uma segunda visualização de página.

| Etapa | Sinal e limite de interpretação |
|---|---|
| Entrada | `page_view` existente. Consultas orgânicas dependem do Search Console. Guias ainda não publicados não têm tráfego atribuível. |
| Cadastro | `signup_click` por posição do CTA. Acesso a `/app/cadastro` indica chegada, sem comprovar preenchimento. `sign_up` existente indica conclusão. |
| Exemplo e Meus gastos | `example_click` no link do cartão. `example_view` e `personal_spending_view` na primeira exposição de cada título por carregamento, via IntersectionObserver quando disponível. |
| Demonstração e FAQ | `feature_preview_select` por escolha explícita de tela e `faq_open` apenas ao abrir uma resposta. |
| Ativação | `group_created` e `expense_created` existentes não identificam necessariamente a primeira ação nem o primeiro lançamento privado. Não inferir esses eventos. |

- Marcar pontos de interação com atributos de valores fixos. Em `consent.js`, reutilizar a leitura de `scd_consent` e a inicialização existente. Exigir decisão atual `granted`, ID permitido pelo host e Analytics inicializado a cada envio. Iniciar observação após aceite, interromper ao revogar, sem enviar interações anteriores ou duplicar ouvintes após novo aceite. Sem JavaScript, ID ou consentimento, a jornada continua funcionando sem medição adicional.
- Permitir somente eventos e parâmetros enumerados de posição, tela ou pergunta. Não copiar textos, URLs livres, valores, categorias pessoais ou identificadores para os parâmetros. Não atrasar o cadastro por causa da medição.
- Indicador primário proposto para GA4: visitantes distintos elegíveis da home com cadastro concluído após a visita na mesma sessão, divididos pelos visitantes distintos elegíveis da home no período. Considerar somente tráfego consentido mensurável, separar perda entre clique e chegada e registrar limites de atribuição. Documentar ausência de acesso ou amostra insuficiente em `implementation.md`, sem criar resultados.

### 6.2 Verificação

1. Executar `php -l` em cada PHP alterado e `node --check site/public/assets/consent.js`. Criar verificação repetível em `site/tools/check-landing.php` fora da raiz pública. Renderizar páginas isoladamente e verificar títulos, H1, links, IDs únicos, destinos das âncoras, limite configurado, conteúdo dos exemplos, canonical, JSON-LD decodificável e imagens existentes. Checar também uma página fora da home para detectar vazamento de metadados.
2. Servir com `php -S 127.0.0.1:8080 -t site/public`. Testar home, Recursos, Preços e Ajuda em 320, 360, 390, 768 e 1440 px. Conferir teclado, foco, contraste, movimento reduzido, menu, valores, imagens, FAQ e acesso aos CTAs com e sem JavaScript. Verificar URLs de entrada e cadastro sem criar conta. O servidor PHP isolado não serve a SPA em `/app/`.
3. Testar o aviso fixo aberto e fechado, inclusive ao navegar para âncoras e ao focar controles no fim da página. Em `style.css`, reservar espaço rolável e margem de foco conforme a altura visível do aviso, ajustando-a em `consent.js` ao abrir, fechar e redimensionar. Evitar espaço residual quando oculto.
4. Em teste local isolado, simular `gtag` e bloquear carregamento externo. Validar ausência de eventos antes da escolha, na recusa, sem ID e após revogação. Com aceite simulado, conferir contagem, lista permitida e novo aceite. Preservar o bloqueio de hosts locais em `site/src/helpers.php`.
5. Conferir tamanho transferido, carregamento e estabilidade das figuras. Separar evidência local de dados de campo. Registrar comandos, resultados e limitações em `implementation.md`, incluindo `git diff --check` e checklist de integração do SDD. Sem mudanças de domínio que demandem migrations ou testes da API.

## 7. Ordem de execução

1. Registrar a base de medição (§6.1) e preparar exemplos e capturas (§§2–3). A imagem social depende dos valores aprovados, não do GA4.
2. Implementar abertura, cartão e jornada (§§1–3). Alinhar âncoras e páginas de destino (§4) antes de validar a navegação.
3. Concluir metadados e orientação editorial (§5) com o conteúdo final. Instrumentar os controles estabilizados (§6.1).
4. Aplicar as verificações pertinentes em cada entrega e repetir a matriz completa na integração (§6.2). Seguir as branches, checkpoints e PR único de `docs/sdd/04-implementation.md` §1. Sem merge em `dev`, promoção ou deploy nesta etapa.
