# PWA instalável com Web Push (ponte antes do app Flutter)

ID: 169
Origem: conversa de 2026-11-16 sobre se o momento atual da plataforma recomenda o app móvel; decisão registrada na "Nota (2026-11-16)" do item 074 (`app-flutter-google-play.md`)
Criado em: 2026-11-16
Prioridade: MEDIA
Status: Aberto

## Descrição
Tornar o web atual instalável e capaz de avisar o usuário fora da aba aberta, sem loja. Hoje `frontend/public/` só tem `favicon.ico`: não há `manifest` nem service worker. As notificações existem apenas dentro do app, no sino (`ex_notifications`, `NotificationController`, gravadas por `backend/app/Support/Notifier.php`), e chegam por polling.

Esboço para o specify (a validar):

- **Front:** `manifest` com nome, ícones e `display: standalone`; service worker; botão ou convite para instalar; pedido de permissão de notificação só depois de uma ação do usuário, nunca ao abrir.
- **Backend:** tabela de inscrições de push por usuário e dispositivo (endpoint, chaves), chaves VAPID em configuração (nunca no repositório), rota para inscrever e cancelar, e o envio a partir dos eventos que já geram notificação no sino, reaproveitando o `Notifier` em vez de criar um segundo caminho de aviso.
- **Decisões para o specify:** quais eventos disparam push (cobrança e aviso de pagamento, sim; o resto a definir), consentimento e texto de privacidade (o push passa pelo serviço do navegador do aparelho; revisar a política de privacidade e o consentimento de analytics), o que o push mostra na tela bloqueada (valor e nomes de terceiros são dado financeiro, preferir texto genérico), limite e agrupamento para não virar spam, e o que acontece quando a inscrição expira.
- **iPhone:** o Web Push só funciona com o site instalado na tela inicial e em versões recentes do iOS (conferir a política vigente antes de prometer). No Android o Chrome entrega sem instalar.
- **Play:** o PWA não dá presença na loja. Reavaliar o TWA como ponte para a Play, conferindo a política vigente de funcionalidade mínima, porque o ADR-010 o descartou por esse risco.

**Relação com o item 074:** complementa, não substitui. O app Flutter segue decidido pelo ADR-010; esta ponte atende push e instalação enquanto a demanda pelo app é medida.

**Ordem adotada (nota de 2026-11-16 do 074):** 072 → 071 → 073 → este item → retomar o 074. Toca autenticação, dado pessoal e envio externo: `security-reviewer` antes do PR.

## Por que importa
Dos três motivos que o mantenedor deu para querer o app (presença na Play, push e experiência melhor que o web), este item atende o push e parte da experiência por uma fração do custo do app, atualiza no deploy do web e não depende da loja. Com a base ainda em dezenas de usuários, serve também para descobrir se o push muda o uso antes de assumir o custo de duas stacks de UI.

Tipo sugerido: frontend (com backend)
