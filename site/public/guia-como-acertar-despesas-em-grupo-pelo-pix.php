<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

// Texto aprovado em docs/editorial/artigos/20261224-como-acertar-despesas-em-grupo-pelo-pix/artigo.md
// (depois do merge, o pacote vai para docs/editorial/concluidos/202612/).
$pageTitle = 'Como acertar despesas em grupo pelo Pix — ' . $config['brand_name'];
$pageDescription = 'Da lista de quem paga a quem ao Pix de cada linha: QR Code, Pix Copia e Cola e comprovante, passo a passo, com um exemplo de fim de semana.';
$pagePath = '/guia-como-acertar-despesas-em-grupo-pelo-pix.php';

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main class="page">
  <article class="guide-article">
    <header class="doc-header">
      <h1>Como acertar despesas em grupo pelo Pix</h1>
      <p class="page-lede">
        Equipe Expense · Publicado e atualizado em
        <time datetime="2026-12-24">24/12/2026</time>
      </p>
    </header>

    <p>
      No fim de semana na casa de praia, a lista de "quem paga a quem" ficou pronta e agora falta o Pix. A resposta curta: cada
      linha da lista é um Pix, com o valor daquela linha, feito pelo aplicativo do seu banco. Depois, você anexa o comprovante no
      Expense. Este guia mostra o caminho, com os números.
    </p>

    <h2>1. Cada linha da lista é um Pix</h2>
    <p>Renata, Sérgio, Tânia e Ulisses lançaram três gastos:</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Gasto</th><th>Quem pagou</th><th class="num">Valor</th><th>Quem divide</th><th class="num">Parte de cada</th></tr></thead>
        <tbody>
          <tr><td>Aluguel da casa de praia</td><td>Renata</td><td class="num">R$&nbsp;1.200,00</td><td>os 4</td><td class="num">R$&nbsp;300,00</td></tr>
          <tr><td>Mercado</td><td>Sérgio</td><td class="num">R$&nbsp;480,00</td><td>os 4</td><td class="num">R$&nbsp;120,00</td></tr>
          <tr><td>Passeio de lancha</td><td>Tânia</td><td class="num">R$&nbsp;360,00</td><td>Renata, Tânia e Ulisses</td><td class="num">R$&nbsp;120,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>O total é R$&nbsp;2.040,00. Na lista par a par, o Expense mostra seis transferências:</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Quem paga</th><th>Para quem</th><th class="num">Valor</th></tr></thead>
        <tbody>
          <tr><td>Sérgio</td><td>Renata</td><td class="num">R$&nbsp;180,00</td></tr>
          <tr><td>Tânia</td><td>Renata</td><td class="num">R$&nbsp;180,00</td></tr>
          <tr><td>Ulisses</td><td>Renata</td><td class="num">R$&nbsp;300,00</td></tr>
          <tr><td>Tânia</td><td>Sérgio</td><td class="num">R$&nbsp;120,00</td></tr>
          <tr><td>Ulisses</td><td>Sérgio</td><td class="num">R$&nbsp;120,00</td></tr>
          <tr><td>Ulisses</td><td>Tânia</td><td class="num">R$&nbsp;120,00</td></tr>
        </tbody>
      </table>
    </div>
    <p>
      Ulisses não pagou nada e sua parte é R$&nbsp;540,00, então o saldo dele é −R$&nbsp;540,00. Mas ele não faz um Pix de
      R$&nbsp;540,00: faz <strong>três</strong>, de R$&nbsp;300,00 para Renata, R$&nbsp;120,00 para Sérgio e R$&nbsp;120,00 para
      Tânia. Cada Pix vai para a chave de quem recebe aquela linha, no valor daquela linha. A conta que leva ao saldo está no
      <a href="/guia-como-calcular-quem-deve-a-quem-quando-varias-pessoas-pagam.php">guia de quem deve a quem</a>, e a comparação
      par a par, no <a href="/guia-como-dividir-despesas-de-viagem-em-grupo.php">guia de viagem</a>.
    </p>

    <h2>2. Quando o Pix fica disponível</h2>
    <p>
      Com o ciclo em andamento, o resumo é uma <strong>Prévia</strong>: os valores ainda podem mudar com novos lançamentos. Os
      botões <strong>Pagar com Pix</strong> e <strong>Enviar comprovante</strong> só aparecem depois que o ciclo é fechado, e
      enquanto ele não foi encerrado. Antes disso, quem deve vê "Disponível após o fechamento do ciclo." no lugar deles.
    </p>
    <p>
      Com o ciclo fechado, abra <strong>Pagamentos</strong> no menu do grupo. Na aba <strong>Valores a pagar</strong>, cada linha da
      lista tem os dois botões para quem deve. Como fechar o ciclo está no <a href="/manual.php#fechar-ciclo">manual</a>, e o
      <a href="/guia-como-dividir-aluguel-e-contas-da-casa-em-republica.php">guia da república</a> mostra o fechamento mês a mês.
    </p>

    <h2>3. Pagar com Pix: QR Code ou Copia e Cola</h2>
    <p>
      Toque em <strong>Pagar com Pix</strong> na linha. Para Tânia pagar Renata, abre uma janela chamada "Pagar Renata", com
      "R$&nbsp;180,00 via Pix", o QR Code e o texto "Escaneie com o app do seu banco ou copie o código abaixo." Há duas formas de
      seguir:
    </p>
    <ul>
      <li><strong>QR Code:</strong> escaneie com o aplicativo do banco.</li>
      <li>
        <strong>Pix Copia e Cola:</strong> toque em <strong>Copiar código Pix</strong> (o botão passa a mostrar "Copiado!") e cole
        no aplicativo do banco.
      </li>
    </ul>
    <p>
      O código usa a <strong>chave Pix de quem recebe</strong>, no caso a de Renata, e o valor da linha: R$&nbsp;180,00, não o
      saldo de Tânia. Se Renata ainda não cadastrou a chave, o Expense avisa "Renata ainda não cadastrou uma chave Pix." e não gera
      o código. A chave se cadastra no perfil, e o <a href="/manual.php#chave-pix">manual</a> explica como.
    </p>
    <p>
      O pagamento acontece no aplicativo do banco. O Expense não recebe, não guarda nem repassa dinheiro, e a janela do Pix também
      não confirma que o pagamento foi feito.
    </p>

    <h2>4. Enviar o comprovante</h2>
    <p>
      Pagou? Volte à linha e toque em <strong>Enviar comprovante</strong>. O arquivo é uma imagem JPG, PNG, GIF ou WEBP de até
      5&nbsp;MB, e a descrição é opcional, com até 500 caracteres. Os formatos são esses mesmos: uma foto em outro formato pode ser
      recusada.
    </p>
    <p>
      Depois do envio, a linha mostra <strong>Comprovante enviado</strong>, o acerto passa para a aba
      <strong>Valores pagos</strong> e <strong>Ver comprovante</strong> abre a imagem numa janela. O comprovante é o registro de
      que Tânia diz ter pago. O Expense não consulta o banco para conferir o Pix.
    </p>
    <p>
      Se você paga em nome de outra pessoa, o comprovante passa pelo aceite de quem recebe: veja o
      <a href="/manual.php#fechar-ciclo">manual</a>.
    </p>

    <h2>5. O que muda e o que não muda na tela</h2>
    <p>Três coisas costumam confundir:</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Na tela</th><th>O que significa</th></tr></thead>
        <tbody>
          <tr><td>Saldo e acertos</td><td>Não mudam quando os Pix saem. São <strong>Prévia</strong> até o fechamento e depois <strong>Definitivo</strong>.</td></tr>
          <tr><td>"Pagou a você"</td><td>Rótulo que quem recebe vê na linha depois que o comprovante do devedor é enviado. Antes, a linha diz "Deve pagar a você".</td></tr>
          <tr><td>"Pago pelo grupo"</td><td>Soma das despesas que o credor marcou como pagas, em <strong>Confirmar pagamento</strong>. Não é a soma dos Pix.</td></tr>
        </tbody>
      </table>
    </div>
    <p>
      Então Tânia pode ter enviado o comprovante dos R$&nbsp;180,00 e o saldo dela continuar o mesmo: o comprovante muda o acerto de
      aba, não a conta. Já "Pago pelo grupo" só sobe quando o credor marca a despesa como paga. Para o ciclo ir para o Histórico, as
      despesas precisam estar pagas e cada par da lista precisa ter o seu comprovante.
    </p>

    <h2>6. Privacidade da chave</h2>
    <p>
      No perfil existe a opção "Mostrar meu Pix e WhatsApp aos membros dos meus grupos". Ela controla se os outros membros veem esses
      contatos. Mesmo com ela desligada, quem divide um grupo com você ainda consegue gerar o código Pix para pagar você, e
      <strong>o código contém a sua chave</strong>. Desligar a opção não esconde a chave de quem faz esse Pix. O manual detalha em
      <a href="/manual.php#chave-pix">Chave Pix</a>.
    </p>

    <h2>7. Antes de pagar</h2>
    <ul>
      <li>Confira o valor da linha antes de confirmar no aplicativo do banco.</li>
      <li>Pague uma linha por vez e guarde cada comprovante.</li>
      <li>Sem chave cadastrada, pague por outro meio e envie o comprovante igual.</li>
    </ul>
    <p>Mais em <a href="/manual.php#pagar">Pagar</a>, no manual.</p>
  </article>

  <?php include __DIR__ . '/../src/templates/guia-cta.php'; ?>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
