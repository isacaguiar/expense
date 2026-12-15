# Specify — Site cita as features de novembro e dezembro

> Feature: fazer o site público (Recursos, Manual, Política de Privacidade e o cartão da home) e o manual do app (`MANUAL.md`, `docs/manual/manual.html`, `MANUAL.pdf`) dizerem o que o app já faz depois das features de novembro e dezembro. É a fase 2 da feature `docs/feature/concluidas/202612/20261214-slogan-e-meus-gastos-no-site/`, promovida do item 192 do backlog (`docs/backlog/concluidos/site-publico-citar-as-features-de-novembro-e-dezembro.md`) por ele em 2026-12-14, com o escopo **inteiro do item, em uma feature só**.

Versão: 1.0 · Criado em: 20261214 · Status: aprovado pelo usuário em 2026-12-14

---

## 1. Problema

O site foi revisado pela última vez na fase 1 (Meus gastos, slogan e a Política de Privacidade para gastos pessoais, v1.17.0). Antes disso, o texto de Recursos e do Manual parava na v1.4 (2026-11-10). As features abaixo já estão em produção e o site não as cita:

| Lacuna | Feature de origem (`docs/feature/concluidas/…`) | O que o site e o manual do site dizem hoje |
|---|---|---|
| Adiantamento de parcela | `202611/20261129-adiantamento-de-parcela` | Nada. O passo 7 do Manual diz só "Quem deve usa o QR Code…" |
| Histórico de comprovantes, motivo da recusa, retirada e complemento com justificativa | `202611/20261114-historico-de-comprovantes-e-justificativa` | Recursos: "Comprovante anexado… acabou o print perdido". Manual passo 7: "o comprovante pode ser anexado" |
| "Quem paga por você" (responsável do devedor) e o responsável que se declara, com o credor aceitando ou recusando | `202611/20261109-responsavel-do-devedor`, `20261110-quem-paga-se-declara-e-credor-recusa` | Nada |
| Ver o comprovante em um modal | `202611/20261120-ver-comprovante-em-modal` | Nada |
| Aviso de ciclo fechado que nomeia quem falta acertar; despesas em aberto primeiro | `202611/20261123-aviso-ciclo-fechado-nomeia-quem-falta-acertar`, `20261123-home-despesas-em-aberto-primeiro` | Manual passo 8 descreve o fechamento sem o aviso |
| Sair do grupo e remover membro | `202610/20261030-saida-e-remocao-de-membro` | Recursos "Grupos e pessoas" só fala de convite e dia de fechamento |
| Chave Pix com tipo e máscara; código Pix corrigido | `202612/20261211-chave-pix-tipada-e-crc` | Manual passo 4: "informe a sua chave Pix" |
| Ocultar Pix e WhatsApp dos membros | `202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros` | Nada, inclusive na Política de Privacidade |
| Categoria sugerida ao lançar a despesa do grupo | `202612/20261211-categoria-sugerida-da-despesa` | Manual passo 5 (lançar despesa) e passo 10 (Meus gastos) não citam |
| Texto antigo do cartão "Relatórios inteligentes" da home | — | "Acompanhe o histórico e tenha relatórios simples e completos." |

Dois pontos de texto legal ficaram pendentes nas features de origem, por serem decisão dele:

- **Pix e WhatsApp:** a Política de Privacidade (`site/src/legal/privacidade.php`, item 4) diz que dados de um grupo são visíveis aos membros e não menciona a opção de ocultar contato.
- **Retenção do histórico de comprovantes:** o item 5 diz que os dados ficam "enquanto sua conta estiver ativa". A feature do histórico decidiu (D11) guardar os arquivos substituídos ou retirados enquanto o grupo e a conta existirem, e deixou o texto da política de fora (`20261114-historico-de-comprovantes-e-justificativa/specify.md:212`).

**O manual do app também está defasado.** `MANUAL.md` e `docs/manual/manual.html` não citam Meus gastos, adiantamento, categoria nem a opção de ocultar contato (conferido por `grep` em 2026-12-14). O `MANUAL.pdf` da raiz é gerado desses dois arquivos.

## 2. Requisitos

Regra de redação que vale para tudo: **nada aspiracional**. Cada frase tem lastro no `specify.md` da feature de origem e, onde o texto promete comportamento, foi conferida no código (verificação do plan).

### 2.1 Recursos (`site/public/recursos.php`)

Texto novo, mesmo padrão dos cartões existentes, sem criar bloco que repita o que já existe:

- **Grupos e pessoas:** cartão "Sair ou remover alguém": quem quer sair sai sozinho; o criador do grupo pode remover um membro. O histórico das despesas continua, e o membro removido por outra pessoa é avisado. Sair por conta própria não avisa ninguém.
- **Cobrar sem constrangimento:** "Comprovante anexado" passa a dizer que o comprovante tem histórico (o substituído ou retirado não se perde), que o credor pode recusar informando o motivo e que o devedor pode retirar. Cartão novo "Quem paga por você": o membro indica quem pode pagar por ele, e quem paga também pode se declarar responsável; o comprovante de quem paga por outra pessoa fica aguardando o aceite do credor.
- **Fechar o mês:** cartão "Adiantar uma parcela": o devedor paga a parte dele numa parcela que o credor já registrou como paga, o credor aceita ou recusa, e a parte aceita desconta do acerto.
- **Seus gastos, só seus:** o cartão "Gastos só seus" ou o texto do bloco cita que a categoria da despesa pode ser sugerida por quem lança e que cada pessoa troca a sua.
- **Pix:** o cartão "Pix com QR Code" cita a chave tipada (CPF, CNPJ, celular, e-mail ou chave aleatória) com máscara e o aviso quando a chave é inválida.

### 2.2 Manual do site (`site/public/manual.php`)

- Passo 4 (chave Pix): os 5 tipos, a máscara e o aviso de chave inválida; e a opção de **mostrar ou ocultar o Pix e o WhatsApp aos membros dos grupos**, com a ressalva honesta do próprio app: com a opção desligada, o app deixa de mostrar a chave e o número, mas qualquer pessoa dos seus grupos ainda consegue gerar um código de pagamento Pix para você, e esse código contém a chave. E-mail e foto continuam visíveis. O padrão é mostrar.
- Passo 5 (lançar despesa): o campo opcional **Categoria (sugerida)**.
- Passo 7 (pagar e comprovar): adiantamento de parcela; o comprovante abre num modal; recusa com motivo; retirar; histórico; quem paga por você e o aceite do credor.
- Passo 8 (fechar o ciclo): o aviso nomeia quem falta acertar; despesas em aberto aparecem primeiro nas listas do ciclo.
- Passo 3 (convidar) ou novo trecho: sair do grupo e remover membro.
- FAQ: perguntas novas só onde a dúvida é comum e a resposta é curta (por exemplo "Posso tirar o meu Pix da vista dos outros?" e "Alguém pode pagar por mim?").

### 2.3 Política de Privacidade (`site/src/legal/privacidade.php`)

Dois acréscimos, cada um em **commit próprio**, só com o texto (regra de `site/src/legal/README.md`):

- **Item 4 (compartilhamento):** o Pix e o WhatsApp são visíveis aos membros dos seus grupos, e você pode desligar isso no perfil; mesma ressalva do código de pagamento (2.2).
- **Item 5 (retenção):** comprovantes de pagamento substituídos ou retirados são guardados em um histórico visível ao credor, ao devedor e a quem os enviou, e ficam enquanto o grupo e a conta existirem. O texto exato é proposto no plan e é **gate humano antes do merge**; se ele preferir não alterar o texto legal nesta feature, a TASK sai e o item volta ao backlog.

### 2.4 Cartão da home (`site/public/index.php`)

O cartão "Relatórios inteligentes" ("Acompanhe o histórico e tenha relatórios simples e completos.") passa a um texto que descreva o que existe, sem a palavra "inteligentes" (que promete mais do que o app faz). A redação é do plan.

### 2.5 Manual do app

- `MANUAL.md` e `docs/manual/manual.html` ganham o que está no Manual do site, no vocabulário e na estrutura deles: Meus gastos, adiantamento, histórico de comprovantes, quem paga por você, sair e remover, categoria sugerida, chave Pix tipada e ocultar contato. Os dois precisam dizer a mesma coisa (`docs/manual/README.md`).
- O `MANUAL.pdf` é regenerado com `docs/manual/gerar-pdf.ps1`. Imagens novas ficam de fora (decisão A2).

### 2.6 Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| CA-01 | Ler Recursos | Cada lacuna da tabela do §1 (exceto o manual do app) aparece em um cartão, sem afirmar algo que o app não faz. |
| CA-02 | Ler o Manual do site | Os passos 3, 4, 5, 7 e 8 citam o que o §2.2 lista, e o passo 4 traz a ressalva do código de pagamento. |
| CA-03 | Ler a Política de Privacidade | Cita a opção de ocultar contato e a retenção do histórico de comprovantes; a data de atualização foi recalculada pelo commit. |
| CA-04 | Abrir a home | O cartão de relatórios não usa "inteligentes" e descreve o que existe. |
| CA-05 | Comparar `MANUAL.md` e `docs/manual/manual.html` | Dizem a mesma coisa sobre os temas do §2.5; `MANUAL.pdf` regenerado reflete isso. |
| CA-06 | 375px | Nenhuma página alterada gera rolagem horizontal. |
| CA-07 | Revisão de afirmações | Cada frase nova tem origem rastreada no `specify.md` da feature correspondente e foi conferida no código. |

## 3. Fora de escopo desta feature

- Mudar o app, a API ou qualquer comportamento; só texto e o PDF do manual.
- Capturas de tela novas no manual do app e no site (decisão A2).
- Página nova do site, reorganização da home, SEO e conteúdo orgânico (itens 153 e 062 do backlog).
- Citar o app de celular (não publicado), metas, orçamento ou exportação.
- Termos de Uso: só entram se o plan achar cláusula que as features contradigam; nesse caso vira item de backlog.
- WhatsApp no aviso de adiantamento (item 168 do backlog) e a trava do gerador de Pix (item 182): o site descreve o que existe hoje.

## 4. Decisões

Decididas por ele em 2026-12-14, ao promover:

| # | Decisão | Escolha |
|---|---|---|
| D1 | Escopo | O item 192 inteiro, em uma feature (incluindo o manual do app) |
| D2 | Pasta | `docs/feature/20261214-site-cita-features-nov-dez/` |

Abertas, a resolver no plan com recomendação:

| # | Pergunta | Recomendação | Por quê |
|---|---|---|---|
| A1 | Alterar o item 5 da Política de Privacidade (retenção do histórico) nesta feature? | Sim, em commit próprio, com o texto proposto no plan | A feature do histórico já guarda os arquivos e o texto legal está desatualizado em relação a isso; é pedido dele aprovar o texto |
| A2 | Imagens novas no manual do app e no site? | Não | Exige dados de teste versionados e capturas por tela; o texto resolve a defasagem |
| A3 | Regenerar o `MANUAL.pdf` nesta feature? | Sim, pelo `gerar-pdf.ps1` | O README do manual exige que os três artefatos digam a mesma coisa |
| A4 | Ordem dos blocos em Recursos | Manter a ordem atual e acrescentar cartões nos blocos existentes | Não cria bloco que dilua a mensagem; o bloco "Seus gastos, só seus" já ficou no meio |
