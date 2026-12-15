# Implementation — Site cita as features de novembro e dezembro

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261214

---

## 1. Desvios do fluxo padrão (se houver)

- Execução no modo nativo, uma task por commit na branch `feature/20261214-site-cita-features-nov-dez`; só texto e o PDF do manual, sem `vitest` nem `phpunit`.
- As duas tasks da Política de Privacidade (853 e 854) vão em commits separados e exclusivos do arquivo legal.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-849 | Concluída | 20261214 | Claude | `php -l` em `recursos.php` e `index.php`: sem erro; `grep -ri inteligentes site`: vazio. Conferência no código: bloqueios de saída em `MemberExitBlockers` (credor com parcela em aberto, fixa ativa) e quem pode chamar em `GroupMemberController::destroy` (self ou criador, 403); aviso ao removido em `Notifier` (`group_member_removed`); avisos de vínculo em `Notifier::paymentResponsibleAssigned` (ao indicado) e `paymentResponsibleSelfDeclared` (ao devedor, que remove em "Quem paga por mim"); `ProofViewerDialog` (modal); alerta "Sua chave Pix não está em um formato válido" em `Profile.tsx:352`; texto da opção de contato em `Profile.tsx:412-416`; "O ciclo fechou e ainda falta acertar" no aviso | Correção de redação: a 1ª frase de "Quem paga por você" dizia que só quem foi indicado é avisado; o código avisa os dois lados, e o texto foi ajustado |
| TASK-850 | Concluída | 20261214 | Claude | `php -l` em `manual.php` e `recursos.php`: sem erro. Conferência: `SettlementConfirmationService::refuse` só atua em `awaiting_acceptance` (comprovante enviado por quem paga por outra pessoa), então o texto restringe Aceitar/Recusar a esse caso (e o cartão de Recursos, que dizia só "o credor pode recusar", foi corrigido); `SettlementDecisionController::destroy` (retirar) idem; rótulos **Eu pago por…** e **Quem paga por mim** em `GroupMembersForm.tsx`/`PaysForDialog.tsx`; **Adiantar minha parte** em `Payments.tsx`; o histórico aparece na tela como **Histórico (n)** (`SettlementProofHistory.tsx:53`), não "Histórico de comprovantes" | O plan citava o rótulo "Histórico de comprovantes"; no código é "Histórico (n)", e o manual usa "Histórico" |
| TASK-851 | Concluída | 20261214 | Claude | `MANUAL.md` +44 linhas e `docs/manual/manual.html` +15 linhas. Tópicos lado a lado (contagem por `grep` em cada arquivo): Meus gastos 4/4, Categoria (sugerida) 1/1, Sair do grupo 1/1, Quem paga por mim 1/1, Eu pago por 1/1, Mostrar meu Pix 1/1, Retirar comprovante 1/1, Ver comprovante 1/1, chave aleatória 1/1, Adiantar minha parte 1/1 (no `.md` está quebrada em duas linhas, conferido com `tr`); imagens: o HTML segue referindo as mesmas 7 capturas, e nenhuma foi adicionada | Seções novas **Meus gastos** e **Participantes** nos dois arquivos; o Passo a passo ganhou o item 8 e o item 2 absorveu o Pix tipado e a opção de contato; sem captura nova (A2) |
| TASK-852 | Concluída | 20261214 | Claude | `powershell -ExecutionPolicy Bypass -File docs\manual\gerar-pdf.ps1`: "PDF gerado: …\MANUAL.pdf (701098 bytes)"; antes 682285 bytes, 7 páginas; depois 701098 bytes, 8 páginas (`pdfinfo`). `pdftotext -layout` do PDF novo contém "Meus gastos", "Adiantar minha parte", "Categoria (sugerida)", "Sair do grupo", "Mostrar meu Pix e WhatsApp", "Retirar comprovante" e "chave aleatória" | O Chrome headless imprime erros de registro de extensões do Windows na saída; não afetam o PDF, que foi gravado |
| TASK-853 | Concluída, aguardando aprovação do texto | 20261214 | Claude | `php -l site/src/legal/privacidade.php`: sem erro; `git diff --stat`: 1 arquivo, 6 inserções, nenhuma remoção; commit `97df6b17ef` toca só esse arquivo | Parágrafo novo no item 4 (Pix e WhatsApp visíveis aos membros, opção no perfil, ressalva do código de pagamento). Gate humano: o usuário lê e aprova o texto antes do merge |
| TASK-854 | Concluída, aguardando aprovação do texto | 20261214 | Claude | `php -l`: sem erro; `git diff --stat`: 1 arquivo, 5 inserções, nenhuma remoção; commit `a94e15e5e0` toca só esse arquivo; `bash site/tools/gerar-datas-legais.sh`: `privacidade -> 2026-12-14`, `termos -> 2026-08-24` | Parágrafo novo no item 5 (retenção do histórico de comprovantes, enquanto o grupo e a conta existirem). Mesmo gate humano; se ele recusar, esta task sai do PR |
| TASK-855 | Concluída | 20261214 | Claude | `git mv` do item 192 para `docs/backlog/concluidos/`; seção `## Resolução` acrescentada; `docs/backlog/README.md`: linha 192 removida da tabela de abertos e incluída no topo da de concluídos; `grep -rn "backlog/site-publico-citar" docs` fora de `concluidos/`: vazio (a referência do `specify.md` foi atualizada) | O link do PR na `## Resolução` é preenchido na TASK-856, quando o PR existir |
