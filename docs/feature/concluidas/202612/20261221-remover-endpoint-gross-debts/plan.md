# Plan — Remover o endpoint GET /groups/{id}/expenses/gross-debts

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261221

---

## 1. Remover a rota e o método (specify R1, §2.1)

- **O que muda:** apagar a linha `Route::get('/groups/{groupId}/expenses/gross-debts', ...)` de `backend/routes/api.php` (hoje `:122`) e o método `ExpenseController::grossDebts` com o docblock dele, em `backend/app/Http/Controllers/ExpenseController.php` (do docblock em `:1359` até a chave de fechamento em `:1458`).
- **Sem código órfão, conferido agora:** os colaboradores do método continuam em uso. `ContactPrivacy::pix` segue em `PersonalOverviewService.php:197`; `CycleSummaryService::entries` segue em `ExpenseController` (`:1226`, `:2111`) e no próprio serviço (`:169`); `memberIdsOf`, `GroupCycleSnapshot`, `BillingCycle` e `Carbon` têm outros usos no controller. A task repete esse `grep` depois de apagar e, se aparecer um import ou helper sem uso, remove-o junto (o Pint não pega `use` sem uso).
- **Rota e método saem no mesmo commit.** O `RoutesPointToExistingControllerMethodsTest` fica vermelho se só o método sair.
- **Antes de apagar:** repetir `git grep -n -i "gross-debts\|grossDebts" -- backend/app backend/routes backend/tests frontend/src` e confirmar que só restam os acertos do specify §2.3 e §2.4 e os dois comentários de `ExpenseView.tsx`. Consumidor novo para a task e volta ao usuário.
- **Por que remover e não `410 Gone`:** não há consumidor para avisar, e um `410` manteria rota e código que o item existe para tirar (mesma decisão da rota `/api/dashboard`).

## 2. Teste que trava o `404` (specify R2)

- **Arquivo novo:** `backend/tests/Feature/GrossDebtsRouteRemovedTest.php`, no mesmo desenho do `DashboardRouteRemovedTest`.
- **Casos:**
  1. `GET /api/groups/{id}/expenses/gross-debts` **com token de um membro de um grupo que existe** responde `404`.
  2. O mesmo pedido **sem token** responde `404` (não `401`: a rota não existe, então o `jwt.auth` nem roda).
- **Cuidado que vira regra:** o caso 1 precisa de um grupo real do qual o usuário é membro. Com um id inexistente o `findOrFail` do método antigo também dava `404`, e o teste passaria sem provar nada. Com grupo real, a rota antiga dá `200`, então o RED é de verdade.
- **Ordem (teste primeiro):** escrever o teste, rodar contra o código atual e registrar o RED (`200` com token, `401` sem token), depois remover e registrar o GREEN. A mutação é devolver a rota e o método com `git checkout HEAD --` dos dois arquivos e ver os 2 casos falharem de novo.

## 3. Tratamento dos testes (specify R3, R4, §2.3 e §2.4)

| Arquivo | O que fazer |
|---|---|
| `ExpenseControllerGrossDebtsTest.php` (6) e `ExpenseControllerGrossDebtsContactPrivacyTest.php` (6) | Apagar os dois arquivos com `git rm`. |
| `ExpenseControllerFormerMemberPayloadTest.php` | Apagar os 4 testes `test_gross_debts_*` (`:214`, `:248`, `:263`, `:316`), o helper `grossDebtsAs` (`:63`) e a menção a `gross-debts` no docblock (`:20`, reescrevendo a frase sem ela). Ficam os 7 testes de `show` e `update`. |
| `FormerMemberSecurityReviewTest.php:112` e `PendingInviteeSecurityTest.php:87` | Tirar a linha `.../expenses/gross-debts` da lista de leituras. Ajustar o comentário do `FormerMemberSecurityReviewTest.php:20` que cita `gross-debts` entre os achados. |
| `PurchasePaymentNonRegressionTest.php`, NR-03 (`:296-331`) | Tirar as 2 entradas `gross-debts` do mapa e a palavra do docblock. |
| `PurchasePaymentNonRegressionTest.php`, NR-07 (`:602-640`) | **Não apagar o teste:** reduzir ao que é de `settlements` (a dívida segue cobrada enquanto o devedor não confirma, com quota paga e depois desfeita) e renomear sem `gross_debts`. Sai só o closure `$debts` e as asserções da árvore. |
| `PurchasePaymentNonRegressionTest.php`, `:873-881` | Tirar a asserção de `gross-debts` e manter as de `settlements`, `closing-report` e Painel (NR-05 e NR-08). Renomear sem `gross_debts` e ajustar o docblock. |

- **Privacidade segue coberta, e isso é provado, não suposto:** o que o endpoint tinha de privacidade (contato do credor que saiu, Pix de quem escolheu não compartilhar, `has_pix`) segue testado nas outras rotas: `GroupMemberControllerContactPrivacyTest`, `ExpenseControllerContactPrivacyTest`, `OverviewControllerTest`, `AuthControllerMeShareContactTest`, e as listas de leituras dos dois testes de segurança. Depois da remoção, a task faz **duas mutações** no código que ficou e confere que algum teste existente falha:
  1. Fazer `ContactPrivacy::pix()` devolver sempre a chave, sem checar a escolha: tem de falhar `GroupMemberControllerContactPrivacyTest` ou `OverviewControllerTest`.
  2. Tirar do `PersonalOverviewService` (`:197`) o teste de ser membro, para o contato de quem saiu aparecer: tem de falhar `FormerMemberSecurityReviewTest`.
  Se alguma mutação passar sem teste vermelho, a task para: a cobertura que o endpoint dava não está em outro lugar e o usuário decide.

## 4. Contagem esperada de testes (specify R5)

- Antes de mexer: `phpunit --list-tests` na `dev` limpa dá a contagem base **N** (conta-se com o mesmo comando depois).
- Esperado depois: **N − 12** (os dois arquivos dedicados) **− 4** (`FormerMemberPayloadTest`) **+ 2** (o teste novo) = **N − 14**. Os testes do NR-03, NR-07 e `:873` são editados, não apagados, então não mudam a conta.
- A task confere a contagem real com `--list-tests` e com a suíte cheia, em vez de assumi-la.

## 5. Documentação viva (specify R6, §2.5)

- `docs/sdd/01-specify.md:122`: tirar a rota da lista de pontos onde o Pix some para quem não é a própria pessoa (", em `GET /groups/{groupId}/expenses/gross-debts` (o `pix` do credor vem `null`)") e trocar "(membros, saldos do grupo e Painel)" por "(membros e Painel)", porque "saldos do grupo" era esse endpoint. A task lê o parágrafo inteiro e procura por `saldos do grupo` e `gross` antes de editar, para não deixar menção solta.
- O cabeçalho sobe de versão: a `dev` está em 1.21, e se outra frente já tiver subido para 1.22 antes do merge, a task usa a próxima livre, conferindo o `origin/dev` na hora.
- Os ADRs (`ADR-008`) e as features arquivadas não mudam (ADR-002).

## 6. Backlog (specify R7, §2.6, D2 e D3)

- Na aprovação das tasks: o `Status` dos itens 193, 087 e 111 vira `Promovido para TASK-9xx` (arquivo e README), regra do `/promover-backlog`.
- No fechamento, por item (193, 087, 111): seção "Resolução" (data, feature, tasks, PR), `git mv` para `docs/backlog/concluidos/` e a linha passa do "Índice" para "Itens concluídos" do README. No 087 e no 111 a Resolução diz que o item **perdeu o objeto** com a remoção do endpoint, em vez de dizer que foi corrigido.
- Uma nota de uma linha, com data, no topo de cada um destes três itens abertos: `acoes-de-pagamento-identificam-o-ciclo-por-cycles-ago`, `corpo-do-404-do-find-or-fail-vaza-existencia-do-grupo` e `endurecer-upload-e-download-de-comprovante`: "a rota `gross-debts` foi removida na feature X; vale só para as outras rotas". O `Status` e o texto original ficam.
- O board (`node scripts/sync-backlog-board.mjs`) roda depois do merge em `dev`. A simulação deve listar 3 issues em "a fechar" (193, 087, 111), e o `--apply` só com a aprovação dele.

## 7. Validação e fechamento (specify R4, R5)

- **Backend:** `./vendor/bin/pint --test` limpo; testes novo, `RoutesPointToExistingControllerMethodsTest` e os dos arquivos editados; depois a suíte cheia do backend, em 1 worker, com a contagem de §4.
- **Ambiente de teste:** MySQL isolado na 3307 e `.env.testing`, como nas features anteriores. **`backend/vendor` do worktree tem de ser cópia real, não junção**, porque o autoload do Composer resolve para o checkout principal e o PHPUnit testaria o código errado. Apagar com `cmd /c rmdir /s /q` no fim.
- **Revisão de segurança:** a mudança mexe em rota e em controller de dado financeiro, então o `security-reviewer` roda antes do PR e confirma que só saiu superfície e que nenhuma rota vizinha perdeu `jwt.auth`.
- **`pr-readiness-checker`** e varredura de credenciais nas linhas adicionadas.
- **Validação local dele:** com a stack isolada, abrir o Painel, a tela Despesas, Pagamentos e Participantes de um grupo (nada muda) e conferir que `GET /api/groups/{id}/expenses/gross-debts` responde `404`.
- **Front:** não é tocado; `git diff origin/dev...HEAD` mostra 0 arquivo em `frontend/`, 0 migration.
- **PR único** contra `dev`, registrando o risco aceito (specify D1, com a janela curta do log) e as duas mutações da §3. Depois do merge: arquivar a pasta (ADR-009) e rodar o board.
