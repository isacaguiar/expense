<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

$pageTitle = 'Manual de uso — ' . $config['brand_name'];
$pageDescription = 'Guia passo a passo: criar conta, montar o grupo, lançar despesas, '
    . 'entender a divisão, cobrar via Pix e fechar o ciclo.';
$pagePath = '/manual.php';

// O índice e as seções vêm da mesma lista, para não saírem de sincronia.
$steps = [
    'criar-conta' => 'Criar a sua conta',
    'criar-grupo' => 'Criar o grupo',
    'convidar' => 'Convidar as pessoas',
    'chave-pix' => 'Cadastrar a sua chave Pix',
    'lancar-despesa' => 'Lançar uma despesa',
    'entender-divisao' => 'Entender a divisão',
    'pagar' => 'Pagar e comprovar',
    'fechar-ciclo' => 'Fechar o ciclo',
    'historico' => 'Consultar o histórico',
    'acompanhar-gastos' => 'Acompanhar os seus gastos',
];

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main class="page">
  <header class="doc-header">
    <h1>Manual de uso</h1>
    <p class="page-lede">
      Do cadastro ao primeiro acerto de contas. Se você só quer começar, os três primeiros
      passos bastam.
    </p>
  </header>

  <nav class="toc" aria-label="Índice do manual">
    <h2>Neste manual</h2>
    <ol>
      <?php foreach ($steps as $anchor => $label) : ?>
        <li><a href="#<?= e($anchor) ?>"><?= e($label) ?></a></li>
      <?php endforeach; ?>
    </ol>
  </nav>

  <?php /* Atalhos e suporte ficam em aside/nav, não em section: o CSS trata o primeiro <section> como o da abertura. */ ?>
  <div class="doc-extras">
    <nav class="shortcuts" aria-labelledby="shortcuts-title">
      <h2 id="shortcuts-title">Atalhos</h2>
      <ul class="chips">
        <li><a href="#rateio-parcial">Rateio parcial</a></li>
        <li><a href="#parcelas">Parcelas</a></li>
        <li><a href="#saldos">Saldos</a></li>
        <li><a href="#acompanhar-gastos">Meus gastos</a></li>
      </ul>
    </nav>
    <aside class="support-box" aria-labelledby="support-title">
      <h2 id="support-title">Não achou o que procurava?</h2>
      <ul class="chips">
        <li><a href="/contato.php">Contato</a></li>
        <li><a href="/sugestoes.php">Sugestões</a></li>
      </ul>
      <p class="support-note">Contato: dúvidas, problemas com a sua conta e privacidade. Sugestões: ideias e melhorias para o produto.</p>
    </aside>
  </div>

  <section id="criar-conta">
    <h2>1. Criar a sua conta</h2>
    <p>
      O cadastro tem duas etapas. Na primeira você informa nome, e-mail, telefone (opcional)
      e senha. Na segunda, digita o código de 6 dígitos que chega por e-mail.
    </p>
    <p>
      O código vale <strong>15 minutos</strong>. Se ele expirar ou não chegar, peça um novo na
      própria tela — há um intervalo de 60 segundos entre pedidos. Sua conta só passa a
      existir depois que o código é confirmado, e você já entra logado.
    </p>
    <p>
      Também é possível entrar com a sua conta Google, sem criar senha.
    </p>
  </section>

  <section id="criar-grupo">
    <h2>2. Criar o grupo</h2>
    <p>
      Um grupo é o lugar onde as despesas compartilhadas vivem: a república, a casa, a
      viagem. Dê um nome, uma descrição opcional e escolha o <strong>dia de fechamento</strong>
      — o dia do mês em que aquele ciclo de contas se encerra.
    </p>
    <p>
      No plano Gratuito você cria até <?= (int) $config['free_groups_limit'] ?> grupos.
      Participar de grupos criados por outras pessoas não conta para esse limite.
    </p>
  </section>

  <section id="convidar">
    <h2>3. Convidar as pessoas</h2>
    <p>
      Dentro do grupo, em <strong>Participantes</strong>, informe o e-mail da pessoa e clique
      em <strong>Convidar</strong>. Ela só entra no grupo depois de <strong>aceitar</strong> o
      convite, que vale 7 dias.
    </p>
    <p>
      Quem já tem conta vê o convite em <strong>Meus Grupos</strong>, em "Convites recebidos",
      e no sino de notificações. Quem ainda não tem recebe também um e-mail com um link para
      definir a própria senha e, depois de entrar, aceita o convite no mesmo lugar, com o
      botão <strong>Aceitar</strong>. <strong>Recusar</strong> descarta o convite sem avisar ninguém. Até aceitar, a pessoa não
      vê nada do grupo além do nome.
    </p>
    <p>
      Os convites que ainda não foram respondidos aparecem em Participantes, em
      "Convites pendentes". Quem convidou, ou quem criou o grupo, pode <strong>Cancelar</strong>.
    </p>
    <p>
      Para sair de um grupo, use <strong>Sair do grupo</strong> em Participantes. Quem criou
      o grupo também pode <strong>Remover</strong> um membro, e a pessoa removida recebe um
      aviso. A saída fica bloqueada enquanto a pessoa for credora de uma parcela em aberto ou
      participar de uma despesa fixa ainda ativa. As despesas já lançadas continuam no
      histórico do grupo.
    </p>
  </section>

  <section id="chave-pix">
    <h2>4. Cadastrar a sua chave Pix</h2>
    <p>
      No seu perfil, escolha o tipo da chave Pix (CPF, CNPJ, celular, e-mail ou chave
      aleatória) e digite o valor: a tela aplica a máscara e avisa se a chave não está num
      formato válido. É ela que o sistema usa para gerar o QR Code quando alguém precisar te
      pagar.
    </p>
    <p>
      Também no perfil, a opção <strong>Mostrar meu Pix e WhatsApp aos membros dos meus
      grupos</strong> vem ligada. Se você desligar, o app deixa de mostrar o seu Pix e o seu
      WhatsApp aos membros dos seus grupos; o e-mail e a foto continuam visíveis. Atenção:
      qualquer pessoa dos seus grupos ainda consegue gerar um código de pagamento Pix para
      você, e esse código contém a sua chave.
    </p>
    <p>
      O pagamento em si acontece direto entre as pessoas, pelos bancos delas — o
      <?= e($config['brand_name']) ?> não recebe, não guarda e não repassa dinheiro.
    </p>
  </section>

  <section id="lancar-despesa">
    <h2>5. Lançar uma despesa</h2>
    <p>Ao criar uma despesa você escolhe o tipo:</p>
    <ul>
      <li><strong>Fixa</strong> — repete todo mês, como aluguel ou internet.</li>
      <li><strong>Parcelada</strong> — um valor dividido em N parcelas, já distribuídas nos meses seguintes.</li>
      <li><strong>À vista</strong> — acontece uma vez só, naquele mês.</li>
    </ul>
    <p>
      Depois escolha em <strong>Pagador</strong> quem adiantou o valor e marque, em
      <strong>Quem participa desta despesa?</strong>, as pessoas que vão dividir aquele valor.
      Não precisa ser o grupo inteiro: a conta da internet pode ser de todos, e o jantar de
      sábado só de quem foi (<a href="#rateio-parcial">rateio parcial</a>).
    </p>
    <p>
      O campo <strong>Categoria (sugerida)</strong> é opcional. Cada participante vê a sua
      sugestão no <strong>Meus gastos</strong> e pode trocar a categoria só para si.
    </p>
  </section>

  <section id="entender-divisao">
    <h2>6. Entender a divisão</h2>
    <p>
      O valor é dividido <strong>igualmente entre os participantes escolhidos</strong> naquela
      despesa. Não há peso por pessoa: se quatro pessoas participam de uma despesa de R$&nbsp;200,
      a parte de cada uma é R$&nbsp;50, e quem não foi quem pagou deve esse valor a quem pagou.
    </p>
    <p id="rateio-parcial">
      <strong>Rateio parcial.</strong> A divisão é só entre quem você marca em <strong>Quem
      participa desta despesa?</strong>. Quem ficou de fora não deve nada por ela, e ela não
      entra no Meus gastos dessa pessoa. Quem pagou pode ou não estar entre os participantes.
      Num grupo de cinco pessoas, um jantar de R$&nbsp;240 com três participantes fica em R$&nbsp;80 para
      cada uma das três.
    </p>
    <p id="parcelas">
      <strong>Parcelas.</strong> Numa despesa parcelada, a mesma regra vale para cada parcela: o
      valor da parcela é dividido igualmente entre os participantes. Uma geladeira de R$&nbsp;1.200
      em 10x tem parcelas de R$&nbsp;120, e com quatro participantes a parte de cada um é R$&nbsp;30 por
      parcela. Para pagar a sua parte antes do prazo, veja
      <a href="#adiantar-parcela">Adiantar minha parte</a>.
    </p>
    <p id="saldos">
      <strong>Saldos.</strong> No resumo do grupo você vê o total do ciclo, quanto já foi pago,
      quanto falta, e o saldo de cada pessoa — quem deve e quem tem a receber. O saldo não é o
      seu gasto: a sua parte de cada despesa aparece em
      <a href="#acompanhar-gastos">Meus gastos</a>, e o acerto não a reduz.
    </p>
  </section>

  <section id="pagar">
    <h2>7. Pagar e comprovar</h2>
    <p>
      Quem deve usa o QR Code ou o copia-e-cola para pagar pelo próprio banco. Feito o
      pagamento, a despesa é marcada como paga e o <strong>comprovante pode ser anexado</strong>,
      ficando guardado junto do lançamento. Para ver um comprovante, use <strong>Ver
      comprovante</strong>: a imagem abre num modal, sem sair da tela.
    </p>
    <p id="adiantar-parcela">
      Se o credor já registrou uma parcela como paga, quem deve pode usar <strong>Adiantar
      minha parte</strong> para pagar a sua parte antes de o ciclo fechar. O credor aceita ou
      recusa: enquanto ele não aceita, a parte conta como não paga, e a parte aceita desconta
      do acerto. Depois de aceito, o adiantamento não pode ser desfeito.
    </p>
    <p>
      Em Participantes, <strong>Quem paga por mim</strong> permite escolher quem pode enviar o
      comprovante do seu acerto, e <strong>Eu pago por…</strong> permite que você se declare
      responsável por outra pessoa, sem precisar do aceite dela. As pessoas envolvidas são
      avisadas, e o devedor pode remover o vínculo.
    </p>
    <p>
      As pessoas envolvidas recebem um aviso no app. Quem preencheu o telefone e optou por
      receber também é avisado por WhatsApp.
    </p>
  </section>

  <section id="fechar-ciclo">
    <h2>8. Fechar o ciclo</h2>
    <p>
      Chegado o dia de fechamento do grupo, o ciclo daquele mês se encerra e passa a ser
      histórico. O que ficou pendente não desaparece: continua visível até que o acerto seja
      confirmado pelas duas partes. O aviso de ciclo fechado diz quem ainda falta acertar e a
      quem, e as despesas em aberto aparecem primeiro nas listas do ciclo.
    </p>
    <p>
      O comprovante enviado por quem paga por outra pessoa fica <strong>aguardando o aceite</strong>
      do credor, que pode <strong>Aceitar</strong> ou <strong>Recusar</strong>, com
      <strong>Motivo (opcional)</strong>. Recusado, o acerto volta a "a pagar", e quem enviou
      pode reenviar ou usar <strong>Retirar comprovante</strong>. O comprovante substituído ou
      retirado não se perde: vai para o <strong>Histórico</strong> do acerto, visível ao
      credor, ao devedor e a quem o enviou. Depois de aceito, ele é definitivo. Quem paga pelo
      devedor também pode acrescentar uma justificativa com foto ao comprovante do próprio
      devedor, e isso não muda o estado do acerto.
    </p>
  </section>

  <section id="historico">
    <h2>9. Consultar o histórico</h2>
    <p>
      Os ciclos anteriores ficam disponíveis mês a mês, com as despesas daquele período e
      como ficou o acerto entre as pessoas. É o registro para quando alguém perguntar
      "mas e em março?".
    </p>
  </section>

  <section id="acompanhar-gastos">
    <h2>10. Acompanhar os seus gastos</h2>
    <p>
      O <strong>Meus gastos</strong> fica no menu, fora de qualquer grupo, e funciona mesmo
      que você ainda não participe de nenhum. Ele abre no mês atual e mostra o total do mês,
      quanto foi para cada categoria e a lista dos gastos, por dia ou por categoria.
    </p>
    <p>
      Para lançar um gasto que é só seu, use <strong>Adicionar despesa</strong> e escolha o
      tipo: <strong>À Vista</strong>, <strong>Parcelada</strong> ou <strong>Fixa</strong>. As
      cotas que você tem nas despesas dos grupos entram sozinhas, e a categoria de cada uma é
      escolha sua.
    </p>
    <p>
      Tudo isso é privado: só você vê os seus lançamentos e as suas categorias — nem os
      outros membros nem quem administra os grupos.
    </p>
  </section>

  <section id="duvidas">
    <h2>Perguntas frequentes</h2>

    <div class="faq">
      <div class="faq-item">
        <h3>Não recebi o código de confirmação.</h3>
        <p>
          Confira a caixa de spam. Se não estiver lá, peça um novo código na própria tela de
          confirmação — respeitando o intervalo de 60 segundos entre pedidos.
        </p>
      </div>

      <div class="faq-item">
        <h3>Preciso de um grupo para usar?</h3>
        <p>
          Não. O Meus gastos funciona sem grupo, e você pode criar um grupo quando precisar
          dividir uma despesa.
        </p>
      </div>
      <div class="faq-item">
        <h3>Dá para dividir uma despesa em partes desiguais?</h3>
        <p>
          Ainda não. A divisão é igual entre os participantes escolhidos. O que dá para fazer é
          selecionar exatamente quem entra naquela despesa, o <a href="#rateio-parcial">rateio
          parcial</a>.
        </p>
      </div>

      <div class="faq-item">
        <h3>O sistema movimenta meu dinheiro?</h3>
        <p>
          Não. Ele gera a cobrança e organiza quem deve o quê. A transferência acontece
          diretamente entre as pessoas, pelas instituições financeiras delas.
        </p>
      </div>

      <div class="faq-item">
        <h3>Posso tirar o meu Pix da vista dos outros?</h3>
        <p>
          Pode: no perfil, desligue <strong>Mostrar meu Pix e WhatsApp aos membros dos meus
          grupos</strong>. Mas quem divide um grupo com você ainda consegue gerar um código de
          pagamento Pix para você, e esse código contém a sua chave.
        </p>
      </div>
      <div class="faq-item">
        <h3>Alguém pode pagar por mim?</h3>
        <p>
          Pode. Em Participantes, <strong>Quem paga por mim</strong> define quem envia o
          comprovante do seu acerto. O comprovante de quem paga por você fica aguardando o
          aceite do credor.
        </p>
      </div>
      <div class="faq-item">
        <h3>Posso usar no celular?</h3>
        <p>
          Sim, pelo navegador do celular. As telas se adaptam à tela pequena.
        </p>
      </div>

      <div class="faq-item">
        <h3>Minha dúvida não está aqui.</h3>
        <p>
          Fale com a gente pela <a href="/contato.php">página de contato</a>. Se for uma ideia
          de melhoria, a <a href="/sugestoes.php">página de sugestões</a> é o lugar.
        </p>
      </div>
    </div>
  </section>

  <a class="back-link" href="/">&larr; Voltar para a página inicial</a>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
