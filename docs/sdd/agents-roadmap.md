# Roadmap de agents nativos do projeto

> Agents nativos do Claude Code (`.claude/agents/*.md`, com `tools` restritos) próprios deste projeto. Não é um catálogo para criar de uma vez — cada agent só é construído quando o gatilho abaixo vira concreto no repo. Registrar aqui um candidato sem construir evita tanto reinventar a ideia do zero da próxima vez quanto criar agent especulativo demais cedo (mesma lição do princípio "não criar estrutura vazia pra reservar espaço").

Este "construir só quando o gatilho é concreto" é a alternativa descartada do padrão **orquestrador + subagentes** em `agent-architecture.md` §4.3 (o descartado seria criar todos os subagentes de antemão).

## Construídos

| Agent | Arquivo | Domínio | Gatilho que justificou construir agora |
|---|---|---|---|
| `security-reviewer` | [`.claude/agents/security-reviewer.md`](../../.claude/agents/security-reviewer.md) | Backend — auth/autorização | Padrões de vulnerabilidade já confirmados e corrigidos no repo — ver `00-constitution.md` §5.3 e `docs/feature/concluidas/202608/20260817-seguranca-api/`. |
| `pr-readiness-checker` | [`.claude/agents/pr-readiness-checker.md`](../../.claude/agents/pr-readiness-checker.md) | Backend + frontend — checklist pré-PR | O checklist pré-PR de `04-implementation.md` já existe e é real, mas hoje depende de o executor lembrar de rodar cada comando manualmente — mesmo problema que a Constitution já reconhece para o Pint ("não há hook/CI que o obrigue"). |
| `editor-chefe` | [`.claude/agents/editor-chefe.md`](../../.claude/agents/editor-chefe.md) | Conteúdo — plano do guia | BL-062 (conteúdo educativo para aquisição orgânica): ciclo editorial com portões humanos — `ADR-014`. |
| `redator` | [`.claude/agents/redator.md`](../../.claude/agents/redator.md) | Conteúdo — texto do guia | Mesmo gatilho; escreve só dentro do plano aprovado. |
| `revisor` | [`.claude/agents/revisor.md`](../../.claude/agents/revisor.md) | Conteúdo — revisão independente | Mesmo gatilho; só lê e confere (sem `Write`/`Edit`), refaz os exemplos com `site/tools/conferir-rateio.php`. |

## Candidatos futuros (não construir ainda)

| Agent candidato | Domínio | Gatilho para construir |
|---|---|---|
| `migration-safety-checker` | Backend/DB | Quando a próxima task adicionar uma migration real — hoje nenhuma task em andamento cria migration nova. Checaria se é aditiva (`00-constitution.md` §4.2) e sinalizaria gate humano se destrutiva. |
| `balance-calc-auditor` | Backend | Quando TASK-020 (extrair Service de cálculo de saldo, hoje duplicado ~80% entre `reportByGroupAndYear` e `reportByGroupAndYearMonthlySettlement`) for iniciada — audita antes/depois da extração, comparando comportamento. |
| `frontend-parity-checker` | Frontend | Quando `app/` (Flutter, `decisions/ADR-010`) tiver telas reais o suficiente para divergir de `frontend/` — hoje o app ainda não começou (item 074 do backlog). Confirma que os dois clientes consomem o mesmo contrato de API (`00-constitution.md` §4.3). |
| Checklist de concorrência de execução em `pr-readiness-checker` + `/code-review` (fonte única, `ADR-007`) | Backend — qualquer operação que leia e depois escreva um valor compartilhado (saldo, contador) sob concorrência | Quando existir, no repo, uma operação real desse tipo confirmada como sensível a concorrência — hoje nenhuma identificada. Nota de design: o gatilho de invocação não pode depender só de uma lista mantida manualmente (circular — se ninguém marcar a função como "sensível", a Skill nunca é chamada); resolver com sinal estrutural automático no diff (padrão leitura-then-escrita, não lista) + autodeclaração no PR (mesmo princípio do passo 4 do `pr-readiness-checker`: evidência explícita, não lista esquecida) — sinal sem declaração vira alerta pro humano, não bloqueio automático. |

Quando um candidato futuro virar concreto: mover a linha da tabela "Candidatos futuros" para "Construídos", criar o arquivo em `.claude/agents/`, linkar aqui.
