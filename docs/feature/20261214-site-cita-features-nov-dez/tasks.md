# Tasks — Site cita as features de novembro e dezembro

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261214 · Status: aprovado pelo usuário em 2026-12-14

Numeração: começa em 849, depois da TASK-848 (fase 1, `docs/feature/concluidas/202612/20261214-slogan-e-meus-gastos-no-site/`). O maior número já usado no projeto é 848; a pasta `20261214-painel-unificado-meus-grupos` (ainda não versionada) não passa da 841.

Branch única `feature/20261214-site-cita-features-nov-dez`, um PR contra `dev`. Só texto e o PDF do manual: nenhuma task toca código de frontend ou backend, então não há `vitest` nem `phpunit`. Antes de escrever, cada task de texto faz a conferência do `plan.md` §6 e registra no `implementation.md` a origem de cada afirmação.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-849 | Acrescentar as features de novembro e dezembro a Recursos e trocar o cartão "Relatórios inteligentes" da home | doc | plan.md §1 | nenhum | Concluída |
| TASK-850 | Atualizar o Manual do site (passos 3, 4, 5, 7 e 8 e duas perguntas no FAQ) | doc | plan.md §2 | nenhum | Concluída |
| TASK-851 | Atualizar `MANUAL.md` e `docs/manual/manual.html` com Meus gastos e as features de novembro e dezembro | doc | plan.md §4 | nenhum | Concluída |
| TASK-852 | Regenerar o `MANUAL.pdf` a partir do `manual.html` | doc | plan.md §4 | nenhum | Concluída |
| TASK-853 | Acrescentar a opção de ocultar Pix e WhatsApp ao item 4 da Política de Privacidade | doc | plan.md §3 | antes do merge | Concluída, aguardando aprovação do texto |
| TASK-854 | Acrescentar a retenção do histórico de comprovantes ao item 5 da Política de Privacidade | doc | plan.md §3 | antes do merge | Concluída, aguardando aprovação do texto |
| TASK-855 | Fechar o item 192 do backlog | doc | plan.md §5 | nenhum | Concluída |
| TASK-856 | Validar, rodar o `pr-readiness-checker` e abrir o PR | infra | plan.md §7 | antes do merge | Concluída |

## Critérios de aceite

- **TASK-849**: `php -l` limpo em `recursos.php` e `index.php`; `curl /recursos.php` e `curl /` devolvem 200. Recursos traz os cartões **Sair ou remover alguém**, **Adiantar uma parcela**, **Comprovante com histórico**, **Quem paga por você** e **Contato sob o seu controle**, os cartões "Fechamento de ciclo", "Pix com QR Code" e "As suas cotas entram sozinhas" com o texto do plan, e só ícones existentes em `helpers.php`. O cartão da home chama-se **Histórico e relatórios** e `grep -ri "inteligentes" site` não acha nada. O cartão de saída cita os dois bloqueios (credor de parcela em aberto e fixa ativa), e o de contato cita que o código de pagamento contém a chave. 375px e 1280px sem rolagem horizontal. O `implementation.md` lista a origem (SDD e código) de cada afirmação nova.
- **TASK-850**: `php -l` limpo em `manual.php`; `curl /manual.php` devolve 200 com as âncoras e o índice intactos. Os passos 3, 4, 5, 7 e 8 trazem o que o plan §2 lista, com os rótulos reais do app (**Sair do grupo**, **Remover**, **Adiantar minha parte**, **Recusar**, **Motivo (opcional)**, **Retirar comprovante**, **Quem paga por mim**, **Eu pago por…**, **Categoria (sugerida)**). O passo 4 traz a ressalva do código de pagamento. O FAQ tem as duas perguntas novas. Nenhuma frase cita o app de celular, metas ou exportação.
- **TASK-851**: `MANUAL.md` e `manual.html` têm os mesmos tópicos: seção **Meus gastos**, adiantamento, modal, recusa com motivo, retirar, histórico, quem paga por mim, sair e remover, categoria sugerida, chave Pix tipada e a opção de ocultar contato com a ressalva. Conferência lado a lado registrada (lista de tópicos de cada arquivo). Nenhum caminho de imagem foi quebrado: `grep` das referências a `docs/manual/images/` só aponta para as 7 capturas existentes, e nenhuma é descrita como se mostrasse a tela nova.
- **TASK-852**: `powershell -ExecutionPolicy Bypass -File docs\manual\gerar-pdf.ps1` termina sem erro e grava `MANUAL.pdf`; o tamanho antes e depois é registrado, a data do arquivo mudou e a extração de texto do PDF contém "Meus gastos" e "Adiantar minha parte". Se Chrome e Edge não estiverem disponíveis, a task para e avisa, sem commitar um PDF desatualizado.
- **TASK-853**: `php -l` limpo; o item 4 de `site/src/legal/privacidade.php` traz o parágrafo do plan §3 e **nenhuma outra linha** do arquivo muda (conferido por `git diff --stat`: só inserções, 1 arquivo). Commit exclusivo. `bash site/tools/gerar-datas-legais.sh` datou `privacidade` no dia do commit; `curl /privacidade.php` devolve 200 com o texto. O usuário leu e aprovou o texto antes do merge.
- **TASK-854**: igual à TASK-853 para o item 5 e a frase de retenção, em commit separado do anterior. Se o usuário recusar o texto, a task é removida do PR e o ponto vira item de backlog, sem travar as demais.
- **TASK-855**: o arquivo do item 192 ganha `## Resolução` (data, feature, tasks 849 a 856, PR) e vai para `docs/backlog/concluidos/`; o `docs/backlog/README.md` troca a linha da tabela de itens abertos para a de concluídos; `grep -rn "site-publico-citar-as-features" docs` só aponta para o novo caminho.
- **TASK-856**: `php -l` em todo `.php` alterado; as 4 páginas (`/`, `/recursos.php`, `/manual.php`, `/privacidade.php`) devolvem 200 no `php -S`, que é parado ao fim; `pr-readiness-checker` sem pendência crítica; `implementation.md` registra cada comando e resultado e a origem das afirmações; PR único contra `dev` aberto, sem merge (gate humano).
