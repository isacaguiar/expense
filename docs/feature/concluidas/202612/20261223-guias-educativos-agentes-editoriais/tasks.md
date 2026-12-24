# Tasks — Guias educativos com agentes editoriais

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md`.

Versão: 1.0 · Criado em: 20261223

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-1026 | Abrir a feature e registrar a ADR-014 | doc | plan.md §3 | aprovação de specify, plan e tasks | concluída |
| TASK-1027 | Escrever as regras editoriais, o checklist e o modelo de plano | doc | plan.md §3 | nenhum | concluída |
| TASK-1028 | Criar o conferidor de exemplos numéricos com teste | infra | plan.md §4 | nenhum | concluída |
| TASK-1029 | Criar os agentes editor-chefe, redator e revisor e o verificador de contratos | infra | plan.md §2 | nenhum | concluída |
| TASK-1030 | Criar o comando /novo-artigo | infra | plan.md §1 | nenhum | concluída |
| TASK-1031 | Criar a área de guias do site com teste | frontend | plan.md §5 | nenhum | concluída |
| TASK-1032 | Documentar o mapa dos guias e cobrir guias.php no check-landing | doc | plan.md §5 | nenhum | concluída |
| TASK-1033 | Ensaiar o revisor com erro plantado e abrir o PR | infra | plan.md §1 | antes do push e do PR; merge é dele | concluída (PR #565 mergeado em dev) |

## Critérios de aceite

- **TASK-1026**: a pasta da feature tem os 4 documentos; `ADR-014-agentes-editoriais.md` existe e está no índice; o roadmap lista os três agentes em "Construídos"; `grep -rn "novemax\.expense\.com" docs/feature/20261223-guias-educativos-agentes-editoriais docs/sdd` não devolve nada.
- **TASK-1027**: `grep -c "^## " docs/editorial/README.md` ≥ 4 e `grep -c "^[1-7]\. " docs/editorial/checklist-revisao.md` = 7.
- **TASK-1028**: `php site/tools/tests/conferir-rateio-test.php` termina com `OK`; a CLI sai 0 em `rateio-viagem-ok.json` e 1 em `rateio-viagem-erro.json` e `rateio-divisao-inexata.json`.
- **TASK-1029**: `php site/tools/check-editorial.php` sai 0; com `Write` acrescentado ao `revisor`, sai 1.
- **TASK-1030**: `php site/tools/check-editorial.php` sai 0 e confere os três portões e a sequência de limpeza na skill.
- **TASK-1031**: `php site/tools/tests/guias-test.php` termina com `OK`; `php site/tools/check-landing.php --page guias.php --quiet` não reprova por motivo da página.
- **TASK-1032**: `php site/tools/check-landing.php` não tem falha nova em relação ao baseline.
- **TASK-1033**: o `revisor` devolve FAIL no item de exemplos para o artigo com número errado; todos os verificadores verdes; `pr-readiness-checker` sem FAIL; o usuário aprovou push e PR.
