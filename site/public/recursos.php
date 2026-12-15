<?php

declare(strict_types=1);

require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

$pageTitle = 'Recursos — ' . $config['brand_name'];
$pageDescription = 'Grupos, despesas fixas e parceladas, divisão entre pagadores, '
    . 'fechamento de ciclo, adiantamento de parcela, acerto de contas, cobrança via Pix e controle dos seus gastos.';
$pagePath = '/recursos.php';

/*
 * Regra de redação desta página: nada aqui pode ser aspiracional. Cada item
 * corresponde a um fluxo descrito em docs/sdd/01-specify.md §3. Se uma
 * funcionalidade sair do produto, ela sai daqui junto.
 */
$blocks = [
    [
        'title' => 'Grupos e pessoas',
        'items' => [
            ['icon' => 'users', 'title' => 'Grupos para cada contexto', 'text' => 'Uma república, a família, a viagem com os amigos. Cada grupo tem os seus participantes e as suas despesas, sem se misturar.'],
            ['icon' => 'user-plus', 'title' => 'Convite por e-mail', 'text' => 'Convide alguém pelo e-mail. A pessoa só entra no grupo depois de aceitar o convite, e quem ainda não tem conta recebe um link para definir a própria senha.'],
            ['icon' => 'settings', 'title' => 'Dia de fechamento por grupo', 'text' => 'Cada grupo define em que dia do mês o ciclo fecha, para bater com o calendário real das contas.'],
            ['icon' => 'users', 'title' => 'Sair ou remover alguém', 'text' => 'Você pode sair de um grupo, e quem criou o grupo pode remover um membro. As despesas já lançadas continuam no histórico. Não dá para sair enquanto você for o credor de uma parcela em aberto ou participar de uma despesa fixa ativa. Quem é removido por outra pessoa recebe um aviso.'],
        ],
    ],
    [
        'title' => 'Despesas do jeito que elas acontecem',
        'items' => [
            ['icon' => 'layers', 'title' => 'Fixa, parcelada ou à vista', 'text' => 'Aluguel todo mês, a geladeira em 10x, o mercado de sábado. Os três tipos convivem no mesmo grupo.'],
            ['icon' => 'calculator', 'title' => 'Divisão entre os pagadores', 'text' => 'Você escolhe quem entra em cada despesa, e o valor é dividido igualmente entre essas pessoas — não entre o grupo inteiro.'],
            ['icon' => 'file-plus', 'title' => 'Parcelas com cronograma', 'text' => 'A despesa parcelada já nasce com todas as parcelas posicionadas nos meses certos.'],
        ],
    ],
    [
        'title' => 'Fechar o mês e acertar as contas',
        'items' => [
            ['icon' => 'pie-chart', 'title' => 'Saldo por pessoa', 'text' => 'Quem deve, quanto e para quem. O cálculo é refeito a cada mudança, sem planilha paralela.'],
            ['icon' => 'check-circle', 'title' => 'Fechamento de ciclo', 'text' => 'No fim da competência o ciclo fecha e vira histórico. O que ficou em aberto continua visível até ser acertado. O aviso de ciclo fechado diz quem ainda falta acertar e a quem, e as despesas em aberto aparecem primeiro nas listas.'],
            ['icon' => 'calculator', 'title' => 'Adiantar uma parcela', 'text' => 'Quem deve pode pagar a sua parte de uma parcela que o credor já registrou como paga, antes de o ciclo fechar. O credor aceita ou recusa, e a parte aceita desconta do acerto.'],
            ['icon' => 'bar-chart', 'title' => 'Histórico e relatórios', 'text' => 'Ciclos anteriores ficam consultáveis mês a mês, com o que foi gasto e como ficou o acerto.'],
        ],
    ],
    [
        'title' => 'Seus gastos, só seus',
        'items' => [
            ['icon' => 'pie-chart', 'title' => 'Total e categorias', 'text' => 'Veja o total do mês e quanto foi para Alimentação, Moradia, Transporte, Saúde, Lazer e Outros.'],
            ['icon' => 'layers', 'title' => 'Gastos só seus', 'text' => 'Lance o que você pagou sozinho: à vista, parcelado ou fixo, como o aluguel que se repete todo mês.'],
            ['icon' => 'users', 'title' => 'As suas cotas entram sozinhas', 'text' => 'Se você divide despesas em grupos, a sua parte aparece aqui sem digitar de novo. Quem lança a despesa do grupo pode sugerir a categoria; você vê a sugestão aqui e troca só a sua.'],
        ],
    ],
    [
        'title' => 'Cobrar sem constrangimento',
        'items' => [
            ['icon' => 'dollar', 'title' => 'Pix com QR Code', 'text' => 'Cadastre a sua chave (CPF, CNPJ, celular, e-mail ou chave aleatória), com máscara e aviso quando ela é inválida. O sistema gera o QR Code e o copia-e-cola com o valor certo. O pagamento acontece direto entre as pessoas, pelos bancos delas.'],
            ['icon' => 'credit-card', 'title' => 'Comprovante com histórico', 'text' => 'Quem paga anexa o comprovante, e ele fica guardado junto da despesa e abre num modal, sem sair da tela. Se for substituído ou retirado, vai para um histórico e não se perde. O credor pode recusar o comprovante enviado por quem paga por outra pessoa, informando o motivo.'],
            ['icon' => 'users', 'title' => 'Quem paga por você', 'text' => 'Indique quem pode pagar por você, ou declare-se responsável por outra pessoa. As pessoas envolvidas são avisadas, e o devedor pode remover o vínculo em Quem paga por mim. O comprovante de quem paga por outra pessoa fica aguardando o aceite do credor.'],
            ['icon' => 'shield', 'title' => 'Contato sob o seu controle', 'text' => 'Você escolhe se o seu Pix e o seu WhatsApp aparecem para os membros dos seus grupos. Com a opção desligada, quem divide um grupo com você ainda consegue gerar um código de pagamento para você, e esse código contém a sua chave.'],
            ['icon' => 'bell', 'title' => 'Avisos de pagamento', 'text' => 'Notificação no app quando alguém lança despesa, paga ou confirma um acerto. Por WhatsApp, para quem optar por receber.'],
        ],
    ],
];

require __DIR__ . '/../src/templates/header.php';
require __DIR__ . '/../src/templates/nav.php';
?>
<main>
  <section class="section">
    <div class="container">
      <div class="section-head">
        <h1 class="section-title">O que o <span class="accent"><?= e($config['brand_name']) ?></span> faz</h1>
        <p class="section-lede">
          Do primeiro convite ao último Pix: tudo que o grupo precisa para saber quem deve
          quanto, sem ninguém virar o cobrador oficial.
        </p>
      </div>

      <?php foreach ($blocks as $index => $block) : ?>
        <div class="resource-block">
          <h2 class="resource-block-title"><?= e($block['title']) ?></h2>
          <div class="feature-grid">
            <?php foreach ($block['items'] as $item) : ?>
              <div class="feature-card">
                <span class="icon-box"><?= icon($item['icon']) ?></span>
                <h3><?= e($item['title']) ?></h3>
                <p><?= e($item['text']) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="cta-banner">
    <div class="container cta-banner-inner">
      <div class="cta-banner-heading">
        <?php $logoVariant = 'dark'; include __DIR__ . '/../src/templates/logo.php'; ?>
        <div>
          <h2>Tudo isso no plano Gratuito</h2>
          <p>Até <?= (int) $config['free_groups_limit'] ?> grupos criados por você, sem cobrança.</p>
        </div>
      </div>
      <div class="cta-banner-actions">
        <a class="btn btn-primary" href="<?= e($config['app_signup_url']) ?>">
          Criar minha conta grátis <?= icon('arrow-right') ?>
        </a>
        <a class="btn btn-on-dark" href="/precos.php">Ver os planos</a>
      </div>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
