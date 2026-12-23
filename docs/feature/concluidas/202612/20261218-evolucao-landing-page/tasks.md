# Tasks — Evolução da landing page do Shared Expense

> [Backlog #153](https://github.com/isacaguiar/expense/issues/472) · [Specify](specify.md) · [Plano técnico aprovado](plan.md)

Versão: 1.2 · Criado em: 20261218 · v1.1 renumerou as tasks (eram TASK-907 a 927); v1.2 inclui a recaptura da Home na TASK-947; v1.3 inclui a TASK-1025 · Aprovadas pelo usuário em 20261222 (TASK-1025 em 20261223)

**Numeração.** TASK-946 a 966, mais a TASK-1025 (acrescentada em 20261223; outras features já usavam até a 1024). A v1.0 usava TASK-907 a 927, reservados em 18/12, mas outras features numeraram por cima antes desta sair do rascunho: `home-e-despesas-numa-pagina` (907 a 920), `remover-navbar-e-internallayout` (921 a 923), `remover-rota-api-dashboard` (928 a 931), `valor-e-data-do-cadastro-de-despesa` (932 a 940) e `remover-endpoint-gross-debts` (941 a 945). A última usada na `origin/dev` é a TASK-945; conferi branches remotas, worktrees e PRs abertos em 22/12 e nenhum usa ID acima disso. A ordem e o conteúdo das tasks não mudaram, só o número.

Executar em ordem conforme o plano §7. Preparar os destinos internos antes de ligar os blocos da home. A captura da TASK-947 alimenta a TASK-956. A instrumentação usa os controles finais e o mapa da TASK-946. A cada integração local, registrar comandos e resultados em implementation.md e confirmar a continuidade com o usuário. Um único PR para dev, com merge sob aprovação humana.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-946 | Mapear a jornada mensurável da TASK-383 | doc | plan.md §6.1 | antes do merge | Concluída |
| TASK-947 | Preparar as capturas da Home e de Meus gastos | frontend | plan.md §3 | antes do merge | Concluída |
| TASK-948 | Padronizar o acesso ao cadastro | frontend | plan.md §1 | antes do merge | Concluída |
| TASK-949 | Reposicionar a abertura da home | frontend | plan.md §1 | antes do merge | Concluída |
| TASK-950 | Demonstrar a compra de supermercado | frontend | plan.md §2 | antes do merge | Concluída |
| TASK-951 | Organizar Recursos pelo fluxo de divisão | frontend | plan.md §4 | antes do merge | Concluída |
| TASK-952 | Antecipar as condições gratuitas em Preços | frontend | plan.md §4 | antes do merge | Concluída |
| TASK-953 | Facilitar a consulta ao manual | frontend | plan.md §4 | antes do merge | Concluída |
| TASK-954 | Apresentar os dois pilares na home | frontend | plan.md §3 | antes do merge | Concluída |
| TASK-955 | Oferecer dois percursos em Como funciona | frontend | plan.md §3 | antes do merge | Concluída |
| TASK-956 | Exibir a demonstração do produto | frontend | plan.md §3 | antes do merge | Concluída |
| TASK-957 | Contextualizar os exemplos de uso | frontend | plan.md §3 | antes do merge | Concluída |
| TASK-958 | Responder às dúvidas antes do cadastro | frontend | plan.md §3 | antes do merge | Concluída |
| TASK-959 | Atualizar metadados de busca da home | frontend | plan.md §5 | antes do merge | Concluída |
| TASK-960 | Configurar a prévia de compartilhamento social | frontend | plan.md §5 | antes do merge | Concluída |
| TASK-961 | Descrever a aplicação em JSON-LD | frontend | plan.md §5 | antes do merge | Concluída |
| TASK-962 | Documentar a manutenção editorial | doc | plan.md §5 | antes do merge | Concluída |
| TASK-963 | Medir interações públicas consentidas | frontend | plan.md §6.1 | antes do merge | Concluída |
| TASK-964 | Proteger o acesso aos controles com o aviso de cookies | frontend | plan.md §6.2 | antes do merge | Concluída |
| TASK-965 | Automatizar a verificação do HTML público | frontend | plan.md §6.2 | antes do merge | Concluída |
| TASK-966 | Validar a jornada integrada | frontend | plan.md §6.2 | antes do merge | Concluída |
| TASK-1025 | Versionar a matriz de navegador em site/tools/ | frontend | plan.md §6.2 | antes do merge | Concluída |

## Critérios de aceite

- **TASK-946** — Documentar em implementation.md os sinais existentes de entrada, cadastro e ativação com referências ao código. Distinguir chegada de conclusão, criação de primeiro grupo e lacunas de GA4, Search Console e guias. Definir o denominador do indicador de conversão.

- **TASK-947** — Conferir as imagens reais da Home do grupo (app-home.png recapturada, mesmo nome e 1349 × 592 px, grupo de Ana, Bruno e Carla coerente com o supermercado), Por dia e Por categoria em site/public/assets/ com o mesmo mês fictício, compra de R$ 100 na categoria Alimentação e totais compatíveis. Não incluir dados reais nem QR utilizável. Registrar origem, dimensões e tamanho.

- **TASK-948** — Verificar em nav.php e nos CTAs públicos o texto “Criar conta grátis”, o destino app_signup_url e a preservação de Entrar. Conferir menu recolhido em 320 px.

- **TASK-949** — Renderizar index.php com um único H1 “Divida as despesas. Controle seus gastos.”, integração explicada antes do exemplo, limite dinâmico, convites, ausência de cartão e links para #como-funciona e #exemplo. Conferir a chamada final para os dois usos.

- **TASK-950** — Conferir um único #exemplo com “Você lança uma vez e acompanha tudo.”, Ana como pagadora e participante, R$ 300 pagos, R$ 100 por participante, R$ 200 a receber e R$ 100 em Meus gastos. Preservar a viagem para o bloco de cenários sem perder a explicação do Pix.

- **TASK-951** — Verificar em recursos.php pagador → “Escolha quem divide cada despesa” → saldos → acerto pelo banco. Confirmar âncoras para grupos e visão pessoal e explicar a cota de quem participa.

- **TASK-952** — Em precos.php, conferir limite de criação vindo da configuração antes da comparação, participação por convite e planos inalterados.

- **TASK-953** — Em manual.php, testar índice preservado, destinos de rateio parcial, parcelas, saldos e #acompanhar-gastos, Contato e Sugestões. Conferir rótulos legais com config.php e footer.php.

- **TASK-954** — Conferir grupos e #meus-gastos em colunas que se empilham no celular, links válidos para Recursos e Ajuda, total, origem, categorias e privacidade. Consolidar fixas, parcelas, histórico e Pix sem repetir a lista principal.

- **TASK-955** — Com JavaScript desativado, acessar #como-funciona e ler as duas listas de três passos. O percurso individual dispensa grupo. Conferir os atalhos por teclado.

- **TASK-956** — Após os passos, conferir app-home.png (recapturada) e as duas capturas pessoais com legendas, textos alternativos, dimensões, carregamento tardio e acesso ampliado por teclado sem JavaScript.

- **TASK-957** — Após as figuras, verificar casais, casa com conta fixa e compra parcelada, uso individual e viagens. Separar rateio parcial da viagem de R$ 900 com R$ 300 por pessoa e Pix de Carla para Ana pelo banco. Omitir guias sem destino.

- **TASK-958** — Conferir privacidade e link à política antes das dez perguntas do Specify §2.3. Abrir e fechar cada resposta com teclado e sem script. Verificar o limite configurado e a diferença entre participação, pagamento e quitação.

- **TASK-959** — Conferir o título aprovado e a descrição integrada em index.php, canonical absoluta preservada e ausência de alterações indevidas nas páginas internas.

- **TASK-960** — Conferir imagem social 1200 × 630 com marca e valores R$ 300/R$ 100, URL absoluta, descrição e dimensões coerentes no header.php. Verificar Open Graph e Twitter Card e manter a imagem padrão nas demais páginas.

- **TASK-961** — Decodificar a saída da home e verificar WebSite e WebApplication com IDs canônicos, idioma, marca e funcionalidades visíveis. Testar escape de caracteres e ausência do bloco nas páginas internas.

- **TASK-962** — Conferir em site/README.md critérios para escolher Hero, demonstração, Recursos ou Ajuda e checklist de telas, links, limites, FAQ e metadados.

- **TASK-963** — Em teste isolado sem tráfego externo, validar os seis eventos do plano, parâmetros enumerados e uma exposição por título por carga. Conferir silêncio sem ID, antes do aceite, após recusa e revogação. Novo aceite não duplica ouvintes nem reenvia cliques. Preservar page_view e navegação.

- **TASK-964** — Conferir em style.css e consent.js que foco, âncoras e CTAs ficam acessíveis com o aviso aberto, inclusive após redimensionar. Fechar e reabrir pelas preferências sem espaço residual nem bloqueio de rolagem.

- **TASK-965** — Executar php site/tools/check-landing.php nas quatro páginas e validar os contratos do plano §6.2. Demonstrar falha com saída não zero em amostra inválida isolada e sucesso nas páginas reais.

- **TASK-966** — Registrar em implementation.md resultados das 20 combinações de página e largura (320, 360, 390, 768, 1440 px), teclado, contraste, movimento reduzido, aviso, navegação com e sem JS, estabilidade e peso das imagens. Executar lint PHP, node --check, verificador da home e git diff --check. Explicitar limitações de campo e do destino /app/.

- **TASK-1025** — `node site/tools/check-browser.mjs` roda a partir do repositório, sem arquivo de fora dele, só alcança 127.0.0.1 e não apaga perfil que não criou. Reproduz o resultado da TASK-966, continua reprovando os defeitos plantados e está descrito em site/README.md com as reprovações conhecidas ligadas às issues.
