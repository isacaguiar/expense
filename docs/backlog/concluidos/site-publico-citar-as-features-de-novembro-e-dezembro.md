# Site público ainda não cita as features de novembro e dezembro

ID: 192
Origem: docs/feature/concluidas/202612/20261214-slogan-e-meus-gastos-no-site/specify.md §3 (fase 2)
Criado em: 2026-12-14
Prioridade: BAIXA
Status: Concluído (TASK-849 a TASK-856)

## Descrição
A fase 1 (feature `20261214-slogan-e-meus-gastos-no-site`) levou o slogan e o Meus gastos ao site. Ficaram de fora as demais features entregues desde a última revisão do site (2026-11-13), todas com texto de usuário já definido na feature de origem. Cada uma deve entrar só com o que o app faz hoje (regra "nada aspiracional" de `site/public/recursos.php`):

| Lacuna | Feature de origem | Onde o site deve citar |
|---|---|---|
| Adiantamento de parcela | `concluidas/202611/20261129-adiantamento-de-parcela` | Recursos (pagamentos), Manual (passo "Pagar e comprovar") |
| Histórico de comprovantes, recusa com motivo e complemento com justificativa | `concluidas/202611/20261114-historico-de-comprovantes-e-justificativa` | Recursos, Manual (passo 7) |
| "Quem paga por você" e o responsável que se declara | `concluidas/202611/20261109-responsavel-do-devedor`, `20261110-quem-paga-se-declara-e-credor-recusa` | Recursos, Manual |
| Ver comprovante em modal | `concluidas/202611/20261120-ver-comprovante-em-modal` | Manual |
| Aviso de ciclo fechado que nomeia quem falta acertar; despesas em aberto primeiro | `concluidas/202611/20261123-aviso-ciclo-fechado-nomeia-quem-falta-acertar`, `20261123-home-despesas-em-aberto-primeiro` | Manual (passo 8) |
| Saída e remoção de membro | feature do item 086 (`concluidas/202610`) | Recursos (Grupos), Manual |
| Chave Pix com tipo e máscara | `concluidas/202612/20261211-chave-pix-tipada-e-crc` | Manual (passo 4: hoje só diz "informe a sua chave") |
| Ocultar Pix e WhatsApp dos membros | `concluidas/202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros` | Manual (passo 4), **Política de Privacidade** (texto legal, gate humano) |
| Categoria sugerida ao lançar a despesa do grupo | `concluidas/202612/20261211-categoria-sugerida-da-despesa` | Manual (passo 5 e novo passo 10) |

Também fora desta fase: o cartão "Relatórios inteligentes" da home usa um texto antigo; o manual do app (`MANUAL.md` e `docs/manual/`) não descreve o Meus gastos, divergência confirmada ao executar a TASK-844.

## Por que importa
O site é a vitrine e a base de busca; o produto já faz bem mais do que ele diz. A Política de Privacidade, em particular, deve refletir a opção de ocultar Pix e WhatsApp, que muda o que os membros veem uns dos outros.

Tipo sugerido: doc

## Resolução
Concluído em: 2026-12-14
Feature: docs/feature/concluidas/202612/20261214-site-cita-features-nov-dez/   (a pasta migra para lá quando o PR da feature mergeia em `dev` — `ADR-009`)
Tasks: TASK-849, TASK-850, TASK-851, TASK-852, TASK-853, TASK-854, TASK-855, TASK-856
PRs: a preencher na TASK-856, quando o PR for aberto
