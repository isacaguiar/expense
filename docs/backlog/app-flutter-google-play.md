# App Flutter do Shared Expense na Google Play

ID: 074
Origem: análise do app na Google Play (conversa de 2026-10-06); substitui o Épico A (`docs/feature/20260817-migracao-frontend-expo/`, ADR-001)
Criado em: 2026-10-06
Prioridade: MEDIA
Status: Aberto

## Descrição
Criar o app Android do Shared Expense em Flutter e publicá-lo na Google Play, na conta do Play Console do Disfagia APP. A pasta `app/` nunca existiu e o Épico A (Expo) está todo pendente; a stack passa a Flutter depois do ADR-010, que substitui o ADR-001.

Esboço para o specify (a validar):

- **Escopo v1:** auth (login, Google por App Link, cadastro com código, aceitar convite, recuperação de acesso quando entrar em `dev`), grupos e membros, despesas (lista por ciclo, criar, editar e ver, sem regra de parcelas, que vem do backend), pagamentos (marcar paga com comprovante; acerto com Pix e comprovante; pagar uma despesa individualmente, do 075), resumo, perfil (foto, Pix, WhatsApp, senha), notificações por polling e exclusão de conta. Relatórios ficam para a v1.1.
- **Arquitetura proposta para o plan:** projeto em `app/`, Material 3 espelhando `frontend/src/theme.ts`, `go_router`, Riverpod (ou a preferência do usuário), cliente HTTP único com `Authorization: Bearer`, `flutter_secure_storage` para o JWT, `image_picker` (seletor do sistema), `qr_flutter` para o Pix, `app_links` para o retorno do login Google, `intl` pt-BR. Sem push (FCM) nem analytics na v1.
- **Login Google:** o fluxo atual é OAuth no servidor (`GoogleAuthController`) e termina em `redirect()->away("{$frontendUrl}?google_code=…")`; o app reaproveita o fluxo com **App Link** em `https://expense.novemax.com.br/app/…`, o que exige `assetlinks.json` no site. Sem o app instalado, o mesmo link abre o web.
- **Publicação:** `targetSdk` 36 (exigido para apps novos desde 31/08/2026), AAB com nova chave de upload e Play App Signing, `applicationId` proposto `novemax.sharedexpense` (convenção do Disfagia; permanente, a confirmar), ficha em pt-BR, e as declarações do Console: Data safety, Financial features, classificação etária, política de privacidade (revisar `privacidade.php` para citar o app), URL de exclusão de conta e conta de teste para o revisor.
- **Tasks próprias:** `assetlinks.json` no site, workflow de CI do app (`flutter analyze` e `flutter test`) e validação em aparelho Android real.

Ordem e pré-condições (trilha **070 → 071 → 075 → 074**): depende de **070, 071 e 075 em produção** e do **ADR-010 aprovado** (troca de stack Expo → Flutter e ajuste do SDD, gate humano). Os itens 072 (exclusão de conta) e 073 (versão mínima da API) precisam estar prontos **antes do release**, não do início. A 076 (quitação antecipada da parcelada) é recomendada antes do release, mas não bloqueia o início.

Ações do usuário no Play Console: confirmar o tipo da conta (organização dispensa o teste fechado de 12 testadores por 14 dias; conta pessoal exige), criar o app, reservar o `applicationId` e conferir o registro na verificação de desenvolvedor Android (vale desde 30/09/2026, Brasil primeiro). Chaves e credenciais de publicação são do usuário, nunca em chat nem no repositório.

## Nota (2026-10-22, feature `20261010-painel-financeiro-pessoal`)
O Painel financeiro pessoal criou o contrato que a tela inicial do app precisa e o esboço de escopo v1 acima não cita: **`GET /api/me/overview`**. Devolve, por grupo do usuário e no ciclo em foco, o que ele deve e a quem, o que tem a receber e de quem, os itens de que participa e as flags de ação (`can_confirm`, `can_pay`, `can_unpay`), tudo calculado no servidor, com `cycle.cycles_ago` para o cliente nunca calcular ciclo. Limites: no máximo 50 grupos por chamada (`truncated: true` quando corta) e 30 chamadas por minuto por usuário. O mockup mobile "Meus grupos" (`assets/images/screen/movel.png`) já desenha "A pagar" e "A receber" por grupo, que é exatamente este payload.

Proposta para o specify do app: tratar `/me/overview` como a **fonte da tela "Meus grupos"** (sem rateio nem ciclo no cliente) e como pré-condição na trilha, junto de 070, 071 e 075, **quando a feature do Painel estiver em produção**. Consumir também as ações que ele já usa (`pay`, `unpay`, `settlements/confirm`, com `descricao` opcional). Antes do app consumir, ver os itens 090 (`cycle_start` de conferência nas ações), 091 (contato do credor por `user_id`) e 093 (custo com muitos grupos), que mexem nesse contrato de forma aditiva.

## Nota (2026-11-16, decisão: adiar o app e seguir "A e depois B")
O mantenedor perguntou se, no estado atual da plataforma, vale começar o app. Resposta registrada: **ainda não**. O ADR-010 (Flutter) **não muda**: muda só o momento. Não há ADR novo e a Constitution não é tocada.

Contexto dado pelo mantenedor: base de **dezenas de usuários, no círculo próximo**; motivos para querer o app: presença na Google Play, notificações push e experiência melhor que o web.

**Por que adiar (evidências de 2026-11-16):**
- `app/` não existe e os pré-requisitos seguem abertos (estado de 2026-11-16): 071 (o web ainda tinha `frontend/src/utils/installments.ts`; **atualização 2026-12-17:** o item foi concluído pela feature `20261215-web-usa-rateio-do-backend`, que removeu o arquivo, e só conta como pré-requisito cumprido quando estiver em produção), 072 (não há rota de exclusão de conta), 073 (não há `app-config`), 075 e 076. A Play exige a 072 e a LGPD também.
- A API ainda muda rápido: 70 PRs mergeados (#217 a #286) e 18 commits em `backend/routes/api.php` desde 20/10. O app só atualiza pela loja e cada tela é feita duas vezes (o web tem 55 páginas e 73 componentes).
- O esboço de v1 acima deixa o push (FCM) de fora, então a v1 seria o web numa casca nativa. Push na v1 aumenta o escopo (tokens de dispositivo e envio no backend, Firebase, declaração no Data safety).
- Com dezenas de usuários e a aquisição (063, 065, 066, 153) ainda aberta, a presença na Play traz pouco retorno agora.
- O web não tem `manifest` nem service worker (`frontend/public/` só tem `favicon.ico`).

| Caminho | O que entrega | Custo e risco | Avaliação |
|---|---|---|---|
| **A. Adiar e medir** | Fechar 072, 071 e 073; medir o uso móvel; o 074 volta com gatilho objetivo | Baixo; não atende push nem Play | Base de qualquer caminho |
| **B. PWA instalável + Web Push (ponte)** | Ícone na tela inicial, tela cheia e push no Android; atualiza no deploy, sem loja | Médio; no iPhone exige instalar na tela inicial; não dá presença na Play | **Escolhido, depois do A** (item 169) |
| **C. App Flutter agora, com push** | Tudo o que foi listado | Alto; depende de 070, 071, 072, 073, 075 e 076; tela em dobro sobre uma API que ainda muda | Prematuro |

**Ordem adotada:** 072 → 071 → 073 → B (item 169) → retomar o 074. Cada um entra por `/promover-backlog <ID>`, com aprovação entre as etapas; nenhum foi promovido por esta nota.

**Gatilhos para retomar o 074** (o limiar numérico é do mantenedor definir): pedidos reais de usuários pelo app; a maior parte das sessões vindo do celular; push como necessidade medida e não atendida pelo B; a Play passar a ser um canal de aquisição desejado.

**Medição (ação do mantenedor no GA4):** ler a parcela de sessões em dispositivo móvel e a retenção. O checklist do GA4 do item 122 ainda não foi executado; convém fazê-lo antes de confiar nos números.

**Prioridade:** baixada de ALTA para MEDIA em 2026-11-16, quando o mantenedor mandou seguir com a recomendação, e assim fica até um gatilho ocorrer.

## Por que importa
É o objetivo do produto: disponibilizar o Shared Expense na Google Play. A ordem 070 → 071 → 075 → 074 foi escolhida para reduzir risco: o contrato de parcelas (070, 071) e o de pagamento por participante (075) são provados em produção pelo web antes de o app depender deles, e o app nasce sem nenhuma regra de dinheiro no cliente.

Tipo sugerido: frontend (app Flutter novo, em `app/`)
