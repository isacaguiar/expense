<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

// Texto aprovado em docs/editorial/concluidos/202612/20261223-como-dividir-despesas-de-viagem-em-grupo/artigo.md.
$pageTitle = 'Como dividir despesas de viagem em grupo — ' . $config['brand_name'];
$pageDescription = 'Hospedagem para todos, passeio só para parte do grupo e acerto final: veja a conta completa de uma viagem e quem paga quem.';
$pagePath = '/guia-como-dividir-despesas-de-viagem-em-grupo.php';

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main class="page">
  <article class="guide-article">
    <header class="doc-header">
      <h1>Como dividir despesas de viagem em grupo</h1>
      <p class="page-lede">
        Equipe Expense · Publicado e atualizado em
        <time datetime="2026-12-23">23/12/2026</time>
      </p>
    </header>

    <p>
      Numa viagem em grupo, cada pessoa adianta uma coisa: uma paga a hospedagem, outra abastece o carro, outra fecha o passeio.
      No fim ninguém sabe ao certo quem deve quanto a quem. A resposta curta: some o que cada pessoa pagou, descubra a parte dela
      em cada gasto, compare as duas coisas e só então faça os Pix. Abaixo, uma viagem inteira, com os números.
    </p>

    <h2>1. O que entra na conta e quem participa</h2>
    <p>
      Entra tudo o que foi pago por alguém do grupo para o grupo. Para cada gasto, anote três coisas: quem pagou, quanto custou e
      quem divide aquele valor. Nem todo gasto é de todos. Se só parte do grupo foi ao passeio, só essa parte entra na divisão dele.
    </p>
    <p>Nosso exemplo tem quatro amigos, Ana, Bruno, Carla e Diego, e quatro gastos:</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Gasto</th><th>Quem pagou</th><th class="num">Valor</th><th>Quem divide</th></tr></thead>
        <tbody>
          <tr><td>Hospedagem</td><td>Ana</td><td class="num">R$&nbsp;800,00</td><td>os 4</td></tr>
          <tr><td>Combustível</td><td>Bruno</td><td class="num">R$&nbsp;360,00</td><td>os 4</td></tr>
          <tr><td>Passeio de barco</td><td>Carla</td><td class="num">R$&nbsp;360,00</td><td>Ana, Carla e Diego</td></tr>
          <tr><td>Compras do mercado</td><td>Diego</td><td class="num">R$&nbsp;240,00</td><td>os 4</td></tr>
        </tbody>
      </table>
    </div>
    <p>O total da viagem é R$&nbsp;1.760,00. Bruno não foi ao passeio de barco, então esse gasto não é dele.</p>

    <h2>2. A parte de cada pessoa</h2>
    <p>A divisão é igual entre os participantes de cada gasto, sem peso por pessoa. Divida o valor pelo número de participantes:</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Gasto</th><th>Cálculo</th><th class="num">Parte de cada um</th></tr></thead>
        <tbody>
          <tr><td>Hospedagem</td><td>800 ÷ 4</td><td class="num">R$&nbsp;200,00</td></tr>
          <tr><td>Combustível</td><td>360 ÷ 4</td><td class="num">R$&nbsp;90,00</td></tr>
          <tr><td>Passeio de barco</td><td>360 ÷ 3</td><td class="num">R$&nbsp;120,00</td></tr>
          <tr><td>Compras do mercado</td><td>240 ÷ 4</td><td class="num">R$&nbsp;60,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>Somando as partes de cada pessoa:</p>
    <ul>
      <li>Ana: 200 + 90 + 120 + 60 = R$&nbsp;470,00</li>
      <li>Bruno: 200 + 90 + 60 = R$&nbsp;350,00 (sem o passeio)</li>
      <li>Carla: 200 + 90 + 120 + 60 = R$&nbsp;470,00</li>
      <li>Diego: 200 + 90 + 120 + 60 = R$&nbsp;470,00</li>
    </ul>
    <p>As quatro partes somam R$&nbsp;1.760,00, o total gasto.</p>

    <h2>3. O saldo de cada pessoa</h2>
    <p>O saldo é o que a pessoa pagou menos a parte dela. Positivo, ela tem a receber. Negativo, ela deve.</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Pessoa</th><th class="num">Pagou</th><th class="num">Sua parte</th><th>Saldo</th></tr></thead>
        <tbody>
          <tr><td>Ana</td><td class="num">R$&nbsp;800,00</td><td class="num">R$&nbsp;470,00</td><td>recebe R$&nbsp;330,00</td></tr>
          <tr><td>Bruno</td><td class="num">R$&nbsp;360,00</td><td class="num">R$&nbsp;350,00</td><td>recebe R$&nbsp;10,00</td></tr>
          <tr><td>Carla</td><td class="num">R$&nbsp;360,00</td><td class="num">R$&nbsp;470,00</td><td>deve R$&nbsp;110,00</td></tr>
          <tr><td>Diego</td><td class="num">R$&nbsp;240,00</td><td class="num">R$&nbsp;470,00</td><td>deve R$&nbsp;230,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>Confira: 330 + 10 − 110 − 230 = 0. Se os saldos não somam zero, falta ou sobra um gasto na conta.</p>

    <h2>4. O acerto final</h2>
    <p>
      O Expense não junta tudo num único ajuste. Ele compara cada par de pessoas e mostra só a diferença entre elas.
      Veja o par Ana e Diego: Diego deve R$&nbsp;200,00 pela hospedagem, mas Ana deve R$&nbsp;60,00 a ele pelo mercado. A diferença é R$&nbsp;140,00,
      de Diego para Ana. Feito para os seis pares, o acerto fica assim:
    </p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Quem paga</th><th>Para quem</th><th class="num">Valor</th></tr></thead>
        <tbody>
          <tr><td>Bruno</td><td>Ana</td><td class="num">R$&nbsp;110,00</td></tr>
          <tr><td>Carla</td><td>Ana</td><td class="num">R$&nbsp;80,00</td></tr>
          <tr><td>Diego</td><td>Ana</td><td class="num">R$&nbsp;140,00</td></tr>
          <tr><td>Carla</td><td>Bruno</td><td class="num">R$&nbsp;90,00</td></tr>
          <tr><td>Diego</td><td>Bruno</td><td class="num">R$&nbsp;30,00</td></tr>
          <tr><td>Diego</td><td>Carla</td><td class="num">R$&nbsp;60,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>
      O grupo também pode combinar entre si um acerto com menos Pix, se preferir. O que não muda é o resultado: ao final, cada pessoa
      fica com o saldo zerado.
    </p>

    <h2>5. Como fica no Expense</h2>
    <p>
      No aplicativo, cada gasto da viagem é uma despesa do grupo. Ao lançar, você escolhe em <strong>Pagador</strong> quem adiantou o
      valor e marca, em <strong>Quem participa desta despesa?</strong>, as pessoas que dividem aquele valor. No passeio de barco, por
      exemplo, Bruno fica sem marca e a despesa não entra na conta dele.
    </p>
    <p>
      O resumo do grupo mostra o total, quanto já foi pago, quanto falta e o saldo de cada pessoa, quem deve e quem tem a receber.
      Para pagar, quem deve usa o QR Code ou o Pix Copia e Cola e faz a transferência no aplicativo do seu próprio banco. O pagamento
      é direto entre as pessoas: o Expense não recebe, não guarda nem repassa dinheiro.
    </p>
    <p>Os detalhes de cada tela estão no <a href="/manual.php">manual</a>.</p>

    <h2>Antes de viajar</h2>
    <ul>
      <li>Combine desde o começo que todo gasto do grupo vai para a lista, mesmo o pequeno.</li>
      <li>Anote na hora quem pagou e quem participou. Lembrar depois é o que mais gera discussão.</li>
      <li>Ao lançar um gasto, marque só quem participou dele.</li>
      <li>Compare os saldos antes de pagar: eles precisam somar zero.</li>
    </ul>
  </article>

  <?php include __DIR__ . '/../src/templates/guia-cta.php'; ?>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
