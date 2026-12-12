# Contexto de execução — Frontend

> Documento **portátil** (markdown puro, sem nada específico de ferramenta): o que qualquer assistente de IA (ou dev) deve carregar antes de mexer na UI. Contrato de portabilidade e relação com as skills: `README.md`, "Skills e portabilidade".

Versão: 1.9 · Última atualização: 2026-12-11

---

Este documento cobre o **frontend web** (`frontend/`): React 18 + TypeScript + Vite + MUI + `react-router-dom` + `axios`. O app móvel, em Flutter (`app/`, `decisions/ADR-010`), tem contexto próprio em `07-context-mobile.md`. Os dois consomem a mesma API Laravel via JWT Bearer.

## Referência visual (mockups)

Antes de criar ou alterar o **layout** de uma tela (estrutura, hierarquia visual, componentes usados, espaçamento, estados), confira o mockup correspondente:

- `assets/images/screen/movel.png` — telas mobile do app "Shared Expense" (referência de layout para o app móvel, `app/`, Flutter — ver `07-context-mobile.md`): onboarding, login (com "Continuar com Google" e link de cadastro — nota: o `expense/frontend` web atual removeu o link de cadastro por não ter página de registro, ver `docs/backlog/`), dashboard do grupo, lista de grupos, listagem de despesas, nova despesa, detalhe da despesa (divisão/pagamento), configurações do grupo e perfil do usuário.
- `assets/images/screen/desktop.png` — telas desktop do CRUD de despesas (referência para `expense/frontend`, web): listagem, visualização, criação, edição, confirmação de exclusão, exclusão concluída, listagem vazia e filtros/busca — com navegação lateral fixa (Resumo, Despesas, Participantes, Pagamentos, Relatórios, Configurações).
- `E:\Projetos\Controle de Despesas\assets\images\01.png` a `09.png` (fora do repositório — pasta irmã de `expense/`, não versionada com o código) — os mesmos 8 estados de `desktop.png` recortados um por arquivo (`site-full.png`, na mesma pasta, é idêntico byte-a-byte a `desktop.png`, não traz tela nova). Útil como referência **de padrão**, não só do CRUD de Despesas: o formato "listagem → visualizar/criar/editar → confirmar exclusão → exclusão concluída → lista vazia → filtros/busca" é o modelo a repetir ao modernizar qualquer outra tela de listagem/cadastro do `frontend/` (Grupos, Participantes, etc.) que ainda não tenha mockup próprio — ver `docs/feature/concluidas/202608/20260820-atualizacao-layout-paginas/`.

Esses mockups são **referência de layout e fluxo**, não a implementação atual — nem tudo que aparece neles já existe em código (ex.: navegação lateral desktop, tela de perfil completa, relatórios). Ao portar uma tela existente ou criar uma nova, comece pelo mockup do dispositivo alvo (mobile → `movel.png`, web/desktop → `desktop.png`/`01-09.png`) e só depois ajuste para os componentes reais disponíveis (MUI no web, Material 3 no app Flutter) e para o contrato de API existente — não implemente campo/tela que o mockup sugere mas a API não suporta sem antes tratar isso como mudança de API (backend, ver `docs/backlog/` itens `023`-`026` para os gaps já identificados no mockup de Despesas).

## Antes de codar

1. **Confirme que o alvo é o web**: este documento é só do `frontend/`. Se a tarefa é do app móvel (caminho em `app/`, Flutter/Dart), carregue `07-context-mobile.md` em vez deste. Normalmente dá para inferir pelo caminho de arquivo citado ou pelo texto da task; se estiver ambíguo, pergunte antes de criar arquivo em pasta errada.
2. **Carregue o contexto abaixo se ele ainda não estiver na conversa** (não releia o que já foi lido na mesma sessão):
   - O mockup relevante em `assets/images/screen/` (ver "Referência visual" acima) — layout/hierarquia visual da tela.
   - `01-specify.md` §2-3 — glossário de domínio (User, Group, Expense, Quota, payers) e fluxos, para nomear campos/telas de forma consistente com o backend.
   - O arquivo de padrão mais próximo já existente no frontend alvo (ex.: `frontend/src/api.ts`, `frontend/src/theme.ts`, ou uma tela irmã em `frontend/src/pages/`) — use como referência de estilo antes de inventar um padrão novo.
   - `docs/analytics/README.md` — **só se a tarefa dispara evento de analytics** (`trackEvent`, `gtag`), mexe em UTM/campanha ou no consentimento de cookies: lista os eventos medidos, o que nunca pode sair para o Google e a ordem para acrescentar um evento novo. Evita que um evento nasça fora da camada `frontend/src/analytics/`.

## Convenções fixas

- TypeScript em modo estrito, sem `any` não justificado.
- O cliente só consome a API — não duplique regra de negócio (cálculo de divisão de despesa, apuração de saldo) que já existe no backend.
- O web e o app móvel devem consumir o mesmo contrato de API sem divergir — se uma tela precisar de um campo novo, isso é mudança de API (backend), não workaround no cliente.
- O `frontend/` continua sendo o cliente web em produção; o app móvel não o substitui (`decisions/ADR-010`).
- Ordem e agrupamento de **apresentação** de despesas, saldos e acertos de um ciclo (despesas em aberto primeiro e, dentro de cada grupo, por data da ocorrência decrescente, saldo com o usuário logado primeiro, acertos repartidos em "a pagar" e "pagos" por `confirmedAt` e ordenados por devedor) ficam em `frontend/src/utils/cycleOrdering.ts`, não no backend: é apresentação, não cálculo, e vale também para snapshot de ciclo selado, que não é regravado. As regras são R1, R5 e R8–R10 de `docs/feature/concluidas/202610/20261026-organizacao-despesas-pagamentos/specify.md`, com uma reversão: a R1 (status não decidia a posição) foi trocada por "em aberto antes das pagas" em `sortExpensesByOccurrence`, que vale na Home, em Despesas, em Pagamentos e no relatório de fechamento (feature `docs/feature/concluidas/202611/20261123-home-despesas-em-aberto-primeiro/`, item 160); valores, saldos e acertos continuam vindo da API. O aviso de ciclo fechado (`CycleClosingAlert`) também é apresentação: mostra uma linha "devedor ainda não pagou o acerto a credor" por acerto sem `confirmedAt` de `summary.settlements`, com os nomes de `balances` (feature `docs/feature/concluidas/202611/20261123-aviso-ciclo-fechado-nomeia-quem-falta-acertar/`, item 161).
- Comprovante (imagem de pagamento) **não** abre em `target="_blank"`: use o gancho `useProofViewer` (`frontend/src/hooks/useProofViewer.tsx`) e espalhe `proofLinkProps(url)` no gatilho (`<a>`, `Chip component="a"`, `IconButton component="a"`), renderizando `{proofViewer}` uma vez por tela ou lista. Ele abre o `ProofViewerDialog` (`components/ProofViewerDialog.tsx`: `<img>`, tela cheia abaixo de `sm`, estado de erro para URL assinada vencida, "Abrir em nova aba"). O gatilho mantém o `href`, então `ctrl`/`cmd`/`shift`+clique e o botão do meio seguem abrindo o arquivo. Exceção deliberada: o link dentro de um diálogo de edição (`PaymentProofDialog`) fica em nova aba. Feature `docs/feature/concluidas/202611/20261120-ver-comprovante-em-modal/`.
- Chave Pix tem tipo e máscara na tela e só a forma limpa na API: `frontend/src/utils/pixKey.ts` concentra o tipo (`PixKeyType`), a máscara a cada tecla (`maskPixKey`), a ida e a volta entre a tela e a API (`toStoredPixKey`, `displayStoredPixKey`), a inferência do tipo pela forma (`inferPixKeyType`), o campo completo (`isCompletePixKey`) e a troca de tipo (`convertPixKeyText`). O cliente confere só máscara e comprimento; os dígitos verificadores de CPF e CNPJ são do servidor (`422` em `errors.pix`), e quem diz se a chave gravada é válida é o `pix_status` de `GET /api/me`, nunca a forma (11 dígitos puros são CPF ou celular antigo). O aviso do topo é o `PixKeyAlert` (`components/PixKeyAlert.tsx`), montado nos dois shells entre o cabeçalho e a página: só com `pix_status` `invalid`, escondido em `/profile` e dispensável por sessão (`sessionStorage`, chave `pixKeyAlertDismissed`). Depois de salvar, o perfil avisa o `SimpleShellLayout` pelo `context` do `<Outlet>` (`layouts/shellOutletContext.ts`) para o aviso sumir sem reler `/api/me`. Feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/`.

## Gates human-in-the-loop

Fronteira de autonomia: `00-constitution.md` §5.2 (tabela normativa) e `agent-architecture.md` §5 (desenho). Nunca assuma aprovação de merge/deploy/publicação do app na Google Play como implícita.
