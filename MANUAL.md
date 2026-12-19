# Manual do Usuário — Controle de Despesas Compartilhadas

## O que é

Aplicativo web para um grupo de pessoas (família, república, amigos) registrar
despesas em comum e dividir os valores. Em vez de cada um pagar cada um, **o app
calcula automaticamente o menor número de transferências que acerta todas as
contas do ciclo** — ninguém faz um Pix que poderia ser evitado. Você acompanha,
mês a mês, quem deve quanto a quem, e paga/cobra por Pix dentro do próprio app.

## Como a conta é calculada

- Cada despesa é dividida **igualmente** entre os participantes que você marcar
  (não precisam ser todos do grupo). Ex.: R$ 120 entre 3 pessoas = R$ 40 cada.
- Ao longo do ciclo, o app soma tudo e calcula o **saldo líquido** de cada
  pessoa: quanto ela tem *a receber* ou *a pagar*.
- A partir dos saldos, ele monta a **liquidação mínima**: o menor conjunto de
  transferências que zera todos os saldos de uma vez.
- **Exemplo:** o Isac pagou R$ 90 de uma conta dividida entre 3. Em vez de dois
  acertos separados, o app mostra apenas: *ngaguiar → Isac R$ 30* e
  *mateus.davi.10 → Isac R$ 30*. Dois Pix, não seis.

![Tela de pagamentos com a lista "Valores a pagar"](docs/manual/images/07-pagamentos.jpg)
*Cada linha de "Valores a pagar" é uma transferência única já calculada pelo app:
"Fulano deve pagar R$ X a Beltrano".*

## Telas principais

### Login
![Tela de login](docs/manual/images/01-login.jpg)
Informe e-mail e senha e clique em **Entrar**. Novos usuários entram por convite:
quando alguém convida você para um grupo, você recebe um e-mail com um link para
criar a senha e ativar a conta. Depois de entrar, aceite o convite em **Meus
Grupos**.

### Meus Grupos
![Lista de grupos do usuário](docs/manual/images/02-meus-grupos.jpg)
Ponto de partida. Lista os grupos de que você participa, com o responsável e os
integrantes. **Novo Grupo** cria um grupo (informe nome, descrição e, se quiser,
um "dia de fechamento"). Clique no nome do grupo para abrir as Despesas dele.
Quando alguém convida você para um grupo, o convite aparece no alto da página, em
**Convites recebidos** (e no sino de notificações): **Aceitar** leva você ao grupo e
**Recusar** descarta o convite, sem avisar ninguém. O convite vale 7 dias, e
enquanto você não aceita, você não vê nada do grupo além do nome.

### Despesas
![Lista de despesas do ciclo](docs/manual/images/05-despesas.jpg)
É a tela do grupo: totais, filtros e ações numa página só. Use as setas **‹ ›**
para trocar de período. No alto ficam o selo do ciclo (*Ciclo em andamento*,
*Fechado (revisável)* ou *Ciclo fechado*) e os cartões **Total de despesas**,
**Pago** e **A pagar**, que valem para o ciclo inteiro e não mudam quando você
busca ou filtra a lista. O botão **Ocultar totais** esconde os cartões (o
selo fica) e **Mostrar totais** os traz de volta; o navegador lembra a sua
escolha. À direita, o painel com duas abas — **Saldo** (líquido de cada pessoa) e
**À pagar** (a liquidação mínima). O selo *Prévia* indica que os números ainda
mudam até o ciclo fechar.

Todas as despesas do ciclo, com **Tipo**, **Valor**, **Credor** (quem pagou) e
**Status** (Paga / Pendente). Dá para buscar, filtrar por **Fixas/Variáveis**,
editar, excluir e **marcar como paga**. Ao clicar em **marcar como paga** (o ✓ da
linha), abre um popup: anexe uma **foto do comprovante**, escreva uma **descrição**
do pagamento (por exemplo "pago em dinheiro" ou "Pix agendado", até 500
caracteres) ou os dois. É preciso informar pelo menos um deles para confirmar.
A descrição aparece nos **detalhes** da despesa.

Depois de paga, o credor ainda pode corrigir o comprovante sem desfazer o
pagamento: o ícone do **clipe** (**Editar comprovante**, ao lado de **Desfazer
pagamento**) abre o mesmo popup, já com a foto e a descrição atuais. Dá para
**trocar a foto**, **remover a foto** ou **ajustar a descrição**, e também anexar
a primeira foto a uma despesa que foi paga sem comprovante. A despesa continua
paga, com a mesma data; só é preciso que sobre a foto ou a descrição. Quando o
ciclo está totalmente quitado (todas as despesas pagas e todos os acertos
confirmados), ele vira histórico: o ícone deixa de aparecer e, para corrigir, é
preciso **desfazer o pagamento** e marcá-lo como pago de novo.

Cadastrou uma compra parcelada já paga e errou? Enquanto nenhuma parcela paga
estiver em um ciclo já encerrado, o credor vê, ao lado de **Desfazer
pagamento**, a ação **Desfazer pagamento da compra**: ela pede confirmação,
volta todas as parcelas para pendente e remove o comprovante e a descrição do
pagamento. Depois que o ciclo da compra encerra, isso não é mais possível.

**Fechar mês** congela os números do período.

### Nova despesa
![Formulário de cadastro de despesa](docs/manual/images/06-nova-despesa.jpg)
Preencha **Descrição**, **Valor**, **Tipo** (À Vista, Parcelada ou Fixa), a
**Data** e o **Pagador** (quem pagou de fato). Em **"Quem participa desta
despesa?"** marque só as pessoas que entram nessa divisão — o valor é rateado
igualmente entre elas.

Se a despesa **já foi paga**, use a seção **Pagamento (opcional)**, no fim do
formulário: anexe a **foto do comprovante** (até 5 MB), escreva a **descrição do
pagamento** — que não é a descrição da despesa, até 500 caracteres — ou use os
dois. Com qualquer um dos dois, a despesa já nasce paga, no mesmo **Salvar**;
sem nenhum, ela é cadastrada pendente, como antes. Antes de salvar, a tela diz o
que será marcado como pago: em **À Vista**, a própria despesa; em **Parcelada**,
todas as parcelas de uma vez, como numa compra no cartão em que o pagamento é um
só (e o valor não poderá ser alterado depois); em **Fixa**, apenas a ocorrência
inicial, e as próximas continuam pendentes.

O pagamento é do **Pagador**. Se você cadastra no lugar de outra pessoa, o
pagamento é registrado em nome dela e ela recebe um aviso. Não é possível
registrar o pagamento de um mês que ainda não começou. Depois do **fechamento do
ciclo**, o pagamento da compra não poderá mais ser alterado.

O campo opcional **Categoria (sugerida)** diz a categoria da despesa. Cada
participante vê a sugestão no **Meus gastos** e pode trocar a categoria só para si.

### Pagamentos
![Tela de pagamentos](docs/manual/images/07-pagamentos.jpg)
Onde as contas são acertadas. Em **Despesas do ciclo**, o credor confirma o
pagamento no mesmo popup da tela Despesas: foto do comprovante, descrição ou os
dois. Depois de paga, o cartão da despesa ganha o botão **Editar comprovante**,
que faz o mesmo que o ícone da tela Despesas (trocar, remover ou anexar a foto e
ajustar a descrição sem desfazer o pagamento) e também deixa de aparecer quando o
ciclo está totalmente quitado. Em **Valores a pagar**, quem deve usa **Pagar com
Pix** (abre o QR Code / copia-e-cola do credor) e **Enviar comprovante** para
registrar o pagamento; aqui a **foto é obrigatória** e a **descrição é opcional**.
Reenviar o comprovante substitui a foto e a descrição anteriores.

Também em **Pagamentos**, **Ver comprovante** abre a imagem num modal, sem sair da
tela. Se o credor já registrou uma parcela como paga, quem deve usa **Adiantar
minha parte** para pagar a sua parte antes de o ciclo fechar: o credor aceita ou
recusa, a parte aceita desconta do acerto, e depois de aceita não pode ser
desfeita. No acerto do ciclo fechado, o comprovante enviado por quem paga por
outra pessoa fica **aguardando o aceite** do credor, que pode **Aceitar** ou
**Recusar** (com **Motivo (opcional)**); recusado, o acerto volta a "a pagar", e
quem enviou reenvia ou usa **Retirar comprovante**. O comprovante substituído ou
retirado não se perde: vai para o **Histórico** do acerto, visível ao credor, ao
devedor e a quem o enviou. Quem paga pelo devedor também pode acrescentar uma
justificativa com foto ao comprovante do próprio devedor, sem mudar o estado do
acerto. O aviso de ciclo fechado diz quem ainda falta acertar e a quem, e as
despesas em aberto aparecem primeiro nas listas.

### Relatórios
![Histórico de ciclos fechados](docs/manual/images/08-relatorios.jpg)
Histórico dos ciclos já fechados. Clique em um deles para rever os totais, as
despesas e os saldos daquele período — agora com valores **definitivos**.

### Meus gastos
Visão **privada** do seu mês, no menu **Meus gastos**, que funciona mesmo sem
grupo. Mostra o total do mês, quanto foi para cada categoria (Alimentação,
Moradia, Transporte, Saúde, Lazer, Outros e "Categoria não informada") e a lista
dos gastos, **por dia** ou **por categoria**. As cotas que você tem nas despesas
dos grupos entram sozinhas; para um gasto só seu, use **Adicionar despesa** e
escolha o tipo (**À Vista**, **Parcelada** ou **Fixa**). Só você vê os seus
lançamentos e as suas categorias.

### Participantes
Em **Participantes**, **Sair do grupo** tira você do grupo, e quem criou o grupo
pode **Remover** um membro (que recebe um aviso). A saída fica bloqueada enquanto
a pessoa for credora de uma parcela em aberto ou participar de uma despesa fixa
ativa; as despesas já lançadas continuam no histórico. **Quem paga por mim**
permite escolher quem pode enviar o comprovante do seu acerto, e **Eu pago por…**
permite que você se declare responsável por outra pessoa, sem o aceite dela; o
devedor é avisado e pode remover o vínculo.

### Desativar ou excluir a sua conta
No fim do **Perfil**, depois de "Privacidade", há dois blocos. Os dois pedem a sua
senha (ou o e-mail da conta, se ela foi criada pelo Google e não tem senha).
**Desativar minha conta** é uma pausa: você não consegue entrar e não recebe e-mail
nem WhatsApp, mas continua nos grupos. Para voltar, use **Esqueci minha senha** na
tela de entrada ou entre com o Google. Enquanto estiver desativada, as parcelas que
você recebe não são confirmadas por ninguém. **Excluir minha conta** é imediato e
**não pode ser desfeito**: seus dados pessoais e o seu **Meus gastos** são apagados
de vez, e você passa a aparecer nos grupos como "Conta excluída #número". O
adiantamento de parcela que você enviou continua com os outros envolvidos. A
exclusão fica bloqueada enquanto você tiver despesa fixa ativa ou parcelas a
receber em aberto; o app mostra quais são, com o link para cada uma.

## Ciclo e tipos de despesa

Um **ciclo** é o período das despesas — o mês calendário ou, se o grupo tiver um
**dia de fechamento**, o intervalo entre um fechamento e o próximo (como a fatura
de um cartão). Quanto ao tipo: **Fixa** repete automaticamente em todo ciclo até
você removê-la (aluguel, internet…); **À Vista** é um lançamento único; e
**Parcelada** divide o valor em N meses. Ao usar **Fechar mês**, os números
daquele ciclo ficam congelados e passam a aparecer em Relatórios.

## Passo a passo

1. **Ative sua conta** pelo link do convite, faça login e aceite o convite em
   **Meus Grupos**.
2. Em **Configurações → Minha Conta**, cadastre sua **chave Pix** (para receber):
   escolha o tipo (CPF, CNPJ, celular, e-mail ou chave aleatória), e a tela aplica
   a máscara e avisa se o formato é inválido. A opção **Mostrar meu Pix e WhatsApp
   aos membros dos meus grupos** vem ligada; desligada, o app deixa de mostrar os
   dois aos membros (o e-mail e a foto continuam visíveis), mas qualquer pessoa dos
   seus grupos ainda consegue gerar um código de pagamento Pix para você, e esse
   código contém a sua chave.
3. **Crie o grupo** e, em **Participantes**, convide as pessoas por e-mail. Cada
   pessoa só entra depois de **aceitar o convite** (vale 7 dias); os convites ainda
   sem resposta ficam em **Convites pendentes**, onde quem convidou, ou quem criou o
   grupo, pode **Cancelar**.
4. Em **Despesas**, lance os gastos do mês:
   - contas recorrentes → tipo **Fixa** (uma vez só);
   - compras do dia a dia → **À Vista** ou **Parcelada**.
5. Acompanhe em **Despesas** o saldo de cada um e quem paga a quem.
6. Em **Pagamentos**, o devedor paga por **Pix** e envia o comprovante; o credor
   **confirma** o recebimento.
7. No fim do período, use **Fechar mês** e consulte depois em **Relatórios**.
8. Para acompanhar o que você gasta, abra **Meus gastos**: o total do mês, por
   categoria, mesmo que você não tenha grupo.
