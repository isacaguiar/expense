# Specify — Evolução da landing page do Shared Expense

> Mostrar como a divisão de despesas alimenta o controle pessoal e facilitar o caminho até o cadastro. Origem exclusiva no [backlog #153](https://github.com/isacaguiar/expense/issues/472), com a proposta de evolução aprovada em conversa.

Versão: 1.1 · Criado em: 20261218 · Specify aprovado pelo usuário em conversa · v1.1 (20261222): a captura do grupo é atualizada, não preservada (§2.3); aprovado em conversa

---

## 1. Problema

O visitante precisa entender como dividir uma conta, quanto dessa compra entra nos seus gastos e como começar a usar o produto. A home explica o acerto entre pessoas, mas apresenta “Meus gastos” com a pergunta “Não tem grupo?”. Quem já divide contas pode deixar de perceber que sua parte aparece automaticamente no mês.

A base das TASK-614 e TASK-615 está integrada à `dev` pelo PR #279 (`f98d69499a`). Em `site/public/index.php:46-85`, “Controle e divisão de despesas” antecede o H1, o exemplo mostra uma viagem e a seção pessoal vem depois. Os passos, a captura e a chamada final voltam ao grupo (`site/public/index.php:120-167`). A evolução preserva o caminho de cadastro e dá continuidade à explicação em Recursos, Preços e Ajuda.

## 2. Requisitos

### 2.1 Abertura e cadastro

Manter a divisão em grupo como primeiro benefício. Usar o H1 “Divida as despesas. Controle seus gastos.” e explicar logo abaixo que a parte de cada participante aparece automaticamente em Meus gastos, sem novo lançamento. No celular, essa mensagem deve preceder a demonstração.

Preservar “Entrar”, padronizar a ação principal como “Criar conta grátis” e oferecer “Ver como funciona”. A chamada final deve contemplar uso individual e em grupo. Usar o destino de cadastro e o limite gratuito configurados (`site/src/config.php:38,85`). Distinguir grupos criados de participações por convite e informar que o cadastro dispensa cartão.

### 2.2 Exemplo integrado e regras de negócio

Abrir com “Você lança uma vez e acompanha tudo.” Mostrar uma compra fictícia de supermercado em que Ana paga R$ 300 e participa da divisão igual com Bruno e Carla. Considerando apenas essa compra, Ana tem R$ 200 a receber e vê R$ 100 em Meus gastos. Bruno e Carla devem R$ 100 cada. Identificar a perspectiva de Ana e diferenciar valor pago, saldo e gasto pessoal.

Respeitar [01-specify.md §3.8](../../../../sdd/01-specify.md#38-meus-gastos-visão-pessoal-do-mês). A cota depende da participação na despesa. Pagar por terceiros, por si só, não gera gasto pessoal. O acerto não reduz o gasto. Lançamentos privados e classificações individuais não alteram o grupo. Não prometer metas de orçamento, integração bancária ou transferências executadas pelo Expense.

### 2.3 Jornada e demonstração do produto

- Apresentar os dois usos lado a lado no desktop e em sequência no celular. Explicar seleção dos participantes, divisão igual, saldos e Pix, além de total mensal, categorias, filtros por origem e despesas pessoais à vista, parceladas e fixas.
- Em “Comece do seu jeito”, oferecer passos para dividir despesas e para acompanhar gastos sem criar grupo. Ambos os caminhos devem permanecer disponíveis no conteúdo da página.
- Após “Como funciona”, atualizar a captura do grupo para a Home atual do app (a de hoje é de 29/08, anterior às mudanças da Home de dezembro) e mostrar telas reais de Meus gastos por dia e categoria, com dados fictícios coerentes, sem dados de usuários reais.
- Mostrar casais, moradia, viagens e uso individual. Incluir uma viagem com uma despesa dividida só entre alguns participantes e uma casa com conta fixa e compra parcelada. Preservar o exemplo original da viagem de R$ 900 em contexto separado do rateio parcial, explicando que Carla pode transferir R$ 300 para Ana pelo aplicativo do banco.
- Reunir recursos complementares, privacidade e perguntas frequentes antes da chamada final. Responder às dúvidas sobre o produto, uso sem grupo, divisão, lançamento duplicado, pagamento integral, visibilidade, categorias, parcelas, Pix e gratuidade. Usar linguagem direta e exemplos identificados como fictícios.

### 2.4 Continuidade nas páginas públicas

- **Recursos** — Explicar, em ordem, quem pagou, “Escolha quem divide cada despesa”, conferência dos saldos e acerto. Conectar o exemplo à visão pessoal.
- **Preços** — Antes da comparação, destacar o limite dinâmico de grupos grátis e a participação por convite.
- **Ajuda** — Manter o índice do manual, acrescentar atalhos para rateio parcial, parcelas e saldos e facilitar o acesso a Contato e Sugestões. Uniformizar os nomes dos links legais.
- **Navegação** — Preservar links existentes, inclusive `#exemplo`, `#meus-gastos` e `#como-funciona`. Só exibir “Guias” ou links para guias com destino publicado e navegável.

### 2.5 Busca, compartilhamento e evolução editorial

Usar o título “Dividir despesas e controlar gastos | Shared Expense”. Alinhar descrição, hierarquia de títulos, textos alternativos, imagem social, Open Graph e Twitter Cards à proposta integrada. Preservar a URL canônica e o conteúdo público em HTML. Descrever a aplicação em dados estruturados coerentes com o texto visível, sem avaliações inventadas.

Manter exemplos e respostas compreensíveis isoladamente. Registrar critérios editoriais para distinguir novidades que alteram a proposta central de detalhes destinados a Recursos ou Ajuda. Evitar repetir listas extensas na home.

### 2.6 Medição e critérios de aceite

- Mapear a jornada já mensurável com a TASK-383, da origem da visita ao exemplo, cadastro e ativação. Distinguir acesso ao cadastro de conclusão e criação de grupo de primeiro grupo. Registrar lacunas e limites de atribuição, inclusive quando não houver dados disponíveis de GA4 ou Search Console.
- Medir as interações públicas propostas com cadastro, exemplo, Meus gastos, demonstração e FAQ, respeitando consentimento e sem duplicar eventos existentes. Não enviar dados pessoais ou financeiros. Considerar cadastro concluído por visitante elegível como indicador principal, sem presumir ganho de conversão.
- Conferir a home e as páginas afetadas em 320, 360, 390, 768 e 1440 px. Validar leitura dos valores, ausência de rolagem horizontal, acesso aos CTAs com o aviso de cookies aberto e fechado, navegação por teclado, foco visível, contraste, redução de movimento, links, âncoras, cadastro e canonical.
- Verificar carregamento e estabilidade das capturas. Distinguir medições locais de métricas reais de campo. Preservar identidade visual, condições comerciais e funcionamento do cadastro.

## 3. Fora de escopo desta feature

- Promover outros itens, publicar guias ou páginas por público, executar campanhas ou produzir vídeos e depoimentos dos itens #061 a #064.
- Alterar regras financeiras, planos, autenticação, cadastro, aplicativo web ou móvel, API ou eventos internos de ativação do item #066.
- Criar simulador interativo, executar testes A/B em produção ou garantir posições em buscas, citações por IA ou aumento de conversão.
