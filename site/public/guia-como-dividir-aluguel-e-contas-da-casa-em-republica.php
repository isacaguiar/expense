<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

// Texto aprovado em docs/editorial/concluidos/202612/20261224-como-dividir-aluguel-e-contas-da-casa-em-republica/artigo.md.
// O <title> é mais curto que o H1 para caber nos 70 caracteres com a marca (check-landing T1).
$pageTitle = 'Dividir aluguel e contas da casa em república — ' . $config['brand_name'];
$pageDescription = 'Aluguel, internet, mercado e uma compra parcelada: veja o fechamento de um mês de república, com a parte de cada morador e quem paga quem.';
$pagePath = '/guia-como-dividir-aluguel-e-contas-da-casa-em-republica.php';

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main class="page">
  <article class="guide-article">
    <header class="doc-header">
      <h1>Como dividir aluguel e contas da casa em uma república</h1>
      <p class="page-lede">
        Equipe Expense · Publicado e atualizado em
        <time datetime="2026-12-24">24/12/2026</time>
      </p>
    </header>

    <p>
      Numa república, a conta não acaba: todo mês tem aluguel, internet, mercado e, de vez em quando, uma compra parcelada.
      Cada morador paga uma coisa diferente e, no fim, ninguém sabe ao certo quem está no azul. A resposta curta: some o que
      cada um pagou no mês, divida cada conta entre quem a usa, compare as duas coisas e só então faça os Pix. A seguir, um mês
      inteiro, com os números.
    </p>

    <h2>1. O que entra no mês</h2>
    <p>Entra toda conta da casa paga por um morador, de três tipos:</p>
    <ul>
      <li><strong>Fixa:</strong> repete todo mês, como aluguel e internet.</li>
      <li><strong>À vista:</strong> acontece uma vez, naquele mês, como o mercado.</li>
      <li><strong>Parcelada:</strong> um valor dividido em parcelas mensais, como um fogão novo.</li>
    </ul>
    <p>Nosso exemplo é dezembro de 2026, com quatro moradores, Marina, Nando, Olívia e Pedro, que dividem tudo por igual:</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Conta</th><th>Tipo</th><th>Quem pagou</th><th class="num">Valor no mês</th><th class="num">Parte de cada um</th></tr></thead>
        <tbody>
          <tr><td>Aluguel</td><td>Fixa</td><td>Marina</td><td class="num">R$&nbsp;2.400,00</td><td class="num">R$&nbsp;600,00</td></tr>
          <tr><td>Internet</td><td>Fixa</td><td>Nando</td><td class="num">R$&nbsp;120,00</td><td class="num">R$&nbsp;30,00</td></tr>
          <tr><td>Mercado do mês</td><td>À vista</td><td>Olívia</td><td class="num">R$&nbsp;520,00</td><td class="num">R$&nbsp;130,00</td></tr>
          <tr><td>Fogão, parcela 3/6</td><td>Parcelada</td><td>Pedro</td><td class="num">R$&nbsp;240,00</td><td class="num">R$&nbsp;60,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>O total do mês é R$&nbsp;3.280,00, ou R$&nbsp;820,00 por morador.</p>

    <h2>2. Como a parcela entra em cada mês</h2>
    <p>
      Pedro comprou um fogão de R$&nbsp;1.440,00 em 6 parcelas de R$&nbsp;240,00. Só a parcela do mês entra na conta daquele mês,
      e ela é dividida entre os moradores como qualquer outra despesa:
    </p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Mês</th><th>Parcela</th><th class="num">Valor</th></tr></thead>
        <tbody>
          <tr><td>Outubro</td><td>1/6</td><td class="num">R$&nbsp;240,00</td></tr>
          <tr><td>Novembro</td><td>2/6</td><td class="num">R$&nbsp;240,00</td></tr>
          <tr><td><strong>Dezembro</strong></td><td><strong>3/6</strong></td><td class="num"><strong>R$&nbsp;240,00</strong></td></tr>
          <tr><td>Janeiro</td><td>4/6</td><td class="num">R$&nbsp;240,00</td></tr>
          <tr><td>Fevereiro</td><td>5/6</td><td class="num">R$&nbsp;240,00</td></tr>
          <tr><td>Março</td><td>6/6</td><td class="num">R$&nbsp;240,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>
      Em dezembro, a parte de cada morador no fogão é R$&nbsp;240,00 ÷ 4 = R$&nbsp;60,00. Nos meses seguintes a conta se repete até a
      parcela 6/6. Mais sobre parcelas no <a href="/manual.php#parcelas">manual</a>.
    </p>

    <h2>3. O saldo do mês</h2>
    <p>
      O saldo é o que a pessoa pagou menos a parte dela, que aqui é R$&nbsp;820,00 para todos. Positivo, ela tem a receber.
      Negativo, ela deve. O mesmo método está explicado, com um rateio parcial, no
      <a href="/guia-como-dividir-despesas-de-viagem-em-grupo.php">guia de viagem</a>.
    </p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Morador</th><th class="num">Pagou</th><th class="num">Sua parte</th><th class="r">Saldo</th></tr></thead>
        <tbody>
          <tr><td>Marina</td><td class="num">R$&nbsp;2.400,00</td><td class="num">R$&nbsp;820,00</td><td class="r">recebe R$&nbsp;1.580,00</td></tr>
          <tr><td>Nando</td><td class="num">R$&nbsp;120,00</td><td class="num">R$&nbsp;820,00</td><td class="r">deve R$&nbsp;700,00</td></tr>
          <tr><td>Olívia</td><td class="num">R$&nbsp;520,00</td><td class="num">R$&nbsp;820,00</td><td class="r">deve R$&nbsp;300,00</td></tr>
          <tr><td>Pedro</td><td class="num">R$&nbsp;240,00</td><td class="num">R$&nbsp;820,00</td><td class="r">deve R$&nbsp;580,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>Confira: 1.580 − 700 − 300 − 580 = 0. Se não der zero, falta ou sobra uma conta na lista.</p>

    <h2>4. O acerto do mês</h2>
    <p>
      O Expense não junta tudo num único ajuste. Ele compara cada par de moradores e mostra só a diferença entre eles.
      Veja Nando e Olívia: Nando deve R$&nbsp;130,00 a Olívia pelo mercado, e Olívia deve R$&nbsp;30,00 a Nando pela internet.
      A diferença é R$&nbsp;100,00, de Nando para Olívia. Feito para os seis pares, o acerto fica assim:
    </p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Quem paga</th><th>Para quem</th><th class="num">Valor</th></tr></thead>
        <tbody>
          <tr><td>Nando</td><td>Marina</td><td class="num">R$&nbsp;570,00</td></tr>
          <tr><td>Olívia</td><td>Marina</td><td class="num">R$&nbsp;470,00</td></tr>
          <tr><td>Pedro</td><td>Marina</td><td class="num">R$&nbsp;540,00</td></tr>
          <tr><td>Nando</td><td>Olívia</td><td class="num">R$&nbsp;100,00</td></tr>
          <tr><td>Nando</td><td>Pedro</td><td class="num">R$&nbsp;30,00</td></tr>
          <tr><td>Pedro</td><td>Olívia</td><td class="num">R$&nbsp;70,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>
      O grupo também pode combinar entre si um acerto com menos Pix, se preferir. O que não muda é o resultado: ao final, cada
      morador fica com o saldo zerado.
    </p>

    <h2>5. Fechar o mês e consultar o histórico</h2>
    <p>
      Chegado o dia de fechamento do grupo, o ciclo do mês se encerra. Esse dia é opcional: sem ele, o ciclo é o mês do calendário.
      O que ficou pendente não some: continua visível, na aba Acompanhamento, até o acerto ser confirmado pelas duas partes.
      Só o ciclo quitado vai para o Histórico, onde os meses anteriores ficam disponíveis com as despesas e o acerto de cada um.
      É o registro para quando alguém perguntar "e em outubro, quem pagou o quê?". Veja
      <a href="/manual.php#fechar-ciclo">Fechar o ciclo</a> no manual.
    </p>

    <h2>6. Como fica no Expense</h2>
    <p>
      Cada conta da casa é uma despesa do grupo. Ao lançar, você escolhe o tipo (<strong>Fixa</strong>, <strong>Parcelada</strong>
      ou <strong>À vista</strong>), indica em <strong>Pagador</strong> quem adiantou o valor e marca, em
      <strong>Quem participa desta despesa?</strong>, os moradores que dividem. Uma conta fixa, como o aluguel, se repete todo mês.
      Na parcelada, você informa o número de parcelas e cada uma aparece no mês certo, identificada como "Parcelada 3/6".
    </p>
    <p>
      O resumo do grupo mostra o total, quanto já foi pago, quanto falta e o saldo de cada morador. Para pagar, quem deve usa o
      QR Code ou o Pix Copia e Cola e faz a transferência no aplicativo do seu próprio banco. O pagamento é direto entre as
      pessoas: o Expense não recebe, não guarda nem repassa dinheiro. Cada morador também vê a sua parte em
      <strong>Meus gastos</strong>, que é só dele.
    </p>

    <h2>A rotina do mês</h2>
    <ul>
      <li>Lance cada conta assim que ela for paga, com quem pagou e quem participa.</li>
      <li>Cadastre a compra parcelada uma vez, com o número de parcelas.</li>
      <li>Antes de pagar, confira se os saldos somam zero.</li>
      <li>Feito o acerto, confirme os pagamentos para o ciclo poder ir ao Histórico.</li>
    </ul>
  </article>

  <?php include __DIR__ . '/../src/templates/guia-cta.php'; ?>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
