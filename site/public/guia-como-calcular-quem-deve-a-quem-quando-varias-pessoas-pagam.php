<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

// Texto aprovado em docs/editorial/concluidos/202612/20261224-como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam/artigo.md.
// O <title> é mais curto que o H1 para caber nos 70 caracteres com a marca (check-landing T1).
$pageTitle = 'Quem deve a quem quando várias pessoas pagam — ' . $config['brand_name'];
$pageDescription = 'Quem pagou, quanto cada um deve e o saldo de cada pessoa, numa conta passo a passo: churrasco com quem pagou mais de uma vez e quem não pagou nada.';
$pagePath = '/guia-como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam.php';

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main class="page">
  <article class="guide-article">
    <header class="doc-header">
      <h1>Como calcular quem deve a quem quando várias pessoas pagam</h1>
      <p class="page-lede">
        Equipe Expense · Publicado e atualizado em
        <time datetime="2026-12-24">24/12/2026</time>
      </p>
    </header>

    <p>
      No churrasco de sábado, quatro amigos adiantaram coisas diferentes: um pagou a carne, outro as bebidas e o carvão, outro o pão
      e as saladas, e o quarto não pagou nada. Um deles nem come carne. Na hora de fechar, ninguém sabe quem deve a quem. Este guia
      faz a conta inteira, com os números, e mostra como ela aparece no Expense.
    </p>

    <h2>1. A conta em uma linha</h2>
    <p>
      Para cada pessoa, o saldo é <strong>o que ela pagou menos a soma das suas partes</strong>. Se der positivo, ela tem a receber;
      se der negativo, ela deve. Três casos enganam a intuição:
    </p>
    <ul>
      <li><strong>Quem pagou mais de uma vez</strong> soma tudo o que adiantou, não só o último gasto.</li>
      <li><strong>Quem não pagou nada</strong> não fica quite: a parte dele em cada gasto vira dívida.</li>
      <li>
        <strong>Quem pagou sem participar</strong> do gasto não tem parte nele. Cada participante deve a sua parte a essa pessoa e,
        juntos, devem o total.
      </li>
    </ul>
    <p>
      Quando só parte do grupo divide um gasto, o <a href="/guia-como-dividir-despesas-de-viagem-em-grupo.php">guia de viagem</a>
      trata esse rateio com calma.
    </p>

    <h2>2. Os lançamentos e as contas de cada um</h2>
    <p>Os amigos são Heitor, Iara, Jonas e Kelly. Iara é vegetariana e não participa da carne.</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Gasto</th><th>Quem pagou</th><th class="num">Valor</th><th>Quem divide</th><th class="num">Parte de cada</th></tr></thead>
        <tbody>
          <tr><td>Carne</td><td>Iara</td><td class="num">R$&nbsp;360,00</td><td>Heitor, Jonas e Kelly</td><td class="num">R$&nbsp;120,00</td></tr>
          <tr><td>Bebidas</td><td>Heitor</td><td class="num">R$&nbsp;300,00</td><td>os 4</td><td class="num">R$&nbsp;75,00</td></tr>
          <tr><td>Carvão e gás</td><td>Heitor</td><td class="num">R$&nbsp;80,00</td><td>os 4</td><td class="num">R$&nbsp;20,00</td></tr>
          <tr><td>Pão, saladas e sobremesa</td><td>Jonas</td><td class="num">R$&nbsp;120,00</td><td>os 4</td><td class="num">R$&nbsp;30,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>
      O total é R$&nbsp;860,00. A parte de cada um é o valor do gasto dividido por quem participa dele, com a mesma cota para todos.
      Agora, por pessoa:
    </p>
    <ul>
      <li><strong>Heitor</strong> pagou 300 + 80 = R$&nbsp;380,00. Sua parte: 120 + 75 + 20 + 30 = R$&nbsp;245,00.</li>
      <li><strong>Iara</strong> pagou R$&nbsp;360,00. Sua parte: 75 + 20 + 30 = R$&nbsp;125,00, porque ficou fora da carne.</li>
      <li><strong>Jonas</strong> pagou R$&nbsp;120,00. Sua parte: R$&nbsp;245,00.</li>
      <li><strong>Kelly</strong> pagou R$&nbsp;0,00. Sua parte: R$&nbsp;245,00.</li>
    </ul>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Pessoa</th><th class="num">Pagou</th><th class="num">Sua parte</th><th class="r">Saldo</th></tr></thead>
        <tbody>
          <tr><td>Heitor</td><td class="num">R$&nbsp;380,00</td><td class="num">R$&nbsp;245,00</td><td class="r">recebe R$&nbsp;135,00</td></tr>
          <tr><td>Iara</td><td class="num">R$&nbsp;360,00</td><td class="num">R$&nbsp;125,00</td><td class="r">recebe R$&nbsp;235,00</td></tr>
          <tr><td>Jonas</td><td class="num">R$&nbsp;120,00</td><td class="num">R$&nbsp;245,00</td><td class="r">deve R$&nbsp;125,00</td></tr>
          <tr><td>Kelly</td><td class="num">R$&nbsp;0,00</td><td class="num">R$&nbsp;245,00</td><td class="r">deve R$&nbsp;245,00</td></tr>
        </tbody>
      </table>
    </div>

    <h2>3. A prova</h2>
    <p>
      Confira duas igualdades. Primeiro, o total pago: 380 + 360 + 120 + 0 = 860, igual à soma das partes (245 + 125 + 245 + 245 = 860).
      Segundo, os saldos: 135 + 235 − 125 − 245 = 0. Eles fecham em zero porque o que alguém deve é exatamente o que outra pessoa
      recebe.
    </p>
    <p>Se uma das contas não bater, há um gasto faltando, um gasto repetido ou alguém marcado errado.</p>
    <p>
      "Pagou" aqui significa apenas quem adiantou o dinheiro na hora. Não quer dizer que o devedor já tenha acertado a sua parte.
    </p>

    <h2>4. O acerto entre as pessoas</h2>
    <p>
      O saldo é o resultado de cada um com o grupo todo. O Expense também mostra o acerto de cada par, abatendo o que um deve ao
      outro. No exemplo, ficam seis transferências:
    </p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Quem paga</th><th>Para quem</th><th class="num">Valor</th></tr></thead>
        <tbody>
          <tr><td>Heitor</td><td>Iara</td><td class="num">R$&nbsp;25,00</td></tr>
          <tr><td>Jonas</td><td>Iara</td><td class="num">R$&nbsp;90,00</td></tr>
          <tr><td>Kelly</td><td>Iara</td><td class="num">R$&nbsp;120,00</td></tr>
          <tr><td>Jonas</td><td>Heitor</td><td class="num">R$&nbsp;65,00</td></tr>
          <tr><td>Kelly</td><td>Heitor</td><td class="num">R$&nbsp;95,00</td></tr>
          <tr><td>Kelly</td><td>Jonas</td><td class="num">R$&nbsp;30,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>
      Jonas paga a Iara e a Heitor e, no mesmo acerto, recebe de Kelly: ele também adiantou um gasto. O passo a passo dessa
      comparação par a par está no <a href="/guia-como-dividir-despesas-de-viagem-em-grupo.php">guia de viagem</a>. O pagamento sai
      do aplicativo do banco de quem paga; o Expense não recebe, não guarda nem repassa dinheiro.
    </p>

    <h2>5. E quando duas pessoas pagam a mesma conta?</h2>
    <p>
      No Expense, cada despesa tem <strong>um pagador</strong>. Se Heitor e Jonas racharam o mercado, cada um pagando uma parte,
      lance duas despesas: uma no nome de Heitor, com o que ele pagou, e outra no nome de Jonas, com o que ele pagou. Marque os
      mesmos participantes nas duas. O saldo sai certo, porque a conta olha quanto cada pessoa adiantou, não quantas pessoas
      adiantaram.
    </p>

    <h2>6. Como fica no Expense</h2>
    <p>
      Cada gasto do churrasco é uma despesa do grupo. Ao lançar, o campo <strong>Pagador</strong> indica quem adiantou o valor, e
      <strong>Quem participa desta despesa?</strong> indica quem divide. Duas coisas valem a atenção:
    </p>
    <ul>
      <li>
        A lista de participantes já vem com <strong>todos os membros do grupo marcados</strong>, e o pagador já vem preenchido com a
        pessoa logada. Na carne, é preciso <strong>desmarcar a Iara</strong>. O formulário exige ao menos um participante.
      </li>
      <li>O pagador pode ficar de fora dos participantes. Foi assim que Iara pagou a carne sem entrar na divisão.</li>
    </ul>
    <p>
      O resumo do grupo, em <strong>Resumo financeiro</strong>, mostra o saldo de cada pessoa, a receber ou a pagar. A divisão é
      igual entre os participantes, sem pesos. As regras estão em
      <a href="/manual.php#entender-divisao">Como a divisão funciona</a> e em <a href="/manual.php#saldos">Saldos</a>, no manual.
      Se o seu caso é o de uma casa, veja também o <a href="/#cenario-casa">cenário de casa</a> e o
      <a href="/guia-como-dividir-aluguel-e-contas-da-casa-em-republica.php">guia da república</a>.
    </p>

    <h2>7. Onde a conta costuma errar</h2>
    <ul>
      <li><strong>Não desmarcar quem ficou de fora.</strong> Se a Iara continua marcada na carne, ela ganha uma parte que não consumiu e o saldo de todos muda.</li>
      <li><strong>Pagador errado.</strong> Quem aparece como pagador é quem recebe; um engano inverte o sentido da dívida.</li>
      <li><strong>Gasto lançado em duplicidade.</strong> O total passa do que foi pago e todo mundo fica devendo a mais.</li>
      <li><strong>Gasto esquecido.</strong> O saldo fecha, mas errado: quem adiantou sem lançar fica sem receber.</li>
    </ul>
  </article>

  <?php include __DIR__ . '/../src/templates/guia-cta.php'; ?>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
