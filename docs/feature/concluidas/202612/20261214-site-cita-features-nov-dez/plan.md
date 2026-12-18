# Plan — Site cita as features de novembro e dezembro

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261214 · Status: aprovado pelo usuário em 2026-12-14

---

## 0. Fatos que moldam o plan

- É só texto. As convenções do site (PHP puro, sem build, `e()` em todo texto dinâmico, sem `style`/`script` inline) não mudam; `recursos.php`, `manual.php` e `index.php` seguem o padrão de arrays que a fase 1 usou. Não há suíte de testes do site: a verificação é `php -l`, `php -S` + `curl` e conferência visual, como na fase 1.
- Ícones disponíveis em `helpers.php` (a task só usa estes): `users list pie-chart home credit-card bar-chart settings bell chevron-down shield dollar arrow-right play check-circle layers calculator user-plus file-plus smartphone building wifi shopping-cart mail message-circle book-open`.
- Rótulos reais do app (conferidos em `frontend/src` em 2026-12-14): **Sair do grupo**, **Remover**, **Retirar comprovante**, **Recusar**, **Aceitar**, **Ver comprovante**, **Adiantar minha parte**, **Eu pago por…**, **Quem paga por mim**, **Motivo (opcional)**, **Categoria (sugerida)**, **Histórico de comprovantes**, **Mostrar meu Pix e WhatsApp aos membros dos meus grupos**.
- **Sair do grupo tem bloqueio** (`MemberExitBlockers`): não sai quem é credor de despesa com parcela não paga de outra pessoa, nem quem participa de despesa fixa ainda ativa. Só o próprio usuário ou o criador do grupo podem chamar a saída (`GroupMemberController::destroy`, 403 caso contrário). O texto do site precisa dizer isso, ou promete mais do que o app faz.
- A feature `20261214-painel-unificado-meus-grupos` (ainda não versionada, de outra frente) pode mudar nomes de telas. Esta feature **não** descreve o que ela vai entregar.
- Os mesmos 3 conteúdos moram em 3 artefatos: site (`recursos.php`, `manual.php`), manual do app (`MANUAL.md` e `docs/manual/manual.html`, que precisam dizer a mesma coisa) e o `MANUAL.pdf` gerado do HTML.

## 1. Recursos e cartão da home (specify §2.1 e §2.4)

Mantém a ordem atual dos blocos (A4) e acrescenta cartões. Em cada cartão, `text` é o texto final proposto; a task só o ajusta se a conferência do §6 apontar uma imprecisão.

**`recursos.php`, bloco "Grupos e pessoas"** (depois de "Dia de fechamento por grupo"):
- ícone `users`, **Sair ou remover alguém**: `Você pode sair de um grupo, e quem criou o grupo pode remover um membro. As despesas já lançadas continuam no histórico. Não dá para sair enquanto você for o credor de uma parcela em aberto ou participar de uma despesa fixa ativa. Quem é removido por outra pessoa recebe um aviso.`

**Bloco "Fechar o mês e acertar as contas"**:
- cartão existente "Fechamento de ciclo": acrescenta ao final `O aviso de ciclo fechado diz quem ainda falta acertar e a quem, e as despesas em aberto aparecem primeiro nas listas.`
- ícone `calculator`, **Adiantar uma parcela**: `Quem deve pode pagar a sua parte de uma parcela que o credor já registrou como paga, antes de o ciclo fechar. O credor aceita ou recusa, e a parte aceita desconta do acerto.`

**Bloco "Cobrar sem constrangimento"**:
- cartão "Pix com QR Code": `Cadastre a sua chave (CPF, CNPJ, celular, e-mail ou chave aleatória), com máscara e aviso quando ela é inválida. O sistema gera o QR Code e o copia-e-cola com o valor certo. O pagamento acontece direto entre as pessoas, pelos bancos delas.`
- cartão "Comprovante anexado" passa a **Comprovante com histórico**: `Quem paga anexa o comprovante, e ele fica guardado junto da despesa e abre num modal, sem sair da tela. Se for substituído ou retirado, vai para um histórico e não se perde. O credor pode recusar informando o motivo.`
- ícone `users`, **Quem paga por você**: `Indique quem pode pagar por você, ou declare-se responsável por outra pessoa; quem foi indicado é avisado e pode remover o vínculo. O comprovante de quem paga por outra pessoa fica aguardando o aceite do credor.`
- ícone `shield`, **Contato sob o seu controle**: `Você escolhe se o seu Pix e o seu WhatsApp aparecem para os membros dos seus grupos. Com a opção desligada, quem divide um grupo com você ainda consegue gerar um código de pagamento para você, e esse código contém a sua chave.`

**Bloco "Seus gastos, só seus"** (fase 1): o cartão "As suas cotas entram sozinhas" ganha `Quem lança a despesa do grupo pode sugerir a categoria; você vê a sugestão aqui e troca só a sua.`

**`index.php`, cartão "Relatórios inteligentes"** → título **Histórico e relatórios**, texto `Consulte os ciclos anteriores mês a mês, com o que foi gasto e como ficou o acerto.` (a mesma redação de Recursos; sem "inteligentes").

**`pageDescription` de `recursos.php`**: acrescenta `adiantamento de parcela` à lista. O texto de `precos.php` e do plano Gratuito não muda.

## 2. Manual do site (specify §2.2)

Em `site/public/manual.php`, mantendo a numeração e as âncoras existentes:

- **Passo 3 (convidar)**: parágrafo novo `Para sair de um grupo, use Sair do grupo em Participantes. Quem criou o grupo também pode Remover um membro. A saída é bloqueada enquanto a pessoa for credora de uma parcela em aberto ou participar de uma despesa fixa ativa; o histórico das despesas continua.`
- **Passo 4 (chave Pix)**: tipos (CPF, CNPJ, celular, e-mail, chave aleatória), máscara e o aviso de chave inválida; parágrafo sobre `Mostrar meu Pix e WhatsApp aos membros dos meus grupos` (padrão ligado; e-mail e foto não entram) **com a ressalva do código de pagamento**, nas palavras do próprio app.
- **Passo 5 (lançar despesa)**: `O campo Categoria (sugerida) é opcional: cada participante vê a sugestão no Meus gastos e pode trocar a sua.`
- **Passo 7 (pagar e comprovar)**: parágrafos novos sobre (a) **Adiantar minha parte** numa parcela já paga pelo credor, aceito ou recusado por ele; (b) o comprovante abrir em modal; (c) **Recusar** com **Motivo (opcional)** e **Retirar comprovante**, que mandam o comprovante ao **Histórico de comprovantes**; (d) **Quem paga por mim** e **Eu pago por…**: o comprovante de quem paga por outra pessoa fica aguardando o aceite do credor.
- **Passo 8 (fechar o ciclo)**: aviso que nomeia quem falta acertar; despesas em aberto primeiro.
- **FAQ**: duas perguntas novas: `Posso tirar o meu Pix da vista dos outros?` (a resposta traz a ressalva) e `Alguém pode pagar por mim?`.

## 3. Política de Privacidade (specify §2.3)

Em `site/src/legal/privacidade.php`, **dois commits, um por mudança, cada um só com o texto** (regra de `site/src/legal/README.md`; o commit redata o documento no deploy):

- **Item 4**, parágrafo novo depois do primeiro: `O seu Pix e o seu WhatsApp são visíveis aos membros dos grupos em que você está. No seu perfil, você pode desligar essa exibição; o e-mail e a foto não fazem parte dessa opção. Mesmo com a opção desligada, quem divide um grupo com você consegue gerar um código de pagamento Pix para você, e esse código contém a sua chave.`
- **Item 5**, frase nova ao fim do parágrafo: `Comprovantes de pagamento substituídos ou retirados de um acerto não são apagados: ficam em um histórico visível ao credor, ao devedor e a quem os enviou, enquanto o grupo e a sua conta existirem.`

Gate humano antes do merge para os dois. Se ele recusar o do item 5 (A1), a task sai e o ponto volta ao backlog, sem travar o resto.

## 4. Manual do app (specify §2.5)

`MANUAL.md` e `docs/manual/manual.html` mudam **juntos, na mesma task**, no vocabulário e na estrutura que já têm:

- **Telas principais**: seção nova **Meus gastos** depois de Relatórios (total do mês, categorias, por dia e por categoria, lançamentos À Vista, Parcelada e Fixa, cotas dos grupos, tudo privado). A seção **Pagamentos** ganha adiantamento, modal, recusa com motivo, retirar, histórico, quem paga por mim. **Nova despesa** ganha Categoria (sugerida).
- **Configurações → Minha Conta**: chave Pix tipada e a opção de ocultar Pix e WhatsApp, com a ressalva.
- **Passo a passo**: os itens 2, 3 e 6 absorvem sair do grupo, a opção de contato e o adiantamento; um item novo aponta para o Meus gastos.
- Sem imagens novas (A2). As 7 capturas existentes ficam; nenhuma é referida como se mostrasse a tela nova.
- **Regenerar o PDF**: `powershell -ExecutionPolicy Bypass -File docs\manual\gerar-pdf.ps1`, gravando `MANUAL.pdf` na raiz; a task confere que o arquivo mudou e tem o texto novo (extração de texto do PDF), e registra o tamanho antes e depois.

## 5. Fechamento do item 192

No PR da feature (não no arquivamento): seção `## Resolução` no arquivo do item, movimento para `docs/backlog/concluidos/` e a linha trocada de tabela no `docs/backlog/README.md`, como o `/promover-backlog` manda. Status do item vira `Promovido para TASK-…` na aprovação do `tasks.md`.

## 6. Conferência das afirmações (specify CA-07)

Cada task de texto confere, antes de escrever, o que promete. Registra no `implementation.md` a origem de cada afirmação.

| Afirmação | Origem no SDD | Conferência no código |
|---|---|---|
| Sair e remover; bloqueio por credor de parcela em aberto e por fixa ativa; aviso só ao removido por outra pessoa | `202610/20261030-saida-e-remocao-de-membro` R8, D3-B | `GroupMemberController::destroy`, `MemberExitBlockers` (lidos), `group_member_removed` em `Notifier` |
| Adiantamento: parcela paga, antes do fechamento, credor aceita ou recusa, desconta do acerto | `202611/20261129-adiantamento-de-parcela` R1 a R9 | rótulo **Adiantar minha parte** (`frontend/src`), serviço de adiantamento no backend |
| Histórico, retirar, motivo da recusa, quem vê | `202611/20261114-historico-de-comprovantes-e-justificativa` R1 a R7 | rotas e rótulos de `frontend/src` (Histórico de comprovantes, Motivo (opcional), Retirar comprovante) |
| Quem paga por você, aceite do credor | `202611/20261109-responsavel-do-devedor`, `20261110-quem-paga-se-declara-e-credor-recusa` R1 a R8 | rótulos **Eu pago por…** e **Quem paga por mim** |
| Modal do comprovante | `202611/20261120-ver-comprovante-em-modal` | rótulo **Ver comprovante** abre diálogo (componente de modal) |
| Aviso de ciclo e ordem das listas | `202611/20261123-*` | texto do aviso em `frontend/src`; ordenação das listas |
| Chave Pix: 5 tipos, máscara, aviso | `202612/20261211-chave-pix-tipada-e-crc` §2.2 | `Profile.tsx`, validação no backend |
| Ocultar Pix e WhatsApp e a ressalva | `202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros` R2, R6, decisão C | `Profile.tsx:412-416` (rótulo e texto de ajuda) |
| Categoria sugerida | `202612/20261211-categoria-sugerida-da-despesa` §2.1 e §2.3 | rótulo **Categoria (sugerida)** em `ExpenseForm.tsx` e `ExpenseView.tsx` |

Onde a conferência discordar do SDD, vale o código, e a divergência vai para o `implementation.md` e, se for do SDD, para o backlog.

## 7. Verificação

- Site: `php -l` nos arquivos alterados; `php -S 127.0.0.1:8090 -t site/public` (ou `site-static` na 4173) e `curl` de `/`, `/recursos.php`, `/manual.php`, `/privacidade.php` com 200 e o texto novo; 375px e 1280px sem rolagem horizontal. Parar o servidor ao fim.
- Manual do app: `MANUAL.md` e `manual.html` conferidos lado a lado (mesmos tópicos), PDF regenerado e texto extraído com o conteúdo novo.
- `bash site/tools/gerar-datas-legais.sh`: `privacidade` datada no dia do commit mais recente do texto.
- Sem código de frontend ou backend alterado: não há `vitest` nem `phpunit` a rodar. `pr-readiness-checker` antes do PR.

## 8. Ordem de execução

Sem dependência técnica entre as peças; a ordem vai do que mais aparece ao que carrega gate:

1. Recursos e cartão da home.
2. Manual do site.
3. Manual do app (`MANUAL.md` e `manual.html`).
4. Regenerar o `MANUAL.pdf` (depois da 3).
5. Política de Privacidade, item 4.
6. Política de Privacidade, item 5 (commit separado do anterior).
7. Fechar o item 192 no backlog.
8. Fechamento: verificação, `pr-readiness-checker` e PR único contra `dev`.
